<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CityCacheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openweather.key' => 'TEST_SECRET_KEY']);
        Http::preventStrayRequests();
    }

    public function test_spellings_of_one_city_share_one_lookup(): void
    {
        Http::fake([
            '*/geo/1.0/direct*' => Http::response([['name' => 'Zürich', 'lat' => 47.37, 'lon' => 8.54]]),
            '*/data/3.0/onecall*' => Http::response(['current' => ['temp' => 20], 'daily' => []]),
        ]);

        foreach (['Zürich', 'ZÜRICH', '  zürich '] as $city) {
            $this->get('/api/weather/current?city='.urlencode($city))->assertOk();
        }

        Http::assertSentCount(2); // one city lookup, one weather request
    }

    public function test_blank_cache_time_does_not_turn_the_cache_off(): void
    {
        config(['services.openweather.ttl' => '']); // what `OPENWEATHER_TTL=` gives
        Http::fake([
            '*/geo/1.0/direct*' => Http::response([['name' => 'London', 'lat' => 51.51, 'lon' => -0.13]]),
            '*/data/3.0/onecall*' => Http::response(['current' => ['temp' => 20], 'daily' => []]),
        ]);

        $this->get('/api/weather/current?city=London')->assertOk();
        $this->get('/api/weather/current?city=London')->assertOk();

        Http::assertSentCount(2); // one city lookup, one weather request
    }

    public function test_unknown_city_is_remembered_for_60_seconds(): void
    {
        Http::fake(['*' => Http::response([])]);

        $this->get('/api/weather/current?city=Nowhere')->assertNotFound();
        $this->get('/api/weather/forecast?city=nowhere')->assertNotFound();
        Http::assertSentCount(1);

        $this->travel(61)->seconds();
        $this->get('/api/weather/current?city=Nowhere')->assertNotFound();
        Http::assertSentCount(2);
    }
}
