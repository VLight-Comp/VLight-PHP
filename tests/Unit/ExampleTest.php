<?php

declare(strict_types=1);

use Datahihi1\TinyEnv\TinyEnv;
use VLight\Application\DB;
use VLight\Database\Mapper\SqliteMapper;
use PHPUnit\Framework\TestCase;

class ExampleTest extends TestCase
{
    public function testExample()
    {
        $this->assertTrue(true);
    }

    public function testAnotherExample()
    {
        $this->assertEquals(2, 1 + 1);
    }

    public function testDbMapperTableKeepsMapperDesign(): void
    {
        if (!defined('ROOT_DIR')) {
            define('ROOT_DIR', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
        }

        $previousDriver = TinyEnv::env('DB_DRIVER');
        $previousDesign = TinyEnv::env('DB_DESIGN');
        $previousName = TinyEnv::env('DB_NAME');

        TinyEnv::setCache('DB_DRIVER', 'sqlite3');
        TinyEnv::setCache('DB_DESIGN', 'builder');
        TinyEnv::setCache('DB_NAME', 'demo');

        try {
            $db = DB::mapper()->table('users');
            $readMapper = \Closure::bind(fn () => $this->mapper, $db, DB::class);
            $this->assertInstanceOf(SqliteMapper::class, $readMapper());
        } finally {
            if ($previousDriver === null) {
                TinyEnv::clearCache('DB_DRIVER');
            } else {
                TinyEnv::setCache('DB_DRIVER', $previousDriver);
            }

            if ($previousDesign === null) {
                TinyEnv::clearCache('DB_DESIGN');
            } else {
                TinyEnv::setCache('DB_DESIGN', $previousDesign);
            }

            if ($previousName === null) {
                TinyEnv::clearCache('DB_NAME');
            } else {
                TinyEnv::setCache('DB_NAME', $previousName);
            }
        }
    }

    public function testMailDoesNotForceTlsWhenEncryptionIsExplicitlyBlank(): void
    {
        if (!defined('ROOT_DIR')) {
            define('ROOT_DIR', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
        }

        $previousMailHost = TinyEnv::env('MAIL_HOST');
        $previousMailPort = TinyEnv::env('MAIL_PORT');
        $previousMailEncryption = TinyEnv::env('MAIL_ENCRYPTION');
        $previousMailAuth = TinyEnv::env('MAIL_AUTH');

        TinyEnv::setCache('MAIL_HOST', '127.0.0.1');
        TinyEnv::setCache('MAIL_PORT', '1025');
        TinyEnv::setCache('MAIL_ENCRYPTION', '');
        TinyEnv::setCache('MAIL_AUTH', 'false');

        try {
            $mail = new VLight\Application\Mail();
            $readEncryption = \Closure::bind(fn () => $this->smtp_encryption, $mail, VLight\Application\Mail::class);
            $this->assertSame('', $readEncryption());
        } finally {
            if ($previousMailHost === null) {
                TinyEnv::clearCache('MAIL_HOST');
            } else {
                TinyEnv::setCache('MAIL_HOST', $previousMailHost);
            }

            if ($previousMailPort === null) {
                TinyEnv::clearCache('MAIL_PORT');
            } else {
                TinyEnv::setCache('MAIL_PORT', $previousMailPort);
            }

            if ($previousMailEncryption === null) {
                TinyEnv::clearCache('MAIL_ENCRYPTION');
            } else {
                TinyEnv::setCache('MAIL_ENCRYPTION', $previousMailEncryption);
            }

            if ($previousMailAuth === null) {
                TinyEnv::clearCache('MAIL_AUTH');
            } else {
                TinyEnv::setCache('MAIL_AUTH', $previousMailAuth);
            }
        }
    }

    public function testMailSupportsNoTlsAndStartTlsModes(): void
    {
        if (!defined('ROOT_DIR')) {
            define('ROOT_DIR', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
        }

        $previousMailEncryption = TinyEnv::env('MAIL_ENCRYPTION');

        try {
            TinyEnv::setCache('MAIL_ENCRYPTION', 'none');
            $mailWithoutTls = new VLight\Application\Mail();
            $readEncryptionWithoutTls = \Closure::bind(fn () => $this->smtp_encryption, $mailWithoutTls, VLight\Application\Mail::class);
            $this->assertSame('none', $readEncryptionWithoutTls());
            $shouldUseStartTlsWithoutTls = \Closure::bind(fn () => $this->shouldUseStartTls(), $mailWithoutTls, VLight\Application\Mail::class);
            $this->assertFalse($shouldUseStartTlsWithoutTls());

            TinyEnv::setCache('MAIL_ENCRYPTION', 'starttls');
            $mailWithStartTls = new VLight\Application\Mail();
            $readEncryptionWithStartTls = \Closure::bind(fn () => $this->smtp_encryption, $mailWithStartTls, VLight\Application\Mail::class);
            $this->assertSame('starttls', $readEncryptionWithStartTls());
            $shouldUseStartTls = \Closure::bind(fn () => $this->shouldUseStartTls(), $mailWithStartTls, VLight\Application\Mail::class);
            $this->assertTrue($shouldUseStartTls());
        } finally {
            if ($previousMailEncryption === null) {
                TinyEnv::clearCache('MAIL_ENCRYPTION');
            } else {
                TinyEnv::setCache('MAIL_ENCRYPTION', $previousMailEncryption);
            }
        }
    }
}
