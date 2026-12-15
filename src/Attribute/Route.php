<?php

declare(strict_types=1);

namespace VLight\Attribute;

use VLight\Application\Router;

/**
 * Route extends Router to define route attributes for controller methods.
 */
#[\Attribute]
class Route extends Router
{
    /**
     * Constructor to initialize route properties (using for attributes)
     * 
     * Example: #[Route(path: '/users', method: 'GET', isApi: true, name: 'user.list', middleware: ['auth'])]
     *
     * @param string $path The URL path for the route (e.g., '/users', '/api/data')
     * @param string $method The HTTP method (GET, POST, ...), or several as 'GET|POST'
     * @param bool $isApi Register under /api with signApi()
     * @param string|null $name Optional name for the route
     * @param array|null $middleware Optional middleware for the route
     * @param array|null $methods Several HTTP methods, e.g. ['GET', 'POST'] (overrides $method)
     */
    public function __construct(
        public string $path,
        public string $method = 'GET',
        public bool $isApi = false,
        public ?string $name = null,
        public ?array $middleware = null,
        public ?array $methods = null,
    ){}

    public function signScanUseAttribute(){}
}
