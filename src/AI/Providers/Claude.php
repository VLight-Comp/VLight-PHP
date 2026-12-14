<?php

namespace VLight\AI\Providers;

use VLight\AI\Exceptions\AIException;
use VLight\AI\Exceptions\BadResponseException;
use VLight\AI\Response;

use function in_array;
use function is_array;
use function is_string;

/**
 * **Claude provider (Anthropic Messages API)**
 *
 * Talks to `POST /v1/messages` with cURL only. The facade's message format is
 * the Messages API format, so requests pass through almost unchanged.
 *
 * Config keys (each falls back to an env variable, then a default):
 * | key        | env                              | default                      |
 * |------------|----------------------------------|------------------------------|
 * | api_key    | ANTHROPIC_API_KEY                | –                            |
 * | auth_token | ANTHROPIC_AUTH_TOKEN             | – (used when no api_key)     |
 * | base_url   | ANTHROPIC_BASE_URL               | https://api.anthropic.com    |
 * | model      | ANTHROPIC_MODEL, then AI_MODEL   | claude-opus-5-5              |
 * | max_tokens | AI_MAX_TOKENS                    | 16000 (64000 when streaming) |
 * | effort     | AI_EFFORT                        | – (model default)            |
 * | fallbacks  | AI_FALLBACKS                     | default  ("off" disables)    |
 * | version    | –                                | 2026-10-21                   |
 * | betas      | –                                | []                           |
 * Plus the shared keys of HttpProvider (timeout, max_retries, ca_bundle, ...).
 */
class Claude extends HttpProvider
{
    public const DEFAULT_BASE_URL = 'https://api.anthropic.com';
    public const DEFAULT_MODEL = 'claude-opus-5-5';
    public const API_VERSION = '2026-10-21';

    /** Beta that lets the API re-run a refused request on another model inside the same call. */
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /** Models that accept the server-side `fallbacks` parameter. */
    private const FALLBACK_MODELS = [
        'claude-fable-5-2',
        'claude-fable-5-1',
        'claude-opus-5-5',
        'claude-opus-5',
        'claude-sonnet-5-5',
    ];

    /**
     * @param array<string,mixed> $config See the class docblock.
     */
    public function __construct(array $config = [])
    {
        parent::__construct([
            'api_key'    => $config['api_key'] ?? self::env('ANTHROPIC_API_KEY'),
            'auth_token' => $config['auth_token'] ?? self::env('ANTHROPIC_AUTH_TOKEN'),
            'base_url'   => $config['base_url'] ?? (self::env('ANTHROPIC_BASE_URL') ?: self::DEFAULT_BASE_URL),
            'model'      => $config['model'] ?? (self::env('ANTHROPIC_MODEL') ?: (self::env('AI_MODEL') ?: self::DEFAULT_MODEL)),
            'max_tokens' => $config['max_tokens'] ?? self::env('AI_MAX_TOKENS'),
            'effort'     => $config['effort'] ?? self::env('AI_EFFORT'),
            'fallbacks'  => $config['fallbacks'] ?? (self::env('AI_FALLBACKS') ?: 'default'),
            'version'    => $config['version'] ?? self::API_VERSION,
            'betas'      => (array) ($config['betas'] ?? []),
        ] + $config);
    }

    public function getName(): string
    {
        return 'claude';
    }

    public function send(array $payload): Response
    {
        $payload = $this->preparePayload($payload, false);
        [$headers, $payload] = $this->headers($payload);

        return new Response($this->postJson($this->getBaseUrl() . '/v1/messages', $headers, $payload));
    }

    public function stream(array $payload, ?callable $onText = null): Response
    {
        $payload = $this->preparePayload($payload, true);
        $payload['stream'] = true;
        [$headers, $payload] = $this->headers($payload);

        $message = [];
        $partialJson = [];
        $this->postSse($this->getBaseUrl() . '/v1/messages', $headers, $payload, function (string $data) use (&$message, &$partialJson, $onText): void {
            $event = json_decode($data, true);
            if (is_array($event)) {
                $this->applyEvent($event, $message, $partialJson, $onText);
            }
        });

        if ($message === []) {
            throw new BadResponseException('Claude stream ended without a message.');
        }

        $content = is_array($message['content'] ?? null) ? $message['content'] : [];
        ksort($content);
        $message['content'] = array_values($content);
        return new Response($message);
    }

    /* ----- Request building ----- */

