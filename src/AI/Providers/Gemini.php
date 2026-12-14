<?php

namespace VLight\AI\Providers;

use stdClass;
use VLight\AI\Exceptions\AIException;
use VLight\AI\Exceptions\BadResponseException;
use VLight\AI\Response;

use function in_array;
use function is_array;
use function count;

/**
 * **Google Gemini provider (Gemini API, generateContent)**
 *
 * Sends `POST {base_url}/models/{model}:generateContent`
 * (streaming: `:streamGenerateContent?alt=sse`) with the `x-goog-api-key` header.
 *
 * Config keys (each falls back to an env variable, then a default):
 * | key        | env                              | default                                          |
 * |------------|----------------------------------|--------------------------------------------------|
 * | api_key    | GEMINI_API_KEY, then GOOGLE_API_KEY | –                                             |
 * | base_url   | GEMINI_BASE_URL                  | https://generativelanguage.googleapis.com/v1beta |
 * | model      | GEMINI_MODEL                     | gemini-2.5-flash                                 |
 * | max_tokens | AI_MAX_TOKENS                    | – (model default)                                |
 * Plus the shared keys of HttpProvider (timeout, max_retries, ca_bundle, ...).
 *
 * Mapping from the facade's format:
 * - system → systemInstruction; assistant → role "model"; tools → functionDeclarations
 * - tool_use / tool_result blocks → functionCall / functionResponse parts
 * - temperature, top_p, top_k, stop_sequences → generationConfig
 * - finishReason STOP/MAX_TOKENS/SAFETY... → end_turn/max_tokens/refusal (tool_use when it calls a function)
 * - effort is not mapped: set generationConfig.thinkingConfig yourself via ->with([...]) if needed
 * Gemini's thought signatures are kept on the blocks (`thought_signature`) and sent back,
 * so keep one provider per conversation.
 */
class Gemini extends HttpProvider
{
    public const DEFAULT_BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';
    public const DEFAULT_MODEL = 'gemini-2.5-flash';

    private const CANONICAL_KEYS = ['model', 'max_tokens', 'messages', 'system', 'tools', 'tool_choice', 'output_config', 'stream', 'fallbacks', 'betas',
        'temperature', 'top_p', 'top_k', 'stop_sequences'];

    /** Prefix for tool call ids we make up when Gemini does not send one. */
    private const LOCAL_ID = 'gemini_call_';

    private const REFUSAL_REASONS = ['SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII', 'IMAGE_SAFETY', 'LANGUAGE'];

    /** JSON Schema keywords the function declaration schema rejects. */
    private const UNSUPPORTED_SCHEMA_KEYS = ['additionalProperties', '$schema', '$id', 'strict', 'examples'];

    /**
     * @param array<string,mixed> $config See the class docblock.
     */
    public function __construct(array $config = [])
    {
        parent::__construct([
            'api_key'    => $config['api_key'] ?? (self::env('GEMINI_API_KEY') ?: self::env('GOOGLE_API_KEY')),
            'base_url'   => $config['base_url'] ?? (self::env('GEMINI_BASE_URL') ?: self::DEFAULT_BASE_URL),
            'model'      => $config['model'] ?? (self::env('GEMINI_MODEL') ?: self::DEFAULT_MODEL),
            'max_tokens' => $config['max_tokens'] ?? self::env('AI_MAX_TOKENS'),
        ] + $config);
    }

    public function getName(): string
    {
        return 'gemini';
    }

    public function send(array $payload): Response
    {
        [$model, $body] = $this->toGemini($payload);
        $native = $this->postJson($this->url($model, false), $this->headers(), $body);

        return $this->toResponse($native, $model);
    }

    public function stream(array $payload, ?callable $onText = null): Response
    {
        [$model, $body] = $this->toGemini($payload);

        $parts = [];
        $last = [];
        $this->postSse($this->url($model, true), $this->headers(), $body, function (string $data) use (&$parts, &$last, $onText): void {
            $chunk = json_decode($data, true);
            if (!is_array($chunk)) {
                return;
            }
            if (isset($chunk['error'])) {
                $error = (array) $chunk['error'];
                throw new BadResponseException('Gemini stream error: ' . ($error['message'] ?? 'unknown error'), 0, $error['status'] ?? null);
            }

            foreach ((array) ($chunk['candidates'][0]['content']['parts'] ?? []) as $part) {
                $part = (array) $part;
                $isText = isset($part['text']) && !isset($part['functionCall']);
                $prev = count($parts) - 1;
                $mergeable = $isText && $prev >= 0 && isset($parts[$prev]['text'])
                    && empty($parts[$prev]['thoughtSignature'])
                    && (bool) ($parts[$prev]['thought'] ?? false) === (bool) ($part['thought'] ?? false);

                if ($mergeable) {
                    $parts[$prev]['text'] .= (string) $part['text'];
                    if (isset($part['thoughtSignature'])) {
                        $parts[$prev]['thoughtSignature'] = $part['thoughtSignature'];
                    }
                } else {
                    $parts[] = $part;
                }

                if ($isText && $onText !== null && empty($part['thought']) && (string) $part['text'] !== '') {
                    $onText((string) $part['text']);
                }
            }
            $last = $chunk;
        });

        if ($last === []) {
            throw new BadResponseException('Gemini stream ended without a response.');
        }
        $last['candidates'][0]['content'] = ['role' => 'model', 'parts' => $parts];

        return $this->toResponse($last, $model);
    }

