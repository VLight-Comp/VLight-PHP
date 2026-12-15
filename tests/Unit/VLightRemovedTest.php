<?php

declare(strict_types=1);

use VLight\Attribute\VLightRemoved;
use PHPUnit\Framework\TestCase;

class VLightRemovedTest extends TestCase
{
    public function testDeprecatedAttributeCanEmitWarning(): void
    {
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            if ($severity === E_USER_DEPRECATED) {
                $warnings[] = $message;
                return true;
            }

            return false;
        });

        try {
            $attribute = new VLightRemoved('Use VLight\\Attribute\\Route instead.');
            $attribute->warn();
        } finally {
            restore_error_handler();
        }

        $this->assertSame(['Use VLight\\Attribute\\Route instead.'], $warnings);
    }
}
