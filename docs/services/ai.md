# AI

`VLight\Utils\AI` talks to large language models with one API for three providers:

| Name | Provider |
|------|----------|
| `claude` (default) | Anthropic Claude |
| `openai` | OpenAI, and any OpenAI-compatible server (Azure OpenAI, Groq, DeepSeek, OpenRouter, Ollama, …) |
| `gemini` / `google` | Google Gemini |

It needs `ext-curl`.

## Setup

```ini
AI_PROVIDER=claude
ANTHROPIC_API_KEY=sk-ant-...
AI_MODEL=claude-opus-5-5
```

For the other providers, set `OPENAI_API_KEY` / `OPENAI_MODEL`, or `GEMINI_API_KEY` / `GEMINI_MODEL`. The full list of keys is in [Configuration](../getting-started/configuration.md#ai).

## One question

```php
use VLight\Utils\AI;

echo AI::ask('Summarize this paragraph: …');
echo AI::ask('Summarize this paragraph: …', ['provider' => 'gemini']);
echo AI::ask('Translate to French: Hello', ['system' => 'You are a translator.']);
```

## Choosing provider and model

```php
AI::make('openai')->model('gpt-4o')->chat('Hello');

// a local Ollama server, through the OpenAI-compatible API
AI::make('openai', ['base_url' => 'http://localhost:11434/v1', 'model' => 'llama3.2'])->chat('Hi');
```

The second argument of `make()` is the provider config (`api_key`, `model`, `base_url`, `timeout`, …), overriding `.env`.

## Conversations

An `AI` instance keeps the conversation history, so follow-up questions have context:

```php
$ai = AI::make()->system('You are a helpful support agent for an online shop.');

$ai->chat('Hi, my order is late.');
$reply = $ai->chat('What did I just tell you?');

echo $reply->text();
```

| Method | Description |
|--------|-------------|
| `system($text)` | System prompt (text, or content blocks). |
| `model($name)` | Model for this instance. |
| `maxTokens($n)` | Output limit. |
| `effort($level)` | `low`, `medium`, `high`, `xhigh` or `max` (providers that support it). |
| `with(array $options)` | Any other request fields. |
| `history(array $messages)` | Replace the history. |
| `messages()` | The current history. |
| `reset()` | Clear the history. |

Keep one provider per conversation: history can hold provider-specific data.

## Streaming

`stream()` works like `chat()`, but calls your function with each piece of text as it's generated. Use it for long answers and anything shown live:

```php
AI::make()->stream('Write a short poem about PHP', function (string $chunk) {
    echo htmlspecialchars($chunk);
    flush();
});
```

## The response

`chat()` and `stream()` return a `VLight\AI\Response`:

| Method | Description |
|--------|-------------|
| `text()` | The answer text. Casting the response to string gives the same. |
| `content()` | All content blocks. |
| `stopReason()` | Why the model stopped. |
| `isTruncated()` | Stopped at the token limit. |
| `isRefusal()` | The model declined. |
| `wantsTools()` / `toolUses()` | Tool calls requested (see below). |
| `usage()` | Token counts. |
| `id()`, `model()`, `raw()` | Metadata and the raw provider response. |

## Tool use

Describe tools, then answer the model's tool calls until it gives a final answer:

```php
$ai = AI::make()->tools([[
    'name'         => 'get_weather',
    'description'  => 'Get the current weather for a city',
    'input_schema' => [
        'type'       => 'object',
        'properties' => ['city' => ['type' => 'string']],
        'required'   => ['city'],
    ],
]]);

$res = $ai->chat('What is the weather in Hanoi?');

while ($res->wantsTools()) {
    $results = [];
    foreach ($res->toolUses() as $call) {
        $results[] = ['id' => $call['id'], 'content' => myWeather($call['input']['city'])];
    }
    $res = $ai->toolResults($results);
}

echo $res->text();
```

## Errors

```php
use VLight\AI\Exceptions\AIException;
use VLight\AI\Exceptions\BadResponseException;

try {
    echo AI::ask('Hello');
} catch (BadResponseException $e) {
    // the API answered with an error
    if ($e->isAuthError())    { /* check the API key */ }
    if ($e->isRateLimited())  { /* try again later */ }
    echo $e->getRequestId();
} catch (AIException $e) {
    // connection problems and other failures
}
```

Requests are retried on rate limits, server errors and connection errors (`AI_MAX_RETRIES`, default 2).

## Adding a provider

Implement `VLight\AI\Contracts\ProviderInterface` (`getName()`, `getApiKey()`, `getBaseUrl()`, `send()`, `stream()`), then register it:

```php
AI::extend('mymodel', MyProvider::class);
// or with a factory: AI::extend('mymodel', fn(array $config) => new MyProvider($config));

AI::make('mymodel')->chat('Hi');
```

## From the console

```bash
php vli ai:ask "Explain PSR-4 in one paragraph"
php vli claude:ask "…"
php vli ai:ask --provider=gemini "…"
php vli report:ai          # ask the AI how to fix a logged error
```

See [Built-in Commands](../cli/commands.md#reportai).
