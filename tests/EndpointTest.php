<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit\Tests;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Trysac\WpHeadlessApiKit\CacheStore;
use Trysac\WpHeadlessApiKit\Endpoint;
use Trysac\WpHeadlessApiKit\Param;
use Trysac\WpHeadlessApiKit\Permission;
use Trysac\WpHeadlessApiKit\Shape;

/**
 * Tests of endpoint handling.
 *
 * @internal
 */
final class EndpointTest extends TestCase
{
    private const SECRET = 'aaaaaaaaaaaaaaaaaaaa';

    private static function shape(): Shape
    {
        return Shape::of(['id' => 'int', 'slug' => 'string', 'title' => 'string', 'updated_at' => 'string']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function post(): array
    {
        return ['id' => 1, 'slug' => 'hello', 'title' => 'Hello', 'updated_at' => '2024-01-01T00:00:00Z', 'post_password' => 'hunter2'];
    }

    private static function posts(): Endpoint
    {
        return Endpoint::get('/posts', static fn(): array => self::post())
            ->withShape(self::shape())
            ->withPermission(Permission::open());
    }

    public function testRefusesAnOutOfRangeParameter(): void
    {
        $endpoint = self::posts()->withParam(Param::int('per_page', 1, 50));
        $response = $endpoint->handle(['per_page' => '100']);
        self::assertSame(400, $response->status);
        self::assertSame('{"error":"invalid_parameter","parameter":"per_page"}', $response->body);
    }

    public function testConvertsValuesBeforeTheHandler(): void
    {
        $got = [];
        $endpoint = Endpoint::get('/posts', static function (array $p) use (&$got): array {
            $got = $p;

            return self::post();
        })->withShape(self::shape())->withPermission(Permission::open())
            ->withParam(Param::int('per_page', 1, 50))->withParam(Param::bool('flag'));
        $endpoint->handle(['per_page' => '10', 'flag' => 'true', 'unknown' => 'x']);
        self::assertSame(['flag' => true, 'per_page' => 10], $got);
    }

    public function testOutputHasOnlyDeclaredFields(): void
    {
        $response = self::posts()->handle([]);
        self::assertSame(200, $response->status);
        self::assertSame('{"id":1,"slug":"hello","title":"Hello","updated_at":"2024-01-01T00:00:00Z"}', $response->body);
        self::assertStringNotContainsString('post_password', $response->body);
    }

    public function testEtagAndConditionalRequests(): void
    {
        $endpoint = self::posts();
        $first = $endpoint->handle([]);
        $second = $endpoint->handle([]);
        $etag = $first->header('ETag');
        self::assertNotNull($etag);
        self::assertSame($etag, $second->header('etag'));
        $cached = $endpoint->handle([], ['If-None-Match' => $etag]);
        self::assertSame(304, $cached->status);
        self::assertSame('', $cached->body);
        self::assertSame(304, $endpoint->handle([], ['if-none-match' => 'W/' . $etag])->status);
        self::assertSame(304, $endpoint->handle([], ['If-None-Match' => '"zzz", ' . $etag])->status);
        self::assertSame(304, $endpoint->handle([], ['If-None-Match' => '*'])->status);
        self::assertSame(200, $endpoint->handle([], ['If-None-Match' => '"other"'])->status);
        self::assertSame('no-cache', $first->header('Cache-Control'));
    }

    #[TestDox('the cache expires with the clock')]
    public function testTheCacheExpiresWithTheClock(): void
    {
        // Test: the cache expires with the clock
        $now = 1000;
        $calls = new \stdClass();
        $calls->n = 0;
        $store = new CacheStore(10, static function () use (&$now): int {
            return $now;
        });
        $endpoint = Endpoint::get('/posts', static function () use ($calls): array {
            ++$calls->n;

            return self::post();
        })->withShape(self::shape())->withPermission(Permission::open())->withCache($store, 60);
        $first = $endpoint->handle([]);
        $now = 1030;
        $endpoint->handle([]);
        self::assertSame(1, $calls->n);
        self::assertSame('public, max-age=60', $first->header('Cache-Control'));
        $etag = (string) $first->header('ETag');
        self::assertSame(304, $endpoint->handle([], ['If-None-Match' => $etag])->status);
        $now = 1061;
        $endpoint->handle([]);
        self::assertSame(2, $calls->n);
    }

    public function testTheCacheKeyIgnoresParameterOrder(): void
    {
        $calls = new \stdClass();
        $calls->n = 0;
        $endpoint = Endpoint::get('/posts', static function () use ($calls): array {
            ++$calls->n;

            return self::post();
        })->withShape(self::shape())->withPermission(Permission::open())
            ->withParam(Param::int('a'))->withParam(Param::int('b'))
            ->withCache(new CacheStore(), 60);
        parse_str('a=1&b=2', $first);
        parse_str('b=2&a=1', $second);
        $endpoint->handle($first);
        $endpoint->handle($second);
        self::assertSame(1, $calls->n);
        $endpoint->handle(['a' => '2', 'b' => '2']);
        self::assertSame(2, $calls->n);
    }

    public function testAcceptanceLiterals(): void
    {
        parse_str('per_page=100', $query);
        $endpoint = self::posts()->withParam(Param::int('per_page', 1, 50))->withParam(Param::bool('flag'));
        self::assertSame(400, $endpoint->handle($query)->status);
        // "10" arrives as 10 and "true" as true.
        self::assertSame(10, Param::int('per_page', 1, 50)->resolve(['per_page' => '10']));
        self::assertTrue(Param::bool('flag')->resolve(['flag' => 'true']));
        $private = Endpoint::get('/me', static fn(): array => self::post())->withShape(self::shape())
            ->withPermission(Permission::user(static fn(): bool => true))->handle([]);
        self::assertSame('Cache-Control: private, no-store', 'Cache-Control: ' . $private->header('Cache-Control'));
    }

    public function testUserResponsesAreNeverCached(): void
    {
        $calls = 0;
        $endpoint = Endpoint::get('/me', static function () use (&$calls): array {
            ++$calls;

            return self::post();
        })->withShape(self::shape())->withPermission(Permission::user(static fn(): bool => true))
            ->withCache(new CacheStore(), 60);
        $one = $endpoint->handle([]);
        $endpoint->handle([]);
        self::assertSame(2, $calls);
        self::assertSame('private, no-store', $one->header('Cache-Control'));
        self::assertNull($one->header('ETag'));
        self::assertSame(200, $endpoint->handle([], ['If-None-Match' => '*'])->status);
    }

    public function testForbiddenUser(): void
    {
        $endpoint = Endpoint::get('/me', static fn(): array => self::post())->withShape(self::shape())
            ->withPermission(Permission::user(static fn(): bool => false));
        $response = $endpoint->handle([]);
        self::assertSame(403, $response->status);
        self::assertSame('{"error":"forbidden"}', $response->body);
        self::assertSame('private, no-store', $response->header('Cache-Control'));
    }

    public function testPagesUseAnOpaqueCursor(): void
    {
        $all = [];
        for ($i = 1; $i <= 5; ++$i) {
            $all[] = ['id' => $i, 'slug' => 's' . $i, 'title' => 'T' . $i, 'updated_at' => 'x'];
        }
        $endpoint = Endpoint::get('/posts', static fn(array $p, int $offset, int $limit): array => array_slice($all, $offset, $limit))
            ->withShape(self::shape())->withPermission(Permission::open())->paginated(2, self::SECRET);
        $seen = [];
        $sizes = [];
        $query = [];
        do {
            $response = $endpoint->handle($query);
            self::assertSame(200, $response->status);
            /** @var array{items: list<array{id: int}>, next_cursor: ?string} $data */
            $data = json_decode($response->body, true);
            $sizes[] = count($data['items']);
            foreach ($data['items'] as $item) {
                $seen[] = $item['id'];
            }
            $next = $data['next_cursor'];
            $query = ['cursor' => $next];
        } while (null !== $next);
        self::assertSame([2, 2, 1], $sizes);
        self::assertSame([1, 2, 3, 4, 5], $seen);
    }

    public function testCachedCursorPagesAnswerConditionalRequests(): void
    {
        $all = [];
        for ($i = 1; $i <= 3; ++$i) {
            $all[] = ['id' => $i, 'slug' => 's' . $i, 'title' => 'T' . $i, 'updated_at' => 'x'];
        }
        $calls = new \stdClass();
        $calls->n = 0;
        $endpoint = Endpoint::get('/posts', static function (array $p, int $offset, int $limit) use ($all, $calls): array {
            ++$calls->n;

            return array_slice($all, $offset, $limit);
        })->withShape(self::shape())->withPermission(Permission::open())
            ->paginated(2, self::SECRET)->withCache(new CacheStore(), 60);
        $one = $endpoint->handle([]);
        $endpoint->handle([]);
        self::assertSame(1, $calls->n);
        $etag = (string) $one->header('ETag');
        $hit = $endpoint->handle([], ['If-None-Match' => $etag]);
        self::assertSame(304, $hit->status);
        self::assertSame('', $hit->body);
        self::assertSame(1, $calls->n);
        /** @var array{next_cursor: string} $data */
        $data = json_decode($one->body, true);
        $two = $endpoint->handle(['cursor' => $data['next_cursor']]);
        self::assertSame(2, $calls->n);
        self::assertNotSame($etag, $two->header('ETag'));
        self::assertSame(200, $endpoint->handle(['cursor' => $data['next_cursor']], ['If-None-Match' => $etag])->status);
    }

    public function testAChangedCursorIsRefused(): void
    {
        $endpoint = Endpoint::get('/posts', static fn(): array => [])->withShape(self::shape())
            ->withPermission(Permission::open())->paginated(2, self::SECRET);
        foreach (['garbage!!', '', 'MS5hYmM', \Trysac\WpHeadlessApiKit\Cursor::encode(2, 'another-secret-1234567')] as $cursor) {
            $response = $endpoint->handle(['cursor' => $cursor]);
            self::assertSame(400, $response->status);
            self::assertSame('{"error":"invalid_cursor"}', $response->body);
        }
        self::assertSame(400, $endpoint->handle(['cursor' => ['x']])->status);
    }

    public function testAnEndpointMustDeclareItsPermission(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('permission is required for /posts');
        Endpoint::get('/posts', static fn(): array => [])->withShape(self::shape())->handle([]);
    }

    public function testAnEndpointMustDeclareItsShape(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('shape is required for /posts');
        Endpoint::get('/posts', static fn(): array => [])->withPermission(Permission::open())->handle([]);
    }

    public function testAHandlerThatThrowsGivesAGeneric500(): void
    {
        $endpoint = Endpoint::get('/posts', static function (): array {
            throw new \RuntimeException('database password leaked');
        })->withShape(self::shape())->withPermission(Permission::open());
        $response = $endpoint->handle([]);
        self::assertSame(500, $response->status);
        self::assertSame('{"error":"internal_error"}', $response->body);
        self::assertStringNotContainsString('leaked', $response->body);
    }

    public function testABadHandlerResultGives500(): void
    {
        $endpoint = Endpoint::get('/posts', static fn(): string => 'x')->withShape(self::shape())->withPermission(Permission::open());
        self::assertSame(500, $endpoint->handle([])->status);
        $paged = Endpoint::get('/posts', static fn(): array => ['x'])->withShape(self::shape())
            ->withPermission(Permission::open())->paginated(2, self::SECRET);
        self::assertSame(500, $paged->handle([])->status);
    }

    public function testRejectsBadConfiguration(): void
    {
        foreach ([
            static fn(): Endpoint => Endpoint::get('posts', static fn(): array => []),
            static fn(): Endpoint => self::posts()->withCache(new CacheStore(), 0),
            static fn(): Endpoint => self::posts()->paginated(0, self::SECRET),
            static fn(): Endpoint => self::posts()->paginated(101, self::SECRET),
            static fn(): Endpoint => self::posts()->paginated(2, 'short'),
        ] as $make) {
            try {
                $make();
                self::fail('expected an exception');
            } catch (\InvalidArgumentException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testAccessors(): void
    {
        $endpoint = self::posts()->withParam(Param::int('a'));
        self::assertSame('/posts', $endpoint->route());
        self::assertCount(1, $endpoint->params());
        self::assertFalse($endpoint->isPaginated());
        self::assertTrue($endpoint->permission()->isOpen());
        $endpoint->assertComplete();
    }
}
