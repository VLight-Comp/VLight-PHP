# Installation

## Requirements

- PHP 8.0 or newer
- [Composer](https://getcomposer.org)
- A web server for production (Apache, Nginx, …). For development, the built-in server is enough.

Optional PHP extensions, needed only by the component that uses them:

| Extension | Needed for |
|-----------|-----------|
| `session` | [Session & flash](../basics/session.md) |
| `pdo_mysql` / `mysqli` | MySQL databases |
| `pdo_sqlite` / `sqlite3` | SQLite databases |
| `openssl` | [Mail](../services/mail.md) over TLS |
| `curl` | [AI](../services/ai.md) |
| `sockets` | [WebSocket](../services/websocket.md) server |
| `ftp` | FTP driver of [File](../services/files.md) |
| `redis` / `memcached` | [Cache](../services/cache.md) drivers |
| `phar` | [PHAR packaging](../cli/phar.md) |

## Create a project

```bash
git clone https://github.com/datahihi1/VLight.git my-project
cd my-project
composer install
```

`composer install` copies `.env.test` to `.env` when `.env` doesn't exist yet. Open `.env` and set at least `APP_NAME` and `APP_TIMEZONE`: VLight refuses to boot without them. See [Configuration](configuration.md).

## Start the development server

```bash
php vli -s
```

Then open `http://localhost:8000`. The server takes a few options:

```bash
php vli server --port=8080            # another port
php vli server --mode=local           # listen on localhost only (default mode: lan)
php vli server --bind=0.0.0.0         # explicit bind address
```

When `APP_URL` is set in `.env`, its host and port are used as defaults.

## Check the installation

```bash
php vli version     # prints the framework version
php vli help        # lists the built-in commands
```

## Next steps

- [Directory Structure](structure.md)
- [Configuration (.env)](configuration.md)
- [Routing](../basics/routing.md)
