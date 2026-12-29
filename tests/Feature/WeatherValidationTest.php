<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WeatherValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openweather.key' => 'TEST_SECRET_KEY']);
        Http::preventStrayRequests();
        Http::fake([
            '*/geo/1.0/*' => Http::response([['name' => 'London', 'lat' => 51.51, 'lon' => -0.13]]),
            '*/data/3.0/onecall*' => Http::response(['current' => ['temp' => 20], 'daily' => []]),
        ]);
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_a_422_and_never_reaches_the_provider(string $query, string $field): void
    {
        foreach (['current', 'forecast'] as $endpoint) {
            // get(), not getJson(): a browser must get JSON errors too.
            $this->get("/api/weather/$endpoint?$query")
                ->assertStatus(422)
                ->assertJsonStructure(['message', 'errors' => [$field]]);
        }

        Http::assertNothingSent();
    }

    public static function invalidInput(): array
    {
        return [
            'no input' => ['', 'city'],
            'blank city' => ['city=%20', 'city'],
            'city as a list' => ['city[]=x', 'city'],
            'city over 100 characters' => ['city='.str_repeat('a', 101), 'city'],
            'only lat' => ['lat=51.5', 'lon'],
            'only lon' => ['lon=-0.13', 'lat'],
            'city and coordinates' => ['city=London&lat=51.5&lon=-0.13', 'city'],
            'lat too high' => ['lat=90.1&lon=0', 'lat'],
            'lat too low' => ['lat=-90.1&lon=0', 'lat'],
            'lon too high' => ['lat=0&lon=180.1', 'lon'],
            'lon too low' => ['lat=0&lon=-180.1', 'lon'],
            'lat not a number' => ['lat=abc&lon=0', 'lat'],
            'lon as a list' => ['lat=0&lon[]=0', 'lon'],
        ];
    }

    #[DataProvider('validInput')]
    public function test_input_at_the_limits_is_accepted(string $query): void
    {
        $this->get("/api/weather/current?$query")->assertOk();
    }

    public static function validInput(): array
    {
        return [
            '100 accented characters' => ['city='.str_repeat('%C3%A9', 100)],
            'north pole, date line' => ['lat=90&lon=180'],
            'south pole, date line' => ['lat=-90&lon=-180'],
        ];
    }
}
