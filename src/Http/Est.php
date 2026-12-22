<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
use InvalidArgumentException;
use SensitiveParameter;

final readonly class Est implements ServiceProvider
{
    public const string ID = 'est';
    public const string TEMPLATE = '/.well-known/est/{operation}';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc7030.html#section-3.2.2';
    public const int MAX_BYTES = 1048576;
    private const array METHODS = [
        'cacerts' => ['GET', 'HEAD'],
        'csrattrs' => ['GET', 'HEAD'],
        'simpleenroll' => ['POST'],
        'simplereenroll' => ['POST'],
    ];
    private const array HEADERS = ['Cache-Control' => ['no-store'], 'X-Content-Type-Options' => ['nosniff']];
    private const array ERRORS = [400, 403, 404, 406, 409, 413, 415, 422, 429, 500, 502, 503, 504];

    private string $operation;
    private ?string $label;

    private function __construct(private ServicePath $path, private EstHandler|Origin $source)
    {
        $parts = explode('/', $path->template);
        $this->operation = $parts[4] ?? $parts[3];
        $this->label = isset($parts[4]) ? $parts[3] : null;
    }

    /** @return list<ServicePath> */
    public static function paths(mixed $labels = []): array
    {
        if (!\is_array($labels) || !array_is_list($labels) || \count($labels) > 64) {
            throw new InvalidArgumentException('Expected a list of up to 64 EST CA labels.');
        }
        $prefixes = [[]];
        $reserved = [...array_keys(self::METHODS), 'fullcmc', 'serverkeygen'];
        foreach ($labels as $label) {
            if (!\is_string($label) || \strlen($label) > 64 || isset($prefixes['/' . $label]) || \in_array(strtolower($label), $reserved, true)) {
                throw new InvalidArgumentException('Expected unique EST CA labels up to 64 bytes excluding operation names.');
            }
            $prefixes['/' . $label] = [$label];
        }
        $paths = [];
        foreach ($prefixes as $segments) {
            foreach (array_keys(self::METHODS) as $operation) {
                $paths[] = new ServicePath(self::ID, [...$segments, $operation]);
            }
        }

        return $paths;
    }

    /**
     * @param list<string> $labels
     * @return list<self>
     */
    public static function providers(EstHandler $handler, array $labels = []): array
    {
        return array_map(static fn(ServicePath $path): self => new self($path, $handler), self::paths($labels));
    }

    /**
     * @param list<string> $labels
     * @return list<self>
     */
    public static function redirects(string $origin, string $target, array $labels = []): array
    {
        $destination = Origin::fromString($target);
        if ($destination->scheme !== 'https' || $destination->key() === Origin::fromString($origin)->key()) {
            throw new InvalidArgumentException('Expected a separate HTTPS destination for EST.');
        }

        return array_map(static fn(ServicePath $path): self => new self($path, $destination), self::paths($labels));
    }

    public static function originIssue(Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        return $origin->scheme === 'https' ? null : new ValidationIssue(
            'invalid_origin',
            $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
            '',
            'Strict EST publication requires HTTPS.',
            self::REFERENCE,
        );
    }

    public function definition(): ServiceDefinition
    {
        $methods = self::METHODS[$this->operation];
        $redirect = $this->source instanceof Origin;

        return new ServiceDefinition(
            $this->path,
            $methods,
            [...self::ERRORS, ...($redirect ? [307] : [200, 202, 204, 401])],
            [...array_keys(self::HEADERS), 'Content-Type', ...($redirect ? ['Location'] : ['WWW-Authenticate', 'Retry-After'])],
            $methods === ['POST'] ? self::MAX_BYTES : 0,
        );
    }

    /** @param array<string, string> $parameters */
    public function handle(#[SensitiveParameter] EndpointContext $request, array $parameters): EndpointResult
    {
        if ($parameters !== [] || $this->path->template !== $request->path) {
            return new EndpointResult(404, self::HEADERS);
        }
        if ($request->method === 'POST') {
            if (!self::acceptsType($request)) {
                return $this->error(415);
            }
            if (!self::validBody($request->body)) {
                return $this->error(400);
            }
        }
        if ($this->source instanceof Origin) {
            if ($this->source->key() === Origin::fromString($request->origin)->key()) {
                return new EndpointResult(404, self::HEADERS);
            }
            return new EndpointResult(307, self::HEADERS + ['Location' => [$this->source->canonical() . $request->path]]);
        }

        return $this->response($this->source->handle($request, $this->label, $this->operation));
    }

    private static function acceptsType(#[SensitiveParameter] EndpointContext $request): bool
    {
        $types = [];
        foreach ($request->headers as $name => $values) {
            if (strcasecmp($name, 'Content-Type') !== 0) {
                continue;
            }
            array_push($types, ...$values);
        }

        return \count($types) === 1 && strtolower(trim($types[0], ' ')) === 'application/pkcs10';
    }

    private static function validBody(#[SensitiveParameter] string $body): bool
    {
        if ($body === '' || \strlen($body) > self::MAX_BYTES) {
            return false;
        }
        $compact = str_replace(["\r", "\n", "\t", ' '], '', $body);
        $bytes = base64_decode($compact, true);

        return $bytes !== false && $bytes !== '' && base64_encode($bytes) === $compact && stripos($bytes, 'PRIVATE KEY-----') === false;
    }

    private function response(EndpointResult $result): EndpointResult
    {
        $status = $result->statusCode;
        if ($status === 200 && $result->headers === [] && self::validBody($result->body)) {
            $type = match ($this->operation) {
                'csrattrs' => 'application/csrattrs',
                'cacerts' => 'application/pkcs7-mime',
                default => 'application/pkcs7-mime; smime-type=certs-only',
            };

            return new EndpointResult(200, self::HEADERS + ['Content-Type' => [$type]], $result->body);
        }
        if ($result->body !== '' || !$this->validEmptyResponse($result)) {
            return $this->error(500);
        }

        return $status >= 400
            ? $this->error($status, $result->headers)
            : new EndpointResult($status, self::HEADERS);
    }

    /** @param array<string, list<string>> $headers */
    private function error(int $status, array $headers = []): EndpointResult
    {
        if (self::METHODS[$this->operation] !== ['POST']) {
            return new EndpointResult($status, self::HEADERS + $headers);
        }
        $reason = match ($status) {
            400 => 'Invalid enrollment request.',
            401 => 'Authentication required.',
            403 => 'Enrollment denied.',
            415 => 'Expected application/pkcs10.',
            default => 'Unable to process enrollment.',
        };

        return new EndpointResult($status, self::HEADERS + $headers + ['Content-Type' => ['text/plain']], $reason);
    }

    private function validEmptyResponse(EndpointResult $result): bool
    {
        $headers = $result->headers;
        return match ($result->statusCode) {
            401 => self::singleHeader($headers, 'WWW-Authenticate', '/\A[A-Za-z][A-Za-z0-9._-]* [ -~]{1,2048}\z/'),
            202 => self::METHODS[$this->operation] === ['POST'] && self::singleHeader($headers, 'Retry-After', '/\A[0-9]{1,9}\z/'),
            204 => $this->operation === 'csrattrs' && $headers === [],
            default => \in_array($result->statusCode, self::ERRORS, true) && $headers === [],
        };
    }

    /** @param array<string, list<string>> $headers */
    private static function singleHeader(array $headers, string $name, string $pattern): bool
    {
        return array_keys($headers) === [$name] && \count($headers[$name]) === 1
            && preg_match($pattern, $headers[$name][0]) === 1 && stripos($headers[$name][0], 'PRIVATE KEY') === false;
    }
}
