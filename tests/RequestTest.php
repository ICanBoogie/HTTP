<?php

namespace Test\ICanBoogie\HTTP;

use ICanBoogie\HTTP\ClientError;
use ICanBoogie\HTTP\File;
use ICanBoogie\HTTP\FileList;
use ICanBoogie\HTTP\Headers;
use ICanBoogie\HTTP\Request;
use ICanBoogie\HTTP\RequestMethod;
use ICanBoogie\HTTP\RequestOptions;
use ICanBoogie\PropertyNotWritable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SplFileObject;

class RequestTest extends TestCase
{
    public function test_clone(): void
    {
        $request = Request::from_server();
        $clone = clone $request;

        $this->assertNotSame($request->headers, $clone->headers);
        $this->assertNotSame($request->context, $clone->context);
    }

    public function test_from_with_cache_control(): void
    {
        $value = "public, must-revalidate";
        $request = Request::from([ RequestOptions::OPTION_CACHE_CONTROL => $value ]);
        $this->assertObjectNotHasProperty('cache_control', $request);
        $this->assertEquals('public', $request->headers->cache_control->cacheable);
        $this->assertTrue($request->headers->cache_control->must_revalidate);
    }

    public function test_from_with_content_length(): void
    {
        $value = 123456789;
        $request = Request::from([ RequestOptions::OPTION_CONTENT_LENGTH => $value ]);
        $this->assertEquals($value, $request->content_length);
    }

    public function test_from_with_ip(): void
    {
        $value = '192.168.13.69';
        $request = Request::from([ RequestOptions::OPTION_IP => $value ]);
        $this->assertEquals($value, $request->ip);
    }

    public function test_ip_ignores_forwarded_for(): void
    {
        $request = Request::from([], [

            'REQUEST_URI' => '/',
            'REMOTE_ADDR' => '203.0.113.7',
            'HTTP_X_FORWARDED_FOR' => '127.0.0.1',

        ]);

        $this->assertEquals('203.0.113.7', $request->ip);
        $this->assertFalse($request->is_local);
    }

    /**
     * @param string[] $trusted_proxies
     */
    #[DataProvider('provide_test_client_ip')]
    public function test_client_ip(string $remote_addr, ?string $forwarded_for, array $trusted_proxies, string $expected): void
    {
        $env = [ 'REQUEST_URI' => '/', 'REMOTE_ADDR' => $remote_addr ];

        if ($forwarded_for !== null) {
            $env['HTTP_X_FORWARDED_FOR'] = $forwarded_for;
        }

        $request = Request::from([], $env);

        $this->assertEquals($expected, $request->client_ip($trusted_proxies));
    }

    public static function provide_test_client_ip(): array
    {
        return [

            'no trusted proxies' => [ '10.0.0.1', '198.51.100.1', [], '10.0.0.1' ],
            'peer is not trusted' => [ '203.0.113.7', '127.0.0.1', [ '10.0.0.0/8' ], '203.0.113.7' ],
            'no header' => [ '10.0.0.1', null, [ '10.0.0.0/8' ], '10.0.0.1' ],
            'one proxy' => [ '10.0.0.1', '198.51.100.1', [ '10.0.0.1' ], '198.51.100.1' ],
            'spoofed leftmost entry' => [ '10.0.0.1', '127.0.0.1, 198.51.100.1', [ '10.0.0.0/8' ], '198.51.100.1' ],
            'chained proxies' => [ '10.0.0.1', '198.51.100.1, 10.1.2.3', [ '10.0.0.0/8' ], '198.51.100.1' ],
            'all trusted' => [ '10.0.0.1', '10.0.0.2, 10.0.0.3', [ '10.0.0.0/8' ], '10.0.0.2' ],
            'invalid entry' => [ '10.0.0.1', 'garbage, 10.0.0.2', [ '10.0.0.0/8' ], '10.0.0.2' ],
            'partial byte mask' => [ '172.16.0.1', '198.51.100.1', [ '172.16.0.0/12' ], '198.51.100.1' ],
            'outside partial byte mask' => [ '172.32.0.1', '198.51.100.1', [ '172.16.0.0/12' ], '172.32.0.1' ],
            'IPv6 range' => [ 'fd00::1', '2001:db8::1', [ 'fd00::/8' ], '2001:db8::1' ],
            'IPv4 peer, IPv6 range' => [ '10.0.0.1', '198.51.100.1', [ 'fd00::/8' ], '10.0.0.1' ],

        ];
    }

