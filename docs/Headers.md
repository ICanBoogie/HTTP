# Headers

HTTP headers are represented by a [Headers][] instance. They are used by requests and responses, and may be used to
create the headers string of the `mail()` command as well.

A [Headers][] instance can be used as an array but getters and setters are recommended for commonly used headers:

```php
<?php

use ICanBoogie\HTTP\Headers;

$headers = new Headers();
$headers['Cache-Control'] = 'public, max-age=3600, no-transform';
$headers->cache_control = 'public, max-age=3600, no-transform';

echo $headers->cache_control->max_age;
```

Headers of the current request are created from `$_SERVER` with `Headers::from_server($_SERVER)`, which keeps the
`HTTP_*` keys, plus `CONTENT_TYPE` and `CONTENT_LENGTH`, and normalizes their names (`HTTP_USER_AGENT` becomes
`User-Agent`). The constructor takes header fields as they are.

Apache drops the `Authorization` header unless a rewrite rule passes it along, so
`Headers::from_server()` also reads it from `X-HTTP_AUTHORIZATION`, `X_HTTP_AUTHORIZATION`,
`REDIRECT_HTTP_AUTHORIZATION` and `REDIRECT_X_HTTP_AUTHORIZATION`, the first one defined, unless
`HTTP_AUTHORIZATION` is. `Request::$authorization` returns the value of the header.

Field names are case-insensitive: `$headers['content-type']` and `$headers['Content-Type']` are the same field.
Names defined by the `Headers::HEADER_*` constants are sent with the spelling of the constant (`ETag`, `Content-Type`),
other names keep the spelling they were first given.

Names must be valid HTTP tokens, and values must not contain NUL, CR or LF characters, otherwise an
`InvalidArgumentException` is thrown, when the value is set or assigned, including to a property such as
`$headers->content_disposition->filename`. This prevents header injection, for instance when redirecting to a user
provided URL.

Here is an overview of header usage:

```php
<?php

namespace ICanBoogie\HTTP;

$headers = new Headers();

$headers->cache_control = 'public, max-age=3600, no-transform';
$headers->cache_control->no_transform = false;
$headers->cache_control->max_age = 7200;

echo $headers->cache_control; // public, max-age=7200

$headers->content_type = 'text/plain';
$headers->content_type->type = 'application/xml';
$headers->content_type->charset = 'utf-8';

echo $headers->content_type; // application/xml; charset=utf-8

$headers->content_length = 123;

$headers->content_disposition->type = 'attachment';
$headers->content_disposition->filename = 'été.jpg';

echo $headers->content_disposition; // attachment; filename="ete.jpg"; filename*=UTF-8''%C3%A9t%C3%A9.jpg

$headers->etag = "ABC123";

$headers->date = 'now';
$headers->expires = '+1 hour';
$headers->if_modified_since = '-1 hour';
$headers->if_unmodified_since = '-1 hour';
$headers->last_modified = '2022-01-01';
$headers->retry_after = '+1 hour';
$headers->retry_after = 123;

$headers->location = 'to/the/moon';

$headers['X-My-Header'] = 'Some value';
echo $headers['X-My-Header']; // 'Some value';
```

## Limitations

A header field holds a single value. There is no support for fields that appear more than once in a message, such as
`Set-Cookie`, nor for list-based fields that are kept as separate lines, such as `Link`. A list-based field that can be
sent as a comma-separated list, such as `Vary`, can be set as a single string:

```php
<?php

$headers['Vary'] = 'Accept-Encoding, Accept-Language';
```

Cookies are not implemented either. The request only exposes the `$_COOKIE` super global through `Request::$cookie`.
To set cookies on a response, use PHP's `setcookie()`, which adds its own `Set-Cookie` fields, and those are sent with
the response. Do not define `Set-Cookie` in a [Headers][] instance, because header fields are sent with `header()`,
which replaces the fields already defined with the same name, including those added by `setcookie()`.

Some headers have extended implementation to help to manipulate their data:

```php
<?php

use ICanBoogie\HTTP\Headers;

$headers = new Headers();
$headers->cache_control->cacheable = 'public';
$headers->cache_control->max_age = 3600;
$headers->cache_control->no_transform = true;
```

Assigning `null` to a header removes that header:

```php

use ICanBoogie\HTTP\Headers;

$headers = new Headers();
$headers->location = '/to/the/moon';
$headers->location = null; // Removes the `Location` header
```

## Cache-Control

