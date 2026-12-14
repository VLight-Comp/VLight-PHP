<?php

namespace VLight\Application;

use DateTimeImmutable;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Stringable;
use Throwable;

use function sprintf;

/**
 * **Application Logger**
 * 
 * A simple logger implementation adhering to PSR-3 standards.
 * 
 * Writes one file per day (`app-2026-12-10.log`), keeps only the most recent
 * `LOG_RETENTION_DAYS` files, and filters entries below `LOG_LEVEL`.
 * Sensitive context keys are redacted before anything is written.
 */
class Log implements LoggerInterface
{
    /**
     * PSR-3 levels ordered by descending severity. Used as a threshold:
     * an entry is written when its level is at least as severe as LOG_LEVEL.
     */
    private const LEVELS = [
        LogLevel::EMERGENCY => 0,
        LogLevel::ALERT     => 1,
        LogLevel::CRITICAL  => 2,
        LogLevel::ERROR     => 3,
        LogLevel::WARNING   => 4,
        LogLevel::NOTICE    => 5,
        LogLevel::INFO      => 6,
        LogLevel::DEBUG     => 7,
    ];

    /**
     * Context keys whose values are never written to the log file.
     * Compared after lowercasing and stripping non-alphanumeric characters,
     * so 'API-Key', 'api_key' and 'apiKey' all match 'apikey'.
     */
    private const SENSITIVE_KEYS = [
        'password', 'passwd', 'pwd', 'pass', 'oldpassword', 'newpassword',
        'passwordconfirmation', 'secret', 'clientsecret', 'token', 'csrf',
        'accesstoken', 'refreshtoken', 'apikey', 'apitoken', 'authorization',
        'credentials', 'privatekey', 'sessionid', 'cookie', 'remembertoken',
        'cardnumber', 'card', 'cvv', 'cvc', 'pin', 'otp',
    ];

    private const REDACTED = '[REDACTED]';

    private $logFilePath;

    /** Old-file cleanup runs at most once per process. */
    private static $purged = false;

    /**
     * Constructor to initialize the logger with a log file path.
     * 
     * @param string|null $logFilePath Base path for the log file. The current date is
     *                                 inserted before the extension. If null, defaults to
     *                                 'logs/app.log' in the ROOT_DIR.
     */
    public function __construct(?string $logFilePath = null)
    {
        $this->logFilePath = $logFilePath ?? env('LOG_FILE', ROOT_DIR . 'temp/logs/app.log');
    }

    /**
     * Log with a given level.
     * @param string $level Log level (e.g., emergency, alert, critical, error, warning, notice, info, debug)
     * @param string $message Log message
     * @param array $context Additional context data
     * @throws InvalidArgumentException When $level is not a PSR-3 level.
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $level = is_string($level) ? strtolower($level) : $level;
        if (!is_string($level) || !isset(self::LEVELS[$level])) {
            throw new InvalidArgumentException(sprintf(
                'Unknown log level "%s". Expected one of: %s.',
                is_scalar($level) ? (string) $level : get_debug_type($level),
                implode(', ', array_keys(self::LEVELS))
            ));
        }

        if (self::LEVELS[$level] > $this->threshold()) {
            return;
        }

        $context = $this->redact($context);
        $message = $this->scrub($this->interpolate((string) $message, $context));
        $contextString = $context === [] ? '' : ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $logEntry = sprintf(
            '[%s] [%s]: %s%s' . PHP_EOL,
            $now,
            strtoupper($level),
            $message,
            $contextString
        );

        @file_put_contents($this->currentFile(), $logEntry, FILE_APPEND);
    }

    /* ----- Daily files and retention ----- */

    /**
     * Resolve today's log file, creating the directory and pruning old files
     * the first time a new day's file is opened.
     */
    private function currentFile(): string
    {
        [$dir, $stem, $ext] = $this->pathParts();
        $suffix = $ext === '' ? '' : '.' . $ext;
        $file = $dir . DIRECTORY_SEPARATOR . $stem . '-' . (new DateTimeImmutable())->format('Y-m-d') . $suffix;

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        if (!self::$purged && !file_exists($file)) {
            self::$purged = true;
            $this->purge($dir, $stem, $suffix);
        }

        return $file;
    }

    /**
     * Split the configured path into directory, filename stem and extension.
     *
     * @return array{0:string,1:string,2:string}
     */
    private function pathParts(): array
    {
        $dir = rtrim(dirname($this->logFilePath), '/\\');
        $name = basename($this->logFilePath);
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $stem = $ext === '' ? $name : substr($name, 0, -(strlen($ext) + 1));

        return [$dir === '' ? '.' : $dir, $stem === '' ? 'app' : $stem, $ext];
    }

