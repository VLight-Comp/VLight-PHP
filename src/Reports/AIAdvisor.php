<?php

namespace VLight\Reports;

use Throwable;
use VLight\Application\AI;
use VLight\Application\App;

use function array_slice;
use function count;
use function defined;
use function in_array;
use function is_array;
use function is_string;
use function strlen;

/**
 * **AI recommendations for VLight Report**
 *
 * Sends one error (message, location, nearby code, stack trace) to the configured
 * AI provider and returns a short diagnosis with a suggested fix.
 *
 * Used in two places:
 * - `php vli report:ai` – on demand, for errors already in temp/logs
 * - VLight Report itself – automatically, when `AI_REPORT=true` and the app is not in production
 *
 * Before anything leaves the machine, paths are made relative to the project and
 * values that look like secrets (API keys, passwords, tokens) are masked.
 * `.env` files are never read.
 *
 * Settings (.env):
 * - AI_REPORT           true to add recommendations to error reports automatically (default false)
 * - AI_REPORT_PROVIDER  provider to use (default: AI_PROVIDER)
 * - AI_REPORT_MODEL     model override for this provider (default: the provider's model)
 * - AI_REPORT_EFFORT    optional effort level (low, medium, high...)
 * - AI_REPORT_LANGUAGE  language of the answer (default: English)
 * - AI_REPORT_TIMEOUT   seconds to wait in automatic mode (default 30)
 */
final class AIAdvisor
{
    /** Error types analysed automatically. Shutdown "runtime" errors (memory, timeouts) are skipped. */
    public const AUTO_TYPES = ['exception', 'parse'];

    /** Lines of code shown on each side of the failing line. */
    private const CONTEXT_LINES = 8;

    /** Stack frames sent, most recent first. */
    private const MAX_FRAMES = 12;

    /** How long an automatic recommendation is reused for the same error. */
    private const CACHE_TTL = 86400;

    /** Only the end of a log file is read when listing errors. */
    private const LOG_TAIL_BYTES = 524288;

    /** Guards against analysing an error raised while analysing an error. */
    private static bool $busy = false;

    /** Whether reports should get a recommendation automatically. Never in production. */
    public static function autoEnabled(): bool
    {
        if (self::$busy || !class_exists(App::class) || App::isProduction()) {
            return false;
        }
        $flag = self::env('AI_REPORT');
        return $flag === true || (is_string($flag) && filter_var($flag, FILTER_VALIDATE_BOOLEAN));
    }

    /**
     * Ask the AI provider how to fix one error.
     *
     * @param list<array<string,mixed>>|mixed $trace Frames as produced by Throwable::getTrace()
     * @param callable(string):void|null $onText Receives the answer as it is generated (streaming)
     * @param bool $automatic Shorter timeout, no retries, and answers cached per error
     * @param string|null $provider Provider name; null uses AI_REPORT_PROVIDER, then AI_PROVIDER
     * @throws \VLight\AI\Exceptions\AIException When the provider fails
     */
    public static function recommend(
        string $type,
        string $message,
        string $file,
        int $line,
        $trace = [],
        ?callable $onText = null,
        bool $automatic = false,
        ?string $provider = null
    ): string {
        $prompt = self::buildPrompt($type, $message, $file, $line, is_array($trace) ? $trace : []);

        $cacheFile = null;
        if ($automatic && defined('ROOT_DIR')) {
            $cacheFile = ROOT_DIR . 'temp/cache/ai-report/' . sha1($prompt) . '.txt';
            if (is_file($cacheFile) && filemtime($cacheFile) > time() - self::CACHE_TTL) {
                $cached = (string) file_get_contents($cacheFile);
                if ($onText !== null) {
                    $onText($cached);
                }
                return $cached;
            }
        }

        self::$busy = true;
        try {
            $config = [
                'timeout'     => $automatic ? (int) (self::env('AI_REPORT_TIMEOUT') ?: 30) : 300,
                'max_retries' => $automatic ? 0 : 1,
            ];
            $model = self::env('AI_REPORT_MODEL');
            if (is_string($model) && $model !== '') {
                $config['model'] = $model;
            }
            $provider ??= self::env('AI_REPORT_PROVIDER');
            $ai = AI::make(is_string($provider) && $provider !== '' ? $provider : null, $config)
                ->system(self::systemPrompt())
                ->maxTokens(2000);

            $effort = self::env('AI_REPORT_EFFORT');
            if (is_string($effort) && $effort !== '') {
                $ai->effort($effort);
            }

            $response = $onText !== null ? $ai->stream($prompt, $onText) : $ai->chat($prompt);
        } finally {
            self::$busy = false;
        }

        if ($response->isRefusal()) {
            $text = 'The AI provider declined to analyse this error.';
            if ($onText !== null) {
                $onText($text);
            }
            return $text;
        }

        $text = trim($response->text());
        if ($cacheFile !== null && $text !== '') {
            @mkdir(dirname($cacheFile), 0775, true);
            @file_put_contents($cacheFile, $text, LOCK_EX);
        }
        return $text;
    }