    /* ----- Request mapping ----- */

    private function url(string $model, bool $stream): string
    {
        $model = rawurlencode(preg_replace('#^models/#', '', $model));
        return $this->getBaseUrl() . '/models/' . $model . ($stream ? ':streamGenerateContent?alt=sse' : ':generateContent');
    }

    /** @return list<string> */
    private function headers(): array
    {
        $key = $this->getApiKey();
        if ($key === '') {
            throw new AIException('No Gemini credentials: set GEMINI_API_KEY in .env or pass "api_key" in the config.');
        }
        return ['x-goog-api-key: ' . $key];
    }

    /**
     * @param array<string,mixed> $payload Facade (Messages API shaped) request
     * @return array{0:string,1:array<string,mixed>} [model, generateContent request]
     */
    private function toGemini(array $payload): array
    {
        if (empty($payload['messages']) || !is_array($payload['messages'])) {
            throw new AIException('Gemini request needs a non-empty "messages" array.');
        }

        $model = (string) ($payload['model'] ?? $this->getModel());
        $body = array_diff_key($payload, array_flip(self::CANONICAL_KEYS));

        // Tool names by id, so tool results can name the function they answer.
        $toolNames = [];
        foreach ($payload['messages'] as $message) {
            foreach (self::blocks($message['content'] ?? []) as $block) {
                if (($block['type'] ?? '') === 'tool_use') {
                    $toolNames[(string) ($block['id'] ?? '')] = (string) ($block['name'] ?? '');
                }
            }
        }

        $contents = [];
        foreach ($payload['messages'] as $message) {
            $parts = $this->convertBlocks(self::blocks($message['content'] ?? []), $toolNames);
            if ($parts !== []) {
                $contents[] = [
                    'role'  => ($message['role'] ?? 'user') === 'assistant' ? 'model' : 'user',
                    'parts' => $parts,
                ];
            }
        }
        $body['contents'] = $contents;

        if (isset($payload['system']) && $payload['system'] !== '') {
            $body['systemInstruction'] = ['parts' => [['text' => self::systemToText($payload['system'])]]];
        }

        $generation = (array) ($body['generationConfig'] ?? []);
        $maxTokens = $payload['max_tokens'] ?? $this->config['max_tokens'];
        if ($maxTokens) {
            $generation['maxOutputTokens'] = (int) $maxTokens;
        }
        foreach (['temperature' => 'temperature', 'top_p' => 'topP', 'top_k' => 'topK', 'stop_sequences' => 'stopSequences'] as $from => $to) {
            if (isset($payload[$from])) {
                $generation[$to] = $payload[$from];
            }
        }
        if ($generation !== []) {
            $body['generationConfig'] = $generation;
        }

        if (!empty($payload['tools'])) {
            $declarations = [];
            foreach ($payload['tools'] as $tool) {
                $declarations[] = array_filter([
                    'name'        => $tool['name'] ?? '',
                    'description' => $tool['description'] ?? null,
                    'parameters'  => isset($tool['input_schema']) ? self::cleanSchema($tool['input_schema']) : null,
                ], fn($v) => $v !== null);
            }
            $body['tools'] = [['functionDeclarations' => $declarations]];
        }

        if (isset($payload['tool_choice'])) {
            $choice = (array) $payload['tool_choice'];
            $config = ['mode' => match ($choice['type'] ?? 'auto') {
                'any', 'tool' => 'ANY',
                'none'        => 'NONE',
                default       => 'AUTO',
            }];
            if (($choice['type'] ?? '') === 'tool') {
                $config['allowedFunctionNames'] = [(string) ($choice['name'] ?? '')];
            }
            $body['toolConfig'] = ['functionCallingConfig' => $config];
        }

        return [$model, $body];
    }