    #[DataProvider('provide_test_client_ip_with_invalid_proxy')]
    public function test_client_ip_with_invalid_proxy(string $proxy): void
    {
        $request = Request::from([], [ 'REQUEST_URI' => '/', 'REMOTE_ADDR' => '10.0.0.1' ]);

        $this->expectException(InvalidArgumentException::class);

        $request->client_ip([ $proxy ]);
    }

    public static function provide_test_client_ip_with_invalid_proxy(): array
    {
        return [

            [ 'localhost' ],
            [ '10.0.0.0/33' ],
            [ '10.0.0.0/abc' ],
            [ 'fd00::/129' ],

        ];
    }

    public function test_from_with_is_local(): void
    {
        $request = Request::from([ RequestOptions::OPTION_IS_LOCAL => true ]);
        $this->assertTrue($request->is_local);

        $request = Request::from([ RequestOptions::OPTION_IS_LOCAL => false ]);
        $this->assertTrue($request->is_local); // yes is_local is `true` even if it was defined as `false`, that's because IP is not defined.
    }

    public function test_from_with_is_xhr(): void
    {
        $request = Request::from([ RequestOptions::OPTION_IS_XHR => true ]);
        $this->assertTrue($request->is_xhr);

        $request = Request::from([ RequestOptions::OPTION_IS_XHR => false ]);
        $this->assertFalse($request->is_xhr);
    }

    public function test_from_with_method(): void
    {
        $request = Request::from([ RequestOptions::OPTION_METHOD => RequestMethod::METHOD_OPTIONS ]);
        $this->assertEquals(RequestMethod::METHOD_OPTIONS, $request->method);
    }

    public function test_from_with_emulated_method(): void
    {
        $request = Request::from([

            RequestOptions::OPTION_METHOD => RequestMethod::METHOD_POST,
            RequestOptions::OPTION_REQUEST_PARAMS => [ '_method' => RequestMethod::METHOD_DELETE ]

        ]);

        $this->assertEquals(RequestMethod::METHOD_DELETE, $request->method);
    }

    public function test_from_with_path(): void
    {
        $request = Request::from([ RequestOptions::OPTION_PATH => '/path/' ]);
        $this->assertEquals('/path/', $request->path);

        $request = Request::from('/path/');
        $this->assertEquals('/path/', $request->path);
    }

    public function test_from_with_referer(): void
    {
        $value = 'https://example.org/referer/';
        $request = Request::from([ RequestOptions::OPTION_REFERER => $value ]);
        $this->assertEquals($value, $request->referer);
    }

    public function test_from_with_uri(): void
    {
        $value = '/uri/';
        $request = Request::from([ RequestOptions::OPTION_URI => $value ]);
        $this->assertEquals($value, $request->uri);

        $request = Request::from($value);
        $this->assertEquals($value, $request->uri);
    }

    public function test_from_with_uri_and_query_string(): void
    {
        $param1 = 1;
        $param2 = "\\a";
        $param3 = "L'été est là";

        $path = '/uri/';
        $query_string = http_build_query([ 'p1' => $param1, 'p2' => $param2, 'p3' => $param3 ]);
        $uri = "$path?$query_string";
        $request = Request::from($uri);
        $this->assertEquals($uri, $request->uri);
        $this->assertEquals($path, $request->path);
        $this->assertEquals($query_string, $request->query_string);
        $this->assertArrayHasKey('p1', $request->query_params);
        $this->assertArrayHasKey('p2', $request->query_params);
        $this->assertArrayHasKey('p3', $request->query_params);
        $this->assertArrayHasKey('p1', $request->params);
        $this->assertArrayHasKey('p2', $request->params);
        $this->assertArrayHasKey('p3', $request->params);
        $this->assertEquals($param1, $request->query_params['p1']);
        $this->assertEquals($param2, $request->query_params['p2']);
        $this->assertEquals($param3, $request->query_params['p3']);
    }

    /**
     * @param array<RequestOptions::*, mixed> $options
     * @param array<string, string> $expected
     */
    #[DataProvider('provide_test_with_uri_parses_query_params')]
    public function test_with_uri_parses_query_params(array $options, array $expected): void
    {
        $request = Request::from('/path?p=previous');

        $actual = $request->with($options)->query_params;

        $this->assertSame($expected, $actual);
        $this->assertSame(Request::from($options)->query_params, $actual);
        $this->assertSame([ 'p' => 'previous' ], $request->query_params);
    }

