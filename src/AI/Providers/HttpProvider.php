<?php

namespace VLight\AI\Providers;

use Throwable;
use VLight\AI\Contracts\ProviderInterface;
use VLight\AI\Exceptions\AIException;
use VLight\AI\Exceptions\BadResponseException;
use VLight\AI\Exceptions\ConnectionException;

use function count;
use function in_array;
use function is_array;
use function is_numeric;
use function is_string;
use function strlen;

/**
 * Shared cURL transport for HTTP-based providers: JSON POST, Server-Sent Events,
 * error mapping, and retries with exponential backoff.
 *
 * A provider only has to translate between the facade's message format
 * (the same shape as Claude's Messages API) and its own wire format.
 *
 * Common config keys: timeout, connect_timeout, max_retries, ca_bundle.
 */
abstract class HttpProvider implements ProviderInterface
{
    /** @var array<string,mixed> */
    protected array $config;

    /**
     * @param array<string,mixed> $config Provider-specific settings already resolved by the subclass
     */
    protected function __construct(array $config)
    {
        $this->config = $config + [
            'timeout'         => (int) (self::env('AI_TIMEOUT') ?: 600),
            'connect_timeout' => 10,
            'max_retries'     => (int) (self::env('AI_MAX_RETRIES') ?? 2),
            'ca_bundle'       => self::env('AI_CA_BUNDLE'),
        ];
        $this->config['timeout'] = (int) $this->config['timeout'];
        $this->config['connect_timeout'] = (int) $this->config['connect_timeout'];
        $this->config['max_retries'] = (int) $this->config['max_retries'];
    }

    public function getApiKey(): string
    {
        return (string) ($this->config['api_key'] ?? '');
    }

