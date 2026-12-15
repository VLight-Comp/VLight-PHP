# Upgrade Notes

Changes after `0.26.12-day15`. Most are fixes; the ones marked **breaking** need a change in your code or `.env`.

## Web

**Sessions persist.** `bootWeb()` used to set `session.use_cookies=0`, so no session cookie was sent and every request started an empty session: flash messages, logins and CSRF checks didn't work. The session ID now travels in a cookie only (`use_only_cookies=1`, `use_trans_sid=0`). In production the cookie is `Secure`, so serve production over HTTPS.

**Security headers are sent.** `APP_HEADERS_SECURITY=true` was read as a boolean and compared with the string `'true'`, so the headers never went out. `Strict-Transport-Security` is now only sent over HTTPS, and the security headers no longer remove the session cookie. See [Security headers](security/headers.md#security-headers).

**CORS uses an allow-list (breaking).** Every request's `Origin` used to be echoed back with `Access-Control-Allow-Credentials: true`, which let any website make logged-in requests and read the answers. Now only origins in `CORS_ALLOWED_ORIGINS` get CORS headers. If a front end on another origin calls your API, add it:

```ini
CORS_ALLOWED_ORIGINS=https://app.example.com
```

See [CORS](security/headers.md#cors).

**Route attributes accept `methods:`.** `#[Route(path: '/x', methods: ['GET', 'POST'])]` used to be read as `GET` only. `method: 'GET|POST'` works too. The attribute's `isApi` default is now `false`, matching what the scanner always did.

## Database

**The Query Builder resets after each query.** `where()` conditions and bindings used to stay on the builder, so a second query on the same model instance usually returned nothing. See [Reusing a builder](database/query-builder.md#reusing-a-builder).

**New builder methods:** `whereNull()`, `whereNotNull()`, `withTrashed()`, `onlyTrashed()`. The mapper has `withTrashed()`.

**Soft-deleted rows are hidden (breaking).** On a `SoftDelete` model, builder reads and mapper `find()`/`all()`/`where()` now leave out rows with `deleted_at` set. Add `withTrashed()` where you need them.

**`DB::table()` and `DB::builder()` work statically.** They used to throw `Error: Non-static method … cannot be called statically`. `(new DB())->table(...)` still works.

**Model traits write to the database (breaking signatures).** These methods called a `save()` method that no model has, so they always threw. They now take the row's ID:

| Before | Now |
|--------|-----|
| `softDelete()`, `restore()`, `isDeleted()` (no arguments) | `softDelete($id)`, `restore($id)`, `isDeleted($id)` |
| `setCreatedAt()`, `setUpdatedAt()`, `touchTimestamps()`, `saveWithTimestamps()` | `touchTimestamps(array $data, bool $creating = true): array`, `saveWithTimestamps(array $data, $id = null)` |
| `setPassword($plain)`, `checkPassword($plain)` | `setPassword($id, $plain)`, `checkPassword($plain, $userOrHash)`, `hashPassword($plain)` |
| `generateAuthToken()`, `checkToken($token)`, `logout()` | `generateAuthToken($id, $ttl = 3600)`, `checkToken($token)`, `findByToken($token)`, `logout($id)` |

Tokens are now stored as SHA-256 hashes. See [Model Traits](database/traits.md).

## Console and packaging

**`php vli list` shows every command.** It used to show only the commands registered before `list` itself.

**`VLightRemoved` autoloads.** `src/Attribute/DLightRemoved.php` was renamed to `VLightRemoved.php`, matching the class name.

**`config-build.json`** no longer packs `.env` into the PHAR, and lists `cacert.inc.pem` (the file that exists) instead of `cacert.pem`.