The `Cache-Control` header is represented by a [CacheControl][] instance. Directives can be set at
once using a plain string, or individually using the properties of the [CacheControl][] instance.
The directives of [RFC 9111](https://www.rfc-editor.org/rfc/rfc9111#section-5.2) are supported, as well as `immutable`
(RFC 8246), `stale-while-revalidate` and `stale-if-error` (RFC 5861). Other `name=value` directives are available
through the `extensions` property and are rendered back.

```php
<?php

use ICanBoogie\HTTP\Headers;

$headers = new Headers();
$headers['Cache-Control'] = 'public, max-age=3600, no-transform';
$headers->cache_control = 'public, max-age=3600, no-transform';

echo $headers->cache_control; // public, max-age=3600, no-transform
echo $headers->cache_control->cacheable; // public
echo $headers->cache_control->max_age; // 3600
echo $headers->cache_control->no_transform; // true

$headers->cache_control->no_transform = false;
$headers->cache_control->max_age = 7200;

echo $headers->cache_control; // public, max-age=7200
```

## Content-Type

The `Content-Type` header is represented by a [ContentType][] instance.

```php
<?php

use ICanBoogie\HTTP\Headers;

$headers = new Headers();
$headers['Content-Type'] = 'text/html; charset=utf-8';
$headers->content_type = 'text/html; charset=utf-8';

echo $headers->content_type->type;    // text/html
echo $headers->content_type->charset; // utf-8

$headers->content_type->type = 'application/xml';

echo $headers->content_type; // application/xml; charset=utf-8
```

## Content-Disposition

The `Content-Disposition` header is represented by a [ContentDisposition][] instance. UTF-8 file names are supported.

```php
<?php

use ICanBoogie\HTTP\Headers;

$headers = new Headers();
$headers['Content-Disposition'] = 'attachment; filename="été.jpg"';
$headers->content_disposition = 'attachment; filename="été.jpg"';

echo $headers->content_disposition->type;     // attachment
echo $headers->content_disposition->filename; // été.jpg

echo $headers->content_disposition; // attachment; filename="ete.jpg"; filename*=UTF-8''%C3%A9t%C3%A9.jpg
```

When a file name requires it, an ASCII fallback is rendered along the UTF-8 name, for user agents
that don't support `filename*`. It's derived from the file name on a best effort basis: some
characters are converted, others are discarded. Define `filename_fallback` to choose it yourself:

```php
<?php

/* @var $headers \ICanBoogie\HTTP\Headers */

$headers->content_disposition->filename = 'été.jpg';
$headers->content_disposition->filename_fallback = 'summer.jpg';

echo $headers->content_disposition; // attachment; filename="summer.jpg"; filename*=UTF-8''%C3%A9t%C3%A9.jpg
```

The fallback must be made of printable ASCII characters, other than `"` and `\`, otherwise an
`InvalidArgumentException` is thrown. Setting `filename` resets it, so define it afterwards.

When a header is parsed, `filename*` takes precedence over `filename`, whatever their order, and
`filename` is kept as the fallback, if it's valid.

## Content-Length

A pair getter/setter is offered to support `Content-Length`, for type safety.

```php
<?php

use ICanBoogie\HTTP\Headers;

$headers = new Headers();
$headers->content_length = 123;
```

## ETag

A pair getter/setter is offered to support the `ETag` header, for type safety.

```php
<?php

use ICanBoogie\HTTP\Headers;

$headers = new Headers();
$headers->etag = "ABC123";
```

## Location

A pair getter/setter is offered to support the `Location` header, for type safety.

**Note:** An exception is thrown when attempting to assign a blank string e.g. `""`, because redirecting to an empty
location is impossible.

```php
<?php

use ICanBoogie\HTTP\Headers;

$headers = new Headers();
$headers->location = "/to/the/moon";
$headers->location = ""; // Throws an exception
```

## Retry-After

A pair getter/setter is offered to support the `Retry-After` header, for type safety.

Both seconds and date notation are supported.

```php
<?php

use ICanBoogie\HTTP\Headers;

$headers = new Headers();
$headers->retry_after = 123;
$headers->retry_after = '+1 hour';
```

## Server-Timing

The `Server-Timing` header is a list of metrics, represented by a [ServerTiming][] instance. Each
metric has a name, an optional duration in milliseconds, and an optional description. A metric name
must be a valid HTTP token, and a duration cannot be negative (the specification doesn't forbid it,
but it makes no sense), otherwise an `InvalidArgumentException` is thrown. Metrics with the same
name are kept, as the [specification](https://w3c.github.io/server-timing/) allows it. A duration is
rendered with up to 2 decimals.

When a string is parsed, the processing rules of the specification apply: unknown or malformed
parameters are ignored, only the first instance of a parameter is considered, and a `dur` that is
not a number is ignored.

```php
<?php

use ICanBoogie\HTTP\Headers;

$headers = new Headers();
$headers->server_timing->add('db', 53.0);
$headers->server_timing->add('cache', 23.2, 'Cache Read');

echo $headers->server_timing; // db;dur=53, cache;dur=23.2;desc="Cache Read"

$headers->server_timing = 'app;dur=47.2';
```

## Date, Expires, If-Modified-Since, If-Unmodified-Since, and Last-Modified

All date related headers are represented by a [Date][] instance, and can be specified as Unix timestamp, strings
or `DateTimeInterface` instances.

```php
<?php

use ICanBoogie\HTTP\Headers;

$headers = new Headers();
$headers->date = 'now';
$headers->expires = '+1 hour';
$headers->if_modified_since = '-1 hour';
$headers->if_unmodified_since = '-1 hour';
$headers->last_modified = '2022-01-01';
```

[Headers]:            ../lib/Headers.php
[CacheControl]:       ../lib/Headers/CacheControl.php
[ContentDisposition]: ../lib/Headers/ContentDisposition.php
[ContentType]:        ../lib/Headers/ContentType.php
[Date]:               ../lib/Headers/Date.php
[ServerTiming]:       ../lib/Headers/ServerTiming.php
