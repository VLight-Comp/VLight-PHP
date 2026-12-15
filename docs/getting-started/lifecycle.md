# Request Lifecycle

## Web requests

Every request goes through `public/index.php`:

```php
\VLight\Reports\Report::setup(true, ROOT_DIR . 'temp/logs/app.log', \VLight\Reports\Report::html());

$app = new \VLight\Application\App();
$app->setUpWebRoutes(ROOT_DIR . 'app/Router/web/web.php')
    ->setUpApiRoutes(ROOT_DIR . 'app/Router/api/api.php')
    ->bootWeb();
```

1. **Error reporting.** `Report::setup()` installs the error and exception handlers. See [Error Handling](../advanced/errors.md).
2. **Route files.** Each `setUpWebRoutes()` / `setUpApiRoutes()` call includes a route file. Call them as often as you need; a missing file is skipped. When none is given, `app/Router/web.php` and `app/Router/api.php` are loaded if they exist.
3. **`bootWeb()`** then:
    1. loads `.env`;
    2. shows the maintenance page if [maintenance mode](../security/headers.md#maintenance-mode) is on;
    3. reads `APP_ENVIRONMENT` / `APP_DEBUG` and configures error display;
    4. sets the timezone from `APP_TIMEZONE`;
    5. checks that `APP_NAME` and `APP_TIMEZONE` are set;
    6. starts the [session](../basics/session.md);
    7. sends [CORS and security headers](../security/headers.md);
    8. runs the [Router](../basics/routing.md).
4. **Routing.** The router finds the route for the method and path, runs its [middleware](../basics/middleware.md), then calls the handler with its [dependencies injected](../basics/controllers.md#dependency-injection).
5. **Response.** A string returned by the handler is echoed. An array returned by an API route is sent as JSON.

### Adding a route file

```php
$app->setUpWebRoutes(ROOT_DIR . 'app/Router/web/web.php')
    ->setUpWebRoutes(ROOT_DIR . 'app/Router/web/blog.php')   // add more files
    ->setUpApiRoutes(ROOT_DIR . 'app/Router/api/api.php')
    ->bootWeb();
```

## Console requests

`php vli <command>` runs the `vli` file:

```php
Report::setup(true, ROOT_DIR . 'temp/logs/cli.log', Report::cli());

$app = new App();
$app->setUpVliRoutes(ROOT_DIR . 'app/Router/command/command.php')
    ->bootVli($argv);
```

`bootVli()` loads `.env`, configures errors and timezone, registers the [built-in commands](../cli/commands.md), includes your command file, then runs the command named in `$argv[1]`.
