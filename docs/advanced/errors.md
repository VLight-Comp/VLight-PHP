# Error Handling

## VLight Report

`VLight\Reports\Report` catches errors, exceptions and fatal errors, shows a report, and writes it to a log. It's set up first thing in both entry points:

```php
// public/index.php
\VLight\Reports\Report::setup(true, ROOT_DIR . 'temp/logs/app.log', \VLight\Reports\Report::html());

// vli
Report::setup(true, ROOT_DIR . 'temp/logs/cli.log', Report::cli());
```

| Argument | Description |
|----------|-------------|
| `$saveLog` | Write each report to the log file. |
| `$logFile` | Log file path. |
| `$renderer` | `Report::html()` (browser page) or `Report::cli()` (terminal), or your own `RenderInterface`. |

The report shows the error type, message, file and line, a code excerpt and the stack trace.

To show a report on purpose:

```php
Report::throw('warning', 'Cache server unreachable, using the database');
```

## Debug vs. production

| `APP_ENVIRONMENT` | Behaviour |
|-------------------|-----------|
| `local`, `development`, `staging` | Full reports, as above. |
| `production` | Visitors get a generic **500** page; details go to `temp/logs/php_errors.log`. |

!!! danger
    Never run a public site with `APP_ENVIRONMENT=development`: reports show source code, file paths and stack traces.

## Custom error pages

Create a view named after the status code. The first one found is used:

1. `resource/view/errors/{code}.php`
2. `resource/view/error/{code}.php`
3. `resource/view/{code}.php`

The view receives `$code` and `$message`:

```php
<!-- resource/view/errors/404.php -->
<h1>Page not found</h1>
<p><?= htmlspecialchars($message ?: 'The page you asked for does not exist.') ?></p>
<a href="<?= route('home') ?>">Back home</a>
```

Supported codes have helpers that render the page: `get404pages()`, `get403pages()`, `get419pages()`, `get429pages()`, `get500pages()`, `get503pages()`, or `getErrorPage($code, $message)` for any code.

```php
http_response_code(403);
return get403pages('Only editors can do that.');
```

## AI fix suggestions

With an [AI provider](../services/ai.md) configured, VLight can suggest a fix for an error:

```bash
php vli report:ai --latest
```

Set `AI_REPORT=true` to add a suggestion to every new report automatically. Use it in development only: each new error costs an API call, and the error details are sent to the provider. Related settings: `AI_REPORT_PROVIDER`, `AI_REPORT_MODEL`, `AI_REPORT_EFFORT`, `AI_REPORT_LANGUAGE`, `AI_REPORT_TIMEOUT`.

## Deprecations

`VLight\Attribute\VLightRemoved` marks a class, function, method, property or parameter as deprecated:

```php
use VLight\Attribute\VLightRemoved;

#[VLightRemoved('Use PostService::publish() instead.')]
public function legacyPublish() { /* … */ }
```

The attribute is only a marker. To warn callers at runtime, raise the warning yourself:

```php
(new VLightRemoved('legacyPublish() will be removed in 1.0'))->warn();   // E_USER_DEPRECATED
```
