<?php

namespace Test\ICanBoogie\HTTP;

use DateTimeZone;
use Exception;
use ICanBoogie\DateTime;
use ICanBoogie\HTTP\Headers;
use ICanBoogie\HTTP\Headers\Date;
use ICanBoogie\HTTP\Headers\Date as DateHeader;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function uniqid;

final class HeadersTest extends TestCase
{
    public function test_cache_control(): void
    {
        $headers = new Headers();
        $this->assertInstanceOf(Headers\CacheControl::class, $headers['Cache-Control']);
        $this->assertSame($headers['Cache-Control'], $headers->cache_control);

        $headers['Cache-Control'] = 'public, max-age=3600, no-transform';
        $this->assertInstanceOf(Headers\CacheControl::class, $headers['Cache-Control']);
        $this->assertEquals('public', $headers->cache_control->cacheable);
        $this->assertEquals('3600', $headers->cache_control->max_age);

        $headers->cache_control = 'private, max-age=600, no-transform';
        $this->assertInstanceOf(Headers\CacheControl::class, $headers['Cache-Control']);
        $this->assertEquals('private', $headers->cache_control->cacheable);
        $this->assertEquals('600', $headers->cache_control->max_age);

        $headers->cache_control->modify('public, max-age=3600, no-transform');
        $this->assertInstanceOf(Headers\CacheControl::class, $headers['Cache-Control']);
        $this->assertEquals('public', $headers->cache_control->cacheable);
        $this->assertEquals('3600', $headers->cache_control->max_age);
        $this->assertTrue($headers->cache_control->no_transform);
    }

    public function test_content_disposition(): void
    {
        $headers = new Headers();
        $this->assertInstanceOf(Headers\ContentDisposition::class, $headers['Content-Disposition']);
        $headers['Content-Disposition'] = "attachment; filename=test.txt";
        $this->assertInstanceOf(Headers\ContentDisposition::class, $headers['Content-Disposition']);
        $this->assertEquals('attachment', $headers->content_disposition->type);
        $this->assertEquals('test.txt', $headers->content_disposition->filename);
    }

    public function test_content_length(): void
    {
        $headers = new Headers();
        $this->assertNull($headers['Content-Length']);
        $headers['Content-Length'] = 123;
        $this->assertEquals(123, $headers['Content-Length']);

        $headers = new Headers();
        $this->assertNull($headers->content_length);
        $headers->content_length = 123;
        $this->assertEquals(123, $headers->content_length);
    }

    public function test_content_type(): void
    {
        $headers = new Headers();
        $this->assertInstanceOf(Headers\ContentType::class, $headers['Content-Type']);
        $headers['Content-Type'] = 'text/plain; charset=iso-8859-1';
        $this->assertInstanceOf(Headers\ContentType::class, $headers['Content-Type']);
        $this->assertEquals('text/plain', $headers->content_type->type);
        $this->assertEquals('iso-8859-1', $headers->content_type->charset);
    }

    public function test_date(): void
    {
        $headers = new Headers();
        $this->assertInstanceOf(Headers\Date::class, $headers->date);

        $now = new DateTime();
        $headers->date = $now;
        $this->assertInstanceOf(Headers\Date::class, $headers->date);
        $this->assertEquals($now, $headers->date->delegate);
    }

    public function test_etag(): void
    {
        $headers = new Headers();
        $this->assertNull($headers->etag);

        $etag = uniqid();
        $headers->etag = $etag;
        $this->assertSame($etag, $headers->etag);

        $headers->etag = null;
        $this->assertNull($headers->etag);
    }

    public function test_last_modified(): void
    {
        $headers = new Headers();
        $this->assertInstanceOf(Headers\Date::class, $headers->last_modified);
        $this->assertEmpty((string) $headers->last_modified);

        $value = DateTime::now();
        $headers->last_modified = $value;
        $this->assertEquals($value->as_rfc1123, (string) $headers->last_modified);

        $headers->last_modified = null;
        $this->assertEmpty((string) $headers->last_modified);
    }

    public function test_should_fail_on_blank_location(): void
    {
        $headers = new Headers();
        $this->expectException(InvalidArgumentException::class);
        $headers->location = '';
    }

