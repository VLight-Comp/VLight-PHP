<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use VLight\AI\Contracts\ProviderInterface;
use VLight\AI\Exceptions\AIException;
use VLight\AI\Response;
use VLight\Application\AI;

/**
 * Facade behaviour with a fake provider: no network calls.
 */
class AITest extends TestCase
{
    private function fakeProvider(array $replies): ProviderInterface
    {
        return new class($replies) implements ProviderInterface {
            /** @var list<array> */
            public array $payloads = [];

            public function __construct(private array $replies)
            {
            }

            public function getName(): string { return 'fake'; }
            public function getApiKey(): string { return ''; }
            public function getBaseUrl(): string { return ''; }

            public function send(array $payload): Response
            {
                $this->payloads[] = $payload;
                return new Response(array_shift($this->replies));
            }

            public function stream(array $payload, ?callable $onText = null): Response
            {
                $response = $this->send($payload);
                if ($onText !== null) {
                    $onText($response->text());
                }
                return $response;
            }
        };
    }

    private static function reply(string $text, string $stop = 'end_turn'): array
    {
        return ['role' => 'assistant', 'content' => [['type' => 'text', 'text' => $text]], 'stop_reason' => $stop];
    }

    public function testChatKeepsConversationHistory(): void
    {
        $provider = $this->fakeProvider([self::reply('Chào bạn'), self::reply('Bạn vừa chào')]);
        $ai = AI::make($provider)->system('Trợ lý')->effort('low');

        $this->assertSame('Chào bạn', $ai->chat('Xin chào')->text());
        $this->assertSame('Bạn vừa chào', $ai->chat('Tôi vừa nói gì?')->text());

        $second = $provider->payloads[1];
        $this->assertSame('Trợ lý', $second['system']);
        $this->assertSame('low', $second['output_config']['effort']);
        $this->assertSame(['user', 'assistant', 'user'], array_column($second['messages'], 'role'));
        $this->assertCount(4, $ai->messages());
    }

    public function testRefusedTurnIsNotKept(): void
    {
        $provider = $this->fakeProvider([
            ['role' => 'assistant', 'content' => [], 'stop_reason' => 'refusal', 'stop_details' => ['type' => 'refusal', 'category' => null]],
        ]);
        $ai = AI::make($provider);

        $response = $ai->chat('...');

        $this->assertTrue($response->isRefusal());
        $this->assertSame([], $ai->messages());
    }

    public function testToolResultsAreSentAsOneUserTurn(): void
    {
        $toolCall = [
            'role' => 'assistant',
            'content' => [['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'get_weather', 'input' => ['city' => 'Huế']]],
            'stop_reason' => 'tool_use',
        ];
        $provider = $this->fakeProvider([$toolCall, self::reply('Huế 30°C')]);
        $ai = AI::make($provider);

        $first = $ai->chat('Thời tiết Huế?');
        $this->assertTrue($first->wantsTools());
        $this->assertSame([['id' => 'toolu_1', 'name' => 'get_weather', 'input' => ['city' => 'Huế']]], $first->toolUses());

        $final = $ai->toolResults([
            ['id' => 'toolu_1', 'content' => '30°C'],
            ['id' => 'toolu_2', 'content' => 'timeout', 'is_error' => true],
        ]);

        $last = end($provider->payloads[1]['messages']);
        $this->assertSame('user', $last['role']);
        $this->assertSame(['type' => 'tool_result', 'tool_use_id' => 'toolu_1', 'content' => '30°C'], $last['content'][0]);
        $this->assertTrue($last['content'][1]['is_error']);
        $this->assertSame('Huế 30°C', $final->text());
    }

    public function testStreamPassesTextToCallback(): void
    {
        $chunks = [];
        $response = AI::make($this->fakeProvider([self::reply('xin chào')]))
            ->stream('hi', function (string $chunk) use (&$chunks): void {
                $chunks[] = $chunk;
            });

        $this->assertSame(['xin chào'], $chunks);
        $this->assertSame('xin chào', (string) $response);
    }

    public function testUnknownProviderIsRejected(): void
    {
        $this->expectException(AIException::class);
        AI::make('does-not-exist');
    }

    public function testCustomProviderCanBeRegistered(): void
    {
        $fake = $this->fakeProvider([self::reply('ok')]);
        AI::extend('fake', fn (array $config) => $fake);

        $this->assertSame('ok', AI::make('fake')->chat('ping')->text());
    }
}
