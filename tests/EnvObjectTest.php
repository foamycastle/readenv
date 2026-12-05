<?php

declare(strict_types=1);

namespace Foamycastle\Readenv\Tests;

use Foamycastle\Readenv\EnvObject;
use Foamycastle\Readenv\EnvObjectInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EnvObject::class)]
final class EnvObjectTest extends TestCase
{
    public function testImplementsInterface(): void
    {
        self::assertInstanceOf(EnvObjectInterface::class, new EnvObject([]));
    }

    public function testEmptySetReturnsEmptyString(): void
    {
        self::assertSame('', (new EnvObject([]))->get('anything'));
    }

    public function testMissingKeyReturnsEmptyString(): void
    {
        $env = new EnvObject(['FOO' => 'bar']);

        self::assertSame('', $env->get('BAZ'));
        self::assertSame('', $env->get(''));
    }

    public function testDefinedEmptyValueReturnsEmptyString(): void
    {
        self::assertSame('', (new EnvObject(['FOO' => '']))->get('FOO'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function caseVariants(): iterable
    {
        yield 'upper' => ['API_KEY'];
        yield 'lower' => ['api_key'];
        yield 'mixed' => ['Api_Key'];
        yield 'dot lower' => ['api.key'];
        yield 'dot upper' => ['API.KEY'];
        yield 'dot mixed' => ['aPi.KeY'];
    }

    #[DataProvider('caseVariants')]
    public function testLookupIsCaseInsensitiveAndAcceptsDots(string $lookup): void
    {
        $env = new EnvObject(['API_KEY' => 'secret']);

        self::assertSame('secret', $env->get($lookup));
    }

    public function testKeysStoredInAnyCaseAreFound(): void
    {
        $env = new EnvObject(['lower_key' => 'a', 'UPPER_KEY' => 'b', 'Mixed_Key' => 'c']);

        self::assertSame('a', $env->get('LOWER_KEY'));
        self::assertSame('b', $env->get('upper_key'));
        self::assertSame('c', $env->get('mixed.key'));
    }

    public function testDotFallbackReplacesEveryUnderscore(): void
    {
        $env = new EnvObject(['DB_MAIN_HOST_NAME' => 'localhost']);

        self::assertSame('localhost', $env->get('db.main.host.name'));
        self::assertSame('', $env->get('db.main_host.name'), 'mixed separators do not match');
    }

    public function testDotFallbackIsOneWay(): void
    {
        $env = new EnvObject(['API.KEY' => 'dotted']);

        self::assertSame('dotted', $env->get('api.key'), 'exact dotted key still matches');
        self::assertSame('', $env->get('api_key'), 'underscore lookup does not find a dotted key');
    }

    public function testExactMatchWinsOverDotFallback(): void
    {
        $env = new EnvObject(['A_B' => 'underscore', 'A.B' => 'dot']);

        self::assertSame('dot', $env->get('a.b'));
        self::assertSame('underscore', $env->get('a_b'));
    }

    public function testDotFallbackReturnsFirstMatchingKey(): void
    {
        // 'a_b.c' and 'a.b_c' both map to 'a.b.c'; the first one in insertion order wins
        $env = new EnvObject(['a_b.c' => 'first', 'a.b_c' => 'second']);

        self::assertSame('first', $env->get('a.b.c'));
    }

    public function testKeysDifferingOnlyByCaseKeepTheLastValue(): void
    {
        $env = new EnvObject(['KEY' => 'first', 'key' => 'second']);

        self::assertSame('second', $env->get('KEY'));
    }

    public function testValuesAreReturnedVerbatim(): void
    {
        $value = "  Mixed CASE \\ value\nwith newline  ";
        $env = new EnvObject(['K' => $value]);

        self::assertSame($value, $env->get('k'));
    }

    public function testLookupDoesNotTrimTheKey(): void
    {
        $env = new EnvObject(['FOO' => 'bar']);

        self::assertSame('', $env->get(' FOO '));
    }
}
