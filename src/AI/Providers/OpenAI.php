<?php

namespace VLight\AI\Providers;

use stdClass;
use VLight\AI\Exceptions\AIException;
use VLight\AI\Exceptions\BadResponseException;
use VLight\AI\Response;

use function in_array;
use function is_array;
use function is_string;

/**
 * **OpenAI provider (Chat Completions API)**
 *
 * Sends `POST {base_url}/chat/completions`. Because many services speak the same
 * protocol (Azure OpenAI, Groq, DeepSeek, OpenRouter, Ollama, LM Studio, ...),
 * pointing `base_url` at one of them is usually all it takes.
 *
 * Config keys (each falls back to an env variable, then a default):
 * | key              | env                     | default                    |
 * |------------------|-------------------------|----------------------------|
 * | api_key          | OPENAI_API_KEY          | – (optional for local LLMs)|
 * | base_url         | OPENAI_BASE_URL         | https://api.openai.com/v1  |
 * | model            | OPENAI_MODEL            | gpt-4o-mini                |
 * | organization     | OPENAI_ORGANIZATION     | –                          |
 * | max_tokens       | AI_MAX_TOKENS           | – (model default)          |
 * | max_tokens_field | –                       | max_completion_tokens      |
 * | effort           | OPENAI_REASONING_EFFORT | – (only for reasoning models) |
 * Plus the shared keys of HttpProvider (timeout, max_retries, ca_bundle, ...).
 *
 * Mapping from the facade's format:
 * - system → a `system` message; tools → `function` tools; tool_result blocks → `tool` messages
 * - effort (low/medium/high/xhigh/max) → `reasoning_effort` (xhigh/max sent as high)
 * - finish_reason stop/length/tool_calls/content_filter → end_turn/max_tokens/tool_use/refusal
 * Unknown request fields (temperature, response_format, seed, ...) are sent as-is.
 */
class OpenAI extends HttpProvider
{
    public const DEFAULT_BASE_URL = 'https://api.openai.com/v1';
    public const DEFAULT_MODEL = 'gpt-4o-mini';

    /** Request fields the facade uses; everything else passes straight through. */
    private const CANONICAL_KEYS = ['model', 'max_tokens', 'messages', 'system', 'tools', 'tool_choice', 'output_config', 'stream', 'fallbacks', 'betas'];

    /**
     * @param array<string,mixed> $config See the class docblock.
     */
    public function __construct(array $config = [])
    {
        parent::__construct([
            'api_key'          => $config['api_key'] ?? self::env('OPENAI_API_KEY'),
            'base_url'         => $config['base_url'] ?? (self::env('OPENAI_BASE_URL') ?: self::DEFAULT_BASE_URL),
            'model'            => $config['model'] ?? (self::env('OPENAI_MODEL') ?: self::DEFAULT_MODEL),
            'organization'     => $config['organization'] ?? self::env('OPENAI_ORGANIZATION'),
            'max_tokens'       => $config['max_tokens'] ?? self::env('AI_MAX_TOKENS'),
            'max_tokens_field' => $config['max_tokens_field'] ?? 'max_completion_tokens',
            'effort'           => $config['effort'] ?? self::env('OPENAI_REASONING_EFFORT'),
        ] + $config);
    }

    public function getName(): string
    {
        return 'openai';
    }

    protected function label(): string
    {
        return 'OpenAI';
    }

    public function send(array $payload): Response
    {
        $body = $this->toOpenAI($payload);
        $native = $this->postJson($this->getBaseUrl() . '/chat/completions', $this->headers(), $body);

        $choice = is_array($native['choices'][0] ?? null) ? $native['choices'][0] : [];
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];
        $toolCalls = [];
        foreach ((array) ($message['tool_calls'] ?? []) as $call) {
            $toolCalls[] = [
                'id'        => (string) ($call['id'] ?? ''),
                'name'      => (string) ($call['function']['name'] ?? ''),
                'arguments' => (string) ($call['function']['arguments'] ?? ''),
            ];
        }

