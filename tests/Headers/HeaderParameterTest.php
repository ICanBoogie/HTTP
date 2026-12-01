<?php

namespace Test\ICanBoogie\HTTP\Headers;

use ICanBoogie\HTTP\Headers\HeaderParameter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;

final class HeaderParameterTest extends TestCase
{
    public function test_is_token(): void
    {
        $this->assertTrue(HeaderParameter::is_token("token"));
        $this->assertFalse(HeaderParameter::is_token("token!?"));
        $this->assertFalse(HeaderParameter::is_token("token\n"));
        $this->assertFalse(HeaderParameter::is_token("token\t"));
        $this->assertFalse(HeaderParameter::is_token("token or not token?"));
        $this->assertFalse(HeaderParameter::is_token("\x13token"));
        $this->assertFalse(HeaderParameter::is_token("\x00token"));
        $this->assertFalse(HeaderParameter::is_token("token\x7f"));
        $this->assertFalse(HeaderParameter::is_token("tökèn"));
        $this->assertFalse(HeaderParameter::is_token(mb_convert_encoding("tökèn", 'ISO-8859-1')));
        $this->assertFalse(HeaderParameter::is_token(mb_convert_encoding("tökèn", 'UNICODE')));
    }

    #[Depends('test_is_token')]
    public function test_render_with_token(): void
    {
        $value = 'token';
        $parameter = new HeaderParameter('title', $value);
        $this->assertEquals($value, (string) $parameter);
        $this->assertEquals('title=token', $parameter->render());
    }

    #[Depends('test_is_token')]
    public function test_render_with_quoted_string(): void
    {
        $value = 'quoted string';
        $parameter = new HeaderParameter('title', $value);
        $this->assertEquals($value, (string) $parameter);
        $this->assertEquals('title="quoted string"', $parameter->render());
    }

    #[Depends('test_is_token')]
    public function test_render_with_quoted_string_with_double_quote(): void
    {
        $value = 'quoted"string';
        $parameter = new HeaderParameter('title', $value);
        $this->assertEquals($value, (string) $parameter);
        $this->assertEquals('title="quotedstring"; title*=ASCII\'\'quoted%22string', $parameter->render());
    }

    #[Depends('test_is_token')]
    public function test_render_with_backslash(): void
    {
        $parameter = new HeaderParameter('title', 'été\\');

        $actual = $parameter->render();

        $this->assertSame("title=\"ete\"; title*=UTF-8''%C3%A9t%C3%A9%5C", $actual);
    }

    #[Depends('test_is_token')]
    public function test_render_with_quoted_string_with_backslash(): void
    {
        $parameter = new HeaderParameter('title', 'quoted\\string');

        $actual = $parameter->render();

        $this->assertSame('title="quotedstring"; title*=ASCII\'\'quoted%5Cstring', $actual);
    }

    #[Depends('test_is_token')]
    public function test_render_with_utf_string(): void
    {
        $value = "L'été est là";
        $parameter = new HeaderParameter('title', $value);
        $this->assertEquals($value, (string) $parameter);
        $this->assertEquals("title=\"L'ete est la\"; title*=UTF-8''L%27%C3%A9t%C3%A9%20est%20l%C3%A0", $parameter->render());
    }

    #[DataProvider('provide_test_to_ascii_with_dashes')]
    public function test_to_ascii_with_dashes(string $dash): void
    {
        $actual = HeaderParameter::to_ascii("2026{$dash}2027");

        $this->assertSame('2026-2027', $actual);
    }

    /**
     * @return array<string, array{ string }>
     */
    public static function provide_test_to_ascii_with_dashes(): array
    {
        return [

            'hyphen' => [ "\u{2010}" ],
            'non-breaking hyphen' => [ "\u{2011}" ],
            'figure dash' => [ "\u{2012}" ],
            'en dash' => [ "\u{2013}" ],
            'em dash' => [ "\u{2014}" ],
            'horizontal bar' => [ "\u{2015}" ],
            'minus sign' => [ "\u{2212}" ],
            'fullwidth hyphen-minus' => [ "\u{FF0D}" ],

        ];
    }

    #[Depends('test_is_token')]
    public function test_from(): void
    {
        $str = 'title=Economy';
        $parameter = HeaderParameter::from($str);
        $this->assertEquals('title', $parameter->attribute);
        $this->assertEquals('ASCII', $parameter->charset);
        $this->assertNull($parameter->language);
        $this->assertEquals("Economy", $parameter->value);

        $str = 'title="US-$ rates"';
        $parameter = HeaderParameter::from($str);
        $this->assertEquals('title', $parameter->attribute);
        $this->assertEquals('ASCII', $parameter->charset);
        $this->assertNull($parameter->language);
        $this->assertEquals('US-$ rates', $parameter->value);

        $str = 'title*=iso-8859-1\'en\'%A3%20rates';
        $parameter = HeaderParameter::from($str);
        $this->assertEquals('title', $parameter->attribute);
        $this->assertEquals('UTF-8', $parameter->charset);
        $this->assertEquals("en", $parameter->language);
        $this->assertEquals("£ rates", $parameter->value);

        $str = 'title*=UTF-8\'\'%c2%a3%20and%20%e2%82%ac%20rates';
        $parameter = HeaderParameter::from($str);
        $this->assertEquals('title', $parameter->attribute);
        $this->assertEquals('UTF-8', $parameter->charset);
        $this->assertNull($parameter->language);
        $this->assertEquals("£ and € rates", $parameter->value);

        $this->assertSame($parameter, HeaderParameter::from($parameter));
    }
}
