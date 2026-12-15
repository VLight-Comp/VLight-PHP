# Session & Flash

`VLight\Application\Session` wraps PHP's native session. It starts itself when first used; `bootWeb()` also starts it on every request.

The session ID travels in a cookie only (`session.use_only_cookies`), never in URLs. With `APP_ENVIRONMENT=production` the cookie is also `HttpOnly`, `Secure` and `SameSite=Strict`, so production must be served over HTTPS.

## Storing data

```php
use VLight\Application\Session;

Session::set('user_id', 42);
Session::get('user_id');            // 42
Session::get('cart', []);           // with a default
Session::has('user_id');            // true (even when the value is null)
Session::forget('user_id');
```

The `session()` helper does the same:

```php
session('locale', 'vi');            // set
session('locale');                  // get
```

## Flash messages

Flash data is kept for **the next request only**. The usual pattern is flash, then redirect:

```php
// POST /posts
Session::flash('success', 'Post published!');
redirect()->route('post.index');
```

```php
<!-- resource/view/posts/index.php (the next request) -->
<?php if ($msg = Session::getFlash('success')): ?>
    <div class="alert"><?= htmlspecialchars($msg) ?></div>
<?php endif ?>
```

!!! note
    `getFlash()` reads what the **previous** request flashed. A value flashed in the current request isn't readable until the next one.

Shortcuts:

```php
Session::success('Saved!');      // flash('success', …)
Session::error('Not allowed.');  // flash('error', …)

Session::getSuccess();
Session::getError();
```

Helpers: `flash($key, $value)` and `getFlash($key)`.

## Security

```php
Session::regenerate();   // new session ID: call it right after a login
Session::destroy();      // clear all data and end the session: call it on logout
```

In `production`, VLight sets `HttpOnly`, `Secure`, strict mode and `SameSite=Strict` on the session cookie.

## API

| Method | Description |
|--------|-------------|
| `start()` | Start the session (automatic). |
| `get($key, $default = null)` | Read a value. |
| `set($key, $value)` | Write a value. |
| `has($key)` | Whether the key exists. |
| `forget($key)` | Remove a key. |
| `flash($key, $value)` | Store a value for the next request. |
| `getFlash($key, $default = null)` | Read a value flashed by the previous request. |
| `success($msg)` / `error($msg)` | Flash under `success` / `error`. |
| `getSuccess()` / `getError()` | Read them. |
| `regenerate()` | Change the session ID. |
| `destroy()` | End the session. |