    /**
     * Fill in defaults without overriding anything the caller set.
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function preparePayload(array $payload, bool $streaming): array
    {
        if (empty($payload['messages']) || !is_array($payload['messages'])) {
            throw new AIException('Claude request needs a non-empty "messages" array.');
        }

        $payload['model'] ??= $this->getModel();
        $payload['max_tokens'] ??= (int) ($this->config['max_tokens'] ?: ($streaming ? 64000 : 16000));

        $effort = $this->config['effort'];
        if (is_string($effort) && $effort !== '' && !isset($payload['output_config']['effort'])) {
            $payload['output_config']['effort'] = $effort;
        }

        $fallbacks = $this->config['fallbacks'];
        if (
            !isset($payload['fallbacks'])
            && $fallbacks !== false && $fallbacks !== 'off' && $fallbacks !== 'false'
            && in_array($payload['model'], self::FALLBACK_MODELS, true)
        ) {
            $payload['fallbacks'] = $fallbacks;
        }

        return $payload;
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{0:list<string>,1:array<string,mixed>}
     */
    private function headers(array $payload): array
    {
        $headers = ['anthropic-version: ' . $this->config['version']];

        $apiKey = (string) ($this->config['api_key'] ?? '');
        $token = (string) ($this->config['auth_token'] ?? '');
        if ($apiKey !== '') {
            $headers[] = 'x-api-key: ' . $apiKey;
        } elseif ($token !== '') {
            $headers[] = 'authorization: Bearer ' . $token;
        } else {
            throw new AIException('No Claude credentials: set ANTHROPIC_API_KEY in .env or pass "api_key" in the config.');
        }

        $betas = $this->config['betas'];
        if (isset($payload['fallbacks'])) {
            $betas[] = self::FALLBACK_BETA;
        }
        if (isset($payload['betas'])) {
            $betas = array_merge($betas, (array) $payload['betas']);
            unset($payload['betas']);
        }
        $betas = array_values(array_unique(array_filter($betas)));
        if ($betas !== []) {
            $headers[] = 'anthropic-beta: ' . implode(',', $betas);
        }

        return [$headers, $payload];
    }

    /* ----- Streaming ----- */

    /**
     * Fold one streaming event into the message being assembled.
     * @param array<string,mixed> $event
     * @param array<string,mixed> $message
     * @param array<int,string> $partialJson
     */
    private function applyEvent(array $event, array &$message, array &$partialJson, ?callable $onText): void
    {
        $type = $event['type'] ?? '';
        $index = (int) ($event['index'] ?? 0);

        switch ($type) {
            case 'message_start':
                $message = is_array($event['message'] ?? null) ? $event['message'] : [];
                $message['content'] = [];
                break;

            case 'content_block_start':
                $block = is_array($event['content_block'] ?? null) ? $event['content_block'] : [];
                if (in_array($block['type'] ?? '', ['tool_use', 'server_tool_use'], true)) {
                    $partialJson[$index] = '';
                }
                $message['content'][$index] = $block;
                break;

            case 'content_block_delta':
                $delta = is_array($event['delta'] ?? null) ? $event['delta'] : [];
                $block = &$message['content'][$index];
                switch ($delta['type'] ?? '') {
                    case 'text_delta':
                        $text = (string) ($delta['text'] ?? '');
                        $block['text'] = ($block['text'] ?? '') . $text;
                        if ($onText !== null && $text !== '') {
                            $onText($text);
                        }
                        break;
                    case 'thinking_delta':
                        $block['thinking'] = ($block['thinking'] ?? '') . ($delta['thinking'] ?? '');
                        break;
                    case 'signature_delta':
                        $block['signature'] = $delta['signature'] ?? null;
                        break;
                    case 'input_json_delta':
                        $partialJson[$index] = ($partialJson[$index] ?? '') . ($delta['partial_json'] ?? '');
                        break;
                    case 'citations_delta':
                        $block['citations'][] = $delta['citation'] ?? null;
                        break;
                }
                unset($block);
                break;

            case 'content_block_stop':
                if (isset($partialJson[$index])) {
                    $json = $partialJson[$index];
                    $input = $json === '' ? [] : json_decode($json, true);
                    if (!is_array($input)) {
                        throw new BadResponseException('Claude streamed tool input that is not valid JSON.');
                    }
                    $message['content'][$index]['input'] = $input;
                    unset($partialJson[$index]);
                }
                break;

            case 'message_delta':
                foreach ((array) ($event['delta'] ?? []) as $key => $value) {
                    $message[$key] = $value;
                }
                foreach ((array) ($event['usage'] ?? []) as $key => $value) {
                    $message['usage'][$key] = $value;
                }
                break;

            case 'error':
                $error = (array) ($event['error'] ?? []);
                throw new BadResponseException(
                    'Claude stream error: ' . ($error['message'] ?? 'unknown error'),
                    0,
                    $error['type'] ?? null
                );
        }
    }
}
