<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;

final readonly class AcmeChallenge implements ServiceProvider
{
    public const string ID = 'acme-challenge';
    public const string MEDIA_TYPE = 'application/octet-stream';
    public const string TOKEN_PATTERN = '[A-Za-z0-9_-]{22,255}';
    public const array METHODS = ['GET', 'HEAD'];
    private const array HEADERS = ['Cache-Control' => ['no-store']];

    public function __construct(private AcmeChallengeStore|Origin $source) {}

    public static function redirect(string $origin, string $target): self
    {
        $destination = Origin::fromString($target);
        if ($destination->key() === Origin::fromString($origin)->key()) {
            throw new InvalidArgumentException('Expected a separate ACME challenge origin.');
        }

        return new self($destination);
    }

    public static function path(): ServicePath
    {
        return new ServicePath(self::ID, [new PathParameter('token', self::TOKEN_PATTERN)]);
    }

    public function definition(): ServiceDefinition
    {
        return new ServiceDefinition(
            self::path(),
            self::METHODS,
            $this->source instanceof Origin ? [302, 404] : [200, 404],
            ['Cache-Control', $this->source instanceof Origin ? 'Location' : 'Content-Type'],
            requiresHttps: false,
        );
    }

    /** @param array<string, string> $parameters */
    public function handle(EndpointContext $request, array $parameters): EndpointResult
    {
        $token = $parameters['token'] ?? '';
        $origin = Origin::fromString($request->origin);
        if (
            $request->path !== '/.well-known/' . self::ID . '/' . $token
            || preg_match('/\A' . self::TOKEN_PATTERN . '\z/', $token) !== 1
        ) {
            return new EndpointResult(404, self::HEADERS);
        }
        if ($this->source instanceof Origin) {
            if ($origin->key() === $this->source->key()) {
                return new EndpointResult(404, self::HEADERS);
            }

            return new EndpointResult(302, self::HEADERS + ['Location' => [$this->source->canonical() . $request->path]]);
        }

        $body = $this->source->lookup($origin, $token);
        if ($body === null) {
            return new EndpointResult(404, self::HEADERS);
        }
        // RFC 8555 §8.1. A SHA-256 thumbprint occupies 43 unpadded base64url characters.
        if (
            \strlen($body) !== \strlen($token) + 44 || !str_starts_with($body, $token . '.')
            || preg_match('/\A[A-Za-z0-9_-]{42}[AEIMQUYcgkosw048]\z/', substr($body, -43)) !== 1
        ) {
            throw new InvalidArgumentException('Invalid ACME key authorization.');
        }

        return new EndpointResult(200, self::HEADERS + ['Content-Type' => [self::MEDIA_TYPE]], $body);
    }
}
