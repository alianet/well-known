<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;

final readonly class Cmp implements ServiceProvider
{
    public const string ID = 'cmp';
    public const string BASE = '/.well-known/cmp';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc9811.html#section-3';
    public const string MEDIA_TYPE = 'application/pkixcmp';
    public const int MAX_BYTES = 1048576;
    private const array HEADERS = ['Cache-Control' => ['no-store'], 'X-Content-Type-Options' => ['nosniff']];
    private const array ERRORS = [400, 403, 404, 406, 409, 413, 415, 422, 429, 500, 502, 503, 504];

    // HTTP labels from the IANA CMP Well-Known URI Path Segments registry.
    private const array OPERATIONS = [
        'initialization', 'certification', 'keyupdate', 'pkcs10', 'revocation',
        'getcacerts', 'getrootupdate', 'getcertreqtemplate', 'getcrls', 'nested',
    ];

    private function __construct(private ServicePath $path, private CmpHandler|Origin $source) {}

    /** @return list<ServicePath> */
    public static function paths(mixed $profiles = []): array
    {
        if (!\is_array($profiles) || !array_is_list($profiles) || \count($profiles) > 64) {
            throw new InvalidArgumentException('Expected a list of up to 64 CMP profiles.');
        }
        $prefixes = [[]];
        foreach ($profiles as $name) {
            if (!\is_string($name) || \strlen($name) > 64 || isset($prefixes['p/' . $name])) {
                throw new InvalidArgumentException('Expected unique CMP profile labels up to 64 bytes.');
            }
            $prefixes['p/' . $name] = ['p', $name];
        }
        $paths = [];
        foreach ($prefixes as $segments) {
            $paths[] = new ServicePath(self::ID, $segments);
            foreach (self::OPERATIONS as $operation) {
                $paths[] = new ServicePath(self::ID, [...$segments, $operation]);
            }
        }

        return $paths;
    }

    /**
     * @param list<string> $profiles
     * @return list<self>
     */
    public static function providers(CmpHandler $handler, array $profiles = []): array
    {
        return array_map(static fn(ServicePath $path): self => new self($path, $handler), self::paths($profiles));
    }

    /**
     * @param list<string> $profiles
     * @return list<self>
     */
    public static function redirects(string $origin, string $target, array $profiles = []): array
    {
        $destination = Origin::fromString($target);
        if ($destination->scheme !== 'https' || $destination->key() === Origin::fromString($origin)->key()) {
            throw new InvalidArgumentException('Expected a separate HTTPS destination for CMP.');
        }

        return array_map(static fn(ServicePath $path): self => new self($path, $destination), self::paths($profiles));
    }

    public function definition(): ServiceDefinition
    {
        $redirect = $this->source instanceof Origin;
        return new ServiceDefinition(
            $this->path,
            ['POST'],
            [...self::ERRORS, ...($redirect ? [307] : [200, 201, 202])],
            [...array_keys(self::HEADERS), $redirect ? 'Location' : 'Content-Type'],
            self::MAX_BYTES,
            requiresHttps: false,
        );
    }

    /** @param array<string, string> $parameters */
    public function handle(EndpointContext $request, array $parameters): EndpointResult
    {
        if ($parameters !== [] || $this->path->template !== $request->path) {
            return new EndpointResult(404, self::HEADERS);
        }
        if (!self::acceptsType($request)) {
            return new EndpointResult(415, self::HEADERS);
        }
        if ($request->body === '' || !self::validBytes($request->body)) {
            return new EndpointResult(400, self::HEADERS);
        }
        if ($this->source instanceof Origin) {
            if ($this->source->key() === Origin::fromString($request->origin)->key()) {
                return new EndpointResult(404, self::HEADERS);
            }
            return new EndpointResult(307, self::HEADERS + ['Location' => [$this->source->canonical() . $request->path]]);
        }

        return self::dispatch($this->source, $request);
    }

    private static function dispatch(CmpHandler $handler, EndpointContext $request): EndpointResult
    {
        $segments = explode('/', $request->path);
        $profile = $segments[4] ?? null;
        $operation = $segments[$profile === null ? 3 : 5] ?? null;

        return self::response($handler->handle($request, $profile, $operation));
    }

    private static function acceptsType(EndpointContext $request): bool
    {
        $types = [];
        foreach ($request->headers as $name => $values) {
            if (strcasecmp($name, 'Content-Type') !== 0) {
                continue;
            }
            array_push($types, ...$values);
        }

        return \count($types) === 1 && strtolower(trim($types[0], ' ')) === self::MEDIA_TYPE;
    }

    private static function validBytes(string $body): bool
    {
        return \strlen($body) <= self::MAX_BYTES && stripos($body, 'PRIVATE KEY-----') === false;
    }

    private static function response(EndpointResult $result): EndpointResult
    {
        $body = $result->body;
        $valid = match ($result->statusCode) {
            200 => $body !== '',
            201, 202 => $body === '',
            default => \in_array($result->statusCode, self::ERRORS, true),
        };
        if (!$valid || $result->headers !== [] || !self::validBytes($body)) {
            return new EndpointResult(500, self::HEADERS);
        }

        $headers = $body === '' ? self::HEADERS : self::HEADERS + ['Content-Type' => [self::MEDIA_TYPE]];
        return new EndpointResult($result->statusCode, $headers, $body);
    }
}
