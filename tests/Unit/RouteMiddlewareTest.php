<?php

declare(strict_types=1);

use VLight\Application\Router;
use PHPUnit\Framework\TestCase;

class RouteMiddlewareTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION ??= [];
        unset($_SESSION['vlight_user']);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/h';
        $_SERVER['HTTP_HOST'] = 'localhost';
    }

    public function testHomeRouteWithNamedMiddlewareDoesNotCrash(): void
    {
        require_once __DIR__ . '/../../app/Router/web/web.php';

        $_SERVER['REQUEST_URI'] = '/h';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        ob_start();
        Router::run();
        $output = ob_get_clean();

        $this->assertStringContainsString('Unauthorized Access', $output);
        $this->assertSame(401, http_response_code());
    }

    public function testRouteUsesNegotiatedNginxForwardedHeaders(): void
    {
        $_SERVER['HTTPS'] = 'off';
        $_SERVER['HTTP_HOST'] = 'internal.test';
        $_SERVER['SCRIPT_NAME'] = '/public/index.php';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
        $_SERVER['HTTP_X_FORWARDED_HOST'] = 'example.com';
        $_SERVER['HTTP_X_FORWARDED_PORT'] = '443';

        Router::sign('GET /nginx-demo', [self::class, 'routeProbe'])->name('nginx_proxy_demo');

        $this->assertSame('https://example.com/public/nginx-demo', Router::route('nginx_proxy_demo'));
    }

    public static function routeProbe(): string
    {
        return 'ok';
    }
}
