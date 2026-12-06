<?php

declare(strict_types=1);

namespace Olostep;

/**
 * Checks a base URL: an HTTPS origin, or plain HTTP on a loopback IP address such as a local test server.
 *
 * @internal
 */
final class Origin
{
    private const IPV4_LOOPBACK_PREFIX = '127.';
    private const IPV6_LOOPBACK = '::1';
    private const UNSAFE_CHARACTERS = '/[\x00-\x20\x7f\\\\]/';
    private const ROOT_PATHS = ['', '/'];

    /** @return string the origin without a trailing slash */
    public static function parse(#[\SensitiveParameter] string $value): string
    {
        $parts = parse_url($value);
        if ($parts === false || !self::isOrigin($value, $parts)) {
            throw new \InvalidArgumentException('base_url must be an origin without credentials, path, query, or fragment.');
        }
        if (!self::allowedScheme(strtolower($parts['scheme'] ?? ''), $parts['host'] ?? '')) {
            throw new \InvalidArgumentException('base_url must use HTTPS, except HTTP on a loopback IP address such as 127.0.0.1 or [::1].');
        }
        return rtrim($value, '/');
    }

    /**
     * True for a loopback IP address: 127.0.0.0/8, or ::1 in brackets as a URL writes it. A host name, also
     * "localhost", is never loopback here, because DNS decides where a name goes.
     */
    public static function isLoopback(string $host): bool
    {
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $address = substr($host, 1, -1);
            return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false && inet_pton($address) === inet_pton(self::IPV6_LOOPBACK);
        }
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && str_starts_with($host, self::IPV4_LOOPBACK_PREFIX);
    }

    /** @param array<string,int|string> $parts */
    private static function isOrigin(string $value, array $parts): bool
    {
        $scheme_and_host = isset($parts['scheme'], $parts['host']);
        $no_credentials = !isset($parts['user']) && !isset($parts['pass']);
        $no_query_or_fragment = !array_key_exists('query', $parts) && !array_key_exists('fragment', $parts);
        $no_path = in_array($parts['path'] ?? '', self::ROOT_PATHS, true);
        $safe_characters = preg_match(self::UNSAFE_CHARACTERS, $value) !== 1;
        return $scheme_and_host && $no_credentials && $no_query_or_fragment && $no_path && $safe_characters;
    }

    private static function allowedScheme(string $scheme, string $host): bool
    {
        return $scheme === 'https' || ($scheme === 'http' && self::isLoopback($host));
    }
}