    public function test_retry_after(): void
    {
        $headers = new Headers();
        $this->assertNull($headers->retry_after);

        $headers->retry_after = 123;
        $this->assertEquals(123, $headers->retry_after);

        $value = DateTime::now();
        $headers->retry_after = $value;
        $this->assertEquals($value->as_rfc1123, (string) $headers->retry_after);
    }

    #[DataProvider('provide_test_date_header')]
    public function test_date_header(string $field, mixed $value, string $expected): void
    {
        $headers = new Headers();

        if ($field !== Headers::HEADER_RETRY_AFTER) {
            $this->assertInstanceOf(Headers\Date::class, $headers[$field]);
        }

        $headers[$field] = $value;

        $this->assertInstanceOf(Headers\Date::class, $headers[$field]);
        $this->assertEquals($expected, (string) $headers[$field]);
    }

    public static function provide_test_date_header(): array
    {
        $value1 = new DateTime();
        $value2 = new \DateTime();
        $value3 = (string) $value1;
        $expected = $value1->utc->as_rfc1123;

        return [

            [ 'Date', $value1, $expected ],
            [ 'Date', $value2, $expected ],
            [ 'Date', $value3, $expected ],

            [ 'Expires', $value1, $expected ],
            [ 'Expires', $value2, $expected ],
            [ 'Expires', $value3, $expected ],

            [ 'If-Modified-Since', $value1, $expected ],
            [ 'If-Modified-Since', $value2, $expected ],
            [ 'If-Modified-Since', $value3, $expected ],

            [ 'If-Unmodified-Since', $value1, $expected ],
            [ 'If-Unmodified-Since', $value2, $expected ],
            [ 'If-Unmodified-Since', $value3, $expected ],

            [ 'Retry-After', $value1, $expected ],
            [ 'Retry-After', $value2, $expected ],
            [ 'Retry-After', $value3, $expected ],

        ];
    }

    /**
     * @param class-string $expected
     */
    #[DataProvider('provide_getters')]
    public function test_getters(string $getter, string $expected): void
    {
        $headers = new Headers();

        $this->assertInstanceOf($expected, $headers->$getter);
    }

    public static function provide_getters(): array
    {
        return [

            [ 'cache_control', Headers\CacheControl::class ],
            [ 'content_disposition', Headers\ContentDisposition::class ],
            [ 'content_type', Headers\ContentType::class ],
            [ 'date', Headers\Date::class ],
            [ 'expires', Headers\Date::class ],
            [ 'if_modified_since', Headers\Date::class ],
            [ 'if_unmodified_since', Headers\Date::class ],
            [ 'server_timing', Headers\ServerTiming::class ],

        ];
    }

    public function test_server_timing(): void
    {
        $headers = new Headers();

        $headers->server_timing->add('db', 53.0);
        $headers['server-timing']->add('cache', 23.2, 'Cache Read');

        $actual = iterator_to_array($headers->fields());

        $this->assertSame([ 'Server-Timing' => 'db;dur=53, cache;dur=23.2;desc="Cache Read"' ], $actual);

        $headers->server_timing = 'app;dur=47.2';

        $this->assertSame('app;dur=47.2', (string) $headers->server_timing);
    }

    public function test_empty_server_timing_is_not_rendered(): void
    {
        $headers = new Headers();

        $this->assertInstanceOf(Headers\ServerTiming::class, $headers->server_timing);
        $this->assertSame([], iterator_to_array($headers->fields()));
    }

    #[DataProvider('provide_test_empty_date')]
    public function test_empty_date(string $field): void
    {
        $headers = new Headers();

        $this->assertInstanceOf(Headers\Date::class, $headers[$field]);
        $this->assertTrue($headers[$field]->is_empty);
    }

    public static function provide_test_empty_date(): array
    {
        return [

            [ 'Date' ],
            [ 'Expires' ],
            [ 'If-Modified-Since' ],
            [ 'If-Unmodified-Since' ]

        ];
    }

    public function test_to_string_with_empty_dates(): void
    {
        $headers = new Headers([

            'Content-Type' => 'text/plain'

        ]);

        $this->assertTrue($headers['Date']->is_empty);
        $this->assertTrue($headers['Expires']->is_empty);
        $this->assertTrue($headers['If-Modified-Since']->is_empty);
        $this->assertTrue($headers['If-Unmodified-Since']->is_empty);

        $this->assertEquals("Content-Type: text/plain\r\n", (string) $headers);
    }