    /**
     * Add a recommendation to a report context when automatic mode is on.
     * Never throws: a failure is recorded under 'recommendation_error' instead.
     *
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    public static function attach(string $type, string $message, string $file, int $line, array $context): array
    {
        if (!in_array($type, self::AUTO_TYPES, true) || !self::autoEnabled()) {
            return $context;
        }
        try {
            $context['recommendation'] = self::recommend($type, $message, $file, $line, $context['trace'] ?? [], null, true);
        } catch (Throwable $e) {
            $context['recommendation_error'] = $e->getMessage();
        }
        return $context;
    }

    /* ----- Reading errors back from the log ----- */

    /**
     * Default log files written by VLight Report (web and CLI).
     * @return list<string>
     */
    public static function defaultLogFiles(): array
    {
        $root = defined('ROOT_DIR') ? ROOT_DIR : '';
        return [$root . 'temp/logs/app.log', $root . 'temp/logs/cli.log'];
    }

    /**
     * The most recent distinct errors from the given log files, newest first.
     * Repeats of the same error are merged and counted.
     *
     * @param list<string>|null $logFiles
     * @return list<array{time:string,type:string,file:string,line:int,message:string,trace:array,source:string,count:int}>
     */
    public static function recentErrors(int $limit = 10, ?array $logFiles = null): array
    {
        $entries = [];
        foreach ($logFiles ?? self::defaultLogFiles() as $path) {
            if (!is_file($path)) {
                continue;
            }
            $size = (int) filesize($path);
            $fh = fopen($path, 'rb');
            if ($fh === false) {
                continue;
            }
            if ($size > self::LOG_TAIL_BYTES) {
                fseek($fh, -self::LOG_TAIL_BYTES, SEEK_END);
            }
            $content = (string) stream_get_contents($fh);
            fclose($fh);

            // An entry starts with "[YYYY-MM-DD HH:MM:SS] "; messages may span several lines.
            $chunks = preg_split('/^(?=\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\] )/m', $content) ?: [];
            foreach ($chunks as $chunk) {
                $entry = self::parseLogEntry(rtrim($chunk, "\r\n"));
                if ($entry !== null) {
                    $entry['source'] = basename($path);
                    $entries[] = $entry;
                }
            }
        }

        usort($entries, fn($a, $b) => strcmp($b['time'], $a['time']));

        $unique = [];
        foreach ($entries as $entry) {
            $key = $entry['type'] . '|' . $entry['file'] . '|' . $entry['line'] . '|' . $entry['message'];
            if (isset($unique[$key])) {
                $unique[$key]['count']++;
                continue;
            }
            if (count($unique) >= $limit) {
                continue;
            }
            $entry['count'] = 1;
            $unique[$key] = $entry;
        }

        return array_values($unique);
    }

    /**
     * Parse one entry written by VLight\Reports\Handler::log():
     * `[time] TYPE | file:line | message | {context json} | version | php`
     *
     * @return array{time:string,type:string,file:string,line:int,message:string,trace:array}|null
     */
    public static function parseLogEntry(string $entry): ?array
    {
        if (!preg_match('/^\[([^\]]+)\] ([A-Z]+) \| (.+?):(\d+) \| (.*?) \| (\{.*\}|\[\]) \| ([^|]*) \| ([^|]*)$/s', $entry, $m)) {
            return null;
        }
        $context = json_decode($m[6], true);

        return [
            'time'    => $m[1],
            'type'    => strtolower($m[2]),
            'file'    => $m[3],
            'line'    => (int) $m[4],
            'message' => $m[5],
            'trace'   => is_array($context['trace'] ?? null) ? $context['trace'] : [],
        ];
    }

    /* ----- Prompt ----- */

