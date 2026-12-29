<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    public function test_31st_request_in_a_minute_is_a_429(): void
    {
        config(['services.openweather.key' => 'TEST_SECRET_KEY']);
        Http::preventStrayRequests();
        Http::fake([
            '*/geo/1.0/direct*' => Http::response([['name' => 'London', 'lat' => 51.51, 'lon' => -0.13]]),
            '*/data/3.0/onecall*' => Http::response(['current' => ['temp' => 20], 'daily' => []]),
        ]);

        // Both endpoints share one limit, and a made-up X-Forwarded-For does not get around it.
        foreach (range(1, 30) as $i) {
            $endpoint = $i % 2 ? 'current' : 'forecast';
            $this->get("/api/weather/$endpoint?city=London", ['X-Forwarded-For' => "203.0.113.$i"])->assertOk();
        }

        $this->get('/api/weather/current?city=London', ['X-Forwarded-For' => '203.0.113.31'])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonStructure(['message']);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->get('/api/weather/current?city=London')
            ->assertOk();

        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/api/weather/current?city=London')
            ->assertOk();
    }
}
