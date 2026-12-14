<?php

namespace VLight\Reports;

use VLight\Application\App;
use VLight\Reports\Interface\HandlerInterface;
use VLight\Reports\Interface\RenderInterface;

use function defined;
use function sprintf;

/**
 * Handler - Error and exception handling class
 */
class Handler implements HandlerInterface
{
    private RenderInterface $renderer;

    /**
     * Register a new error and exception handler
     * 
     * @param bool $saveLog Whether to save logs to a file
     * @param string $logFile The log file path
     * @param mixed $renderer The renderer instance to use
     */
    public function __construct(private bool $saveLog = false, private string $logFile = 'errors.log', ?RenderInterface $renderer = null)
    {
        $this->renderer = $renderer ?? $this->detectRenderer();

        set_error_handler([$this, 'handleError']);
        set_exception_handler([$this, 'handleException']);
        register_shutdown_function([$this, 'handleParse']);
        register_shutdown_function([$this, 'handleRuntime']);
    }

    /**
     * Detect the appropriate renderer based on the environment (CLI or Web)
     *
     * @return RenderInterface The renderer instance
     */
    private function detectRenderer(): RenderInterface
    {
        return php_sapi_name() === 'cli'
            ? new \VLight\Reports\Render\Cli()
            : new \VLight\Reports\Render\Html();
    }

    public function handleError(int $errno, string $errstr, string $errfile, int $errline): bool
    {
        if ((error_reporting() & $errno) === 0) {
            return false;
        }

        $type = match ($errno) {
            E_PARSE => 'parse',
            E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR => 'runtime',
            default => 'error',
        };

        $message = $this->normalizeMessage($errstr);
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
        $context = [
            'code'  => $errno,
            'trace' => $trace,
        ];

        $this->log($type, $message, $errfile, $errline, $context);
        $this->renderer->render($type, $message, $errfile, $errline, $context);
        return true;
    }

    public function handleException(\Throwable $exception): void
    {
        $message = $this->normalizeMessage($exception->getMessage());
        $trace = $exception->getTrace();
        $context = [
            'trace' => $trace,
        ];

        $this->log('exception', $message, $exception->getFile(), $exception->getLine(), $context);
        $context = AIAdvisor::attach('exception', $message, $exception->getFile(), $exception->getLine(), $context);
        $this->renderer->render('exception', $message, $exception->getFile(), $exception->getLine(), $context);
    }

    /**
     * Handle parse errors on shutdown
     */
    public function handleParse(): void
    {
        $error = error_get_last();
        if ($error === null || ($error['type'] ?? null) !== E_PARSE) {
            return;
        }

        $this->renderFatalError('parse', $error);
    }

    public function handleRuntime(): void
    {
        $error = error_get_last();
        if ($error === null) {
            return;
        }

        if (($error['type'] ?? null) === E_PARSE) {
            return;
        }

        $fatalTypes = [
            E_ERROR             => 'runtime',
            E_CORE_ERROR        => 'runtime',
            E_COMPILE_ERROR     => 'runtime',
            E_USER_ERROR        => 'runtime',
            E_RECOVERABLE_ERROR => 'runtime',
        ];

        if (isset($fatalTypes[$error['type']])) {
            $this->renderFatalError($fatalTypes[$error['type']], $error);
        }
    }

    private function renderFatalError(string $type, array $error): void
    {
        $message = $this->normalizeMessage($error['message']);
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
        $context = [
            'code'  => $error['type'],
            'trace' => $trace,
        ];

        $this->log($type, $message, $error['file'], $error['line'], $context);
        $context = AIAdvisor::attach($type, $message, $error['file'], $error['line'], $context);
        $this->renderer->render($type, $message, $error['file'], $error['line'], $context);
    }

    private function normalizeMessage(string $message): string
    {
        if (preg_match('/^Allowed memory size of (\d+) bytes exhausted \(tried to allocate (\d+) bytes\)$/', $message, $matches) === 1) {
            return $this->formatMemoryExhaustionMessage($message);
        }

        if (preg_match('/^(?:Parse error: |syntax error, )/i', $message) === 1) {
            return $this->formatParseErrorMessage($message);
        }

        return $message;
    }

    private function formatMemoryExhaustionMessage(string $message): string
    {
        if (preg_match('/^Allowed memory size of (\d+) bytes exhausted \(tried to allocate (\d+) bytes\)$/', $message, $matches) !== 1) {
            return $message;
        }

        return sprintf(
            'VLight detected a memory exhaustion error (%s is required, but %s memory limit has been reached.). Application stopped.',
            $this->formatMemorySize((int) $matches[2]),
            $this->formatMemorySize((int) $matches[1])
        );
    }

    private function formatParseErrorMessage(string $message): string
    {
        $normalized = preg_replace('/^Parse error:\s*/i', '', $message);
        $normalized = trim($normalized);

        if ($normalized === '') {
            return 'VLight detected a parse error. Application stopped.';
        }

        return sprintf(
            'VLight detected a parse error (%s). Application stopped.',
            $normalized
        );
    }

    private function formatMemorySize(int $bytes): string
    {
        $megabytes = $bytes / 1024 / 1024;
        $rounded = round($megabytes, 2);
        $whole = round($rounded);

        if (abs($rounded - $whole) < 0.0001) {
            return (string) $whole . 'MB';
        }

        return number_format($megabytes, 1, '.', '') . 'MB';
    }

    public function log(string $type, string $message, string $file, int $line, array $context = []): void
    {
        if (!$this->saveLog) {
            return;
        }

        if (str_starts_with($this->logFile, 'phar://')) {
            $rel = preg_replace('#^phar://[^/]+/#', '', $this->logFile);
            $this->logFile = getcwd() . DIRECTORY_SEPARATOR . $rel;
        }

        $dir = dirname($this->logFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $log = sprintf(
            "[%s] %s | %s:%d | %s | %s | %s | %s\n",
            date('Y-m-d H:i:s'),
            strtoupper($type),
            $file,
            $line,
            $message,
            json_encode($context),
            App::version ?? 'unknown',
            phpversion()
        );
        $isSupportLockEx = defined('FILE_APPEND') && defined('LOCK_EX');
        if ($isSupportLockEx) {
            file_put_contents($this->logFile, $log, FILE_APPEND | LOCK_EX);
        } else {
            file_put_contents($this->logFile, $log, FILE_APPEND);
        }
    }
}