    /**
     * @return array<string, array{ array<RequestOptions::*, mixed>, array<string, string> }>
     */
    public static function provide_test_with_uri_parses_query_params(): array
    {
        $params = [ RequestOptions::OPTION_QUERY_PARAMS => [ 'q' => 'option' ] ];

        return [
            'query string' => [ [ RequestOptions::OPTION_URI => '/other?a=1' ], [ 'a' => '1' ] ],
            'no query string' => [ [ RequestOptions::OPTION_URI => '/other' ], [] ],
            'empty query string' => [ [ RequestOptions::OPTION_URI => '/other?' ], [] ],
            'query string and params' => [ [ RequestOptions::OPTION_URI => '/other?a=1' ] + $params, [ 'a' => '1' ] ],
            'params only in options' => [ [ RequestOptions::OPTION_URI => '/other' ] + $params, [ 'q' => 'option' ] ],
        ];
    }

    public function test_with_keeps_query_params_without_uri(): void
    {
        $request = Request::from('/path?p=previous')->with([
            RequestOptions::OPTION_QUERY_PARAMS => [ 'q' => 'option' ],
        ]);

        $actual = $request->with([ RequestOptions::OPTION_USER_AGENT => 'Madonna' ])->query_params;

        $this->assertSame([ 'q' => 'option' ], $actual);
    }

    public function test_from_with_user_agent(): void
    {
        $request = Request::from([ RequestOptions::OPTION_USER_AGENT => 'Madonna' ]);
        $this->assertEquals('Madonna', $request->user_agent);
    }

    public function test_from_with_files(): void
    {
        $request = Request::from('/path/to/file');
        $this->assertInstanceOf(FileList::class, $request->files);
        $this->assertEquals(0, $request->files->count());

        $request = Request::from([

            RequestOptions::OPTION_FILES => [

                'one' => [ 'pathname' => __FILE__ ],
                'two' => [ 'pathname' => __FILE__ ]

            ]

        ]);

        $this->assertInstanceOf(FileList::class, $request->files);
        $this->assertEquals(2, $request->files->count());

        foreach ([ 'one', 'two' ] as $id) {
            $this->assertInstanceOf(File::class, $request->files[$id]);
            $this->assertEquals(__FILE__, $request->files[$id]->pathname);
        }
    }

    public function test_from_with_headers(): void
    {
        $request = Request::from([

            RequestOptions::OPTION_URI => '/path/to/file',
            RequestOptions::OPTION_HEADERS => [

                "Cache-Control" => "max-age=0",
                "Accept" => "application/json"

            ]

        ]);

        $this->assertInstanceOf(Headers::class, $request->headers);
        $this->assertEquals("max-age=0", (string) $request->headers->cache_control);
        $this->assertEquals("application/json", (string) $request->headers['Accept']);

        $headers = new Headers([

            "Cache-Control" => "max-age=0",
            "Accept" => "application/json"

        ]);

        $request = Request::from([

            RequestOptions::OPTION_URI => '/path/to/file',
            RequestOptions::OPTION_HEADERS => $headers

        ]);

        $this->assertSame($headers, $request->headers);
    }

    #[DataProvider('provide_header_options')]
    public function test_header_option_is_applied_to_headers(
        string $option,
        mixed $value,
        string $field,
        string $expected
    ): void {
        $env = [ 'HTTP_ACCEPT' => 'text/html' ];

        foreach (
            [
                'from env' => Request::from([ $option => $value ], $env),
                'from headers' => Request::from([
                    RequestOptions::OPTION_HEADERS => [ 'Accept' => 'text/html', $field => 'previous' ],
                    $option => $value,
                ]),
                'with' => Request::from([], $env)->with([ $option => $value ]),
                'with headers' => Request::from()->with([
                    RequestOptions::OPTION_HEADERS => [ 'Accept' => 'text/html', $field => 'previous' ],
                    $option => $value,
                ]),
            ] as $case => $request
        ) {
            $actual = (string) $request->headers[$field];

            $this->assertSame($expected, $actual, $case);
            $this->assertSame('text/html', $request->headers['Accept'], $case);
        }
    }