    public function test_clone(): void
    {
        $headers = new Headers();
        $headers_cache_control = $headers['Cache-Control'];
        $clone = clone $headers;
        $clone_cache_control = $clone['Cache-Control'];

        $this->assertNotSame($clone_cache_control, $headers_cache_control);
    }

    public function test_clone_does_not_share_header_parameters(): void
    {
        $headers = new Headers();
        $headers->content_type = 'text/plain; charset=utf-8';
        $headers->content_disposition = 'attachment; filename=original.csv';

        $clone = clone $headers;
        $clone->content_type->charset = 'iso-8859-1';
        $clone->content_disposition->filename = 'clone.csv';
        $actual = [ (string) $headers->content_type, (string) $headers->content_disposition ];

        $this->assertSame([ 'text/plain; charset=utf-8', 'attachment; filename=original.csv' ], $actual);
    }

    public function test_should_iterate(): void
    {
        $headers = Headers::from_server([

            'REQUEST_URI' => '/',
            'HTTP_CACHE_CONTROL' => 'public',
            'HTTP_DATE' => 'now',
            'HTTP_EXPIRES' => '+1 month'

        ]);

        $names = [];

        foreach (array_keys(iterator_to_array($headers)) as $field) {
            $names[] = $field;
        }

        $this->assertEquals([ 'Cache-Control', 'Date', 'Expires' ], $names);
    }

    public function test_fields(): void
    {
        $now = new DateTime('now', 'utc');
        $in_one_month = new DateTime('+1 month', 'utc');

        $headers = new Headers();
        $headers['Cache-Control'] = 'public';
        $headers['X-Empty-1'] = null;
        $headers['X-Empty-2'] = '';
        $headers['X-Empty-3'] = 0;
        $headers['Date'] = $now;
        $headers['Expires'] = $in_one_month;

        $this->assertSame([
            'Cache-Control' => 'public',
            'X-Empty-3' => '0',
            'Date' => $now->as_rfc1123,
            'Expires' => $in_one_month->as_rfc1123,
        ], iterator_to_array($headers->fields()));
    }

    public function test_field_names_are_case_insensitive(): void
    {
        $headers = new Headers();
        $headers['content-type'] = 'text/plain';
        $headers['x-custom'] = 'a';
        $headers['X-CUSTOM'] = 'b';

        $this->assertTrue(isset($headers['CONTENT-TYPE']));
        $this->assertSame('b', $headers['X-Custom']);
        $this->assertEquals('text/plain', (string)$headers->content_type);
        $this->assertSame([ 'Content-Type', 'x-custom' ], array_keys(iterator_to_array($headers)));
        $this->assertSame("Content-Type: text/plain\r\nx-custom: b\r\n", (string)$headers);

        unset($headers['CONTENT-type']);
        $this->assertFalse(isset($headers['Content-Type']));
    }

    public function test_known_names_use_canonical_spelling(): void
    {
        $headers = Headers::from_server([ 'HTTP_ETAG' => '"abc"', 'HTTP_IF_NONE_MATCH' => '*' ]);

        $this->assertSame('"abc"', $headers[Headers::HEADER_ETAG]);
        $this->assertSame('"abc"', $headers->etag);
        $this->assertSame([ 'ETag', 'If-None-Match' ], array_keys(iterator_to_array($headers)));
    }

    public function test_from_server(): void
    {
        $headers = Headers::from_server([
            'REQUEST_URI' => '/',
            'HTTP_USER_AGENT' => 'Agent',
            'CONTENT_TYPE' => 'text/plain',
            'CONTENT_LENGTH' => '',
        ]);

        $this->assertSame([ 'User-Agent', 'Content-Type' ], array_keys(iterator_to_array($headers)));
        $this->assertSame('Agent', $headers['User-Agent']);
        $this->assertEquals('text/plain', (string) $headers->content_type);
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('provide_test_from_server_authorization')]
    public function test_from_server_authorization(array $server, ?string $expected): void
    {
        $headers = Headers::from_server($server);

        $actual = $headers['Authorization'];

        $this->assertSame($expected, $actual);
    }

