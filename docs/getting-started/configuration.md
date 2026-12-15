# Configuration (.env)

VLight reads its settings from a `.env` file in the project root, using [TinyEnv](https://github.com/datahihi1/tiny-env). An encrypted `.env.encrypted` is loaded too when present.

```ini
APP_NAME=MyApp
APP_TIMEZONE=Asia/Ho_Chi_Minh
APP_ENVIRONMENT=development
```

## Reading values

Use the global `env()` helper anywhere:

```php
$name  = env('APP_NAME');
$debug = env('APP_DEBUG', false);     // second argument is the default
```

Values are converted to PHP types:

| In `.env` | `env()` returns |
|-----------|-----------------|
| `true` / `false` | `bool` |
| `3306` | `int` |
| `abc` | `string` |
| empty (`KEY=`) or missing | `null` (or the default) |

!!! note
    Because empty values come back as `null`, a component that reads `.env` first and an array second (Mail, Redis, Memcached) uses the array when the `.env` key is empty.

## Application

| Key | Default | Description |
|-----|---------|-------------|
| `APP_NAME` | — | **Required.** Application name. |
| `APP_TIMEZONE` | — | **Required.** PHP timezone, for example `UTC` or `Asia/Ho_Chi_Minh`. |
| `APP_URL` | — | Base URL. The dev server uses its host and port. |
| `APP_ENVIRONMENT` | `production` | `local`, `development`, `staging` or `production`. Any other value counts as `production`. |
| `APP_DEBUG` | `false` | Debug mode. Always off in `production`. |
| `APP_HEADERS_SECURITY` | `true` | Send [security headers](../security/headers.md). |
| `CORS_ALLOWED_ORIGINS` | empty | Comma-separated origins allowed to call the app from a browser, or `*` ([CORS](../security/headers.md#cors)). |

In code: `App::environment()`, `App::isProduction()`, `App::isDebug()`, `App::isRunningFromPhar()`, `App::isRunningFromDocker()`.

## Maintenance mode

| Key | Description |
|-----|-------------|
| `MAINTENANCE_MODE` | `true` to show the maintenance page (503). Requests from `127.0.0.1` / `::1` still get through. |
| `MAINTENANCE_START_TIME` | Unix timestamp, shown on the page. |
| `MAINTENANCE_END_TIME` | Unix timestamp. After this time the site opens again by itself. |

See [Headers, CORS & Maintenance](../security/headers.md#maintenance-mode).

## Logging

| Key | Default | Description |
|-----|---------|-------------|
| `LOG_LEVEL` | `info` | Lowest level written: `debug`, `info`, `notice`, `warning`, `error`, `critical`, `alert`, `emergency`. |
| `LOG_FILE` | `temp/logs/app.log` | Base path. The date is added: `app-2026-12-15.log`. |
| `LOG_RETENTION_DAYS` | `14` | Daily files older than this are deleted. `0` keeps everything. |

## Database

| Key | Description |
|-----|-------------|
| `DB_DRIVER` | `pdo_mysql`, `mysqli`, `pdo_sqlite` or `sqlite3`. |
| `DB_DESIGN` | `builder` (Query Builder) or `mapper` (Record Mapper). |
| `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS` | MySQL connection. |
| `DB_NAME` | MySQL database name, or SQLite file name in `app/database/` (`.db` is added when there's no extension). `:memory:` for an in-memory SQLite database. |

## Views

| Key | Default | Description |
|-----|---------|-------------|
| `SUPPORT_VIEW_ENGINE` | `disable` | `enable` to use a template engine instead of plain PHP. |
| `VIEW_ENGINE` | `php` | `bladeone` or `twig` (when enabled). |

## Mail

| Key | Description |
|-----|-------------|
| `MAIL_DRIVER` | `smtp` (send) or `log` (write to `MAIL_LOG_PATH`). |
| `MAIL_SERVICE` | Preset: `gmail`, `outlook`, `yahoo`, `zoho`, `mailgun`, `sendgrid`, `ses`, … |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, `MAIL_AUTH`, `MAIL_TIMEOUT`, `MAIL_EHLO_DOMAIN` | SMTP connection. |
| `MAIL_USERNAME`, `MAIL_PASSWORD` | SMTP credentials. |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Sender. |
| `MAIL_LOG_PATH` | File used when `MAIL_DRIVER=log`. |

## AI

| Key | Description |
|-----|-------------|
| `AI_PROVIDER` | Default provider: `claude`, `openai` or `gemini`. |
| `AI_MODEL`, `AI_MAX_TOKENS`, `AI_EFFORT`, `AI_FALLBACKS`, `AI_TIMEOUT`, `AI_MAX_RETRIES`, `AI_CA_BUNDLE` | Request settings. |
| `ANTHROPIC_API_KEY`, `ANTHROPIC_AUTH_TOKEN`, `ANTHROPIC_BASE_URL`, `ANTHROPIC_MODEL` | Claude. |
| `OPENAI_API_KEY`, `OPENAI_BASE_URL`, `OPENAI_MODEL`, `OPENAI_ORGANIZATION`, `OPENAI_REASONING_EFFORT` | OpenAI and compatible servers. |
| `GEMINI_API_KEY` (or `GOOGLE_API_KEY`), `GEMINI_BASE_URL`, `GEMINI_MODEL` | Google Gemini. |
| `AI_REPORT`, `AI_REPORT_PROVIDER`, `AI_REPORT_MODEL`, `AI_REPORT_EFFORT`, `AI_REPORT_LANGUAGE`, `AI_REPORT_TIMEOUT` | AI fix suggestions in [error reports](../advanced/errors.md). |

See [AI](../services/ai.md).

## Cache

| Key | Description |
|-----|-------------|
| `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`, `REDIS_TIMEOUT`, `REDIS_PREFIX`, `REDIS_DEFAULT_TTL`, `REDIS_COMPRESSION`, `REDIS_DEBUG` | Redis driver. |
| `MEMCACHED_HOST`, `MEMCACHED_PORT`, `MEMCACHED_PREFIX`, `MEMCACHED_DEFAULT_TTL` | Memcached driver. |

## Console

| Key | Description |
|-----|-------------|
| `DLI_DEFAULT_COMMAND` | Command run by `php vli` with no arguments (default: `help`). |
| `DOCKER_RUNNING` | `true` makes `App::isRunningFromDocker()` return true. |

!!! warning
    `.env` holds passwords and API keys. Keep it out of version control and out of [PHAR archives](../cli/phar.md).
