# Requests

`VLight\Application\Request` wraps the current HTTP request: method, URI, query string, body, headers and cookies. Type-hint it in a controller method or closure and the router passes one in:

```php
use VLight\Application\Request;

$router->sign('POST /search', function (Request $request) {
    $term = $request->input('q', '');
    return "You searched for " . htmlspecialchars($term);
});
```

## Reading input

```php
$request->input('email');            // body first, then query string
$request->input('page', 1);          // with a default
$request->all();                     // query + body merged (body wins)
$request->getQueryParams();          // $_GET
$request->getBodyParams();           // parsed body
```

The body is parsed from the `Content-Type` header:

| Content-Type | Body |
|--------------|------|
| `application/json` | Decoded JSON array |
| `application/x-www-form-urlencoded` | `$_POST` |
| `multipart/form-data` | `$_POST` (files stay in `$_FILES`) |
| anything else, non-empty | `['_raw' => '…raw body…']` |

So a JSON API handler reads its fields the same way as a form handler:

```php
$router->signApi('POST /posts', function (Request $request) {
    return ['title' => $request->input('title')];
});
```

## Headers, cookies and server values

```php
$request->getHeader('Authorization');          // case-insensitive
$request->getHeader('X-Api-Key', 'none');      // with a default
$request->getHeaders();                        // all, keys lower-cased
$request->cookie('theme', 'light');
$request->getCookies();
$request->getServer();                         // $_SERVER
```

## Method and URI

```php
$request->getMethod();   // 'GET', 'POST', … ('CLI' on the console)
$request->getUri();      // '/posts/5?tab=comments'
```

## Uploaded files

Files are not part of `Request`. Read them from `$_FILES`, validate them with the [file rules](validation.md#file-rules), and store them with [`Source::upload()`](../services/files.md#uploads):

```php
$validator->make($_FILES, ['avatar' => 'required|image|max:2048']);
$path = Source::upload($_FILES['avatar'], 'avatars');
```
