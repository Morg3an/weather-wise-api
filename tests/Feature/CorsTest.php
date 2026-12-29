<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CorsTest extends TestCase
{
    private const FRONTEND = 'https://frontend.test'; // FRONTEND_URL in phpunit.xml

    #[TestWith([self::FRONTEND])]
    #[TestWith(['https://evil.test'])]
    public function test_only_the_frontend_is_allowed(string $origin): void
    {
        // The browser compares this header with the page's origin and blocks every other site.
        $this->get('/api/weather/current', ['Origin' => $origin])
            ->assertHeader('Access-Control-Allow-Origin', self::FRONTEND);
    }

    public function test_preflight_allows_only_get(): void
    {
        $this->options('/api/weather/current', [], [
            'Origin' => self::FRONTEND,
            'Access-Control-Request-Method' => 'DELETE',
        ])->assertHeader('Access-Control-Allow-Methods', 'GET');
    }

    public function test_routes_outside_the_api_have_no_cors_headers(): void
    {
        $this->get('/up', ['Origin' => self::FRONTEND])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    #[BackupGlobals(true)]
    #[TestWith(['', []])]
    #[TestWith(['https://frontend.test/', [self::FRONTEND]])]
    public function test_origins_come_only_from_frontend_url(string $url, array $origins): void
    {
        $_ENV['FRONTEND_URL'] = $url;

        $this->assertSame($origins, (require base_path('config/cors.php'))['allowed_origins']);
    }
}