    #[DataProvider('provide_header_options')]
    public function test_header_option_set_to_null_removes_the_field(
        string $option,
        mixed $value,
        string $field,
        string $expected
    ): void {
        $request = Request::from([ $option => $value ]);

        $actual = $request->with([ $option => null ]);

        $this->assertFalse(isset($actual->headers[$field]));
        $this->assertSame($expected, (string) $request->headers[$field]);
    }

    /**
     * @return array<string, array{ string, mixed, string, string }>
     */
    public static function provide_header_options(): array
    {
        return [
            'cache_control' => [ RequestOptions::OPTION_CACHE_CONTROL, 'no-cache', 'Cache-Control', 'no-cache' ],
            'content_length' => [ RequestOptions::OPTION_CONTENT_LENGTH, 123, 'Content-Length', '123' ],
            'is_xhr' => [ RequestOptions::OPTION_IS_XHR, true, 'X-Requested-With', 'XMLHttpRequest' ],
            'referer' => [ RequestOptions::OPTION_REFERER, 'https://a.test/', 'Referer', 'https://a.test/' ],
            'user_agent' => [ RequestOptions::OPTION_USER_AGENT, 'Madonna', 'User-Agent', 'Madonna' ],
        ];
    }

    public function test_is_xhr_option_set_to_false_removes_the_field(): void
    {
        $request = Request::from([
            RequestOptions::OPTION_HEADERS => [ 'X-Requested-With' => 'XMLHttpRequest' ],
        ]);

        $actual = $request->with([ RequestOptions::OPTION_IS_XHR => false ]);

        $this->assertFalse($actual->is_xhr);
        $this->assertTrue($request->is_xhr);
    }

    public function test_header_properties_are_read_from_headers(): void
    {
        $request = Request::from([], [
            'HTTP_REFERER' => 'https://env.test/',
            'HTTP_USER_AGENT' => 'Env',
            'CONTENT_LENGTH' => '1',
        ]);

        $actual = $request->with([
            RequestOptions::OPTION_HEADERS => [
                'Content-Length' => '123',
                'Referer' => 'https://a.test/',
                'User-Agent' => 'Madonna',
                'X-Requested-With' => 'XMLHttpRequest',
            ],
        ]);

        $this->assertSame(123, $actual->content_length);
        $this->assertSame('https://a.test/', $actual->referer);
        $this->assertSame('Madonna', $actual->user_agent);
        $this->assertTrue($actual->is_xhr);
    }

    public function test_header_properties_ignore_env_when_headers_are_provided(): void
    {
        $actual = Request::from([ RequestOptions::OPTION_HEADERS => [] ], [
            'HTTP_REFERER' => 'https://env.test/',
            'HTTP_USER_AGENT' => 'Env',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            'CONTENT_LENGTH' => '1',
        ]);

        $this->assertNull($actual->content_length);
        $this->assertNull($actual->referer);
        $this->assertNull($actual->user_agent);
        $this->assertFalse($actual->is_xhr);
    }

    public function test_header_option_does_not_modify_provided_headers(): void
    {
        $headers = new Headers();

        $from = Request::from([
            RequestOptions::OPTION_HEADERS => $headers,
            RequestOptions::OPTION_USER_AGENT => 'Madonna',
        ]);
        $with = Request::from()->with([
            RequestOptions::OPTION_HEADERS => $headers,
            RequestOptions::OPTION_USER_AGENT => 'Madonna',
        ]);

        $this->assertNull($headers['User-Agent']);
        $this->assertSame('Madonna', $from->user_agent);
        $this->assertSame('Madonna', $with->user_agent);
    }

    #[DataProvider('provide_test_get_is_local')]
    public function test_get_is_local(string $ip, bool $expected): void
    {
        $request = Request::from([ RequestOptions::OPTION_IP => $ip ]);
        $this->assertEquals($expected, $request->is_local);
    }

    public static function provide_test_get_is_local(): array
    {
        return [

            [ '::1', true ],
            [ '127.0.0.1', true ],
            [ '127.0.0.255', true ],
            [ '0:0:0:0:0:0:0:1', true ],
            [ '192.168.0.1', false ],
            [ '0:0:0:0:0:0:0:2', false ]

        ];
    }

