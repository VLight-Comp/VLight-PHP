# Middleware

Middleware runs before a route handler. It can let the request through or stop it with a response: a login check, a role check, a rate limit, …

## Defining middleware

Register a named callback with `Middleware::register()`. By convention this goes in a `sign()` method of a class in `app/Middleware/`:

```php
<?php
// app/Middleware/Authenticate.php
namespace App\Middleware;

use VLight\Application\Middleware;
use VLight\Application\Session;

class Authenticate extends Middleware
{
    public static function sign(): void
    {
        Middleware::register('auth', function (array $context) {
            if (!Session::has('user_id')) {
                http_response_code(401);
                return 'Please log in first.';
            }
            return null; // continue
        });
    }
}
```

Generate a skeleton with:

```bash
php vli add:middleware --name=Authenticate
```

## Registering it

Call `sign()` at the top of the route file, before the routes that use it:

```php
// app/Router/web/web.php
use App\Middleware\Authenticate;

Authenticate::sign();
```

## Using it on routes

```php
// one route
$router->sign('GET /profile', [ProfileController::class, 'show'], ['auth']);

// a group
Router::group('/admin')->middleware('auth')->action(function (Router $router) {
    $router->sign('GET /dashboard', [AdminController::class, 'index']);
});

// an attribute route
#[Route(path: '/settings', middleware: ['auth'])]
```

Middleware runs in the order listed: group middleware first, then the route's own.

## What the callback returns

| Return | Effect |
|--------|--------|
| `null` | Continue to the next middleware, then the handler. |
| `false` | Stop silently: nothing more is sent. |
| a string | Stop and send the string. |
| an array (API routes) | Stop and send it as JSON. The status is its `code` key, or `400`. |

```php
Middleware::register('api.key', function () {
    if (($_SERVER['HTTP_X_API_KEY'] ?? '') !== env('X_API_KEY')) {
        return ['code' => 401, 'error' => 'Invalid API key'];
    }
    return null;
});
```

## The context argument

The callback receives an array:

| Key | Value |
|-----|-------|
| `params` | The route parameter values, in order. |
| `request` | Reserved; `null` in the default setup. Use `new Request()` when you need request data. |

```php
Middleware::register('owner', function (array $context) {
    [$postId] = $context['params'];
    return Session::get('user_id') === ownerOf($postId) ? null : 'Forbidden';
});
```

## Callables and middleware objects

A route can also take a closure directly:

```php
$router->sign('GET /beta', fn() => 'Beta', [
    fn() => env('BETA_ENABLED') ? null : 'Not available yet',
]);
```

An instance of a `Middleware` subclass is callable too. It runs the middleware registered under its lower-case class name:

```php
class Admin extends Middleware
{
    public static function sign(): void
    {
        Middleware::register('admin', fn() => Session::get('role') === 'admin' ? null : 'Admins only');
    }
}

Admin::sign();
$router->sign('GET /admin', fn() => 'Admin area', [new Admin()]);
```

## API

| Method | Description |
|--------|-------------|
| `Middleware::register(string $name, callable $callback)` | Register or replace a middleware. |
| `Middleware::exists(string $name): bool` | Whether a name is registered. |
| `Middleware::get(string $name): ?callable` | The callback, or `null`. |
| `Middleware::run(string $name, array $context = [])` | Run it by name. An unknown name returns `null` (lets the request through). |

!!! warning
    A route that names an unregistered middleware is **not** blocked: unknown names return `null`. Make sure `sign()` runs before the routes are matched.
