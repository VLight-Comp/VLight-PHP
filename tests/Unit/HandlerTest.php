<?php

declare(strict_types=1);

use VLight\Reports\Handler;
use PHPUnit\Framework\TestCase;

class HandlerTest extends TestCase
{
    public function testMemoryExhaustionMessageIsNormalized(): void
    {
        $handler = new Handler();
        $callFormat = \Closure::bind(
            fn (string $message) => $this->formatMemoryExhaustionMessage($message),
            $handler,
            Handler::class
        );

        $message = 'Allowed memory size of 16777216 bytes exhausted (tried to allocate 9437216 bytes)';

        $this->assertSame(
            'VLight detected a memory exhaustion error (9MB is required, but 16MB memory limit has been reached.). Application stopped.',
            $callFormat($message)
        );
    }

    public function testParseErrorMessageIsNormalized(): void
    {
        $handler = new Handler();
        $callFormat = \Closure::bind(
            fn (string $message) => $this->formatParseErrorMessage($message),
            $handler,
            Handler::class
        );

        $message = 'Parse error: syntax error, unexpected end of file';

        $this->assertSame(
            'VLight detected a parse error (syntax error, unexpected end of file). Application stopped.',
            $callFormat($message)
        );
    }
}
