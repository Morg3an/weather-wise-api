<?php

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WeatherLocationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openweather.key' => 'TEST_SECRET_KEY']);
        Http::preventStrayRequests();
    }

    #[DataProvider('endpoints')]
    public function test_london_coordinates_return_london(string $endpoint): void
    {
        $this->fakeOpenWeather();

        $this->getJson("/api/weather/$endpoint?lat=51.5073&lon=-0.1276")
            ->assertOk()
            ->assertJsonPath('data.city', 'London');

        $this->assertSentTo('/geo/1.0/reverse', 51.51, -0.13);
        $this->assertSentTo('/data/3.0/onecall', 51.51, -0.13);
        Http::assertSentCount(2);
    }

    public static function endpoints(): array
    {
        return [['current'], ['forecast']];
    }

    public function test_zero_coordinates_are_valid(): void
    {
        $this->fakeOpenWeather();

        $this->getJson('/api/weather/current?lat=0&lon=0')->assertOk();

        $this->assertSentTo('/data/3.0/onecall', 0.0, 0.0);
    }

    public function test_city_on_the_equator_and_prime_meridian_is_found(): void
    {
        $this->fakeOpenWeather(direct: [['name' => 'Null Island', 'lat' => 0, 'lon' => 0]]);

        $this->getJson('/api/weather/current?city=Null+Island')
            ->assertOk()
            ->assertJsonPath('data.city', 'Null Island');
    }

    #[DataProvider('failedNameLookups')]
    public function test_failed_name_lookup_still_returns_weather(callable $reverse): void
    {
        $this->fakeOpenWeather(reverse: $reverse);

        $this->getJson('/api/weather/current?lat=51.51&lon=-0.13')
            ->assertOk()
            ->assertJsonPath('data.city', null)
            ->assertJsonPath('data.slice.temp', 20);
    }

    public static function failedNameLookups(): array
    {
        return [
            'no name found' => [fn () => Http::response([])],
            'name is not text' => [fn () => Http::response([['name' => ['London']]])],
            'provider error' => [fn () => Http::response(['message' => 'error'], 500)],
            'unreachable' => [fn () => throw new ConnectionException('timeout')],
        ];
    }

    public function test_nearby_coordinates_and_the_city_share_one_weather_request(): void
    {
        $this->fakeOpenWeather();

        $this->getJson('/api/weather/current?lat=51.5073&lon=-0.1276')->assertOk();
        $this->getJson('/api/weather/current?lat=51.5099&lon=-0.1301')->assertOk();
        $this->getJson('/api/weather/current?city=London')->assertOk();

        $this->assertSame(
            ['/geo/1.0/reverse', '/data/3.0/onecall', '/geo/1.0/direct'],
            Http::recorded()->map(fn (array $sent) => parse_url($sent[0]->url(), PHP_URL_PATH))->all(),
        );
    }

    private function assertSentTo(string $path, float $lat, float $lon): void
    {
        Http::assertSent(fn (Request $request) => str_contains($request->url(), $path)
            && (float) $request['lat'] === $lat
            && (float) $request['lon'] === $lon);
    }

    private function fakeOpenWeather(?array $direct = null, ?callable $reverse = null): void
    {
        Http::fake([
            '*/geo/1.0/direct*' => Http::response($direct ?? [['name' => 'London', 'lat' => 51.5073219, 'lon' => -0.1276474]]),
            '*/geo/1.0/reverse*' => $reverse ?? Http::response([['name' => 'London', 'lat' => 51.5073219, 'lon' => -0.1276474]]),
            '*/data/3.0/onecall*' => Http::response(['timezone_offset' => 0, 'current' => ['temp' => 20], 'daily' => []]),
        ]);
    }
}
