# Helpers

These global functions are loaded on every request and command (`src/Helper/`).

## Environment

| Function | Description |
|----------|-------------|
| `env(?string $key = null, $default = null)` | Read a `.env` value, typed (see [Configuration](../getting-started/configuration.md#reading-values)). With no key, returns all values. |

## URLs and redirects

| Function | Description |
|----------|-------------|
| `route(string $name, array $params = [])` | Absolute URL of a [named route](routing.md#named-routes), or `null`. |
| `redirect(string $url)` | Redirect to a URL and exit. |
| `redirect()->route($name, $params = [])` | Redirect to a named route and exit. |
| `redirect()->to($url)` | Same as `redirect($url)`. |
| `getBaseUrl()` | Base URL of the app, ending in `/`. Honors `X-Forwarded-*` headers. |
| `asset(string $path)` | `getBaseUrl()` + path, for files in `public/`. |
| `source(string $path)` | URL of a file in `public/source/` (see [Files & Uploads](../services/files.md#uploads)). |

## Views and forms

| Function | Description |
|----------|-------------|
| `view(string $view, array $data = [])` | Render a view to a string. |
| `old(string $key, $default = null)` | Old input value from `$GLOBALS['old']` (see [Validation](validation.md#re-filling-forms)). |
| `csrf_field()` | Hidden `_csrf` input with the session's token (see [CSRF](../security/tokens.md#csrf)). |

## Session

| Function | Description |
|----------|-------------|
| `session($key)` / `session($key, $value)` | Get / set a session value. |
| `flash($key, $value)` | Flash a value for the next request. |
| `getFlash($key)` | Read a value flashed by the previous request. |

## Debugging

| Function | Description |
|----------|-------------|
| `dump(...$vars)` | Pretty-print values (HTML in the browser, text in the console) and continue. |
| `dd(...$vars)` | Dump and stop. |
| `dumpJson($var)` | Print a value as formatted JSON. |
| `jslog($data)` | Print a `<script>` that logs the value to the browser console. |
| `dump_stack_track(int $limit = 50, bool $return = false, ?bool $asHtml = null)` | Print the current call stack without stopping. |

```php
dump($user, $request->all());
dd(Router::getRegisteredRoutes());
```

!!! warning
    Remove debug calls before deploying: they can print secrets and internal paths.

## Error pages

Each returns the HTML of an error page. A custom view at `resource/view/errors/{code}.php` is used when it exists (see [Error Handling](../advanced/errors.md#custom-error-pages)).

`get404pages()`, `get403pages()`, `get419pages()`, `get429pages()`, `get500pages()`, `get503pages()`, and `getErrorPage(int $code, string $message)`.

```php
http_response_code(403);
return get403pages('You cannot edit this post.');
```

## Console colors

`cli_green()`, `cli_red()`, `cli_yellow()`, `cli_blue()`, `cli_cyan()`, `cli_gray()` wrap a string in ANSI color codes; `cli_echo()` prints a message. See [Writing Commands](../cli/custom-commands.md#output).
