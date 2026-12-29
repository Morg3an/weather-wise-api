<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WeatherDataTest extends TestCase
{
    private const NOW = 1798523643;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openweather.key' => 'TEST_SECRET_KEY']);
        Http::preventStrayRequests();
    }

    public function test_current_weather_matches_the_contract(): void
    {
        $this->fakeOpenWeather();

        $this->getJson('/api/weather/current?city=london')->assertOk()->assertExactJson(['data' => [
            'city' => 'London',
            'timezoneOffset' => 3600,
            'slice' => [
                'timestamp' => self::NOW,
                'temp' => 22.4,
                'feelsLike' => 22.0,
                'humidity' => 63,
                'pressure' => 1015,
                'windSpeed' => 18.7, // 5.2 m/s in km/h
                'windDeg' => 90,
                'summary' => 'Moderate rain',
                'icon' => '10d',
            ],
        ]]);
    }

    public function test_forecast_is_five_flat_days_starting_today(): void
    {
        $this->fakeOpenWeather();

        $response = $this->getJson('/api/weather/forecast?city=london')->assertOk();

        $response->assertExactJson(['data' => [
            'city' => 'London',
            'timezoneOffset' => 3600,
            'slices' => array_map(fn (int $i) => [
                'timestamp' => self::NOW + $i * 86400,
                'temp' => 24.5 + $i,
                'tempMin' => 14.0 + $i,
                'tempMax' => 26.0 + $i,
                'feelsLike' => 24.0 + $i,
                'humidity' => 60,
                'pressure' => 1015,
                'windSpeed' => 18.0,
                'windDeg' => 90,
                'summary' => 'Moderate rain',
                'icon' => '10d',
            ], range(0, 4)),
        ]]);
    }

    public function test_missing_current_values_are_null(): void
    {
        $this->fakeOpenWeather(['current' => ['temp' => 0], 'daily' => []]);

        $this->getJson('/api/weather/current?city=london')->assertOk()->assertExactJson(['data' => [
            'city' => 'London',
            'timezoneOffset' => null,
            'slice' => [
                'timestamp' => null,
                'temp' => 0, // a real zero stays a zero
                'feelsLike' => null,
                'humidity' => null,
                'pressure' => null,
                'windSpeed' => null,
                'windDeg' => null,
                'summary' => null,
                'icon' => null,
            ],
        ]]);
    }

    public function test_missing_daily_values_are_null(): void
    {
        $this->fakeOpenWeather(['current' => [], 'daily' => [['temp' => ['min' => 0]]]]);

        $this->getJson('/api/weather/forecast?city=london')->assertOk()->assertExactJson(['data' => [
            'city' => 'London',
            'timezoneOffset' => null,
            'slices' => [[
                'timestamp' => null,
                'temp' => null,
                'tempMin' => 0,
                'tempMax' => null,
                'feelsLike' => null,
                'humidity' => null,
                'pressure' => null,
                'windSpeed' => null,
                'windDeg' => null,
                'summary' => null,
                'icon' => null,
            ]],
        ]]);
    }

    public function test_both_endpoints_share_one_weather_request(): void
    {
        $this->fakeOpenWeather();

        $this->getJson('/api/weather/current?city=London')->assertOk();
        $this->getJson('/api/weather/forecast?city=London')->assertOk();

        Http::assertSentCount(2); // one geocode, one One Call
    }

    public function test_payload_without_weather_is_an_error_and_is_not_cached(): void
    {
        $this->fakeOpenWeather(['timezone_offset' => 0]);

        $this->getJson('/api/weather/current?city=London')->assertStatus(502);
        $this->getJson('/api/weather/forecast?city=London')->assertStatus(502);

        Http::assertSentCount(3); // one geocode, two One Call attempts
    }

    private function fakeOpenWeather(?array $oneCall = null): void
    {
        $shared = [
            'pressure' => 1015,
            'wind_deg' => 90,
            'weather' => [['description' => 'moderate rain', 'icon' => '10d']],
        ];

        Http::fake([
            '*/geo/1.0/direct*' => Http::response([['name' => 'London', 'lat' => 51.51, 'lon' => -0.13]]),
            '*/data/3.0/onecall*' => Http::response($oneCall ?? [
                'timezone_offset' => 3600,
                'current' => $shared + ['dt' => self::NOW, 'temp' => 22.4, 'feels_like' => 22.0, 'humidity' => 63, 'wind_speed' => 5.2],
                'daily' => array_map(fn (int $i) => $shared + [
                    'dt' => self::NOW + $i * 86400,
                    'temp' => ['day' => 24.5 + $i, 'min' => 14.0 + $i, 'max' => 26.0 + $i],
                    'feels_like' => ['day' => 24.0 + $i],
                    'humidity' => 60,
                    'wind_speed' => 5.0,
                ], range(0, 7)),
            ]),
        ]);
    }
}