    public function test_headers_from_realistic_server(): void
    {
        $request = Request::from([], [

            'REQUEST_URI' => '/api',
            'REQUEST_METHOD' => 'POST',
            'CONTENT_TYPE' => 'application/json; charset=utf-8',
            'CONTENT_LENGTH' => '42',
            'HTTP_ACCEPT' => 'application/json',
            'SERVER_NAME' => 'example.org',

        ]);

        $this->assertEquals('application/json', $request->headers->content_type->type);
        $this->assertEquals('42', $request->headers['Content-Length']);
        $this->assertEquals('application/json', $request->headers['Accept']);
        $this->assertNull($request->headers['Server-Name']);
        $this->assertNull($request->headers['SERVER_NAME']);
    }

    public function test_headers_from_realistic_server_without_body(): void
    {
        $request = Request::from([], [

            'REQUEST_URI' => '/',
            'CONTENT_TYPE' => '',
            'CONTENT_LENGTH' => '',

        ]);

        $this->assertFalse(isset($request->headers['Content-Type']));
        $this->assertFalse(isset($request->headers['Content-Length']));
    }

    public function test_from_server_reads_cgi_content_type(): void
    {
        $server = $_SERVER;
        $post = $_POST;

        try {
            $server['REQUEST_URI'] = '/';
            $server['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
            $_POST = [ 'name' => 'Madonna' ];

            $request = Request::from_server($server);

            $this->assertEquals('application/x-www-form-urlencoded', $request->headers->content_type->type);
            $this->assertEquals([ 'name' => 'Madonna' ], $request->request_params);
        } finally {
            $_POST = $post;
        }
    }

    public function test_get_script_name(): void
    {
        $expected = __FILE__;
        $request = Request::from([], [ 'SCRIPT_NAME' => $expected ]);
        $this->assertEquals($expected, $request->script_name);
    }

    #[DataProvider('provide_test_get_authorization')]
    public function test_get_authorization(array $env, string|null $expected): void
    {
        $request = Request::from([], $env);
        $this->assertEquals($expected, $request->authorization);
    }

    public static function provide_test_get_authorization(): array
    {
        $ex1 = uniqid();
        $ex2 = uniqid();
        $ex3 = uniqid();
        $ex4 = uniqid();
        $ex5 = uniqid();

        return [

            [ [ 'HTTP_AUTHORIZATION' => $ex1 ], $ex1 ],
            [ [ 'X-HTTP_AUTHORIZATION' => $ex2 ], $ex2 ],
            [ [ 'X_HTTP_AUTHORIZATION' => $ex3 ], $ex3 ],
            [ [ 'REDIRECT_X_HTTP_AUTHORIZATION' => $ex4 ], $ex4 ],
            [ [ 'REDIRECT_HTTP_AUTHORIZATION' => $ex5 ], $ex5 ],
            [ [  ], null ]

        ];
    }

    public function test_authorization_is_read_from_headers(): void
    {
        $request = Request::from([], [ 'HTTP_AUTHORIZATION' => 'a' ])->with([
            Request::OPTION_HEADERS => [ 'Authorization' => 'b' ],
        ]);

        $actual = $request->authorization;

        $this->assertSame('b', $actual);
    }

    public function test_get_port(): void
    {
        $expected = '1234';
        $request = Request::from([], [ 'REQUEST_PORT' => $expected ]);
        $this->assertEquals($expected, $request->port);
    }

    public function test_get_normalized_path(): void
    {
        $expected = '/';
        $request = Request::from('/index.php');
        $this->assertEquals($expected, $request->normalized_path);
    }

    public function test_get_extension(): void
    {
        $request = Request::from('/cat.gif');
        $this->assertEquals('gif', $request->extension);
    }

    public function test_query_string_from_uri(): void
    {
        $uri = '/api/users/login';
        $query = 'redirect_to=heaven';
        $request = Request::from($uri, [ 'QUERY_STRING' => $query ]);
        $this->assertEmpty($request->query_string);
        $this->assertEquals($uri, $request->uri);
        $this->assertEquals($uri, $request->path);

        $request = Request::from($uri . '?' . $query);
        $this->assertEquals($query, $request->query_string);
        $this->assertEquals($uri . '?' . $query, $request->uri);
        $this->assertEquals($uri, $request->path);
        $this->assertArrayHasKey('redirect_to', $request->query_params);
        $this->assertArrayHasKey('redirect_to', $request->params);
        $this->assertEquals('heaven', $request->query_params['redirect_to']);
        $this->assertEquals('heaven', $request->params['redirect_to']);
    }

    public function test_path_when_uri_is_missing_query_string(): void
    {
        $request = Request::from([], [ 'QUERY_STRING' => 'redirect_to=the-moon', 'REQUEST_URI' => '/api/users/login' ]);
        $this->assertEquals('redirect_to=the-moon', $request->query_string);
        $this->assertEquals('/api/users/login', $request->uri);
        $this->assertEquals('/api/users/login', $request->path);
    }

    public function test_params(): void
    {
        $request = Request::from([

            RequestOptions::OPTION_PATH_PARAMS => [

                'p1' => 1,
                'p2' => 2

            ],

            RequestOptions::OPTION_REQUEST_PARAMS => [

                'p1' => 10,
                'p2' => 20,
                'p3' => 3

            ],

            RequestOptions::OPTION_QUERY_PARAMS => [

                'p1' => 100,
                'p2' => 200,
                'p3' => 300,
                'p4' => 4

            ]

        ]);

        $this->assertSame([ 'p1' => 1, 'p2' => 2, 'p3' => 3, 'p4' => 4 ], $request->params);

        $request->request_params['p5'] = 5;

        // `params` reflects changes made to the arrays it is made of.
        $expected = [ 'p1' => 1, 'p2' => 2, 'p3' => 3, 'p5' => 5, 'p4' => 4 ];
        $this->assertSame($expected, $request->params);

        unset($request->request_params['p5']);
        $expected = [ 'p1' => 1, 'p2' => 2, 'p3' => 3, 'p4' => 4 ];
        $this->assertSame($expected, $request->params);
    }

    /**
     * @param array<RequestOptions::*, mixed> $properties
     */
    #[DataProvider('provide_test_change')]
    public function test_change(array $properties): void
    {
        static $iterated;

        if (!$iterated) {
            $iterated = Request::from();
        }

        $changed = $iterated->with($properties);

        $this->assertNotSame($changed, $iterated);

        foreach ($properties as $property => $value) {
            $this->assertEquals($value, $changed->$property);
        }
    }

    public static function provide_test_change(): array
    {
        return [

            [ [ RequestOptions::OPTION_IS_XHR => true ] ],
            [ [ RequestOptions::OPTION_IS_XHR => false ] ],
            [ [ RequestOptions::OPTION_METHOD => RequestMethod::METHOD_CONNECT ] ],
            [ [ RequestOptions::OPTION_URI => '/path/to/something' ] ],
            [ [ RequestOptions::OPTION_URI => '/path/to/something-else' ] ],

        ];
    }

    public function test_change_with_previous_params(): void
    {
        $request1 = Request::from([

            RequestOptions::OPTION_REQUEST_PARAMS => [ 'rp1' => 'one', 'rp2' => 'two' ],
            RequestOptions::OPTION_QUERY_PARAMS => [ 'qp1' => 'one' ],
            RequestOptions::OPTION_PATH_PARAMS => [ 'pp1' => 'one' ]

        ]);

        $this->assertSame([ 'pp1' => 'one', 'rp1' => 'one', 'rp2' => 'two', 'qp1' => 'one' ], $request1->params);

        $request2 = $request1->with([

            RequestOptions::OPTION_REQUEST_PARAMS => [],
            RequestOptions::OPTION_PATH_PARAMS => [ 'pp2' => 'two' ]

        ]);

        $this->assertSame([ ], $request2->request_params);
        $this->assertSame([ 'pp2' => 'two' ], $request2->path_params);
        $this->assertSame([ 'pp2' => 'two', 'qp1' => 'one' ], $request2->params);

        $request3 = $request2->with([

            RequestOptions::OPTION_QUERY_PARAMS => [],
            RequestOptions::OPTION_PATH_PARAMS => []

        ]);

        $this->assertSame([ ], $request3->request_params);
        $this->assertSame([ ], $request3->query_params);
        $this->assertSame([ ], $request3->path_params);
        $this->assertSame([ ], $request3->params);
    }

    public function test_change_headers(): void
    {
        $request = Request::from([ RequestOptions::OPTION_HEADERS => [ 'Accept' => 'text/html' ] ]);
        $headers = new Headers([ 'Accept' => 'application/json' ]);

        $changed = $request->with([ RequestOptions::OPTION_HEADERS => $headers ]);

        $this->assertSame($headers, $changed->headers);
        $this->assertEquals('text/html', (string) $request->headers['Accept']);

        $changed = $request->with([ RequestOptions::OPTION_HEADERS => [ 'Accept' => 'text/plain' ] ]);

        $this->assertEquals('text/plain', (string) $changed->headers['Accept']);
    }

    public function test_change_files_and_cookie(): void
    {
        $request = Request::from();

        $changed = $request->with([

            RequestOptions::OPTION_FILES => [ 'one' => [ 'pathname' => __FILE__ ] ],
            RequestOptions::OPTION_COOKIE => [ 'session' => 'abc' ],

        ]);

        $this->assertEquals(1, $changed->files->count());
        $this->assertEquals([ 'session' => 'abc' ], $changed->cookie);
        $this->assertEquals(0, $request->files->count());
        $this->assertNull($request->cookie);
    }

    public function test_should_throw_exception_when_changing_with_unsupported_property(): void
    {
        $request = Request::from();

        $this->expectException(InvalidArgumentException::class);

        // @phpstan-ignore-next-line
        $request->with([ 'unsupported_property' => uniqid() ]);
    }

    public function test_body_stream_is_null_by_default(): void
    {
        $this->assertNull(Request::from()->body_stream);
        $this->assertNull(Request::from('/')->body_stream);
    }

    public function test_body_stream_option(): void
    {
        $stream = new SplFileObject('php://memory', 'w+');
        $stream->fwrite('{"name":"Madonna"}');
        $stream->rewind();

        $request = Request::from([ Request::OPTION_BODY_STREAM => $stream ]);

        $this->assertSame($stream, $request->body_stream);
        $this->assertSame('{"name":"Madonna"}', $request->body_stream->fgets());

        $other = new SplFileObject('php://memory', 'w+');

        $this->assertSame($other, $request->with([ Request::OPTION_BODY_STREAM => $other ])->body_stream);
        $this->assertSame($stream, $request->body_stream);
    }

    public function test_from_server_provides_body_stream(): void
    {
        $server = $_SERVER;
        $server['REQUEST_URI'] = '/';

        $request = Request::from_server($server);

        $this->assertInstanceOf(SplFileObject::class, $request->body_stream);
        $this->assertSame('php://input', $request->body_stream->getPathname());
    }

    public function test_from_server_does_not_decode_json_body(): void
    {
        $server = $_SERVER;
        $post = $_POST;

        try {
            $server['REQUEST_URI'] = '/';
            $server['CONTENT_TYPE'] = 'application/json';
            $_POST = [];

            $this->assertSame([], Request::from_server($server)->request_params);
        } finally {
            $_POST = $post;
        }
    }

    public function test_getters_do_not_fail_on_empty_env(): void
    {
        $request = Request::from([], []);

        $this->assertSame('', $request->script_name);
        $this->assertSame(80, $request->port);
        $this->assertNull($request->uri);
        $this->assertSame('', $request->path);
        $this->assertNull($request->content_length);
    }

    public function test_port_uses_server_port(): void
    {
        $this->assertSame(8080, Request::from([], [ 'SERVER_PORT' => '8080' ])->port);
    }

    public function test_content_length_is_an_int(): void
    {
        $this->assertSame(123, Request::from([], [ 'CONTENT_LENGTH' => '123' ])->content_length);
    }

    public function test_uri_ignores_the_super_global(): void
    {
        $_SERVER['REQUEST_URI'] = '/from-super-global';

        try {
            $this->assertNull(Request::from([], [])->uri);
        } finally {
            unset($_SERVER['REQUEST_URI']);
        }
    }

    #[DataProvider('provide_method_override')]
    public function test_method_override(string $override, RequestMethod $expected): void
    {
        $request = Request::from(
            [ RequestOptions::OPTION_REQUEST_PARAMS => [ '_method' => $override ] ],
            [ 'REQUEST_METHOD' => 'POST' ]
        );

        $this->assertSame($expected, $request->method);
    }

    /**
     * @return array<string, array{ string, RequestMethod }>
     */
    public static function provide_method_override(): array
    {
        return [
            'PUT' => [ 'PUT', RequestMethod::METHOD_PUT ],
            'PATCH' => [ 'PATCH', RequestMethod::METHOD_PATCH ],
            'DELETE' => [ 'DELETE', RequestMethod::METHOD_DELETE ],
            'GET is ignored' => [ 'GET', RequestMethod::METHOD_POST ],
            'CONNECT is ignored' => [ 'CONNECT', RequestMethod::METHOD_POST ],
        ];
    }
}
