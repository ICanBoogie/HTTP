<?php

namespace Test\ICanBoogie\HTTP\Headers;

use ICanBoogie\HTTP\Headers\ContentDisposition;
use ICanBoogie\HTTP\Headers\HeaderParameter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ContentDispositionTest extends TestCase
{
    #[DataProvider('provide_from')]
    public function test_from($source, $values)
    {
        $h = ContentDisposition::from($source);

        $this->assertInstanceOf(ContentDisposition::class, $h);
        $this->assertEquals($values[0], $h->value);
        $this->assertEquals($values[1], (string) $h->filename);
        $this->assertEquals($values[1], $h->filename);
        $this->assertEquals($values[2], $h['filename']->charset);
        $this->assertEquals($values[3], $h['filename']->language);

        $this->assertEquals($source, (string) $h);
    }

    public static function provide_from(): array
    {
        return [

            [ 'attachment; filename="file name.ext"', [

                'attachment',
                'file name.ext',
                'ASCII',
                null

            ] ],

            [ 'attachment; filename=file_name.ext', [

                'attachment',
                'file_name.ext',
                'ASCII',
                null

            ] ],

            [ 'attachment; filename="Naive file.txt"; filename*=UTF-8\'\'Na%C3%AFve%20file.txt', [

                'attachment',
                'Naïve file.txt',
                'UTF-8',
                null

            ] ],

            [ 'attachment; filename="Naive file.txt"; filename*=UTF-8\'en\'Na%C3%AFve%20file.txt', [

                'attachment',
                'Naïve file.txt',
                'UTF-8',
                'en'

            ] ]

        ];
    }

    public function test_value()
    {
        $cd = new ContentDisposition();
        $this->assertNull($cd->value);
        $this->assertEquals('', (string) $cd);

        $cd->type = 'attachment';
        $this->assertEquals('attachment', (string) $cd);
    }

    public function test_value_alias()
    {
        $cd = new ContentDisposition();

        $this->assertNull($cd->type);
        $this->assertNull($cd->value);

        $cd->type = 'inline';
        $this->assertEquals('inline', $cd->type);
        $this->assertEquals('inline', $cd->value);

        $cd->value = 'attachment';
        $this->assertEquals('attachment', $cd->type);
        $this->assertEquals('attachment', $cd->value);
    }

    public function test_attributes()
    {
        $cd = new ContentDisposition();
        $this->assertInstanceOf(HeaderParameter::class, $cd['filename']);
        $this->assertNull($cd->filename);

        $cd->type = 'inline';
        $this->assertEquals('inline', (string) $cd);

        $cd->filename = 'madonna.mp3';
        $this->assertEquals('inline; filename=madonna.mp3', (string) $cd);
        unset($cd['filename']);
        $this->assertInstanceOf(HeaderParameter::class, $cd['filename']);
        $this->assertEquals('inline', (string) $cd);

        $cd->filename = 'madonna.mp3';
        $this->assertEquals('inline; filename=madonna.mp3', (string) $cd);
        $cd->filename = null;
        $this->assertInstanceOf(HeaderParameter::class, $cd['filename']);
        $this->assertEquals('inline', (string) $cd);
    }

    public function test_filename_fallback(): void
    {
        $cd = new ContentDisposition('attachment');
        $cd->filename = 'été.csv';
        $cd->filename_fallback = 'summer.csv';

        $actual = (string) $cd;

        $this->assertSame("attachment; filename=\"summer.csv\"; filename*=UTF-8''%C3%A9t%C3%A9.csv", $actual);
    }

    public function test_setting_filename_resets_fallback(): void
    {
        $cd = new ContentDisposition('attachment');
        $cd->filename = 'été.csv';
        $cd->filename_fallback = 'summer.csv';
        $cd->filename = 'hiver.csv';

        $actual = (string) $cd;

        $this->assertSame('attachment; filename=hiver.csv', $actual);
    }

    #[DataProvider('provide_test_from_with_fallback')]
    public function test_from_with_fallback(string $source, ?string $filename, ?string $fallback): void
    {
        $actual = ContentDisposition::from($source);

        $this->assertSame($filename, $actual->filename);
        $this->assertSame($fallback, $actual->filename_fallback);
    }

    /**
     * @return array<string, array{ string, string, string|null }>
     */
    public static function provide_test_from_with_fallback(): array
    {
        $extended = "filename*=UTF-8''%C3%A9t%C3%A9.csv";

        return [

            'fallback first' => [ "attachment; filename=\"mine.csv\"; $extended", 'été.csv', 'mine.csv' ],
            'fallback last' => [ "attachment; $extended; filename=\"mine.csv\"", 'été.csv', 'mine.csv' ],
            'token fallback' => [ "attachment; $extended; filename=mine.csv", 'été.csv', 'mine.csv' ],
            'non-ASCII fallback' => [ "attachment; filename=\"été.csv\"; $extended", 'été.csv', null ],
            'empty fallback' => [ "attachment; filename=\"\"; $extended", 'été.csv', null ],
            'malformed extended value' => [ 'attachment; filename=mine.csv; filename*=', 'mine.csv', null ],
            'no extended value' => [ 'attachment; filename=mine.csv', 'mine.csv', null ],

        ];
    }

    #[DataProvider('provide_test_from_malformed')]
    public function test_from_malformed(string $source, string $type, ?string $filename): void
    {
        $h = ContentDisposition::from($source);

        $this->assertEquals($type, $h->type);
        $this->assertSame($filename, $h->filename);
    }

    public static function provide_test_from_malformed(): array
    {
        return [

            'semicolon in quoted string' => [ 'attachment; filename="a;b.txt"', 'attachment', 'a;b.txt' ],
            'escaped quote' => [ 'attachment; filename="a\\"b.txt"', 'attachment', 'a"b.txt' ],
            'parameter without value' => [ 'attachment; filename', 'attachment', null ],
            'parameter without attribute' => [ 'attachment; =a.txt', 'attachment', null ],
            'empty value' => [ 'attachment; filename=', 'attachment', '' ],
            'unterminated quote' => [ 'attachment; filename="a.txt', 'attachment', '"a.txt' ],
            'empty extended value' => [ 'attachment; filename*=', 'attachment', null ],
            'unsupported charset' => [ "attachment; filename*=bogus''a.txt", 'attachment', null ],
            'extended value without charset' => [ "attachment; filename*=''a%20b.txt", 'attachment', 'a b.txt' ],
            'trailing semicolons' => [ 'attachment;;', 'attachment', null ],
            'leading semicolon' => [ '; filename=a.txt', '', 'a.txt' ],

        ];
    }
}
