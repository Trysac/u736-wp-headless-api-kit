<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trysac\WpHeadlessApiKit\CacheStore;
use Trysac\WpHeadlessApiKit\Cursor;
use Trysac\WpHeadlessApiKit\InvalidCursorException;
use Trysac\WpHeadlessApiKit\Permission;
use Trysac\WpHeadlessApiKit\Response;

/**
 * Tests of cursors, the cache store and permissions.
 *
 * @internal
 */
final class CursorCacheTest extends TestCase
{
    private const SECRET = 'aaaaaaaaaaaaaaaaaaaa';

    /**
     * @return iterable<string, array{int}>
     */
    public static function offsets(): iterable
    {
        mt_srand(42);
        yield 'zero' => [0];

        for ($i = 0; $i < 25; ++$i) {
            yield 'offset ' . $i => [mt_rand(0, 999999999)];
        }
    }

    #[DataProvider('offsets')]
    public function testCursorRoundTrip(int $offset): void
    {
        $cursor = Cursor::encode($offset, self::SECRET);
        self::assertSame($offset, Cursor::decode($cursor, self::SECRET));
        $this->expectException(InvalidCursorException::class);
        Cursor::decode($cursor, 'another-secret-1234567');
    }

    public function testCursorErrors(): void
    {
        foreach (['', str_repeat('a', 201), 'a=b', 'AAAA', base64_encode('12.zzzzzzzzzzzzzzzz')] as $bad) {
            try {
                Cursor::decode($bad, self::SECRET);
                self::fail('expected an exception');
            } catch (InvalidCursorException $e) {
                self::assertSame('invalid_cursor', $e->errorCode());
            }
        }
        self::assertSame(0, Cursor::decode(Cursor::encode(-5, self::SECRET), self::SECRET));
    }

    public function testCacheStoreEvictsOldestEntries(): void
    {
        $store = new CacheStore(2, static fn(): int => 10);
        $response = new Response(200, 'x');
        $store->set('a', $response, 5);
        $store->set('b', $response, 5);
        $store->set('c', $response, 5);
        self::assertSame(2, $store->count());
        self::assertNull($store->get('a'));
        self::assertSame($response, $store->get('c'));
        self::assertNull($store->get('missing'));
    }

    public function testCacheStoreExpiresAndDefaultClock(): void
    {
        $now = 0;
        $store = new CacheStore(2, static function () use (&$now): int {
            return $now;
        });
        $store->set('a', new Response(200, 'x'), 5);
        $now = 5;
        self::assertNotNull($store->get('a'));
        $now = 6;
        self::assertNull($store->get('a'));
        self::assertSame(0, $store->count());
        $real = new CacheStore();
        $real->set('k', new Response(200, 'x'), 60);
        self::assertNotNull($real->get('k'));
    }

    public function testCacheStoreRejectsBadArguments(): void
    {
        foreach ([
            static fn(): CacheStore => new CacheStore(0),
            static function (): void {
                new CacheStore()->set('a', new Response(200, ''), 0);
            },
        ] as $run) {
            try {
                $run();
                self::fail('expected an exception');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testPermission(): void
    {
        self::assertTrue(Permission::open()->isOpen());
        self::assertTrue(Permission::open()->allows());
        self::assertFalse(Permission::user(static fn(): bool => false)->allows());
        self::assertFalse(Permission::user(static fn(): bool => true)->isOpen());
    }

    public function testResponseHeaderLookup(): void
    {
        $response = new Response(200, '', ['ETag' => 'v']);
        self::assertSame('v', $response->header('etag'));
        self::assertNull($response->header('X-Missing'));
    }
}
