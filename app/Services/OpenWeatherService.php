<?php

namespace App\Services;

use App\DTO\CurrentWeather;
use App\DTO\DailyWeather;
use App\Exceptions\CityNotFoundException;
use App\Exceptions\WeatherUnavailableException;
use App\Exceptions\WeatherUpstreamException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class OpenWeatherService
{
    /* --------------------  OpenWeather relative paths  -------------------- */
    private const GEO_PATH = 'geo/1.0/direct';

    private const REVERSE_PATH = 'geo/1.0/reverse';

    private const ONECALL_PATH = 'data/3.0/onecall';

    private const FORECAST_DAYS = 5;

    private string $base;

    private ?string $key;

    private int $ttl;   // cache lifetime (minutes)

    public function __construct()
    {
        $this->base = rtrim(config('services.openweather.base', 'https://api.openweathermap.org'), '/');
        $this->key = config('services.openweather.key');
        $this->ttl = max(1, (int) (config('services.openweather.ttl') ?: 10)); // a blank setting must not turn the cache off
    }

    /* ====================================================================== */
    /*  PUBLIC API */
    /* ====================================================================== */

    /**
     * Get *current* conditions for a place from `placeByCity()` or `placeByCoordinates()`.
     *
     * @param  array{name: ?string, lat: float, lon: float}  $place
     */
    public function current(array $place): CurrentWeather
    {
        $raw = $this->oneCall($place['lat'], $place['lon']);

        return $this->mapCurrent($place['name'], $raw);
    }

    /**
     * Daily forecast, starting today.
     *
     * @param  array{name: ?string, lat: float, lon: float}  $place
     * @return array{city: ?string, timezoneOffset: ?int, days: array<DailyWeather>}
     */
    public function forecast(array $place): array
    {
        $raw = $this->oneCall($place['lat'], $place['lon']);

        return [
            'city' => $place['name'],
            'timezoneOffset' => $raw['timezone_offset'] ?? null,
            'days' => array_map($this->mapDay(...), array_slice($raw['daily'], 0, self::FORECAST_DAYS)),
        ];
    }

    /** @return array{name: ?string, lat: float, lon: float} */
    public function placeByCity(string $city): array
    {
        return $this->geocode($city);
    }

    /**
     * The name is optional: weather is still useful when its lookup fails.
     *
     * @return array{name: ?string, lat: float, lon: float}
     */
    public function placeByCoordinates(float $lat, float $lon): array
    {
        $place = $this->place(null, $lat, $lon);

        try {
            $name = $this->reverseGeocode($place['lat'], $place['lon'])[0]['name'] ?? null;
            $place['name'] = is_string($name) ? $name : null;
        } catch (WeatherUpstreamException|WeatherUnavailableException) {
            // Already logged in get(). The failure is not cached, so the next request retries.
        }

        return $place;
    }

    /* ====================================================================== */
    /*  PRIVATE MAPPERS */
    /* ====================================================================== */

    private function mapCurrent(?string $city, array $raw): CurrentWeather
    {
        $c = $raw['current'];

        return new CurrentWeather(
            ...$this->sharedFields($c),
            city: $city,
            timezoneOffset: $raw['timezone_offset'] ?? null,
            temp: $c['temp'] ?? null,
            feelsLike: $c['feels_like'] ?? null,
        );
    }

    /** Daily `temp` and `feels_like` are objects, not numbers as in `current`. */
    private function mapDay(array $day): DailyWeather
    {
        return new DailyWeather(
            ...$this->sharedFields($day),
            temp: $day['temp']['day'] ?? null,
            tempMin: $day['temp']['min'] ?? null,
            tempMax: $day['temp']['max'] ?? null,
            feelsLike: $day['feels_like']['day'] ?? null,
        );
    }

    /** Fields that `current` and `daily` hold in the same form. */
    private function sharedFields(array $slice): array
    {
        $weather = Arr::first($slice['weather'] ?? []);

        return [
            'timestamp' => $slice['dt'] ?? null,
            'humidity' => $slice['humidity'] ?? null,
            'pressure' => $slice['pressure'] ?? null,
            'windSpeed' => isset($slice['wind_speed']) ? round($slice['wind_speed'] * 3.6, 1) : null, // m/s to km/h
            'windDeg' => $slice['wind_deg'] ?? null,
            'summary' => isset($weather['description']) ? ucfirst($weather['description']) : null,
            'icon' => $weather['icon'] ?? null,
        ];
    }

    /* ====================================================================== */
    /*  INTERNAL HELPERS */
    /* ====================================================================== */

    /** Two decimals (about 1 km) let nearby visitors share a cache entry, and OpenWeather never gets an exact location. */
    private function place(?string $name, float $lat, float $lon): array
    {
        return ['name' => $name, 'lat' => round($lat, 2), 'lon' => round($lon, 2)];
    }

    /**
     * Read a payload. Data of the wrong type is a provider error, not a crash.
     * Call this before caching, so that an unusable payload is never stored.
     */
    private function parse(string $endpoint, callable $read): mixed
    {
        try {
            return $read();
        } catch (Throwable) {
            Log::error('OpenWeather payload is unusable', ['endpoint' => $endpoint]);
            throw new WeatherUpstreamException;
        }
    }

    /** Resolve a city to its name, latitude and longitude using the OWM geo API. */
    private function geocode(string $city): array
    {
        $key = 'geo:'.hash('sha256', Str::lower(trim($city)));
        $found = Cache::get($key);

        if ($found === null) {
            $json = $this->get('geocode', self::GEO_PATH, [
                'q' => $city,
                'limit' => 1,
            ]);

            $found = isset($json[0]['lat'], $json[0]['lon']) // not empty(): 0 is a valid coordinate
                ? $this->parse('geocode', fn () => $this->place($json[0]['name'] ?? null, $json[0]['lat'], $json[0]['lon']))
                : false; // not null: the cache reads null as "nothing stored"

            Cache::put($key, $found, $found ? $this->ttl * 60 : 60);
        }

        return $found ?: throw new CityNotFoundException;
    }

    /** Places near a coordinate, nearest first. An empty list is a valid, cached answer. */
    private function reverseGeocode(float $lat, float $lon): array
    {
        return Cache::remember("reverse:$lat,$lon", $this->ttl * 60, fn () => $this->get('reverse', self::REVERSE_PATH, [
            'lat' => $lat,
            'lon' => $lon,
            'limit' => 1,
        ]));
    }

    /** Raw One Call 3.0 payload. Both endpoints share it, but only once the first request has stored it. */
    private function oneCall(float $lat, float $lon): array
    {
        return Cache::remember("onecall:$lat,$lon", $this->ttl * 60, function () use ($lat, $lon) {
            $raw = $this->get('onecall', self::ONECALL_PATH, [
                'lat' => $lat,
                'lon' => $lon,
                'exclude' => 'minutely,hourly,alerts',
                'units' => 'metric',
            ]);

            return $this->parse('onecall', function () use ($raw) {
                $this->mapCurrent(null, $raw);
                array_map($this->mapDay(...), $raw['daily']);

                return $raw;
            });
        });
    }

    /**
     * Send one request to OpenWeather.
     *
     * The URL holds the API key, so never log the URL or a client exception,
     * and never pass that exception on as `previous`.
     */
    private function get(string $endpoint, string $path, array $query): array
    {
        if (blank($this->key)) {
            Log::error('OpenWeather key is not configured', ['endpoint' => $endpoint]);
            throw new WeatherUnavailableException;
        }

        try {
            $resp = Http::connectTimeout(2)->timeout(5)->get($this->buildUrl($path), $query + ['appid' => $this->key]);
        } catch (Throwable $e) {
            Log::error('OpenWeather unreachable', ['endpoint' => $endpoint, 'exception' => $e::class]);
            throw new WeatherUnavailableException;
        }

        $json = $resp->json();

        if ($resp->failed() || ! is_array($json)) {
            Log::error('OpenWeather error', ['endpoint' => $endpoint, 'status' => $resp->status()]);
            throw new WeatherUpstreamException;
        }

        Log::info('OpenWeather request', ['endpoint' => $endpoint, 'status' => $resp->status()]);

        return $json;
    }

    /** Build a fully‑qualified OpenWeather URL from a documented relative path. */
    private function buildUrl(string $relativePath): string
    {
        return "{$this->base}/{$relativePath}";
    }
}
