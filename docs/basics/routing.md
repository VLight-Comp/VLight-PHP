# Routing

Routes live in the files under `app/Router/` and are registered with `VLight\Application\Router`.

```php
<?php
// app/Router/web/web.php
use VLight\Application\Router;

$router = new Router();

$router->sign('GET /', fn() => 'Home page');
```

All registration methods are static, so `$router->sign(...)` and `Router::sign(...)` do the same thing.

## Basic routes

`sign()` takes a spec, `'METHOD /path'`, and a handler:

```php
$router->sign('GET /about', fn() => view('about'));
$router->sign('POST /contact', [ContactController::class, 'send']);
$router->sign('PUT /posts/{id}', 'App\Controller\PostController@update');
```

Supported methods: `GET`, `POST`, `PUT`, `DELETE`, `PATCH`, `HEAD`, `OPTIONS`.

### Several methods

Separate them with `|`, or use `all()` for every method:

```php
$router->sign('GET|POST /search', [SearchController::class, 'index']);
$router->all('/ping', fn() => 'pong');
```

Registering the same method and path twice throws `Duplicate route`.

### Handlers

| Form | Example |
|------|---------|
| Closure | `fn() => 'Hello'` |
| Class and method | `[PostController::class, 'index']` |
| String | `'App\Controller\PostController@index'` |

The controller is created for you, with its constructor dependencies [injected](controllers.md#dependency-injection).

### What a handler returns

- A **string** is echoed.
- `null` sends nothing (useful when the handler echoes itself or redirects).
- On [API routes](#api-routes), an **array** is sent as JSON.

## Route parameters

Wrap a path segment in braces. Its value is passed to the handler:

```php
$router->sign('GET /users/{id}', fn($id) => "User {$id}");

$router->sign('GET /posts/{year}/{slug}', function ($year, $slug) {
    return "Post {$slug} from {$year}";
});
```

!!! note "Parameters are matched by position, not by name"
    The first `{…}` value goes to the first handler argument that isn't a class type, the second to the next one, and so on. Class-typed arguments are [injected](controllers.md#dependency-injection) and skipped. So `function (Request $request, $year, $slug)` works the same as the example above.

A parameter matches one path segment (anything but `/`). Exact routes win over parameter routes: `GET /users/me` is matched before `GET /users/{id}`.

When a request matches a route's path without its parameter (for example `/users/` for `/users/{id}`), the router answers **400 Bad Request**.

## Named routes

Name the route you just registered with `->name()`:

```php
$router->sign('GET /users/{id}', [UserController::class, 'show'])->name('user.show');
```

Then build its URL with the `route()` helper or `Router::route()`. Parameters fill the `{…}` placeholders in order:

```php
route('user.show', [42]);                 // http://localhost:8000/users/42
Router::route('user.show', ['id' => 42]); // same: keys are ignored, order counts
redirect()->route('user.show', [42]);     // send a redirect
```

`route()` returns an absolute URL (scheme, host and script folder are detected, including `X-Forwarded-*` headers) or `null` for an unknown name.

## Route groups

`group()` shares a path prefix. Add `middleware()` and `namePrefix()` before `action()`:

```php
Router::group('/admin')
    ->middleware(['auth'])
    ->namePrefix('admin.')
    ->action(function (Router $router) {
        $router->sign('GET /dashboard', [AdminController::class, 'index'])->name('dashboard'); // admin.dashboard
        $router->sign('GET /users/{id}', [AdminController::class, 'user'])->name('user');     // admin.user
    });
```

The routes above are `/admin/dashboard` and `/admin/users/{id}`, both protected by the `auth` [middleware](middleware.md).

Groups can be nested. The path prefix is inherited, but **middleware and name prefix are not**: set them again on the inner group when you need them.

```php
Router::group('/v1')->action(function (Router $router) {
    Router::group('/shop')->action(function (Router $router) {
        $router->sign('GET /products', [ProductController::class, 'index']); // /v1/shop/products
    });
});
```

## Route middleware

Pass middleware names (or callables) as the third argument:

```php
$router->sign('GET /profile', [ProfileController::class, 'show'], ['auth']);
```

See [Middleware](middleware.md).

## API routes

`signApi()` registers a route under `/api` and sends the result as JSON:

```php
// app/Router/api/api.php
$router->signApi('GET /posts', fn() => ['data' => [['id' => 1, 'title' => 'Hello']]]);
// GET /api/posts  →  {"data":[{"id":1,"title":"Hello"}]}
```

- The `/api` prefix is added for you. Inside a group, it comes after the group prefix: `group('/v1')` + `signApi('GET /users')` gives `/v1/api/users`.
- The response has `Content-Type: application/json`.
- The status is `200`, or the value of a `code` key in the returned array:

```php
$router->signApi('POST /posts', function () {
    return ['code' => 201, 'message' => 'Created'];
});
```

## Attribute routes

Put `#[Route]` on public controller methods and scan the class:

```php
use VLight\Attribute\Route;

class PostController
{
    #[Route(path: '/posts', name: 'post.index')]
    public function index() { /* … */ }

    #[Route(path: '/posts', method: 'POST', name: 'post.store', middleware: ['auth'])]
    public function store() { /* … */ }

    #[Route(path: '/posts/{id}', method: 'DELETE', isApi: true)]
    public function destroy($id) { return ['deleted' => $id]; }
}
```

```php
// in a route file
$router->scanControllerAttributes([PostController::class]);
```

| Argument | Default | Description |
|----------|---------|-------------|
| `path` | — | Required. Same syntax as `sign()`. |
| `method` | `GET` | HTTP method, or several as `'GET\|POST'`. |
| `methods` | none | Several methods as a list, e.g. `['GET', 'POST']`. Overrides `method`. |
| `name` | none | Route name. |
| `middleware` | `[]` | Middleware list. |
| `isApi` | `false` | Register with `signApi()` (adds `/api`, JSON output). |

## Method spoofing

HTML forms can only send `GET` and `POST`. Add a `_method` field (or an `X-HTTP-Method-Override` header) to a `POST` request to reach `PUT`, `PATCH` or `DELETE` routes:

```html
<form method="POST" action="<?= route('user.delete', [$user['id']]) ?>">
    <input type="hidden" name="_method" value="DELETE">
    <button>Delete</button>
</form>
```

## Fallback route

`Router::default()` handles every unmatched request:

```php
Router::default(fn() => view('errors/404'), 404);
```

Without it, VLight shows its built-in 404 page, or your own `resource/view/errors/404.php` (see [Error Handling](../advanced/errors.md#custom-error-pages)).

## Error responses

| Situation | Response |
|-----------|----------|
| No route for the path | 404 (or the fallback route) |
| Path exists for other methods | 405, with an `Allow` header |
| Path matches without its parameter | 400 |

## Listing routes

```php
$routes = Router::getRegisteredRoutes();
// ['static' => [...], 'api' => [...], 'names' => [...]]
```

This is read-only and handy for sitemaps or debugging.
