<?php

declare(strict_types=1);

namespace ICanBoogie\HTTP;

use InvalidArgumentException;

/**
 * Maps options to the environment.
 */
final class RequestOptionsMapper
{
    /**
     * Maps options to environment.
     *
     * The options mapped to the environment are removed from the `$options` array. The options
     * that define header fields are kept, see {@see map_headers()}.
     *
     * @param array<RequestOptions::*, mixed> $options Reference to the options.
     * @param array<string, mixed> $env Reference to the environment.
     *
     * @throws InvalidArgumentException on invalid option.
     *
     * @return array{
     *     path_params?: array<int|string, mixed>,
     *     query_params?: array<string, mixed>,
     *     request_params?: array<string, mixed>,
     *     cookie?: array<string, string>,
     *     files?: FileList,
     *     headers?: Headers,
     *     body_stream?: \SplFileObject,
     *     cache_control?: mixed,
     *     content_length?: mixed,
     *     is_xhr?: mixed,
     *     referer?: mixed,
     *     user_agent?: mixed
     * }
     */
    public static function map(array $options, array &$env): array
    {
        foreach ($options as $option => &$value) {
            $mapper = self::get_value_mapper($option);

            if ($mapper) {
                $value = $mapper($value);

                if ($value === null) {
                    unset($options[$option]);
                }

                continue;
            }

            $mapper = self::get_env_mapper($option);

            if ($mapper) {
                $mapper($value, $env);

                unset($options[$option]);

                continue;
            }

            if (self::get_header_mapper($option)) {
                continue;
            }

            throw new InvalidArgumentException("Option not supported: `$option`.");
        }

        return $options;
    }

    /**
     * Maps options to header fields.
     *
     * Options that don't define header fields are ignored.
     *
     * @param array<string, mixed> $options
     *
     * @return Headers The specified instance if no option defines a header field, a modified
     * clone of it otherwise.
     *
     * @throws InvalidArgumentException if a value is not valid for its header field.
     */
    public static function map_headers(array $options, Headers $headers): Headers
    {
        $changed = null;

        foreach ($options as $option => $value) {
            $mapper = self::get_header_mapper($option);

            if ($mapper) {
                $changed ??= clone $headers;
                $mapper($value, $changed);
            }
        }

        return $changed ?? $headers;
    }

    /**
     * @phpstan-return (callable(mixed $value): mixed)|null
     */
    private static function get_value_mapper(string $option): ?callable
    {
        return [

            RequestOptions::OPTION_PATH_PARAMS => fn($value) => $value,
            RequestOptions::OPTION_QUERY_PARAMS => fn($value) => $value,
            RequestOptions::OPTION_REQUEST_PARAMS => fn($value) => $value,
            RequestOptions::OPTION_COOKIE => fn($value) => $value,
            RequestOptions::OPTION_FILES => fn($value) => ($value instanceof FileList) ? $value : new FileList($value),
            RequestOptions::OPTION_HEADERS => fn($value) => ($value instanceof Headers) ? $value : new Headers($value),
            RequestOptions::OPTION_BODY_STREAM => fn($value) => $value,

        ][$option] ?? null;
    }

    /**
     * Returns request properties mappers.
     *
     * @phpstan-return (callable(mixed $value, array<string, mixed> &$env): mixed)|null
     */
    private static function get_env_mapper(string $option): ?callable
    {
        return [

            RequestOptions::OPTION_IP => function ($value, array &$env) {
                if ($value) {
                    $env['REMOTE_ADDR'] = $value;
                }
            },
            RequestOptions::OPTION_IS_LOCAL => function ($value, array &$env) {
                if ($value) {
                    $env['REMOTE_ADDR'] = '::1';
                }
            },
            RequestOptions::OPTION_METHOD => function ($value, array &$env) {
                if ($value) {
                    $env['REQUEST_METHOD'] = $value;
                }
            },
            RequestOptions::OPTION_PATH => function ($value, array &$env) {
                $env['REQUEST_URI'] = $value;
            }, // TODO-20130521: handle query string
            RequestOptions::OPTION_URI => function ($value, array &$env) {
                $env['REQUEST_URI'] = $value;
                $qs = strpos($value, '?');
                $env['QUERY_STRING'] = $qs === false ? '' : substr($value, $qs + 1);
            },

        ][$option] ?? null;
    }

    /**
     * Returns header fields mappers.
     *
     * @phpstan-return (callable(mixed $value, Headers $headers): void)|null
     */
    private static function get_header_mapper(string $option): ?callable
    {
        return [

            RequestOptions::OPTION_CACHE_CONTROL => function ($value, Headers $headers) {
                $headers[Headers::HEADER_CACHE_CONTROL] = $value;
            },
            RequestOptions::OPTION_CONTENT_LENGTH => function ($value, Headers $headers) {
                $headers[Headers::HEADER_CONTENT_LENGTH] = $value;
            },
            RequestOptions::OPTION_IS_XHR => function ($value, Headers $headers) {
                $headers['X-Requested-With'] = $value ? 'XMLHttpRequest' : null;
            },
            RequestOptions::OPTION_REFERER => function ($value, Headers $headers) {
                $headers['Referer'] = $value;
            },
            RequestOptions::OPTION_USER_AGENT => function ($value, Headers $headers) {
                $headers['User-Agent'] = $value;
            },

        ][$option] ?? null;
    }
}
