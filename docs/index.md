# VLight Documentation

**VLight** is a minimalist PHP framework for small projects, for learning, and as a base for building your own framework. It runs on PHP 8.0 and newer and has only two runtime dependencies: `psr/log` and [TinyEnv](https://github.com/datahihi1/tiny-env).

```php
// app/Router/web/web.php
$router->sign('GET /hello/{name}', fn($name) => "Hello, {$name}!");
```

## What's inside

| Area | Components |
|------|------------|
| **HTTP** | [Router](basics/routing.md) with groups, named routes, attributes and API routes · [Middleware](basics/middleware.md) · [Controllers](basics/controllers.md) with dependency injection · [Request](basics/requests.md) |
| **Presentation** | [Views](basics/views.md) (plain PHP, BladeOne, Twig) · [Session & flash](basics/session.md) · [Validation](basics/validation.md) · [Helpers](basics/helpers.md) |
| **Database** | MySQL and SQLite through mysqli, sqlite3 or PDO · [Query Builder](database/query-builder.md) · [Record Mapper](database/mapper.md) · [Models](database/models.md) and [traits](database/traits.md) |
| **Services** | [Mail](services/mail.md) (SMTP) · [Cache](services/cache.md) (Redis, Memcached) · [Files](services/files.md) (local, FTP) · [Logging](services/logging.md) (PSR-3) · [AI](services/ai.md) (Claude, OpenAI, Gemini) · [WebSocket](services/websocket.md) |
| **Security** | [Hashing](security/hashing.md) · [CSRF & JWT](security/tokens.md) · [Security headers, CORS, maintenance mode](security/headers.md) |
| **Console** | [`php vli`](cli/commands.md) with a dev server, scaffolding, tests, [custom commands](cli/custom-commands.md) and [PHAR packaging](cli/phar.md) |

## Where to start

1. [Install VLight](getting-started/installation.md) and start the dev server.
2. Read [Directory Structure](getting-started/structure.md) and [Request Lifecycle](getting-started/lifecycle.md) to see how a request flows.
3. Follow [Routing](basics/routing.md) → [Controllers](basics/controllers.md) → [Views](basics/views.md) → [Database](database/getting-started.md).

!!! note "Upgrading from an earlier build?"
    Several behaviours changed (sessions, CORS, soft deletes, model traits). See [Upgrade Notes](upgrade-notes.md).

## Version

These docs describe VLight `0.26.12-day15` (`VLight\Application\App::VERSION`).