    /**
     * @param list<array<string,mixed>> $blocks
     * @param array<string,string> $toolNames
     * @return list<array<string,mixed>>
     */
    private function convertBlocks(array $blocks, array $toolNames): array
    {
        $parts = [];
        foreach ($blocks as $block) {
            $part = null;
            switch ($block['type'] ?? '') {
                case 'text':
                    $part = ['text' => (string) ($block['text'] ?? '')];
                    break;
                case 'image':
                case 'document':
                    $src = (array) ($block['source'] ?? []);
                    if (($src['type'] ?? '') === 'base64') {
                        $part = ['inlineData' => ['mimeType' => (string) ($src['media_type'] ?? ''), 'data' => (string) ($src['data'] ?? '')]];
                    }
                    break;
                case 'tool_use':
                    $id = (string) ($block['id'] ?? '');
                    $call = ['name' => (string) ($block['name'] ?? ''), 'args' => ($block['input'] ?? []) ?: new stdClass()];
                    if ($id !== '' && !str_starts_with($id, self::LOCAL_ID)) {
                        $call['id'] = $id;
                    }
                    $part = ['functionCall' => $call];
                    break;
                case 'tool_result':
                    $id = (string) ($block['tool_use_id'] ?? '');
                    $content = self::contentToText($block['content'] ?? '');
                    $response = ['name' => $toolNames[$id] ?? '', 'response' => !empty($block['is_error']) ? ['error' => $content] : ['result' => $content]];
                    if ($id !== '' && !str_starts_with($id, self::LOCAL_ID)) {
                        $response['id'] = $id;
                    }
                    $part = ['functionResponse' => $response];
                    break;
                // thinking and other provider-specific blocks are not sent.
            }
            if ($part !== null) {
                if (isset($block['thought_signature'])) {
                    $part['thoughtSignature'] = $block['thought_signature'];
                }
                $parts[] = $part;
            }
        }
        return $parts;
    }

    /**
     * Drop JSON Schema keywords that function declarations do not accept.
     *
     * @param mixed $schema
     * @return mixed
     */
    private static function cleanSchema($schema)
    {
        if (!is_array($schema)) {
            return $schema;
        }
        foreach (self::UNSUPPORTED_SCHEMA_KEYS as $key) {
            unset($schema[$key]);
        }
        foreach ($schema as $key => $value) {
            if (is_array($value)) {
                $schema[$key] = self::cleanSchema($value);
            }
        }
        if (isset($schema['properties']) && $schema['properties'] === []) {
            $schema['properties'] = new stdClass();
        }
        return $schema;
    }

    /* ----- Response mapping ----- */

    /** @param array<string,mixed> $native */
    private function toResponse(array $native, string $model): Response
    {
        $candidate = is_array($native['candidates'][0] ?? null) ? $native['candidates'][0] : [];
        $content = [];
        $calls = 0;

        foreach ((array) ($candidate['content']['parts'] ?? []) as $part) {
            $part = (array) $part;
            $block = null;
            if (isset($part['functionCall'])) {
                $call = (array) $part['functionCall'];
                $block = [
                    'type'  => 'tool_use',
                    'id'    => (string) ($call['id'] ?? (self::LOCAL_ID . $calls)),
                    'name'  => (string) ($call['name'] ?? ''),
                    'input' => is_array($call['args'] ?? null) ? $call['args'] : [],
                ];
                $calls++;
            } elseif (isset($part['text'])) {
                $block = !empty($part['thought'])
                    ? ['type' => 'thinking', 'thinking' => (string) $part['text']]
                    : ['type' => 'text', 'text' => (string) $part['text']];
            }
            if ($block !== null) {
                if (isset($part['thoughtSignature'])) {
                    $block['thought_signature'] = $part['thoughtSignature'];
                }
                $content[] = $block;
            }
        }

        $finish = $candidate['finishReason'] ?? null;
        $blocked = $native['promptFeedback']['blockReason'] ?? null;
        if ($blocked !== null || in_array($finish, self::REFUSAL_REASONS, true)) {
            $stop = 'refusal';
        } elseif ($calls > 0) {
            $stop = 'tool_use';
        } else {
            $stop = match ($finish) {
                'STOP'       => 'end_turn',
                'MAX_TOKENS' => 'max_tokens',
                null         => null,
                default      => strtolower((string) $finish),
            };
        }

        $usage = (array) ($native['usageMetadata'] ?? []);

        return new Response([
            'id'           => $native['responseId'] ?? null,
            'type'         => 'message',
            'role'         => 'assistant',
            'model'        => $native['modelVersion'] ?? $model,
            'content'      => $content,
            'stop_reason'  => $stop,
            'stop_details' => $stop === 'refusal'
                ? ['type' => 'refusal', 'category' => $blocked ?? $finish, 'explanation' => $native['promptFeedback']['blockReasonMessage'] ?? null]
                : null,
            'usage'        => [
                'input_tokens'  => (int) ($usage['promptTokenCount'] ?? 0),
                'output_tokens' => (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0),
            ],
            'provider'     => $this->getName(),
        ]);
    }
}
