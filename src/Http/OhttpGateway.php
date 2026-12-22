<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
use InvalidArgumentException;
use SensitiveParameter;

final readonly class OhttpGateway implements ServiceProvider
{
    public const string ID = 'ohttp-gateway';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc9540.html#section-5';
    public const array METHODS = ['GET', 'HEAD', 'POST'];
    public const string KEYS = 'application/ohttp-keys';
    public const string REQUEST = 'message/ohttp-req';
    public const string RESPONSE = 'message/ohttp-res';
    public const int MAX_BYTES = 1048576;
    private const array HEADERS = ['Cache-Control' => ['no-store'], 'X-Content-Type-Options' => ['nosniff']];
    private const array ERRORS = [400, 403, 404, 406, 413, 415, 417, 422, 429, 500, 502, 503, 504];

    public function __construct(#[SensitiveParameter] private OhttpGatewayHandler|string $source)
    {
        if (\is_string($source) && (str_contains($source, '?') || !EndpointUri::isSafeRedirectTarget($source))) {
            throw new InvalidArgumentException('Expected a fixed local path or HTTPS gateway URL without a query.');
        }
    }

    /** @return list<ServicePath> */
    public static function paths(): array
    {
        return [new ServicePath(self::ID)];
    }

    public static function originIssue(Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        return $origin->scheme === 'https' ? null : new ValidationIssue(
            'invalid_origin',
            $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
            '',
            'Strict OHTTP publication requires HTTPS.',
            self::REFERENCE,
        );
    }

    public function definition(): ServiceDefinition
    {
        $redirect = \is_string($this->source);
        return new ServiceDefinition(
            self::paths()[0],
            self::METHODS,
            [...self::ERRORS, $redirect ? 307 : 200],
            [...array_keys(self::HEADERS), $redirect ? 'Location' : 'Content-Type'],
            self::MAX_BYTES,
        );
    }

    /** @param array<string, string> $parameters */
    public function handle(#[SensitiveParameter] EndpointContext $request, array $parameters): EndpointResult
    {
        if ($parameters !== [] || $request->path !== self::paths()[0]->template) {
            return new EndpointResult(404, self::HEADERS);
        }
        $post = $request->method === 'POST';
        $error = self::requestError($request, $post);
        if ($error !== null) {
            return new EndpointResult($error, self::HEADERS);
        }
        if (\is_string($this->source)) {
            return new EndpointResult(307, self::HEADERS + ['Location' => [$this->source]]);
        }

        $origin = Origin::fromString($request->origin);
        $result = $post
            ? $this->source->encapsulateResponse($origin, $request->body)
            : new EndpointResult(200, body: $this->source->keyConfigurations($origin));

        return self::response($result, $post);
    }

    private static function requestError(EndpointContext $request, bool $post): ?int
    {
        $headers = [];
        foreach ($request->headers as $name => $values) {
            foreach ($values as $value) {
                if (preg_match('/[[:cntrl:]]/', $value) !== 0) {
                    return 400;
                }
                $headers[strtolower($name)][] = strtolower(trim($value));
            }
        }
        if (isset($headers['expect'])) {
            return 417;
        }
        if (!$post) {
            return $request->body === '' ? self::acceptKeys($headers['accept'] ?? []) : 413;
        }

        return self::postError($headers, $request->body);
    }

    /** @param list<string> $values */
    private static function acceptKeys(array $values): ?int
    {
        foreach (explode(',', implode(',', $values)) as $range) {
            if (preg_match('~^application/ohttp-keys *(?:; *q=(1(?:\.0{0,3})?|0\.[0-9]{1,3}))?$~', trim($range), $match) === 1
                && (float) ($match[1] ?? '1') > 0) {
                return null;
            }
        }

        return 406;
    }

    /** @param array<string, list<string>> $headers */
    private static function postError(array $headers, string $body): ?int
    {
        if (($headers['content-type'] ?? []) !== [self::REQUEST] || isset($headers['content-encoding'])) {
            return 415;
        }

        // Seven fixed identifier bytes must be followed by encapsulated data.
        return \strlen($body) <= 7 || stripos($body, 'PRIVATE KEY-----') !== false ? 400 : null;
    }

    private static function response(EndpointResult $result, bool $post): EndpointResult
    {
        $body = $result->body;
        if ($result->headers !== [] || \strlen($body) > self::MAX_BYTES || stripos($body, 'PRIVATE KEY-----') !== false) {
            return new EndpointResult(500, self::HEADERS);
        }
        if ($result->statusCode !== 200) {
            $allowed = $body === '' && \in_array($result->statusCode, self::ERRORS, true);
            return new EndpointResult($allowed ? $result->statusCode : 500, self::HEADERS);
        }
        if ($body === '' || (!$post && !self::framedKeys($body))) {
            return new EndpointResult(500, self::HEADERS);
        }

        return new EndpointResult(200, self::HEADERS + ['Content-Type' => [$post ? self::RESPONSE : self::KEYS]], $body);
    }

    private static function framedKeys(string $body): bool
    {
        $size = \strlen($body);
        for ($offset = 0; $offset < $size; $offset += 2 + $length) {
            if ($offset + 2 > $size) {
                return false;
            }
            $length = \ord($body[$offset]) * 256 + \ord($body[$offset + 1]);
            if ($length < 10 || $offset + 2 + $length > $size) {
                return false;
            }
        }

        return true;
    }
}