    /**
     * Delete this logger's own daily files older than LOG_RETENTION_DAYS.
     * A value of 0 or less keeps every file.
     */
    private function purge(string $dir, string $stem, string $suffix): void
    {
        $days = (int) env('LOG_RETENTION_DAYS', 14);
        if ($days <= 0) {
            return;
        }

        $cutoff = (new DateTimeImmutable(sprintf('-%d days', $days)))->format('Y-m-d');
        foreach (glob($dir . DIRECTORY_SEPARATOR . $stem . '-*' . $suffix) ?: [] as $file) {
            if (preg_match('/-(\d{4}-\d{2}-\d{2})' . preg_quote($suffix, '/') . '$/', basename($file)) !== 1) {
                continue;
            }
            if (substr(basename($file), -strlen('0000-00-00' . $suffix), 10) < $cutoff) {
                @unlink($file);
            }
        }
    }

    /* ----- PSR-3 message handling ----- */

    /**
     * Resolve the configured minimum severity. Falls back to DEBUG (log
     * everything) when LOG_LEVEL is unset or not a PSR-3 level.
     */
    private function threshold(): int
    {
        $configured = env('LOG_LEVEL');
        $configured = is_string($configured) ? strtolower(trim($configured)) : '';

        return self::LEVELS[$configured] ?? self::LEVELS[LogLevel::DEBUG];
    }

    /**
     * Replace `{placeholder}` tokens in the message with context values,
     * as required by PSR-3.
     */
    private function interpolate(string $message, array $context): string
    {
        if (!str_contains($message, '{')) {
            return $message;
        }

        $replace = [];
        foreach ($context as $key => $value) {
            if (is_array($value) || (is_object($value) && !$value instanceof Stringable)) {
                continue;
            }
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
            $replace['{' . $key . '}'] = $value === null ? 'null' : (string) $value;
        }

        return strtr($message, $replace);
    }

    /**
     * Recursively replace sensitive context values, and unwrap a Throwable
     * passed as `$context['exception']` into plain data.
     */
    private function redact(array $context, int $depth = 0): array
    {
        if ($depth > 8) {
            return ['...' => 'depth limit reached'];
        }

        $clean = [];
        foreach ($context as $key => $value) {
            if (is_string($key) && in_array(preg_replace('/[^a-z0-9]/', '', strtolower($key)), self::SENSITIVE_KEYS, true)) {
                $clean[$key] = self::REDACTED;
                continue;
            }
            if ($value instanceof Throwable) {
                $clean[$key] = [
                    'class'   => get_class($value),
                    'message' => $this->scrub($value->getMessage()),
                    'file'    => $value->getFile(),
                    'line'    => $value->getLine(),
                ];
                continue;
            }
            if (is_array($value)) {
                $clean[$key] = $this->redact($value, $depth + 1);
                continue;
            }
            $clean[$key] = is_string($value) ? $this->scrub($value) : $value;
        }

        return $clean;
    }

    /**
     * Mask anything that looks like a payment card number (a 13-19 digit run
     * that passes the Luhn check), so card data cannot reach the log file.
     */
    private function scrub(string $text): string
    {
        return (string) preg_replace_callback(
            '/\b(?:\d[ -]?){12,18}\d\b/',
            function (array $m): string {
                $digits = preg_replace('/\D/', '', $m[0]);
                if (strlen($digits) < 13 || strlen($digits) > 19 || !self::luhn($digits)) {
                    return $m[0];
                }

                return str_repeat('*', strlen($digits) - 4) . substr($digits, -4);
            },
            $text
        );
    }

    /**
     * Luhn checksum, used to tell card numbers from ordinary long digit runs.
     */
    private static function luhn(string $digits): bool
    {
        $sum = 0;
        $alt = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $d = (int) $digits[$i];
            if ($alt) {
                $d *= 2;
                if ($d > 9) {
                    $d -= 9;
                }
            }
            $sum += $d;
            $alt = !$alt;
        }

        return $sum % 10 === 0;
    }

    /* ----- Define PSR-3 methods ----- */

    public function emergency(string|Stringable $message, array $context = []): void
    {
        $this->log(LogLevel::EMERGENCY, $message, $context);
    }

    public function alert(string|Stringable $message, array $context = []): void
    {
        $this->log(LogLevel::ALERT, $message, $context);
    }

    public function critical(string|Stringable $message, array $context = []): void
    {
        $this->log(LogLevel::CRITICAL, $message, $context);
    }

    public function error(string|Stringable $message, array $context = []): void
    {
        $this->log(LogLevel::ERROR, $message, $context);
    }

    public function warning(string|Stringable $message, array $context = []): void
    {
        $this->log(LogLevel::WARNING, $message, $context);
    }

    public function notice(string|Stringable $message, array $context = []): void
    {
        $this->log(LogLevel::NOTICE, $message, $context);
    }

    public function info(string|Stringable $message, array $context = []): void
    {
        $this->log(LogLevel::INFO, $message, $context);
    }

    public function debug(string|Stringable $message, array $context = []): void
    {
        $this->log(LogLevel::DEBUG, $message, $context);
    }

    /* ----- Fast Log Method ----- */
    /**
     * Fast log method for quick logging without instantiating the class. Not implementing context.
     *
     * @param string $logFilePath Path to the log file
     * @param string $message Log message
     * @param string $level Log level, defaults to info
     */
    public static function fast(string $logFilePath, string $message, string $level = LogLevel::INFO): void
    {
        $logger = new self($logFilePath);
        $logger->log($level, $message);
    }
}
