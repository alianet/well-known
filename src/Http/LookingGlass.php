<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
use InvalidArgumentException;
use SensitiveParameter;
use Throwable;

final readonly class LookingGlass implements ServiceProvider
{
    public const string ID = 'looking-glass';
    public const string BASE = '/.well-known/looking-glass/';
    public const string TEMPLATE = self::BASE . 'v1/{command}';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc8522.html#section-2';
    public const string MEDIA_TYPE = 'application/json';
    public const array METHODS = ['GET', 'HEAD'];
    public const int MAX_BYTES = 1048576;
    private const array HEADERS = ['Cache-Control' => ['no-store'], 'X-Content-Type-Options' => ['nosniff']];
    private const array PATTERNS = [
        'host' => '[a-zA-Z0-9:][a-zA-Z0-9.:-]{0,252}',
        'addr' => '[a-fA-F0-9:.]{1,45}',
        'prefix' => '(?:0|[1-9][0-9]{0,2})',
        'number' => '(?:0|[1-9][0-9]{0,8})',
    ];

    private function __construct(private ServicePath $path, private LookingGlassHandler|string $source) {}

    /** @return list<ServicePath> */
    public static function paths(): array
    {
        $host = new PathParameter('host', self::PATTERNS['host']);
        $addr = new PathParameter('addr', self::PATTERNS['addr']);
        $prefix = new PathParameter('prefix', self::PATTERNS['prefix']);

        return [
            new ServicePath(self::ID, ['v1', 'ping', $host]),
            new ServicePath(self::ID, ['v1', 'traceroute', $host]),
            new ServicePath(self::ID, ['v1', 'show', 'route', $addr]),
            new ServicePath(self::ID, ['v1', 'show', 'route', $addr, $prefix]),
            new ServicePath(self::ID, ['v1', 'show', 'bgp', 'summary']),
            new ServicePath(self::ID, ['v1', 'show', 'bgp', 'neighbors', $addr]),
            new ServicePath(self::ID, ['v1', 'show', 'bgp', $addr]),
            new ServicePath(self::ID, ['v1', 'show', 'bgp', $addr, $prefix]),
            new ServicePath(self::ID, ['v1', 'routers']),
            new ServicePath(self::ID, ['v1', 'routers', new PathParameter('number', self::PATTERNS['number'])]),
            new ServicePath(self::ID, ['v1', 'cmd']),
        ];
    }

    /** Version and command expression for adapters. Semantic checks still run at the application. */
    public static function commandPattern(ServicePath $path): string
    {
        $parts = [];
        foreach ($path->segments as $segment) {
            $parts[] = $segment instanceof PathParameter ? self::PATTERNS[$segment->name] : '(?i:' . $segment . ')';
        }

        return implode('/', $parts);
    }

    /** @return list<self> */
    public static function providers(LookingGlassHandler|string $source): array
    {
        if (\is_string($source) && (preg_match('~\A(?:/[a-zA-Z0-9_-]+)+\z~', $source) !== 1 || \strlen($source) > 256)) {
            throw new InvalidArgumentException('Expected a same-origin Looking Glass base path.');
        }

        return array_map(static fn(ServicePath $path): self => new self($path, $source), self::paths());
    }

    public static function originIssue(Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        return $origin->scheme === 'https' ? null : new ValidationIssue(
            'invalid_origin',
            $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
            '',
            'Strict Looking Glass publication requires HTTPS.',
            self::REFERENCE,
        );
    }

    public function definition(): ServiceDefinition
    {
        return new ServiceDefinition(
            $this->path,
            self::METHODS,
            \is_string($this->source) ? [307, 400] : [200, 400, 500, 502, 504],
            [...array_keys(self::HEADERS), 'Content-Type', 'Location'],
        );
    }

    /** @param array<string, string> $parameters */
    public function handle(#[SensitiveParameter] EndpointContext $request, array $parameters): EndpointResult
    {
        if ($this->path->match($request->path) !== $parameters) {
            return LookingGlassResponse::error(400);
        }
        $query = LookingGlassQuery::parse($request->rawQuery);
        if ($query === null || !LookingGlassQuery::validTarget($parameters, $query)) {
            return LookingGlassResponse::error(400);
        }
        if (\is_string($this->source)) {
            $target = $this->source . '/' . strtolower(substr($request->path, \strlen(self::BASE)));
            if ($query !== []) {
                $target .= '?' . http_build_query($query, '', '&', \PHP_QUERY_RFC3986);
            }

            return EndpointUri::isSafeRedirectTarget($target)
                ? new EndpointResult(307, self::HEADERS + ['Location' => [$target]])
                : LookingGlassResponse::error(400);
        }
        $command = implode('/', array_filter(\array_slice($this->path->segments, 1), 'is_string'));
        if (isset($parameters['number'])) {
            $command = 'routers/{number}';
        }
        $arguments = LookingGlassQuery::arguments($parameters, $query);
        try {
            $response = $this->source->handle(Origin::fromString($request->origin), $command, $arguments);

            return LookingGlassResponse::render($response, $command, $arguments);
        } catch (Throwable) {
            return LookingGlassResponse::error(500);
        }
    }
}