    /**
     * @return array<string, array{ array<string, string>, ?string }>
     */
    public static function provide_test_from_server_authorization(): array
    {
        // Ordered by precedence.
        $server = [
            'HTTP_AUTHORIZATION' => 'a',
            'X-HTTP_AUTHORIZATION' => 'b',
            'X_HTTP_AUTHORIZATION' => 'c',
            'REDIRECT_HTTP_AUTHORIZATION' => 'd',
            'REDIRECT_X_HTTP_AUTHORIZATION' => 'e',
        ];

        $cases = [ 'none' => [ [], null ] ];

        foreach ($server as $key => $value) {
            $cases["$key alone"] = [ [ $key => $value ], $value ];
            // Reversed, so that the order of the server array cannot decide.
            $cases["$key first"] = [ array_reverse($server), $value ];
            unset($server[$key]);
        }

        return $cases;
    }

    public function test_constructor_does_not_filter_fields(): void
    {
        $headers = new Headers([ 'REQUEST_URI' => '/', 'HTTP_X_A' => 'a' ]);

        $this->assertSame([ 'REQUEST_URI', 'HTTP_X_A' ], array_keys(iterator_to_array($headers)));
    }

    #[DataProvider('provide_invalid_names')]
    public function test_invalid_name(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);

        $headers = new Headers();
        $headers[$name] = 'value';
    }

    /**
     * @return array<string, array{ string }>
     */
    public static function provide_invalid_names(): array
    {
        return [
            'empty' => [ '' ],
            'space' => [ 'X Foo' ],
            'colon' => [ 'X-Foo:' ],
            'newline' => [ "X-Foo\r\nX-Bar" ],
        ];
    }

    #[DataProvider('provide_unsafe_values')]
    public function test_unsafe_value(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        $headers = new Headers();
        $headers['X-Foo'] = $value;
    }

    /**
     * @return array<string, array{ string }>
     */
    public static function provide_unsafe_values(): array
    {
        return [
            'crlf' => [ "a\r\nSet-Cookie: x=1" ],
            'lf' => [ "a\nb" ],
            'nul' => [ "a\0b" ],
        ];
    }

    public function test_unsafe_location_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $headers = new Headers();
        $headers['Location'] = "/a\r\nSet-Cookie: x=1";
    }

    public function test_unsafe_value_in_header_object_is_rejected_when_assigned(): void
    {
        $headers = new Headers();
        $headers['Content-Disposition'] = Headers\ContentDisposition::from('attachment');

        $this->expectException(InvalidArgumentException::class);

        $headers->content_disposition->filename = "a\r\nSet-Cookie: x=1.txt";
    }

    #[DataProvider('provide_object_fields')]
    public function test_unsafe_string_for_object_field_is_rejected_when_set(string $field): void
    {
        $headers = new Headers();

        $this->expectException(InvalidArgumentException::class);

        $headers[$field] = "value;\r\nSet-Cookie: x=1";
    }

    /**
     * @return array<string, array{ string }>
     */
    public static function provide_object_fields(): array
    {
        return [
            'Content-Type' => [ 'Content-Type' ],
            'Content-Disposition' => [ 'Content-Disposition' ],
            'Cache-Control' => [ 'Cache-Control' ],
        ];
    }

    public function test_unsafe_value_that_bypasses_the_setters_is_rejected_on_output(): void
    {
        $headers = new Headers();
        // The extensions are a public array, which cannot validate its values.
        $headers->cache_control->extensions['foo'] = "a\r\nSet-Cookie: x=1";

        $this->expectException(InvalidArgumentException::class);

        iterator_to_array($headers->fields());
    }

    public function test_iterator_and_fields_use_the_same_names(): void
    {
        $headers = new Headers();
        $headers['x-custom'] = 'a';
        $headers['X-CUSTOM'] = 'b';
        $headers['etag'] = '"abc"';
        $headers['content-type'] = 'text/plain';
        $headers['X-Empty'] = '';

        $raw = iterator_to_array($headers);
        $ready = iterator_to_array($headers->fields());

        // `fields()` skips the empty fields, and yields strings instead of the raw values.
        $this->assertSame([ 'x-custom', 'ETag', 'Content-Type', 'X-Empty' ], array_keys($raw));
        $this->assertSame([ 'x-custom', 'ETag', 'Content-Type' ], array_keys($ready));
        $this->assertSame([ 'x-custom' => 'b', 'ETag' => '"abc"', 'Content-Type' => 'text/plain' ], $ready);
        $this->assertInstanceOf(Headers\ContentType::class, $raw['Content-Type']);
    }
}
