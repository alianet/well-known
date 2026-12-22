<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;

final readonly class Ni implements ServiceProvider
{
    public const string ID = 'ni';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc6920.html#section-4';
    public const array METHODS = ['GET', 'HEAD'];
    private const array HEADERS = ['Cache-Control' => ['no-store'], 'X-Content-Type-Options' => ['nosniff']];
    private const array SUITES = [
        'sha-256' => ['sha256', 32],
        'sha-256-128' => ['sha256', 16],
        'sha-256-120' => ['sha256', 15],
        'sha-256-96' => ['sha256', 12],
        'sha-256-64' => ['sha256', 8],
        'sha-256-32' => ['sha256', 4],
        'sha-384' => ['sha384', 48],
        'sha-512' => ['sha512', 64],
        'sha3-224' => ['sha3-224', 28],
        'sha3-256' => ['sha3-256', 32],
        'sha3-384' => ['sha3-384', 48],
        'sha3-512' => ['sha3-512', 64],
    ];

    public function __construct(private NiHandler|string $source)
    {
        if ($source instanceof NiHandler) {
            return;
        }

        if (str_contains($source, '?')) {
            throw new InvalidArgumentException('Expected an NI redirect base without a query.');
        }
        self::target($source);
        self::target(rtrim($source, '/') . '/sha3-512/' . str_repeat('A', 86));
    }

    public static function path(): ServicePath
    {
        return new ServicePath(self::ID, [
            new PathParameter('algorithm', implode('|', array_keys(self::SUITES))),
            new PathParameter('digest', '[A-Za-z0-9_-]{6,86}'),
        ]);
    }

    public static function digest(NiObject $object, string $algorithm = 'sha-256'): string
    {
        [$function, $bytes] = self::SUITES[$algorithm] ?? throw new InvalidArgumentException('Unsupported NI algorithm.');
        $raw = substr(hash($function, $object->body, true), 0, $bytes);

        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /** Canonical algorithm/digest pairs for HTTP adapters, including zero unused bits. */
    public static function pairPattern(): string
    {
        $pairs = [];
        foreach (self::SUITES as $name => [, $bytes]) {
            $tail = match ($bytes % 3) {
                1 => '[AQgw]',
                2 => '[AEIMQUYcgkosw048]',
                default => '',
            };
            $pairs[] = $name . '/[A-Za-z0-9_-]{' . intdiv($bytes * 8, 6) . '}' . $tail;
        }

        return '(?:' . implode('|', $pairs) . ')';
    }

    public function definition(): ServiceDefinition
    {
        return new ServiceDefinition(
            self::path(),
            self::METHODS,
            [200, 307, 400, 404, 406],
            ['Cache-Control', 'X-Content-Type-Options', 'Content-Type', 'Location'],
            requiresHttps: false,
        );
    }

    /** @param array<string, string> $parameters */
    public function handle(EndpointContext $request, array $parameters): EndpointResult
    {
        $algorithm = $parameters['algorithm'] ?? '';
        $digest = $parameters['digest'] ?? '';
        $pair = $algorithm . '/' . $digest;
        if ($request->path !== '/.well-known/ni/' . $pair || preg_match('~\A' . self::pairPattern() . '\z~', $pair) !== 1) {
            return new EndpointResult(404, self::HEADERS);
        }
        $type = self::contentType($request->rawQuery);
        if ($type === false) {
            return new EndpointResult(400, self::HEADERS);
        }

        $result = \is_string($this->source)
            ? rtrim($this->source, '/') . '/' . $pair
            : $this->source->lookup(Origin::fromString($request->origin), $algorithm, $digest);
        if ($result === null) {
            return new EndpointResult(404, self::HEADERS);
        }
        if (\is_string($result)) {
            return new EndpointResult(307, self::HEADERS + ['Location' => [self::target($result)]]);
        }

        return self::objectResponse($result, $algorithm, $digest, $type);
    }

    private static function objectResponse(NiObject $result, string $algorithm, string $digest, ?string $type): EndpointResult
    {
        if (!hash_equals(self::digest($result, $algorithm), $digest)) {
            throw new InvalidArgumentException('Object does not match the ni name.');
        }
        if ($type !== null && $type !== $result->mediaType) {
            return new EndpointResult(406, self::HEADERS);
        }

        return new EndpointResult(200, self::HEADERS + ['Content-Type' => [$result->mediaType]], $result->body);
    }

    private static function contentType(string $query): string|false|null
    {
        if ($query === '') {
            return null;
        }
        if (
            \strlen($query) > 2048 || preg_match('~[^a-zA-Z0-9._\~!$&\x27()*+,;=:@/?%-]|%(?![\da-fA-F]{2})~', $query) !== 0
            || preg_match('/[\x00-\x1f\x7f-\x9f]/u', rawurldecode($query)) !== 0
        ) {
            return false;
        }
        $type = null;
        foreach (explode('&', $query) as $field) {
            $parts = explode('=', $field, 2);
            if ($parts[0] === '' || !isset($parts[1])) {
                return false;
            }
            if (rawurldecode($parts[0]) !== 'ct') {
                continue;
            }
            $value = strtolower(rawurldecode($parts[1]));
            if ($type !== null || preg_match('~\A[a-z0-9][a-z0-9.+_-]*/[a-z0-9][a-z0-9.+_-]*\z~', $value) !== 1) {
                return false;
            }
            $type = $value;
        }

        return $type;
    }

    private static function target(string $uri): string
    {
        if (!EndpointUri::isSafeRedirectTarget($uri) || stripos(rawurldecode($uri), 'PRIVATE KEY-----') !== false) {
            throw new InvalidArgumentException('Unsafe ni redirect target.');
        }

        return $uri;
    }
}
