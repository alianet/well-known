<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
use InvalidArgumentException;
use SensitiveParameter;

final readonly class Hoba implements ServiceProvider
{
    public const string ID = 'hoba';
    public const string TEMPLATE = '/.well-known/hoba/{operation}';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc7486.html#section-6';
    public const int MAX_FORM = 65536;
    public const int MAX_CHALLENGE = 4096;
    private const array HEADERS = ['Cache-Control' => ['no-store'], 'X-Content-Type-Options' => ['nosniff']];
    private const array ERRORS = [400, 403, 404, 409, 413, 415, 422, 429, 500, 503];

    private function __construct(private ServicePath $path, private HobaHandler|string $source) {}

    /** @return list<ServicePath> */
    public static function paths(): array
    {
        return array_map(static fn(string $op): ServicePath => new ServicePath(self::ID, [$op]), ['register', 'logout', 'getchal']);
    }

    /** @return list<self> */
    public static function providers(HobaHandler|string $source): array
    {
        $providers = [];
        foreach (self::paths() as $path) {
            $target = $source;
            if (\is_string($source)) {
                $target = $source . '/' . basename($path->template);
                if (!str_starts_with($source, '/') || str_contains($source, '?') || !EndpointUri::isSafeRedirectTarget($target)) {
                    throw new InvalidArgumentException('Expected a safe same-origin HOBA redirect base path.');
                }
            }
            $providers[] = new self($path, $target);
        }

        return $providers;
    }

    public static function originIssue(Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        return $origin->scheme === 'https' ? null : new ValidationIssue(
            'invalid_origin',
            $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
            '',
            'Strict HOBA publication requires HTTPS.',
            self::REFERENCE,
        );
    }

    public function definition(): ServiceDefinition
    {
        return new ServiceDefinition(
            $this->path,
            ['POST'],
            [...self::ERRORS, ...(\is_string($this->source) ? [307] : [200, 204])],
            [...array_keys(self::HEADERS), 'Content-Type', 'Hobareg', 'Location'],
            $this->path->segments[0] === 'register' ? self::MAX_FORM : 0,
        );
    }

    /** @param array<string, string> $parameters */
    public function handle(#[SensitiveParameter] EndpointContext $request, array $parameters): EndpointResult
    {
        if ($parameters !== [] || $this->path->template !== $request->path) {
            return new EndpointResult(404, self::HEADERS);
        }
        $operation = basename($request->path);
        $fields = [];
        if ($operation === 'register') {
            $type = self::header($request, 'Content-Type');
            if (preg_match('~\Aapplication/x-www-form-urlencoded(?: *; *charset=(?:utf-8|"utf-8"))? *\z~i', $type) !== 1) {
                return new EndpointResult(415, self::HEADERS);
            }
            $fields = HobaRegistration::parse($request->body);
            if ($fields === null) {
                return new EndpointResult(400, self::HEADERS);
            }
        }
        if ($operation === 'logout' && !self::hasCredentials($request)) {
            return new EndpointResult(403, self::HEADERS);
        }
        if (\is_string($this->source)) {
            return new EndpointResult(307, self::HEADERS + ['Location' => [$this->source]]);
        }

        return self::response($operation, $this->source->handle($request, $operation, $fields));
    }

    private static function header(#[SensitiveParameter] EndpointContext $request, string $key): string
    {
        $items = [];
        foreach ($request->headers as $name => $values) {
            if (strcasecmp($name, $key) !== 0) {
                continue;
            }
            array_push($items, ...$values);
        }

        return \count($items) === 1 ? $items[0] : '';
    }

    private static function hasCredentials(#[SensitiveParameter] EndpointContext $request): bool
    {
        $auth = self::header($request, 'Authorization');
        if (\strlen($auth) > 16384 || preg_match('/\AHOBA +result *= *("?)([a-z0-9_=-]+(?:\.[a-z0-9_=-]+){3})\1\z/i', $auth, $match) !== 1) {
            return false;
        }
        foreach (explode('.', $match[2]) as $part) {
            if (!HobaRegistration::validBase64Url($part)) {
                return false;
            }
        }

        return true;
    }

    private static function response(string $operation, #[SensitiveParameter] EndpointResult $result): EndpointResult
    {
        $status = $result->statusCode;
        if ($result->body === '' && $result->headers === [] && \in_array($status, self::ERRORS, true)) {
            return new EndpointResult($status, self::HEADERS);
        }
        if ($operation === 'getchal' && $status === 200 && $result->headers === []) {
            return self::challenge($result->body);
        }
        if ($result->body === '' && \in_array($status, [200, 204], true)) {
            if ($operation === 'logout' && $result->headers === []) {
                return new EndpointResult($status, self::HEADERS);
            }
            if ($operation === 'register' && self::validRegistration($result)) {
                return new EndpointResult($status, self::HEADERS + $result->headers);
            }
        }

        return new EndpointResult(500, self::HEADERS);
    }

    private static function validRegistration(EndpointResult $result): bool
    {
        $headers = array_change_key_case($result->headers);
        return \count($result->headers) === 1 && isset($headers['hobareg']) && \count($headers['hobareg']) === 1
            && \in_array(strtolower($headers['hobareg'][0]), ['regok', 'reginwork'], true);
    }

    private static function challenge(#[SensitiveParameter] string $body): EndpointResult
    {
        if (\strlen($body) <= self::MAX_CHALLENGE) {
            $value = str_replace(["\r", "\n", "\t", ' '], '', $body);
            if (HobaRegistration::validBase64Url($value)) {
                return new EndpointResult(200, self::HEADERS + ['Content-Type' => ['text/plain']], $value);
            }
        }

        return new EndpointResult(500, self::HEADERS);
    }
}
