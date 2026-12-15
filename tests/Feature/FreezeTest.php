<?php

declare(strict_types=1);

use App\Model\Model;
use Datahihi1\TinyEnv\TinyEnv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VLight\Database\Exception\FrozenModelException;
use VLight\Database\Traits\Freeze;

class FreezeTest extends TestCase
{
    private array $previous = [];

    protected function setUp(): void
    {
        if (!defined('ROOT_DIR')) {
            define('ROOT_DIR', dirname(__DIR__, 2) . DIRECTORY_SEPARATOR);
        }
        foreach (['DB_DRIVER', 'DB_DESIGN', 'DB_NAME'] as $key) {
            $this->previous[$key] = TinyEnv::env($key);
        }
        TinyEnv::setCache('DB_DRIVER', 'pdo_sqlite');
        TinyEnv::setCache('DB_NAME', ':memory:');
    }

    protected function tearDown(): void
    {
        foreach ($this->previous as $key => $value) {
            $value === null ? TinyEnv::clearCache($key) : TinyEnv::setCache($key, $value);
        }
    }

    private function makePost(string $design): Model
    {
        TinyEnv::setCache('DB_DESIGN', $design);

        $post = new class extends Model {
            use Freeze;
            protected $table = 'posts';
        };
        $post->getAdapter()->query('CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT)');
        $post->getAdapter()->query("INSERT INTO posts (title) VALUES ('Hello')");

        return $post;
    }

    public function testFreezeStateToggles(): void
    {
        $post = $this->makePost('builder');

        $this->assertFalse($post->isFrozen());
        $this->assertSame($post, $post->freeze());
        $this->assertTrue($post->isFrozen());
        $this->assertSame($post, $post->unfreeze());
        $this->assertFalse($post->isFrozen());
    }

    public function testBuilderReadsWorkWhileFrozen(): void
    {
        $post = $this->makePost('builder')->freeze();

        $this->assertCount(1, $post->select()->fetchAll());
        $this->assertSame('Hello', $post->where('id', 1)->first()['title']);
    }

    public function testBuilderChainedUpdateThrowsWhileFrozen(): void
    {
        $post = $this->makePost('builder')->freeze();

        $this->expectException(FrozenModelException::class);
        $post->where('id', 1)->update(['title' => 'Changed']);
    }

    /** @dataProvider builderWrites (PHPUnit 9) */
    #[DataProvider('builderWrites')]
    public function testBuilderWritesThrowWhileFrozen(string $method, array $args): void
    {
        $post = $this->makePost('builder')->freeze();

        $this->expectException(FrozenModelException::class);
        $post->$method(...$args);
    }

    public static function builderWrites(): array
    {
        return [
            'insert'     => ['insert', [['title' => 'New']]],
            'update'     => ['update', [['title' => 'New']]],
            'delete'     => ['delete', []],
            'softDelete' => ['softDelete', []],
        ];
    }

    /** @dataProvider mapperWrites (PHPUnit 9) */
    #[DataProvider('mapperWrites')]
    public function testMapperWritesThrowWhileFrozen(string $method, array $args): void
    {
        $post = $this->makePost('mapper')->freeze();

        $this->expectException(FrozenModelException::class);
        $post->$method(...$args);
    }

    public static function mapperWrites(): array
    {
        return [
            'create'      => ['create', [['title' => 'New']]],
            'update'      => ['update', [1, ['title' => 'New']]],
            'delete'      => ['delete', [1]],
            'insertGetId' => ['insertGetId', [['title' => 'New']]],
        ];
    }

    public function testMapperReadsWorkWhileFrozen(): void
    {
        $post = $this->makePost('mapper')->freeze();

        $this->assertCount(1, $post->all());
        $this->assertSame('Hello', $post->find(1)['title']);
    }

    public function testWritesWorkAfterUnfreeze(): void
    {
        $post = $this->makePost('builder')->freeze()->unfreeze();

        $post->where('id', 1)->update(['title' => 'Changed'])->execute();

        // Read back with a raw query: the builder keeps where() clauses between queries.
        $adapter = $post->getAdapter();
        $row = $adapter->fetch($adapter->query('SELECT title FROM posts WHERE id = 1'));
        $this->assertSame('Changed', $row['title']);
    }

    public function testRecordIsUnchangedAfterRefusedWrite(): void
    {
        $post = $this->makePost('mapper')->freeze();

        try {
            $post->update(1, ['title' => 'Changed']);
        } catch (FrozenModelException $e) {
            $this->assertStringContainsString('"update"', $e->getMessage());
        }

        $this->assertSame('Hello', $post->find(1)['title']);
    }
}
