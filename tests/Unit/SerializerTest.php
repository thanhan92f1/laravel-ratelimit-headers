<?php

namespace LaravelRateLimitHeaders\Tests\Unit;

use LaravelRateLimitHeaders\StructuredFields\ByteSequence;
use LaravelRateLimitHeaders\StructuredFields\InnerList;
use LaravelRateLimitHeaders\StructuredFields\Item;
use LaravelRateLimitHeaders\StructuredFields\SerializationException;
use LaravelRateLimitHeaders\StructuredFields\Serializer;
use LaravelRateLimitHeaders\StructuredFields\Token;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SerializerTest extends TestCase
{
    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function bareItems(): array
    {
        return [
            'zero' => [0, '0'],
            'positive integer' => [42, '42'],
            'negative integer' => [-42, '-42'],
            'largest integer' => [999_999_999_999_999, '999999999999999'],
            'smallest integer' => [-999_999_999_999_999, '-999999999999999'],
            'decimal' => [1.5, '1.5'],
            'whole decimal keeps one digit' => [1.0, '1.0'],
            'decimal rounded to three digits' => [123.456789, '123.457'],
            'negative decimal' => [-0.25, '-0.25'],
            'negative zero decimal' => [-0.0001, '0.0'],
            'largest decimal' => [999_999_999_999.999, '999999999999.999'],
            'string' => ['hello', '"hello"'],
            'empty string' => ['', '""'],
            'string with escapes' => ['say "hi" \\o/', '"say \\"hi\\" \\\\o/"'],
            'true' => [true, '?1'],
            'false' => [false, '?0'],
            'token' => [new Token('foo123/456'), 'foo123/456'],
            'star token' => [new Token('*foo'), '*foo'],
            'byte sequence' => [new ByteSequence('hello'), ':aGVsbG8=:'],
            'empty byte sequence' => [new ByteSequence(''), '::'],
        ];
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidBareItems(): array
    {
        return [
            'integer too large' => [1_000_000_000_000_000],
            'integer too small' => [-1_000_000_000_000_000],
            'decimal too large' => [1_000_000_000_000.0],
            'not a number' => [NAN],
            'infinity' => [INF],
            'non-ASCII string' => ["caf\u{e9}"],
            'control character' => ["tab\there"],
            'DEL character' => ["\x7F"],
            'null' => [null],
            'array' => [[1]],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidTokens(): array
    {
        return [
            'empty' => [''],
            'leading digit' => ['1foo'],
            'space' => ['foo bar'],
            'comma' => ['a,b'],
            'quote' => ['"a"'],
            'non-ASCII' => ["f\u{f6}o"],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidKeys(): array
    {
        return [
            'empty' => [''],
            'upper case' => ['A'],
            'leading digit' => ['1a'],
            'space' => ['a b'],
            'leading dash' => ['-a'],
        ];
    }

    #[DataProvider('bareItems')]
    public function test_serializes_bare_items(mixed $value, string $expected): void
    {
        $this->assertSame($expected, Serializer::bareItem($value));
    }

    #[DataProvider('invalidBareItems')]
    public function test_rejects_invalid_bare_items(mixed $value): void
    {
        $this->expectException(SerializationException::class);

        Serializer::bareItem($value);
    }

    public function test_accepts_valid_tokens(): void
    {
        foreach (['a', '*', 'foo:bar/baz', "a!#$%&'*+-.^_`|~9"] as $token) {
            $this->assertTrue(Token::isValid($token), $token);
            $this->assertSame($token, (string) new Token($token));
        }
    }

    #[DataProvider('invalidTokens')]
    public function test_rejects_invalid_tokens(string $token): void
    {
        $this->assertFalse(Token::isValid($token));

        $this->expectException(SerializationException::class);

        new Token($token);
    }

    public function test_accepts_valid_keys(): void
    {
        foreach (['a', '*', 'a_b-c.d*', 'q', 'pk'] as $key) {
            $this->assertSame($key, Serializer::key($key));
        }
    }

    #[DataProvider('invalidKeys')]
    public function test_rejects_invalid_keys(string $key): void
    {
        $this->expectException(SerializationException::class);

        Serializer::key($key);
    }

    public function test_serializes_parameters(): void
    {
        $this->assertSame(
            ';a=1;b;c="x";d=?0;e=tok;f=:AQI=:',
            Serializer::parameters([
                'a' => 1,
                'b' => true,
                'c' => 'x',
                'd' => false,
                'e' => new Token('tok'),
                'f' => new ByteSequence("\x01\x02"),
            ]),
        );
    }

    public function test_numeric_parameter_keys_are_rejected(): void
    {
        $this->expectException(SerializationException::class);

        // @phpstan-ignore argument.type
        Serializer::parameters(['1' => 1]);
    }

    public function test_item_constructor_validates_parameters(): void
    {
        $this->expectException(SerializationException::class);

        new Item(1, ['Q' => 1]);
    }

    public function test_item_with_parameter_returns_a_copy(): void
    {
        $item = new Item('api', ['a' => 1]);
        $copy = $item->withParameter('w', 30);

        $this->assertSame('"api";a=1', Serializer::item($item));
        $this->assertSame('"api";a=1;w=30', Serializer::item($copy));
    }

    public function test_serializes_a_token_list(): void
    {
        // RFC 9651 section 3.1.
        $this->assertSame(
            'sugar, tea, rum',
            Serializer::list([
                new Item(new Token('sugar')),
                new Item(new Token('tea')),
                new Item(new Token('rum')),
            ]),
        );
    }

    public function test_serializes_inner_lists(): void
    {
        // RFC 9651 section 3.1.1.
        $this->assertSame(
            '("foo" "bar"), ("baz"), ("bat" "one"), ()',
            Serializer::list([
                new InnerList([new Item('foo'), new Item('bar')]),
                new InnerList([new Item('baz')]),
                new InnerList([new Item('bat'), new Item('one')]),
                new InnerList([]),
            ]),
        );

        $this->assertSame(
            '("foo";a=1;b=2);lvl=5, ("bar" "baz");lvl=1',
            Serializer::list([
                new InnerList([new Item('foo', ['a' => 1, 'b' => 2])], ['lvl' => 5]),
                new InnerList([new Item('bar'), new Item('baz')], ['lvl' => 1]),
            ]),
        );
    }

    public function test_serializes_a_parameterised_list(): void
    {
        // RFC 9651 section 3.1.2.
        $this->assertSame(
            'abc;a=1;b=2;cde_456, (ghi;jk=4 l);q="9";r=w',
            Serializer::list([
                new Item(new Token('abc'), ['a' => 1, 'b' => 2, 'cde_456' => true]),
                new InnerList(
                    [new Item(new Token('ghi'), ['jk' => 4]), new Item(new Token('l'))],
                    ['q' => '9', 'r' => new Token('w')],
                ),
            ]),
        );
    }

    public function test_serializes_dictionaries(): void
    {
        // RFC 9651 section 3.2.
        $this->assertSame(
            'en="Applepie", da=:w4ZibGV0w6ZydGU=:',
            Serializer::dictionary([
                'en' => new Item('Applepie'),
                'da' => new Item(new ByteSequence("\u{c6}blet\u{e6}rte")),
            ]),
        );

        $this->assertSame(
            'a=?0, b, c;foo=bar',
            Serializer::dictionary([
                'a' => new Item(false),
                'b' => new Item(true),
                'c' => new Item(true, ['foo' => new Token('bar')]),
            ]),
        );

        $this->assertSame(
            'rating=1.5, feelings=(joy sadness)',
            Serializer::dictionary([
                'rating' => new Item(1.5),
                'feelings' => new InnerList([new Item(new Token('joy')), new Item(new Token('sadness'))]),
            ]),
        );
    }

    public function test_empty_containers_serialize_to_empty_strings(): void
    {
        $this->assertSame('', Serializer::list([]));
        $this->assertSame('', Serializer::dictionary([]));
        $this->assertSame('', Serializer::parameters([]));
    }

    public function test_rejects_invalid_dictionary_keys(): void
    {
        $this->expectException(SerializationException::class);

        Serializer::dictionary(['Bad' => new Item(1)]);
    }

    public function test_rejects_invalid_list_members(): void
    {
        $this->expectException(SerializationException::class);

        // @phpstan-ignore argument.type
        Serializer::list(['not an item']);
    }

    public function test_rejects_invalid_inner_list_members(): void
    {
        $this->expectException(SerializationException::class);

        // @phpstan-ignore argument.type
        Serializer::innerList(new InnerList(['not an item']));
    }
}
