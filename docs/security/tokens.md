# CSRF & JWT

The global `TokenGenerator` class creates and checks CSRF tokens and JSON Web Tokens.

## CSRF

A CSRF token proves that a form was sent from your own page. Put it in every form that changes data:

```php
<form method="POST" action="<?= route('post.store') ?>">
    <?= csrf_field() ?>
    <input name="title">
    <button>Save</button>
</form>
```

`csrf_field()` prints `<input type="hidden" name="_csrf" value="…">`. The token is random (32 bytes) and stored in the session.

### Checking the token

VLight doesn't check the token by itself. Register a middleware and add it to your `POST`/`PUT`/`DELETE` routes:

```php
use VLight\Application\Middleware;

Middleware::register('csrf', function () {
    if (!TokenGenerator::csrf_verify($_POST['_csrf'] ?? null)) {
        http_response_code(419);
        return get419pages('Your session expired. Reload the page and try again.');
    }
    return null;
});
```

```php
Router::group('/posts')->middleware('csrf')->action(function (Router $router) {
    $router->sign('POST /', [PostController::class, 'store']);
});
```

| Method | Description |
|--------|-------------|
| `TokenGenerator::csrf_generate(): string` | The session's token (created on first call). |
| `TokenGenerator::csrf_verify(?string $token): bool` | Compare in constant time. |

CSRF tokens live in the [session](../basics/session.md), so the browser must send the session cookie back with the form.

## JWT

For stateless API authentication, sign a payload with a secret (HS256):

```php
$token = TokenGenerator::jwt_generate(['sub' => $user['id'], 'role' => 'editor'], env('JWT_SECRET'), 3600);
// eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJzdWIiOjQyLC…
```

The third argument is the lifetime in seconds (default 3600); it's stored as `exp`.

Check it on each request:

```php
Middleware::register('jwt', function () {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $token  = str_starts_with($header, 'Bearer ') ? substr($header, 7) : '';

    if (!TokenGenerator::jwt_verify($token, env('JWT_SECRET'))) {
        return ['code' => 401, 'error' => 'Invalid or expired token'];
    }
    return null;
});

$router->signApi('GET /me', [MeController::class, 'show'], ['jwt']);
```

`jwt_verify()` checks the signature and the expiry. It returns only `true`/`false`; to read the claims, decode the middle part:

```php
[, $payload] = explode('.', $token);
$claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
```

!!! warning
    Use a long random secret (for example `bin2hex(random_bytes(32))`) kept in `.env`, and only send tokens over HTTPS.