        return $this->toResponse(
            $native,
            (string) ($message['content'] ?? ''),
            $toolCalls,
            $choice['finish_reason'] ?? null,
            is_string($message['refusal'] ?? null) ? $message['refusal'] : null,
            is_array($native['usage'] ?? null) ? $native['usage'] : []
        );
    }

    public function stream(array $payload, ?callable $onText = null): Response
    {
        $body = $this->toOpenAI($payload);
        $body['stream'] = true;
        $body['stream_options'] = ['include_usage' => true];

        $meta = [];
        $text = '';
        $refusal = null;
        $calls = [];
        $finish = null;
        $usage = [];

        $this->postSse($this->getBaseUrl() . '/chat/completions', $this->headers(), $body, function (string $data) use (&$meta, &$text, &$refusal, &$calls, &$finish, &$usage, $onText): void {
            if (trim($data) === '[DONE]') {
                return;
            }
            $chunk = json_decode($data, true);
            if (!is_array($chunk)) {
                return;
            }
            if (isset($chunk['error'])) {
                $error = (array) $chunk['error'];
                throw new BadResponseException('OpenAI stream error: ' . ($error['message'] ?? 'unknown error'), 0, $error['type'] ?? null);
            }

            $meta['id'] ??= $chunk['id'] ?? null;
            $meta['model'] ??= $chunk['model'] ?? null;
            if (is_array($chunk['usage'] ?? null)) {
                $usage = $chunk['usage'];
            }

            foreach ((array) ($chunk['choices'] ?? []) as $choice) {
                $delta = (array) ($choice['delta'] ?? []);
                if (is_string($delta['content'] ?? null) && $delta['content'] !== '') {
                    $text .= $delta['content'];
                    if ($onText !== null) {
                        $onText($delta['content']);
                    }
                }
                if (is_string($delta['refusal'] ?? null)) {
                    $refusal = ($refusal ?? '') . $delta['refusal'];
                }
                foreach ((array) ($delta['tool_calls'] ?? []) as $part) {
                    $i = (int) ($part['index'] ?? 0);
                    $calls[$i]['id'] = ($calls[$i]['id'] ?? '') ?: (string) ($part['id'] ?? '');
                    $calls[$i]['name'] = ($calls[$i]['name'] ?? '') . (string) ($part['function']['name'] ?? '');
                    $calls[$i]['arguments'] = ($calls[$i]['arguments'] ?? '') . (string) ($part['function']['arguments'] ?? '');
                }
                if (!empty($choice['finish_reason'])) {
                    $finish = $choice['finish_reason'];
                }
            }
        });

        if ($meta === []) {
            throw new BadResponseException('OpenAI stream ended without a response.');
        }
        ksort($calls);

        return $this->toResponse($meta, $text, array_values($calls), $finish, $refusal, $usage);
    }

    /* ----- Request mapping ----- */

    /** @return list<string> */
    private function headers(): array
    {
        $headers = [];
        $key = $this->getApiKey();
        if ($key !== '') {
            $headers[] = 'authorization: Bearer ' . $key;
        } elseif ($this->getBaseUrl() === self::DEFAULT_BASE_URL) {
            throw new AIException('No OpenAI credentials: set OPENAI_API_KEY in .env or pass "api_key" in the config.');
        }
        $org = (string) ($this->config['organization'] ?? '');
        if ($org !== '') {
            $headers[] = 'openai-organization: ' . $org;
        }
        return $headers;
    }

    /**
     * @param array<string,mixed> $payload Facade (Messages API shaped) request
     * @return array<string,mixed> Chat Completions request
     */
    private function toOpenAI(array $payload): array
    {
        if (empty($payload['messages']) || !is_array($payload['messages'])) {
            throw new AIException('OpenAI request needs a non-empty "messages" array.');
        }

        $body = array_diff_key($payload, array_flip(self::CANONICAL_KEYS));
        $body['model'] = $payload['model'] ?? $this->getModel();

        $maxTokens = $payload['max_tokens'] ?? $this->config['max_tokens'];
        if ($maxTokens) {
            $body[$this->config['max_tokens_field']] = (int) $maxTokens;
        }

        $effort = $payload['output_config']['effort'] ?? $this->config['effort'];
        if (is_string($effort) && $effort !== '') {
            $body['reasoning_effort'] = in_array($effort, ['xhigh', 'max'], true) ? 'high' : $effort;
        }

        $messages = [];
        if (isset($payload['system']) && $payload['system'] !== '') {
            $messages[] = ['role' => 'system', 'content' => self::systemToText($payload['system'])];
        }
        foreach ($payload['messages'] as $message) {
            foreach ($this->convertMessage((array) $message) as $converted) {
                $messages[] = $converted;
            }
        }
        $body['messages'] = $messages;

        if (!empty($payload['tools'])) {
            $body['tools'] = [];
            foreach ($payload['tools'] as $tool) {
                $body['tools'][] = [
                    'type'     => 'function',
                    'function' => array_filter([
                        'name'        => $tool['name'] ?? '',
                        'description' => $tool['description'] ?? null,
                        'parameters'  => $tool['input_schema'] ?? ['type' => 'object', 'properties' => new stdClass()],
                    ], fn($v) => $v !== null),
                ];
            }
        }

        if (isset($payload['tool_choice'])) {
            $choice = (array) $payload['tool_choice'];
            $body['tool_choice'] = match ($choice['type'] ?? 'auto') {
                'any'   => 'required',
                'none'  => 'none',
                'tool'  => ['type' => 'function', 'function' => ['name' => (string) ($choice['name'] ?? '')]],
                default => 'auto',
            };
        }

        return $body;
    }

    /**
     * One facade message may become several Chat Completions messages
     * (each tool result is its own `tool` message).
     *
     * @param array<string,mixed> $message
     * @return list<array<string,mixed>>
     */
    private function convertMessage(array $message): array
    {
        $role = ($message['role'] ?? 'user') === 'assistant' ? 'assistant' : 'user';
        if (is_string($message['content'] ?? null)) {
            return [['role' => $role, 'content' => $message['content']]];
        }

        $out = [];
        $parts = [];
        $text = '';
        $toolCalls = [];

        foreach (self::blocks($message['content'] ?? []) as $block) {
            switch ($block['type'] ?? '') {
                case 'text':
                    $text .= (string) ($block['text'] ?? '');
                    $parts[] = ['type' => 'text', 'text' => (string) ($block['text'] ?? '')];
                    break;
                case 'image':
                    $src = (array) ($block['source'] ?? []);
                    $url = ($src['type'] ?? '') === 'base64'
                        ? 'data:' . ($src['media_type'] ?? 'image/png') . ';base64,' . ($src['data'] ?? '')
                        : (string) ($src['url'] ?? '');
                    $parts[] = ['type' => 'image_url', 'image_url' => ['url' => $url]];
                    break;
                case 'tool_use':
                    $input = $block['input'] ?? [];
                    $toolCalls[] = [
                        'id'       => (string) ($block['id'] ?? ''),
                        'type'     => 'function',
                        'function' => [
                            'name'      => (string) ($block['name'] ?? ''),
                            'arguments' => (string) json_encode($input === [] ? new stdClass() : $input, JSON_UNESCAPED_UNICODE),
                        ],
                    ];
                    break;
                case 'tool_result':
                    $content = self::contentToText($block['content'] ?? '');
                    $out[] = [
                        'role'         => 'tool',
                        'tool_call_id' => (string) ($block['tool_use_id'] ?? ''),
                        'content'      => !empty($block['is_error']) ? 'Error: ' . $content : $content,
                    ];
                    break;
                // thinking, fallback and other provider-specific blocks are not sent.
            }
        }

        if ($role === 'assistant') {
            if ($text !== '' || $toolCalls !== []) {
                $msg = ['role' => 'assistant', 'content' => $text !== '' ? $text : null];
                if ($toolCalls !== []) {
                    $msg['tool_calls'] = $toolCalls;
                }
                $out[] = $msg;
            }
        } elseif ($parts !== []) {
            $onlyText = count(array_filter($parts, fn($p) => $p['type'] !== 'text')) === 0;
            $out[] = ['role' => 'user', 'content' => $onlyText ? $text : $parts];
        }

        return $out;
    }

    /* ----- Response mapping ----- */

    /**
     * @param array<string,mixed> $native
     * @param list<array{id:string,name:string,arguments:string}> $toolCalls
     * @param array<string,mixed> $usage
     */
    private function toResponse(array $native, string $text, array $toolCalls, ?string $finish, ?string $refusal, array $usage): Response
    {
        $content = [];
        if ($text !== '') {
            $content[] = ['type' => 'text', 'text' => $text];
        }
        foreach ($toolCalls as $call) {
            $input = $call['arguments'] === '' ? [] : json_decode($call['arguments'], true);
            $content[] = [
                'type'  => 'tool_use',
                'id'    => $call['id'],
                'name'  => $call['name'],
                'input' => is_array($input) ? $input : [],
            ];
        }

        $stop = match ($finish) {
            'stop'                        => 'end_turn',
            'length'                      => 'max_tokens',
            'tool_calls', 'function_call' => 'tool_use',
            'content_filter'              => 'refusal',
            default                       => $finish,
        };
        if ($refusal !== null && $refusal !== '') {
            $stop = 'refusal';
        }

        return new Response([
            'id'           => $native['id'] ?? null,
            'type'         => 'message',
            'role'         => 'assistant',
            'model'        => $native['model'] ?? null,
            'content'      => $content,
            'stop_reason'  => $stop,
            'stop_details' => $stop === 'refusal' ? ['type' => 'refusal', 'category' => null, 'explanation' => $refusal] : null,
            'usage'        => [
                'input_tokens'  => (int) ($usage['prompt_tokens'] ?? 0),
                'output_tokens' => (int) ($usage['completion_tokens'] ?? 0),
            ],
            'provider'     => $this->getName(),
        ]);
    }
}
