<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomeTest extends TestCase
{
    public function test_home_page_describes_the_api_without_starting_a_session(): void
    {
        $response = $this->get('/')->assertOk()->assertExactJson([
            'name' => 'WeatherWise API',
            'endpoints' => ['/api/weather/current', '/api/weather/forecast'],
            'docs' => 'https://github.com/Morg3an/weather-wise-api',
        ]);

        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_health_check_works_without_a_provider_key(): void
    {
        config(['services.openweather.key' => null]);

        $this->get('/up')->assertOk();
    }
}