    private static function systemPrompt(): string
    {
        $language = self::env('AI_REPORT_LANGUAGE');
        $language = is_string($language) && $language !== '' ? $language : 'English';

        return <<<TXT
You help a developer fix errors in an application built on VLight, a lightweight PHP 8 framework.
Layout: routes in app/Router, controllers in app/Controller, models in app/Model, views in resource/view,
framework core in src/ (Application, Database, Reports, Command, AI), settings in .env.

You get one error report: message, location, nearby code, and stack trace. Answer in {$language}, in plain text
(short code blocks are fine), with three parts:
1. Cause: what went wrong and why, in one or two sentences.
2. Fix: the concrete change, naming the file and line. Show only the lines to change.
3. Check: how to confirm the fix works.

Keep it under 250 words. Prefer fixing the application code over changing framework code in src/ unless the bug is
clearly in the framework. If the report is not enough to be sure, say what to check instead of guessing.
Values shown as *** were masked on purpose; do not comment on them.
TXT;
    }

    /**
     * @param list<array<string,mixed>> $trace
     */
    private static function buildPrompt(string $type, string $message, string $file, int $line, array $trace): string
    {
        $env = class_exists(App::class) ? App::environment() : 'unknown';
        $version = class_exists(App::class) ? App::VERSION : 'unknown';

        $out = "Error type: {$type}\n";
        $out .= 'Message: ' . self::mask($message) . "\n";
        $out .= 'Location: ' . self::relative($file) . ":{$line}\n";
        $out .= 'PHP ' . PHP_VERSION . ", VLight {$version}, environment: {$env}\n";

        $code = self::nearbyCode($file, $line);
        if ($code !== '') {
            $out .= "\nCode around the error (> marks the line):\n{$code}";
        }

        $frames = [];
        foreach (array_slice($trace, 0, self::MAX_FRAMES) as $i => $frame) {
            if (!is_array($frame)) {
                continue;
            }
            $where = isset($frame['file']) ? self::relative((string) $frame['file']) . ':' . ($frame['line'] ?? '?') : '[internal]';
            $call = ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? '');
            $frames[] = "#{$i} {$where} {$call}";
        }
        if ($frames !== []) {
            $out .= "\nStack trace (most recent call first):\n" . implode("\n", $frames) . "\n";
        }

        return $out;
    }

    private static function nearbyCode(string $file, int $line): string
    {
        if ($file === '' || $line < 1 || !is_file($file) || !is_readable($file) || str_starts_with(basename($file), '.env')) {
            return '';
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES);
        if (!is_array($lines)) {
            return '';
        }

        $start = max(1, $line - self::CONTEXT_LINES);
        $end = min(count($lines), $line + self::CONTEXT_LINES);
        $out = '';
        for ($n = $start; $n <= $end; $n++) {
            $out .= ($n === $line ? '> ' : '  ') . str_pad((string) $n, 4, ' ', STR_PAD_LEFT) . ' | ' . rtrim($lines[$n - 1]) . "\n";
        }
        return self::mask($out);
    }

    /** Path relative to the project root, with forward slashes. */
    private static function relative(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        if (defined('ROOT_DIR')) {
            $root = rtrim(str_replace('\\', '/', ROOT_DIR), '/') . '/';
            if (stripos($path, $root) === 0) {
                return substr($path, strlen($root));
            }
        }
        return $path;
    }

    /** Mask values that look like secrets before they are sent to a third party. */
    public static function mask(string $text): string
    {
        $patterns = [
            // Provider keys and tokens
            '/\bsk-(?:ant-)?[A-Za-z0-9_\-]{16,}/'      => '***',
            '/\bAIza[0-9A-Za-z_\-]{20,}/'               => '***',
            '/\b(?:ghp|gho|github_pat)_[A-Za-z0-9_]{20,}/' => '***',
            '/\bBearer\s+[A-Za-z0-9._\-]{16,}/i'        => 'Bearer ***',
            // 'password' => '...', "api_key": "...", $secret = '...'
            '/((?:pass(?:word|wd)?|pwd|secret|token|api[_-]?key|apikey|auth|credential)s?[\'"]?\s*(?:=>|=|:)\s*)([\'"])(?:\\\\.|(?!\2).)*\2/i' => '$1$2***$2',
            // KEY=value lines (.env style)
            '/^(\s*[A-Z0-9_]*(?:KEY|SECRET|TOKEN|PASSWORD|PASS)[A-Z0-9_]*\s*=\s*)\S.*$/m' => '$1***',
        ];
        return (string) preg_replace(array_keys($patterns), array_values($patterns), $text);
    }

    private static function env(string $key): mixed
    {
        $value = function_exists('env') ? env($key) : null;
        if ($value === null || $value === '') {
            $value = getenv($key);
        }
        return $value === false || $value === '' ? null : $value;
    }
}
