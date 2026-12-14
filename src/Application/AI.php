<?php

namespace VLight\Application;

use VLight\AI\Contracts\ProviderInterface;
use VLight\AI\Exceptions\AIException;
use VLight\AI\Providers\Claude;
use VLight\AI\Providers\Gemini;
use VLight\AI\Providers\OpenAI;
use VLight\AI\Response;

use function is_array;
use function is_string;

/**
 * **AI Component**
 *
 * A layer for interacting with models via an API. Built-in providers:
 * - `claude`           Anthropic Claude      (VLight\AI\Providers\Claude)
 * - `openai`           OpenAI and any OpenAI-compatible server (VLight\AI\Providers\OpenAI)
 * - `gemini`/`google`  Google Gemini         (VLight\AI\Providers\Gemini)
 *
 * The default provider comes from `AI_PROVIDER` in .env (default: `claude`); credentials
 * and model come from each provider's own settings. Every provider takes the same
 * message format, so chat(), stream(), tools() and toolResults() work the same way.
 * Keep one provider per conversation: history can carry provider-specific data.
 *
 * One-off question:
 * ```php
 * echo AI::ask('Tóm tắt đoạn văn sau: ...');
 * echo AI::ask('Tóm tắt đoạn văn sau: ...', ['provider' => 'gemini']);
 * ```
 *
 * Choosing a provider and model:
 * ```php
 * AI::make('openai')->model('gpt-4o')->chat('Xin chào');
 * AI::make('openai', ['base_url' => 'http://localhost:11434/v1', 'model' => 'llama3.2'])->chat('Hi'); // Ollama
 * ```
 *
 * Conversation (history is kept on the instance):
 * ```php
 * $ai = AI::make()->system('Bạn là trợ lý hỗ trợ khách hàng.');
 * $first  = $ai->chat('Xin chào');
 * $second = $ai->chat('Tôi vừa hỏi gì?');
 * echo $second->text();
 * ```
 *
 * Streaming to the browser:
 * ```php
 * AI::make()->stream('Viết một bài thơ ngắn', function (string $chunk) {
 *     echo htmlspecialchars($chunk); flush();
 * });
 * ```
 *
 * Tool use:
 * ```php
 * $ai = AI::make()->tools([[
 *     'name' => 'get_weather',
 *     'description' => 'Get current weather for a city',
 *     'input_schema' => ['type' => 'object', 'properties' => ['city' => ['type' => 'string']], 'required' => ['city']],
 * ]]);
 * $res = $ai->chat('Thời tiết Hà Nội thế nào?');
 * while ($res->wantsTools()) {
 *     $results = [];
 *     foreach ($res->toolUses() as $call) {
 *         $results[] = ['id' => $call['id'], 'content' => myWeather($call['input']['city'])];
 *     }
 *     $res = $ai->toolResults($results);
 * }
 * echo $res->text();
 * ```
 */
class AI
{
    /** @var array<string,class-string<ProviderInterface>|callable(array):ProviderInterface> */
    private static array $providers = [
        'claude' => Claude::class,
        'openai' => OpenAI::class,
        'gemini' => Gemini::class,
        'google' => Gemini::class,
    ];

    private ProviderInterface $provider;

    /** @var string|list<array<string,mixed>>|null */
    private $system = null;

    /** @var list<array<string,mixed>> */
    private array $messages = [];

    /** @var array<string,mixed> Extra request fields (model, max_tokens, tools, output_config, ...) */
    private array $options = [];

    /**
     * @param string|ProviderInterface|null $provider Provider name, instance, or null for AI_PROVIDER
     * @param array<string,mixed> $config Provider config (api_key, model, timeout, ...)
     */
    public function __construct($provider = null, array $config = [])
    {
        $this->provider = $provider instanceof ProviderInterface
            ? $provider
            : self::resolve($provider, $config);
    }

    /* ----- Factories ----- */

    /**
     * @param string|ProviderInterface|null $provider
     * @param array<string,mixed> $config
     */
    public static function make($provider = null, array $config = []): self
    {
        return new self($provider, $config);
    }

    /**
     * Ask one question and get the answer text.
     *
     * @param array<string,mixed> $options Request fields, plus optional 'system' and 'provider'
     */
    public static function ask(string $prompt, array $options = []): string
    {
        $ai = new self($options['provider'] ?? null);
        unset($options['provider']);
        if (isset($options['system'])) {
            $ai->system($options['system']);
            unset($options['system']);
        }
        return $ai->with($options)->chat($prompt)->text();
    }

    /**
     * Register another provider (e.g. a local model) without touching the framework.
     *
     * @param class-string<ProviderInterface>|callable(array):ProviderInterface $factory
     */
    public static function extend(string $name, $factory): void
    {
        self::$providers[strtolower($name)] = $factory;
    }

