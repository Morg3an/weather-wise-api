<?php

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use Throwable;

class WeatherErrorsTest extends TestCase
{
    private const KEY = 'TEST_SECRET_KEY';

    private string $logged = '';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openweather.key' => self::KEY]);
        Http::preventStrayRequests();

        Log::listen(function (MessageLogged $log) {
            // Casting an exception to a string includes its message and every previous one.
            $context = array_map(fn ($v) => $v instanceof Throwable ? (string) $v : $v, $log->context);
            $this->logged .= $log->message.' '.json_encode($context, JSON_UNESCAPED_SLASHES)."\n";
        });
    }

    #[TestWith(['current'])]
    #[TestWith(['forecast'])]
    public function test_connection_error_does_not_expose_the_key(string $endpoint): void
    {
        Http::fake(fn ($request) => throw new ConnectionException('cURL error 28 for '.$request->url()));

        $response = $this->get("/api/weather/{$endpoint}?city=London");

        $response->assertStatus(503)->assertExactJson(['message' => 'Weather service is unavailable.']);
        $this->assertLogIsClean();
    }

    #[TestWith(['current'])]
    #[TestWith(['forecast'])]
    public function test_geocoder_401_does_not_expose_the_key(string $endpoint): void
    {
        Http::fake(['*' => Http::response(['message' => 'Invalid key '.self::KEY], 401)]);

        $response = $this->get("/api/weather/{$endpoint}?city=London");

        $response->assertStatus(502)->assertExactJson(['message' => 'Weather provider returned an error.']);
        $this->assertLogIsClean();
    }

    public function test_one_call_401_does_not_expose_the_key(): void
    {
        Http::fake([
            '*/geo/1.0/direct*' => Http::response([['name' => 'London', 'lat' => 51.51, 'lon' => -0.13]]),
            '*/data/3.0/onecall*' => Http::response(['message' => 'Invalid key '.self::KEY], 401),
        ]);

        $response = $this->get('/api/weather/current?city=London');

        $response->assertStatus(502)->assertExactJson(['message' => 'Weather provider returned an error.']);
        $this->assertLogIsClean();
    }

    public function test_successful_request_does_not_log_the_key_or_location(): void
    {
        Http::fake([
            '*/geo/1.0/direct*' => Http::response([['name' => 'London', 'lat' => 51.51, 'lon' => -0.13]]),
            '*/data/3.0/onecall*' => Http::response(['lat' => 51.51, 'current' => ['temp' => 20], 'daily' => []]),
        ]);

        $this->get('/api/weather/current?city=London')->assertOk();

        $this->assertLogIsClean();
        $this->assertStringNotContainsString('51.51', $this->logged);
    }

    public function test_body_that_is_not_json_is_an_upstream_error(): void
    {
        Http::fake(['*' => Http::response('<html>gateway</html>')]);

        $this->get('/api/weather/current?city=London')
            ->assertStatus(502)
            ->assertExactJson(['message' => 'Weather provider returned an error.']);
    }

    public function test_malformed_forecast_day_is_an_upstream_error(): void
    {
        Http::fake([
            '*/geo/1.0/direct*' => Http::response([['name' => 'London', 'lat' => 51.51, 'lon' => -0.13]]),
            '*/data/3.0/onecall*' => Http::response(['current' => ['temp' => 20], 'daily' => [['dt' => 1], 'broken']]),
        ]);

        $this->get('/api/weather/forecast?city=London')
            ->assertStatus(502)
            ->assertExactJson(['message' => 'Weather provider returned an error.']);
    }

    #[TestWith(['current', ['current' => ['temp' => 'n/a'], 'daily' => []]])]
    #[TestWith(['current', ['current' => ['wind_speed' => 'n/a'], 'daily' => []]])]
    #[TestWith(['current', ['current' => ['weather' => 'rain'], 'daily' => []]])]
    #[TestWith(['forecast', ['current' => [], 'daily' => [['temp' => ['day' => 'n/a']]]]])]
    #[TestWith(['forecast', ['timezone_offset' => 'n/a', 'current' => [], 'daily' => []]])]
    public function test_wrong_data_type_is_an_upstream_error_and_is_not_cached(string $endpoint, array $payload): void
    {
        Http::fake([
            '*/geo/1.0/direct*' => Http::response([['name' => 'London', 'lat' => 51.51, 'lon' => -0.13]]),
            '*/data/3.0/onecall*' => Http::sequence()->push($payload)->push(['current' => ['temp' => 20], 'daily' => []]),
        ]);

        $this->get("/api/weather/$endpoint?city=London")
            ->assertStatus(502)
            ->assertExactJson(['message' => 'Weather provider returned an error.']);
        $this->assertLogIsClean();

        $this->get("/api/weather/$endpoint?city=London")->assertOk();
    }

    #[TestWith([['name' => 'London', 'lat' => 'n/a', 'lon' => 0]])]
    #[TestWith([['name' => ['London'], 'lat' => 51.51, 'lon' => -0.13]])]
    public function test_wrong_data_type_in_a_city_lookup_is_an_upstream_error(array $place): void
    {
        Http::fake(['*' => Http::response([$place])]);

        $this->get('/api/weather/current?city=London')
            ->assertStatus(502)
            ->assertExactJson(['message' => 'Weather provider returned an error.']);
    }

    public function test_slow_provider_is_given_up_on_quickly(): void
    {
        $limits = [];
        Http::fake(function ($request, array $options) use (&$limits) {
            $limits = [$options['connect_timeout'], $options['timeout']];

            return Http::response([]);
        });

        $this->get('/api/weather/current?city=London');

        [$connect, $total] = $limits;
        $this->assertSame(5, $total);
        $this->assertGreaterThanOrEqual($total, $connect, 'Connecting can take over 2 seconds, so only the total may cut it off.');
    }

    #[TestWith([null])]
    #[TestWith([''])]
    public function test_missing_key_is_a_clean_503(?string $key): void
    {
        config(['services.openweather.key' => $key]);
        Http::fake();

        $this->get('/api/weather/current?city=London')
            ->assertStatus(503)
            ->assertExactJson(['message' => 'Weather service is unavailable.']);

        Http::assertNothingSent();
    }

    public function test_unknown_city_is_a_404(): void
    {
        Http::fake(['*' => Http::response([])]);

        $this->get('/api/weather/current?city=Nowhere')
            ->assertStatus(404)
            ->assertExactJson(['message' => 'City not found.']);
    }

    private function assertLogIsClean(): void
    {
        $this->assertNotSame('', $this->logged, 'Expected the request to be logged.');

        foreach ([self::KEY, 'appid', '://', 'London'] as $private) {
            $this->assertStringNotContainsStringIgnoringCase($private, $this->logged);
        }
    }
}