    public function getBaseUrl(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? ''), '/');
    }

    /** Human-readable provider name for error messages. */
    protected function label(): string
    {
        return ucfirst($this->getName());
    }

    public function getModel(): string
    {
        return (string) ($this->config['model'] ?? '');
    }

    /* ----- Helpers for subclasses ----- */

    /**
     * POST JSON and return the decoded body, retrying transient failures.
     *
     * @param list<string> $headers
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    protected function postJson(string $url, array $headers, array $payload): array
    {
        $body = $this->encode($payload);
        $headers = array_merge(['content-type: application/json', 'accept: application/json'], $headers);

        return $this->withRetries(function () use ($url, $headers, $body): array {
            $responseHeaders = [];
            $ch = $this->open($url, $headers, $body, $responseHeaders);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, $this->config['timeout']);

            $raw = curl_exec($ch);
            if ($raw === false) {
                $error = curl_error($ch);
                curl_close($ch);
                throw new ConnectionException("Could not reach the {$this->label()} API: {$error}");
            }
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if ($status >= 400) {
                throw $this->errorFromResponse($status, (string) $raw, $responseHeaders);
            }

            $decoded = json_decode((string) $raw, true);
            if (!is_array($decoded)) {
                throw new BadResponseException(
                    "{$this->label()} returned a response that is not valid JSON.",
                    $status,
                    null,
                    self::requestId($responseHeaders),
                    (string) $raw
                );
            }
            return $decoded;
        });
    }

    /**
     * POST JSON and read a Server-Sent Events stream. $onData gets the `data:` payload
     * of each event (already joined across lines). Retries only while nothing was received.
     *
     * @param list<string> $headers
     * @param array<string,mixed> $payload
     * @param callable(string):void $onData
     */
    protected function postSse(string $url, array $headers, array $payload, callable $onData): void
    {
        $body = $this->encode($payload);
        $headers = array_merge(['content-type: application/json', 'accept: text/event-stream'], $headers);

        $this->withRetries(function () use ($url, $headers, $body, $onData): bool {
            $responseHeaders = [];
            $ch = $this->open($url, $headers, $body, $responseHeaders);

            $buffer = '';
            $errorBody = '';
            $received = false;
            $failure = null;

            $dispatch = function (string $raw) use ($onData, &$received): void {
                $data = [];
                foreach (preg_split("/\r?\n/", $raw) as $line) {
                    if (str_starts_with($line, 'data:')) {
                        $data[] = ltrim(substr($line, 5));
                    }
                }
                if ($data !== []) {
                    $received = true;
                    $onData(implode("\n", $data));
                }
            };

            curl_setopt($ch, CURLOPT_TIMEOUT, 0);
            curl_setopt($ch, CURLOPT_LOW_SPEED_LIMIT, 1);
            curl_setopt($ch, CURLOPT_LOW_SPEED_TIME, max(60, min(300, $this->config['timeout'])));
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, string $chunk) use (&$buffer, &$errorBody, &$failure, $dispatch): int {
                if ((int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE) >= 400) {
                    $errorBody .= $chunk;
                    return strlen($chunk);
                }
                $buffer .= $chunk;
                try {
                    while (preg_match("/\r?\n\r?\n/", $buffer, $m, PREG_OFFSET_CAPTURE)) {
                        $end = $m[0][1];
                        $raw = substr($buffer, 0, $end);
                        $buffer = substr($buffer, $end + strlen($m[0][0]));
                        $dispatch($raw);
                    }
                } catch (Throwable $e) {
                    // Exceptions must not cross the cURL callback: stop the transfer, rethrow below.
                    $failure = $e;
                    return 0;
                }
                return strlen($chunk);
            });

            $ok = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($failure !== null) {
                throw $failure;
            }
            if ($status >= 400) {
                throw $this->errorFromResponse($status, $errorBody, $responseHeaders);
            }
            if ($ok === false) {
                // Once output reached the caller, a retry would repeat it.
                throw new ConnectionException("{$this->label()} stream was interrupted: {$curlError}", !$received);
            }
            if (trim($buffer) !== '') {
                $dispatch($buffer);
            }
            return true;
        });
    }

    /**
     * Map an HTTP error body to an exception. Understands the common shapes
     * {"error": {"type"|"status"|"code", "message"}}.
     *
     * @param array<string,string> $headers
     */
    protected function errorFromResponse(int $status, string $body, array $headers): BadResponseException
    {
        $decoded = json_decode($body, true);
        if (is_array($decoded) && !isset($decoded['error']) && is_array($decoded[0] ?? null)) {
            $decoded = $decoded[0]; // Gemini sometimes wraps errors in a list
        }
        $error = is_array($decoded) && is_array($decoded['error'] ?? null) ? $decoded['error'] : [];
        $type = $error['type'] ?? $error['status'] ?? (is_string($error['code'] ?? null) ? $error['code'] : null);
        $message = $error['message'] ?? ('HTTP ' . $status);

        $e = new BadResponseException(
            "{$this->label()} API error ({$status}" . ($type ? ", {$type}" : '') . "): {$message}",
            $status,
            $type,
            self::requestId($headers) ?? ($decoded['request_id'] ?? null),
            $body
        );
        $e->retryAfter = isset($headers['retry-after']) && is_numeric($headers['retry-after'])
            ? (float) $headers['retry-after']
            : null;
        return $e;
    }

    /**
     * Turn a canonical tool_result content (string or blocks) into plain text.
     *
     * @param mixed $content
     */
    protected static function contentToText($content): string
    {
        if (is_string($content)) {
            return $content;
        }
        if (is_array($content)) {
            $text = [];
            foreach ($content as $block) {
                if (is_array($block) && ($block['type'] ?? null) === 'text') {
                    $text[] = (string) ($block['text'] ?? '');
                }
            }
            if ($text !== []) {
                return implode("\n", $text);
            }
        }
        return (string) json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Canonical system prompt (string or text blocks) as plain text.
     *
     * @param mixed $system
     */
    protected static function systemToText($system): string
    {
        return is_string($system) ? $system : self::contentToText($system);
    }

    /**
     * Canonical message content as a list of blocks.
     *
     * @param mixed $content
     * @return list<array<string,mixed>>
     */
    protected static function blocks($content): array
    {
        if (is_string($content)) {
            return [['type' => 'text', 'text' => $content]];
        }
        return is_array($content) ? array_values(array_filter($content, 'is_array')) : [];
    }

    /** Read a setting from .env (via env()) or the process environment. */
    protected static function env(string $key): mixed
    {
        $value = function_exists('env') ? env($key) : null;
        if ($value === null || $value === '') {
            $value = getenv($key);
        }
        return $value === false || $value === '' ? null : $value;
    }

    /* ----- Internals ----- */

    /** @param array<string,mixed> $payload */
    private function encode(array $payload): string
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($body === false) {
            throw new AIException("Could not encode the {$this->label()} request as JSON: " . json_last_error_msg());
        }
        return $body;
    }

    /**
     * @param list<string> $headers
     * @param array<string,string> $responseHeaders Filled in as headers arrive
     * @return \CurlHandle|resource
     */
    private function open(string $url, array $headers, string $body, array &$responseHeaders)
    {
        if (!function_exists('curl_init')) {
            throw new AIException('The cURL extension is required for VLight\\AI (enable ext-curl).');
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => $this->config['connect_timeout'],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);

        $ca = $this->config['ca_bundle'];
        if (is_string($ca) && $ca !== '' && is_file($ca)) {
            curl_setopt($ch, CURLOPT_CAINFO, $ca);
        }

        return $ch;
    }

    /**
     * Retry rate limits, overload, server errors and connection failures.
     *
     * @template T
     * @param callable():T $attempt
     * @return T
     */
    private function withRetries(callable $attempt)
    {
        $maxRetries = max(0, $this->config['max_retries']);

        for ($try = 0; ; $try++) {
            try {
                return $attempt();
            } catch (BadResponseException $e) {
                $status = $e->getStatus();
                $retryable = in_array($status, [408, 409, 429], true) || $status >= 500;
                if (!$retryable || $try >= $maxRetries) {
                    throw $e;
                }
                $this->backoff($try, $e->retryAfter);
            } catch (ConnectionException $e) {
                if (!$e->isRetryable() || $try >= $maxRetries) {
                    throw $e;
                }
                $this->backoff($try, null);
            }
        }
    }

    private function backoff(int $try, ?float $retryAfter): void
    {
        $seconds = $retryAfter !== null && $retryAfter >= 0 && $retryAfter <= 60
            ? $retryAfter
            : min(8.0, 0.5 * (2 ** $try)) * (0.75 + mt_rand() / mt_getrandmax() * 0.5);
        usleep((int) ($seconds * 1_000_000));
    }

    /** @param array<string,string> $headers */
    private static function requestId(array $headers): ?string
    {
        return $headers['request-id'] ?? $headers['x-request-id'] ?? null;
    }
}
