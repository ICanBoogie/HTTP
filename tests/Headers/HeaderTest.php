<?php

namespace Test\ICanBoogie\HTTP\Headers;

use ICanBoogie\FormattedString;
use ICanBoogie\HTTP\Headers\Header;
use ICanBoogie\HTTP\Headers\HeaderParameter;
use ICanBoogie\OffsetNotDefined;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HeaderTest extends TestCase
{
    public function test_value()
    {
        $a = new A();
        $this->assertNull($a->value);
        $this->assertEquals('', (string) $a);

        $a->value = 'value';
        $this->assertEquals('value', (string) $a);
    }

    public function test_value_alias()
    {
        $a = new A();

        $this->assertNull($a->type);
        $this->assertNull($a->value);

        $a->type = 'inline';
        $this->assertEquals('inline', $a->type);
        $this->assertEquals('inline', $a->value);

        $a->value = 'attachment';
        $this->assertEquals('attachment', $a->type);
        $this->assertEquals('attachment', $a->value);
    }

    public function test_attributes()
    {
        $a = new A();
        $this->assertInstanceOf(HeaderParameter::class, $a['p']);
        $this->assertNotInstanceOf(HeaderParameter::class, $a->p);

        $a->type = 'inline';
        $this->assertEquals('inline', (string) $a);

        $a->p = 'madonna.mp3';
        $this->assertEquals('inline; p=madonna.mp3', (string) $a);
        unset($a['p']);
        $this->assertNull($a->p);
        $this->assertInstanceOf(HeaderParameter::class, $a['p']);
        $this->assertNotInstanceOf(HeaderParameter::class, $a->p);
        $this->assertEquals('inline', (string) $a);

        $a->p = 'madonna.mp3';
        $this->assertEquals('inline; p=madonna.mp3', (string) $a);
        $a['p'] = 'madonna.ogg';
        $this->assertEquals('inline; p=madonna.ogg', (string) $a);
        $a->p = null;
        $this->assertNull($a->p);
        $this->assertInstanceOf(HeaderParameter::class, $a['p']);
        $this->assertNotInstanceOf(HeaderParameter::class, $a->p);
        $this->assertEquals('inline', (string) $a);
    }

    public function test_unsetting_attribute()
    {
        $a = new A();
        $expected = uniqid();
        $a->p = $expected;
        $this->assertEquals($expected, $a->p);
        $this->assertEquals($expected, $a['p']->value);

        $a->p = null;
        $this->assertNull($a->p);
        $this->assertTrue(isset($a['p']));
        $this->assertNull($a['p']->value);
    }

    public function test_ignore_unrecognized_parameter()
    {
        $a = A::from("123; p=test.txt; singer=madonna");

        $this->assertEquals('123', $a->value);
        $this->assertEquals('test.txt', $a->p);
        $this->assertEquals('123; p=test.txt', (string) $a);
    }

    public function test_setting_unsupported_attribute_using_an_offset_should_throw_an_exception()
    {
        $a = new A();
        $this->expectException(OffsetNotDefined::class);
        $a['b'] = true;
    }

    public function test_getting_unsupported_attribute_using_an_offset_should_throw_an_exception()
    {
        $a = new A();
        $this->expectException(OffsetNotDefined::class);
        $b = $a['b'];
    }

    public function test_from()
    {
        $h = new A();
        $this->assertSame($h, Header::from($h));
    }

    #[DataProvider('provide_value_with_whitespace')]
    public function test_from_trims_the_value(string $source, string $expected): void
    {
        $actual = A::from($source);

        $this->assertSame($expected, $actual->value);
    }

    /**
     * @return array<string, array{ string, string }>
     */
    public static function provide_value_with_whitespace(): array
    {
        return [
            'before the parameters' => [ 'inline ; p=music', 'inline' ],
            'around the value' => [ " \tinline\t ", 'inline' ],
            'only whitespace' => [ '  ', '' ],
            'only whitespace before the parameters' => [ ' ; p=music', '' ],
            'inner spaces are kept' => [ ' Mon, 30 Nov ', 'Mon, 30 Nov' ],
        ];
    }

    #[DataProvider('provide_value_with_control_character')]
    public function test_from_rejects_control_characters_around_the_value(string $source): void
    {
        $this->expectException(InvalidArgumentException::class);

        A::from($source);
    }

    /**
     * @return array<string, array{ string }>
     */
    public static function provide_value_with_control_character(): array
    {
        return [
            'CR LF' => [ "inline\r\n" ],
            'LF' => [ "\ninline; p=music" ],
            'NUL' => [ "inline\0 ; p=music" ],
        ];
    }

    public function test_from_to_string()
    {
        $h = A::from(new FormattedString('madonna; p=music'));

        $this->assertInstanceOf(Header::class, $h);
        $this->assertEquals("madonna", $h->value);
        $this->assertEquals("music", $h->p);
    }
}

class A extends Header
{
    protected const array PARAMETERS = [ 'p' ];

    public ?string $type {
        get => $this->value;
        set {
            $this->value = $value;
        }
    }

    public ?string $p {
        get => $this->parameters['p']->value;
        set {
            $this->set_parameter('p', $value);
        }
    }
}
