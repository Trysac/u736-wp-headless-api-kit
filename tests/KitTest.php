<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use Trysac\WpHeadlessApiKit\Endpoint;
use Trysac\WpHeadlessApiKit\Kit;
use Trysac\WpHeadlessApiKit\Param;
use Trysac\WpHeadlessApiKit\Permission;
use Trysac\WpHeadlessApiKit\Response;
use Trysac\WpHeadlessApiKit\Shape;

/**
 * Tests of the WordPress registration, with test doubles for the WordPress functions.
 *
 * @internal
 */
final class KitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    private static function endpoint(string $route, Permission $permission): Endpoint
    {
        return Endpoint::get($route, static fn(): array => ['id' => 1])
            ->withShape(Shape::of(['id' => 'int']))
            ->withPermission($permission)
            ->withParam(Param::int('per_page', 1, 50));
    }

    public function testRegisterCallsRegisterRestRouteOncePerEndpoint(): void
    {
        /** @var list<array{string, string, array{methods: string, args: array<string, array{validate_callback: callable, sanitize_callback: callable}>, permission_callback: callable, callback: callable}}> $calls */
        $calls = [];
        Functions\expect('register_rest_route')->twice()->andReturnUsing(static function (string $ns, string $route, array $args) use (&$calls): bool {
            $calls[] = [$ns, $route, $args];

            return true;
        });
        $kit = new Kit('site/v1');
        $kit->add(self::endpoint('/posts', Permission::open()))
            ->add(self::endpoint('/me', Permission::user(static fn(): bool => false))->paginated(2, 'test-secret-1234567890'));
        $kit->register();
        self::assertCount(2, $calls);
        self::assertSame('site/v1', $calls[0][0]);
        self::assertSame('/posts', $calls[0][1]);
        /** @var array{methods: string, args: array<string, array{validate_callback: callable, sanitize_callback: callable}>, permission_callback: callable, callback: callable} $a */
        $a = $calls[0][2];
        /** @var array{args: array<string, mixed>, permission_callback: callable} $b */
        $b = $calls[1][2];
        self::assertSame('GET', $a['methods']);
        self::assertArrayHasKey('per_page', $a['args']);
        self::assertArrayNotHasKey('cursor', $a['args']);
        self::assertArrayHasKey('cursor', $b['args']);
        self::assertTrue(($a['permission_callback'])());
        self::assertFalse(($b['permission_callback'])());
        self::assertTrue(($a['args']['per_page']['validate_callback'])());
        self::assertSame('x', ($a['args']['per_page']['sanitize_callback'])('x'));
        self::assertTrue(is_callable($a['callback']));
    }

    public function testAddRefusesAnEndpointWithoutPermission(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('permission is required for /posts');
        new Kit('site/v1')->add(Endpoint::get('/posts', static fn(): array => [])->withShape(Shape::of(['id' => 'int'])));
    }

    public function testNamespaceIsValidated(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Kit('bad namespace');
    }

    public function testNamespaceWithATrailingNewlineIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Kit("site/v1\n");
    }

    public function testCallbackAdaptsTheRequest(): void
    {
        $request = new class {
            /**
             * @return array<string, string>
             */
            public function get_params(): array
            {
                return ['per_page' => '10'];
            }

            public function get_header(string $name): null
            {
                return null;
            }
        };
        $callback = new Kit('site/v1')->callbackFor(self::endpoint('/posts', Permission::open()));
        $response = $callback($request);
        self::assertInstanceOf(Response::class, $response);
        self::assertSame('{"id":1}', $response->body);
        $etag = (string) $response->header('ETag');
        $conditional = new class ($etag) {
            public function __construct(private readonly string $etag) {}

            /**
             * @return array<string, string>
             */
            public function get_params(): array
            {
                return [];
            }

            public function get_header(string $name): string
            {
                return $this->etag;
            }
        };
        $again = $callback($conditional);
        self::assertInstanceOf(Response::class, $again);
        self::assertSame(304, $again->status);
        $bare = $callback(new class {});
        self::assertInstanceOf(Response::class, $bare);
        self::assertSame(200, $bare->status);
    }
}
