<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trysac\WpHeadlessApiKit\InvalidParameterException;
use Trysac\WpHeadlessApiKit\Param;
use Trysac\WpHeadlessApiKit\Shape;

/**
 * Tests of parameters and shapes.
 *
 * @internal
 */
final class ParamShapeTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed}>
     */
    public static function badInts(): iterable
    {
        yield 'zero' => ['0'];

        yield 'above' => ['51'];

        yield 'text' => ['10abc'];

        yield 'float' => ['1.5'];

        yield 'empty' => [''];

        yield 'array' => [['1']];

        yield 'bool' => [true];

        yield 'huge' => ['99999999999999999999'];

        yield 'space' => [' 5'];

        yield 'trailing newline' => ["5\n"];

        yield 'leading zeros' => ['007'];
    }

    #[DataProvider('badInts')]
    public function testBadIntegers(mixed $raw): void
    {
        $this->expectException(InvalidParameterException::class);
        Param::int('per_page', 1, 50)->resolve(['per_page' => $raw]);
    }

    public function testIntegerConversionAndDefaults(): void
    {
        $param = Param::int('per_page', 1, 50, 20);
        self::assertSame(10, $param->resolve(['per_page' => '10']));
        self::assertSame(50, $param->resolve(['per_page' => 50]));
        self::assertSame(20, $param->resolve([]));
        self::assertSame('per_page', $param->name());
        self::assertSame('integer', $param->wpType());
    }

    public function testNegativeZeroIsRefusedAndNegativeNumbersAreAccepted(): void
    {
        $param = Param::int('offset', -5, 5);
        self::assertSame(-3, $param->resolve(['offset' => '-3']));
        self::assertSame(0, $param->resolve(['offset' => '0']));
        $this->expectException(InvalidParameterException::class);
        $param->resolve(['offset' => '-0']);
    }

    public function testNameWithATrailingNewlineIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Param::bool("flag\n");
    }

    public function testRequiredParameter(): void
    {
        try {
            Param::int('id', 1, 9, null, true)->resolve([]);
            self::fail('expected an exception');
        } catch (InvalidParameterException $e) {
            self::assertSame('id', $e->parameter());
            self::assertSame('invalid_parameter', $e->errorCode());
        }
    }

    public function testBooleans(): void
    {
        $param = Param::bool('flag');
        self::assertTrue($param->resolve(['flag' => 'true']));
        self::assertTrue($param->resolve(['flag' => 'TRUE']));
        self::assertTrue($param->resolve(['flag' => '1']));
        self::assertTrue($param->resolve(['flag' => 1]));
        self::assertTrue($param->resolve(['flag' => true]));
        self::assertFalse($param->resolve(['flag' => 'false']));
        self::assertFalse($param->resolve(['flag' => '0']));
        self::assertFalse($param->resolve(['flag' => 0]));
        self::assertNull($param->resolve([]));
        self::assertSame('boolean', $param->wpType());
        foreach (['yes', 2, [], 1.0] as $bad) {
            try {
                $param->resolve(['flag' => $bad]);
                self::fail('expected an exception');
            } catch (InvalidParameterException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testStrings(): void
    {
        $param = Param::string('order', 4, ['asc', 'desc'], 'asc');
        self::assertSame('desc', $param->resolve(['order' => 'desc']));
        self::assertSame('asc', $param->resolve([]));
        self::assertSame('string', $param->wpType());
        foreach (['up', 5, 'descending'] as $bad) {
            try {
                $param->resolve(['order' => $bad]);
                self::fail('expected an exception');
            } catch (InvalidParameterException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertSame('anything', Param::string('q')->resolve(['q' => 'anything']));
    }

    public function testDeclarationErrors(): void
    {
        foreach ([
            static fn(): Param => Param::int('1bad'),
            static fn(): Param => Param::int('a', 5, 1),
            static fn(): Param => Param::string('a', 0),
            static fn(): Param => Param::bool('a b'),
        ] as $make) {
            try {
                $make();
                self::fail('expected an exception');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testShapeKeepsDeclaredFieldsOnly(): void
    {
        $shape = Shape::of(['id' => 'int', 'name' => 'string', 'ok' => 'bool', 'score' => 'float', 'gone' => 'string']);
        $out = $shape->apply(['id' => '7', 'name' => 12, 'ok' => 1, 'score' => '1.5', 'post_password' => 'x']);
        self::assertSame(['id' => 7, 'name' => '12', 'ok' => true, 'score' => 1.5, 'gone' => null], $out);
    }

    public function testShapeErrors(): void
    {
        try {
            Shape::of([]);
            self::fail('expected an exception');
        } catch (\InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
        try {
            Shape::of(['a' => 'object']);
            self::fail('expected an exception');
        } catch (\InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
        $this->expectException(\UnexpectedValueException::class);
        Shape::of(['a' => 'string'])->apply(['a' => ['nested']]);
    }
}
