<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;

final readonly class Genid implements ServiceProvider
{
    public const string ID = 'genid';
    public const string REFERENCE = 'https://www.w3.org/TR/rdf11-concepts/#section-skolemization';
    public const string ID_PATTERN = '(?![A-Za-z0-9._~-]*\.\.)[A-Za-z0-9_-][A-Za-z0-9._~-]{0,254}';
    public const array METHODS = ['GET', 'HEAD'];
    private const array HEADERS = ['Cache-Control' => ['no-store'], 'X-Content-Type-Options' => ['nosniff']];

    public function __construct(private GenidHandler|string $source)
    {
        if ($source instanceof GenidHandler) {
            return;
        }
        if (str_contains($source, '?')) {
            throw new InvalidArgumentException('Expected a genid redirect base without a query.');
        }
        self::target($source);
        self::target(self::destination($source, str_repeat('a', 255)));
    }

    public static function path(): ServicePath
    {
        return new ServicePath(self::ID, [new PathParameter('id', str_replace('~', '\\~', self::ID_PATTERN))]);
    }

    public function definition(): ServiceDefinition
    {
        return new ServiceDefinition(
            self::path(),
            self::METHODS,
            [200, 303, 404],
            ['Cache-Control', 'X-Content-Type-Options', 'Content-Type', 'Location'],
            requiresHttps: false,
        );
    }

    /** @param array<string, string> $parameters */
    public function handle(EndpointContext $request, array $parameters): EndpointResult
    {
        $id = $parameters['id'] ?? '';
        if ($request->path !== '/.well-known/genid/' . $id || self::path()->match($request->path) !== $parameters) {
            return new EndpointResult(404, self::HEADERS);
        }
        $result = \is_string($this->source)
            ? self::destination($this->source, $id)
            : $this->source->lookup(Origin::fromString($request->origin), $id);
        if ($result === null) {
            return new EndpointResult(404, self::HEADERS);
        }
        if (\is_string($result)) {
            return new EndpointResult(303, self::HEADERS + ['Location' => [self::target($result)]]);
        }

        return new EndpointResult(200, self::HEADERS + ['Content-Type' => [$result->mediaType]], $result->body);
    }

    private static function destination(string $base, string $id): string
    {
        return rtrim($base, '/') . '/' . $id;
    }

    private static function target(string $uri): string
    {
        if (!EndpointUri::isSafeRedirectTarget($uri)) {
            throw new InvalidArgumentException('Unsafe genid redirect target.');
        }

        return $uri;
    }
}
