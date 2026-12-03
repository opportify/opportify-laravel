<?php

namespace Opportify\Laravel\Tests\Unit;

use Opportify\Laravel\Support\Text;
use PHPUnit\Framework\TestCase;
use Stringable;

final class TextTest extends TestCase
{
    public function test_empty_values_become_null(): void
    {
        $this->assertNull(Text::clean(null, 10));
        $this->assertNull(Text::clean('   ', 10));
        $this->assertNull(Text::clean([], 10));
        $this->assertNull(Text::clean(false, 10));
    }

    public function test_single_line_values_collapse_whitespace_and_drop_control_characters(): void
    {
        $this->assertSame('Jane Doe', Text::clean("  Jane \t\n Doe\x00 ", 100));
    }

    public function test_multiline_values_keep_line_breaks(): void
    {
        $this->assertSame("Hello\nWorld\n\nBye", Text::clean("Hello  \r\nWorld\n\n\n\n  Bye", 100, true));
    }

    public function test_values_are_shortened_by_characters_not_bytes(): void
    {
        $this->assertSame('ééé', Text::clean('éééé', 3));
    }

    public function test_flatten_joins_nested_arrays_and_stringables(): void
    {
        $stringable = new class () implements Stringable {
            public function __toString(): string
            {
                return 'from object';
            }
        };

        $this->assertSame("a\nb\nfrom object\n42", Text::flatten(['a', ['b', null, ''], $stringable, 42]));
        $this->assertSame('', Text::flatten(new \stdClass()));
    }

    public function test_limit_utf16_counts_api_string_length(): void
    {
        $this->assertSame('short', Text::limitUtf16('short', 10));
        $this->assertSame('abc', Text::limitUtf16('abcdef', 3));
        $this->assertSame('éé', Text::limitUtf16('ééé', 2));
        $this->assertSame('a', Text::limitUtf16('a😀', 2));
        $this->assertSame('a😀', Text::limitUtf16('a😀b', 3));
    }
}
