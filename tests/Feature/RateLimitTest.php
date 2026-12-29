<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openweather.key' => 'TEST_SECRET_KEY']);
        Http::preventStrayRequests();
        Http::fake([
            '*/geo/1.0/direct*' => Http::response([['name' => 'London', 'lat' => 51.51, 'lon' => -0.13]]),
            '*/data/3.0/onecall*' => Http::response(['current' => ['temp' => 20], 'daily' => []]),
        ]);
    }

    public function test_31st_request_in_a_minute_is_a_429(): void
    {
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

    public function test_301st_request_in_a_day_is_a_429(): void
    {
        foreach (range(1, 10) as $minute) {
            foreach (range(1, 30) as $i) {
                $this->get('/api/weather/current?city=London')->assertOk();
            }
            $this->travel(61)->seconds(); // stay within the limit per minute
        }

        $this->get('/api/weather/forecast?city=London')->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->get('/api/weather/current?city=London')
            ->assertOk();

        $this->travel(1)->days();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/api/weather/current?city=London')
            ->assertOk();
    }

    public function test_one_ipv6_network_is_one_visitor(): void
    {
        // One home connection can use every address in its /64 block.
        foreach (range(1, 30) as $i) {
            $this->currentFrom("2001:db8:1:1::$i")->assertOk();
        }

        $this->currentFrom('2001:db8:1:1:ffff::1')->assertStatus(429);
        $this->currentFrom('2001:db8:1:2::1')->assertOk();
    }

    public function test_ipv4_addresses_written_as_ipv6_stay_separate(): void
    {
        foreach (range(1, 30) as $i) {
            $this->currentFrom('::ffff:203.0.113.1')->assertOk();
        }

        $this->currentFrom('::ffff:203.0.113.1')->assertStatus(429);
        $this->currentFrom('::ffff:203.0.113.2')->assertOk();
    }

    public function test_visitors_behind_render_are_counted_separately(): void
    {
        // Cloudflare's and Render's addresses change between requests. The visitor's does not.
        foreach (range(1, 30) as $i) {
            $this->currentThroughRender("203.0.113.1, 172.71.147.$i, 10.29.0.$i")->assertOk();
        }

        $this->currentThroughRender('203.0.113.1, 172.71.147.99, 10.29.0.99')->assertStatus(429);
        $this->currentThroughRender('203.0.113.2, 172.71.147.99, 10.29.0.99')->assertOk();
    }

    public function test_made_up_address_does_not_get_around_the_limit_on_render(): void
    {
        // This visitor's own address is on Cloudflare's published list. Trusting that whole
        // list would let them pick a new address for every request.
        foreach (range(1, 30) as $i) {
            $this->currentThroughRender("198.51.100.$i, 2a06:98c0::1, 172.71.147.74, 10.29.0.1")->assertOk();
        }

        $this->currentThroughRender('198.51.100.31, 2a06:98c0::1, 172.71.147.74, 10.29.0.1')->assertStatus(429);
    }

    private function currentThroughRender(string $forwardedFor): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '::1'])
            ->get('/api/weather/current?city=London', ['X-Forwarded-For' => $forwardedFor]);
    }

    private function currentFrom(string $ip): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->get('/api/weather/current?city=London');
    }
}
