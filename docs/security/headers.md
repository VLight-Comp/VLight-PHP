# Headers, CORS & Maintenance

## Security headers

With `APP_HEADERS_SECURITY=true` (the default), `bootWeb()` sends these headers on every response:

| Header | Value |
|--------|-------|
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `DENY` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Strict-Transport-Security` | HTTPS requests only: `max-age=31536000; includeSubDomains; preload` |
| `Permissions-Policy` | `geolocation=(), microphone=(), camera=()` |
| `Content-Security-Policy` | Production only: `default-src 'self'`, no inline scripts, no framing. |

It also replaces the `Server` and `X-Powered-By` headers with a generic value. Set `APP_HEADERS_SECURITY=false` to send none of them.

!!! note
    The production Content-Security-Policy blocks inline `<script>` and `<style>` and every external domain. Move scripts into files under `public/`, or adjust the policy in `App::applySecurityHeaders()`.

`Strict-Transport-Security` makes browsers use HTTPS for your domain for a year. It's only sent when the request came over HTTPS (directly, on port 443, or with `X-Forwarded-Proto: https` from a proxy).

## CORS

Browsers only let another site read your responses if you allow its origin. List the origins in `.env`:

```ini
# comma-separated, no paths
CORS_ALLOWED_ORIGINS=https://app.example.com,https://admin.example.com
```

`setApiCorsHeaders()` runs on every request:

| Request `Origin` | Response |
|------------------|----------|
| Listed in `CORS_ALLOWED_ORIGINS` | `Access-Control-Allow-Origin: <origin>` and `Access-Control-Allow-Credentials: true` (cookies allowed). |
| Any, with `CORS_ALLOWED_ORIGINS=*` | `Access-Control-Allow-Origin: *`, without credentials: fine for public, read-only APIs. |
| Not listed, or the key is empty | No CORS headers: the browser blocks the cross-site read. |
| No `Origin` (same-site, curl, servers) | No CORS headers; nothing is blocked. |

Allowed origins also get methods `GET, POST, PUT, PATCH, DELETE, OPTIONS`, headers `Content-Type, Authorization, X-Requested-With` and a 24-hour preflight cache. `OPTIONS` requests get `204` and stop there. `Vary: Origin` is always sent so caches keep the answers apart.

## Maintenance mode

Turn the site off for visitors while you work on it:

```ini
MAINTENANCE_MODE=true
MAINTENANCE_START_TIME=1765800000   # optional, Unix timestamp
MAINTENANCE_END_TIME=1765807200     # optional: the site reopens by itself after this
```

- Visitors get **503 Service Unavailable** with `Retry-After: 3600`.
- Requests from `127.0.0.1` and `::1` still reach the app, so you can test locally.
- Console commands print a maintenance message and stop.

The page is `public/maintenance.php`. These placeholders are replaced in it: `{start}`, `{end}` (formatted `H:i:s d/m/Y`) and `{countdown}` (seconds left).

To force maintenance from code, ignoring `.env`:

```php
// public/index.php, before bootWeb()
\VLight\Application\App::setMaintenanceMode(true);
```

## Production checklist

- `APP_ENVIRONMENT=production` (hides error details, enables the CSP and secure session cookies).
- Point the web server at `public/` only.
- Set `CORS_ALLOWED_ORIGINS` to your own front-end origins only (above).
- Keep `.env` out of the web root, version control and [PHAR archives](../cli/phar.md).
- Serve over HTTPS.
