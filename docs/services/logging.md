# Logging

`VLight\Application\Log` is a [PSR-3](https://www.php-fig.org/psr/psr-3/) logger that writes one file per day.

```php
use VLight\Application\Log;

$log = new Log();
$log->info('User signed in', ['user_id' => 42]);
$log->error('Payment failed', ['order' => 1001, 'reason' => 'card declined']);
```

## Levels

From most to least severe: `emergency`, `alert`, `critical`, `error`, `warning`, `notice`, `info`, `debug`. Each has a method, and `log($level, $message, $context)` takes the level as a string. An unknown level throws `InvalidArgumentException`.

Entries below `LOG_LEVEL` are dropped:

```ini
LOG_LEVEL=info          # debug entries are skipped
```

## Files

```ini
LOG_FILE=./logs/app.log         # base path
LOG_RETENTION_DAYS=14           # 0 keeps every file
```

The date goes before the extension: `logs/app-2026-12-15.log`. Files older than `LOG_RETENTION_DAYS` days are deleted, at most once per process. Without `LOG_FILE`, logs go to `temp/logs/app.log`.

Use another file by passing a path:

```php
$audit = new Log(ROOT_DIR . 'temp/logs/audit.log');
```

## Sensitive data is redacted

Context values under keys that look secret are replaced with `[REDACTED]` before writing: `password`, `secret`, `token`, `api_key`, `authorization`, `cookie`, `card_number`, `cvv`, `otp` and similar. Key matching ignores case, `-` and `_`.

```php
$log->info('Login', ['email' => 'ada@example.com', 'password' => 'hunter2']);
// … {"email":"ada@example.com","password":"[REDACTED]"}
```

## Quick one-liner

```php
Log::fast(ROOT_DIR . 'temp/logs/import.log', 'Import finished', 'notice');
```

## Using it as a PSR-3 logger

`Log` implements `Psr\Log\LoggerInterface`, so libraries that accept a PSR-3 logger can use it:

```php
$client->setLogger(new Log());
```

Since it has no required constructor argument, it can also be [injected](../basics/controllers.md#dependency-injection) into controllers.
