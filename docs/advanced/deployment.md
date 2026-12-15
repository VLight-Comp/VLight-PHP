# Deployment

## Checklist

1. `composer install --no-dev --optimize-autoloader`
2. In `.env`: `APP_ENVIRONMENT=production`, a real `APP_URL`, and production database and mail settings.
3. Point the web server's document root at **`public/`**, never the project root.
4. Make `temp/` writable by the web server user (logs, caches).
5. Restrict [CORS origins](../security/headers.md#cors) and serve over HTTPS.
6. Set `CORS_ALLOWED_ORIGINS` if another site calls your API from a browser ([CORS](../security/headers.md#cors)).

## Nginx

```nginx
server {
    listen 80;
    server_name example.com;
    root /var/www/my-project/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # Uploaded files: never hand anything here to PHP.
    location ^~ /source/ {
        location ~ \.(?:php|phar|phtml)$ { deny all; }
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
}
```

## Apache

`public/.htaccess` sends every request that isn't a real file to `index.php`. Enable `mod_rewrite` and set the virtual host's `DocumentRoot` to `public/`:

```apache
<VirtualHost *:80>
    ServerName example.com
    DocumentRoot /var/www/my-project/public
    <Directory /var/www/my-project/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

## Docker

The project ships a `Dockerfile` (PHP 8.0 FPM, Alpine) and a `docker-compose.yml` with Nginx:

```bash
docker compose up -d --build
```

| Service | Role |
|---------|------|
| `vlight-app` | PHP-FPM on port 9000, with `pdo_mysql`, `mbstring`, `sockets`, `bcmath`. |
| `vlight-nginx` | Nginx on port 80, using `docker-nginx-config.conf`. |

`DOCKER_RUNNING=true` is set, so `App::isRunningFromDocker()` returns `true`. Add a database service (for example `mysql:8`) to the compose file and point `DB_HOST` at it.

The image installs without dev dependencies. Add the extensions you need (`pdo_sqlite`, `curl`, `redis`, …) to the `docker-php-ext-install` line.

## Shared hosting

If you can't change the document root, upload the project outside `public_html` and copy the contents of `public/` into `public_html`. Then fix the root path at the top of `public_html/index.php`:

```php
define('ROOT_DIR', '/home/user/my-project/');
```

## As a PHAR

Command-line tools built on VLight can ship as one file. See [PHAR Packaging](../cli/phar.md).

## Continuous integration

`.github/workflows/dli.yml` (and its Gitea copy) installs dependencies on PHP 8.2 and checks that `php vli` boots on every push. Add `php vli test` to it to run the test suite too.
