<?php

namespace VLight\AI;

use function is_array;

/**
 * A completed model response, normalised to an array message.
 *
 * Fields are read by name so new fields the API adds are kept in raw()
 * without breaking anything.
 */
class Response
{
    /**
     * @param array<string,mixed> $message Decoded message object from the provider
     */
    public function __construct(private array $message)
    {
    }

    /** All text blocks joined together (thinking and tool blocks are skipped). */
    public function text(): string
    {
        $out = '';
        foreach ($this->content() as $block) {
            if (($block['type'] ?? null) === 'text') {
                $out .= (string) ($block['text'] ?? '');
            }
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function content(): array
    {
        $content = $this->message['content'] ?? [];
        return is_array($content) ? array_values($content) : [];
    }

    /**
     * Tool calls the model asked for.
     * @return list<array{id:string,name:string,input:array}>
     */
    public function toolUses(): array
    {
        $calls = [];
        foreach ($this->content() as $block) {
            if (($block['type'] ?? null) === 'tool_use') {
                $calls[] = [
                    'id'    => (string) ($block['id'] ?? ''),
                    'name'  => (string) ($block['name'] ?? ''),
                    'input' => is_array($block['input'] ?? null) ? $block['input'] : [],
                ];
            }
        }
        return $calls;
    }

    public function id(): ?string
    {
        return $this->message['id'] ?? null;
    }

    /** The model that produced the message (may differ from the request when a fallback ran). */
    public function model(): ?string
    {
        return $this->message['model'] ?? null;
    }

    /** end_turn | max_tokens | stop_sequence | tool_use | pause_turn | refusal | ... */
    public function stopReason(): ?string
    {
        return $this->message['stop_reason'] ?? null;
    }

    public function isRefusal(): bool
    {
        return $this->stopReason() === 'refusal';
    }

    /** True when the output was cut off by max_tokens. */
    public function isTruncated(): bool
    {
        return $this->stopReason() === 'max_tokens';
    }

    public function wantsTools(): bool
    {
        return $this->stopReason() === 'tool_use';
    }

    /**
     * Only set when stop_reason is "refusal": ['type' => 'refusal', 'category' => ?, 'explanation' => ?].
     * @return array<string,mixed>|null
     */
    public function stopDetails(): ?array
    {
        $details = $this->message['stop_details'] ?? null;
        return is_array($details) ? $details : null;
    }

    /** @return array<string,mixed> input_tokens, output_tokens, cache_read_input_tokens, ... */
    public function usage(): array
    {
        $usage = $this->message['usage'] ?? [];
        return is_array($usage) ? $usage : [];
    }

    /**
     * The assistant turn to append to the conversation for the next request.
     * Keeps every block (thinking included) unchanged, as the API requires.
     * @return array{role:string,content:array}
     */
    public function toMessage(): array
    {
        return ['role' => 'assistant', 'content' => $this->content()];
    }

    /** @return array<string,mixed> */
    public function raw(): array
    {
        return $this->message;
    }

    public function __toString(): string
    {
        return $this->text();
    }
}