    /* ----- Request options (fluent) ----- */

    /** @param string|list<array<string,mixed>> $system Plain text or content blocks (e.g. with cache_control) */
    public function system($system): self
    {
        $this->system = $system;
        return $this;
    }

    public function model(string $model): self
    {
        $this->options['model'] = $model;
        return $this;
    }

    public function maxTokens(int $maxTokens): self
    {
        $this->options['max_tokens'] = $maxTokens;
        return $this;
    }

    /** low | medium | high | xhigh | max */
    public function effort(string $effort): self
    {
        $this->options['output_config']['effort'] = $effort;
        return $this;
    }

    /** @param list<array<string,mixed>> $tools Tool definitions in the provider's format */
    public function tools(array $tools): self
    {
        $this->options['tools'] = $tools;
        return $this;
    }

    /** @param array<string,mixed> $options Any other request fields, merged as-is */
    public function with(array $options): self
    {
        $this->options = array_replace_recursive($this->options, $options);
        return $this;
    }

    /** @param list<array<string,mixed>> $messages Replace the conversation history */
    public function history(array $messages): self
    {
        $this->messages = array_values($messages);
        return $this;
    }

    public function reset(): self
    {
        $this->messages = [];
        return $this;
    }

    /* ----- Calls ----- */

    /**
     * Send a user message, wait for the full answer, and keep both in the history.
     *
     * @param string|list<array<string,mixed>> $content Text or content blocks (images, documents)
     */
    public function chat($content): Response
    {
        return $this->turn(['role' => 'user', 'content' => $content], null, false);
    }

    /**
     * Like chat(), but $onText receives text as it is generated. Use it for long answers
     * and anything shown live to a user.
     *
     * @param string|list<array<string,mixed>> $content
     * @param callable(string):void $onText
     */
    public function stream($content, callable $onText): Response
    {
        return $this->turn(['role' => 'user', 'content' => $content], $onText, true);
    }

    /**
     * Answer the tool calls from the last response and get the model's next reply.
     *
     * @param list<array{id:string,content:mixed,is_error?:bool}> $results
     */
    public function toolResults(array $results, ?callable $onText = null): Response
    {
        $blocks = [];
        foreach ($results as $result) {
            $content = $result['content'] ?? '';
            $blocks[] = array_filter([
                'type'        => 'tool_result',
                'tool_use_id' => (string) $result['id'],
                'content'     => is_string($content) || is_array($content) ? $content : json_encode($content, JSON_UNESCAPED_UNICODE),
                'is_error'    => !empty($result['is_error']) ? true : null,
            ], fn($v) => $v !== null);
        }
        return $this->turn(['role' => 'user', 'content' => $blocks], $onText, $onText !== null);
    }

    /**
     * Send a full request body without touching this instance's history.
     *
     * @param array<string,mixed> $payload
     */
    public function raw(array $payload, ?callable $onText = null): Response
    {
        return $onText !== null
            ? $this->provider->stream($payload, $onText)
            : $this->provider->send($payload);
    }

    /* ----- Accessors ----- */

    /** @return list<array<string,mixed>> */
    public function messages(): array
    {
        return $this->messages;
    }

    public function provider(): ProviderInterface
    {
        return $this->provider;
    }

    /* ----- Internals ----- */

    /** @param array<string,mixed> $message */
    private function turn(array $message, ?callable $onText, bool $streaming): Response
    {
        $messages = $this->messages;
        $messages[] = $message;

        $payload = $this->options;
        $payload['messages'] = $messages;
        if ($this->system !== null && $this->system !== '') {
            $payload['system'] = $this->system;
        }

        $response = $streaming
            ? $this->provider->stream($payload, $onText)
            : $this->provider->send($payload);

        // A refused turn is not kept: its empty assistant message would break the next request.
        if (!$response->isRefusal()) {
            $messages[] = $response->toMessage();
            $this->messages = $messages;
        }

        return $response;
    }

    /**
     * @param array<string,mixed> $config
     */
    private static function resolve(?string $name, array $config): ProviderInterface
    {
        if ($name === null) {
            $configured = function_exists('env') ? env('AI_PROVIDER') : getenv('AI_PROVIDER');
            $name = is_string($configured) && $configured !== '' ? $configured : 'claude';
        }

        $factory = self::$providers[strtolower($name)] ?? null;
        if ($factory === null) {
            throw new AIException(
                "Unknown AI provider '{$name}'. Available: " . implode(', ', array_keys(self::$providers)) . '.'
            );
        }

        $provider = is_string($factory) && class_exists($factory) ? new $factory($config) : $factory($config);
        if (!$provider instanceof ProviderInterface) {
            throw new AIException("AI provider '{$name}' must implement " . ProviderInterface::class . '.');
        }
        return $provider;
    }
}
