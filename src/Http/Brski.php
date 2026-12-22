<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
use InvalidArgumentException;
use stdClass;

final readonly class Brski implements ServiceProvider
{
    public const string ID = 'brski';
    public const string TEMPLATE = '/.well-known/brski/{operation}';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc8995.html#section-5';
    public const int MAX_BYTES = 1048576;
    private const string CMS = 'application/voucher-cms+json';
    private const string JWS = 'application/voucher-jws+json';
    private const string JOSE = 'application/jose+json';
    private const string JSON = 'application/json';
    private const string CERTS = 'application/pkcs7-mime; smime-type=certs-only';
    private const array HEADERS = ['Cache-Control' => ['no-store'], 'X-Content-Type-Options' => ['nosniff']];

    // IANA BRSKI Well-Known URIs. Map each request type to its successful response type.
    private const array TYPES = [
        'requestvoucher' => [self::CMS => self::CMS, self::JWS => self::JWS],
        'voucher_status' => [self::JSON => '', self::JOSE => ''],
        'requestauditlog' => [self::CMS => self::JSON],
        'enrollstatus' => [self::JSON => '', self::JOSE => ''],
        'requestenroll' => [self::JOSE => self::CERTS],
        'wrappedcacerts' => ['' => self::JOSE],
        'tpvr' => [self::JSON => self::JWS],
        'tper' => [self::JSON => self::JOSE],
        'svr' => [self::JWS => self::JOSE],
        'scac' => [self::JOSE => ''],
        'ser' => [self::CERTS => self::JOSE],
        'qps' => [self::JOSE => self::JOSE],
    ];

    private ServicePath $path;

    private function __construct(private string $operation, private BrskiHandler|Origin $source)
    {
        $this->path = new ServicePath(self::ID, [$operation]);
    }

    /** @return list<ServicePath> */
    public static function paths(): array
    {
        return array_map(static fn(string $name): ServicePath => new ServicePath(self::ID, [$name]), array_keys(self::TYPES));
    }

    /** @return list<self> */
    public static function providers(BrskiHandler $handler): array
    {
        return array_map(static fn(string $name): self => new self($name, $handler), array_keys(self::TYPES));
    }

    public static function redirect(string $origin, string $target): self
    {
        $destination = Origin::fromString($target);
        if ($destination->scheme !== 'https' || $destination->key() === Origin::fromString($origin)->key()) {
            throw new InvalidArgumentException('Expected a separate HTTPS destination for BRSKI.');
        }

        return new self('requestvoucher', $destination);
    }

    public static function originIssue(Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        return $origin->scheme === 'https' ? null : new ValidationIssue(
            'invalid_origin',
            $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
            '',
            'Strict BRSKI publication requires HTTPS.',
            self::REFERENCE,
        );
    }

    public function definition(): ServiceDefinition
    {
        $get = $this->operation === 'wrappedcacerts';
        $statuses = [400, 401, 403, 404, 406, 409, 413, 415, 422, 429, 500, 503];
        $headers = ['Cache-Control', 'X-Content-Type-Options', 'Content-Type'];
        if ($this->source instanceof Origin) {
            $statuses[] = 307;
            $headers[] = 'Location';
        } else {
            $statuses[] = 200;
            if ($this->operation === 'requestvoucher') {
                $statuses[] = 202;
                $headers[] = 'Retry-After';
            }
        }

        return new ServiceDefinition(
            $this->path,
            $get ? ['GET', 'HEAD'] : ['POST'],
            $statuses,
            $headers,
            $get ? 0 : self::MAX_BYTES,
        );
    }

    /** @param array<string, string> $parameters */
    public function handle(EndpointContext $request, array $parameters): EndpointResult
    {
        if ($parameters !== [] || $this->path->template !== $request->path) {
            return new EndpointResult(404, self::HEADERS);
        }
        $type = self::contentType($request);
        $responseType = self::TYPES[$this->operation][$type] ?? null;
        if ($responseType === null) {
            return new EndpointResult(415, self::HEADERS);
        }
        if (!$this->validBody($type, $request->body, true)) {
            return new EndpointResult(400, self::HEADERS);
        }
        if ($this->source instanceof Origin) {
            if ($this->source->key() === Origin::fromString($request->origin)->key()) {
                return new EndpointResult(404, self::HEADERS);
            }
            return new EndpointResult(307, self::HEADERS + ['Location' => [$this->source->canonical() . $this->path->template]]);
        }

        return $this->response($this->source->handle($this->operation, $request), $responseType);
    }

    private static function contentType(EndpointContext $request): string
    {
        $types = [];
        foreach ($request->headers as $name => $values) {
            if (strcasecmp($name, 'Content-Type') !== 0) {
                continue;
            }
            array_push($types, ...$values);
        }
        if ($types === []) {
            return '';
        }
        if (\count($types) !== 1 || preg_match('/[\x00-\x1f\x7f]/', $types[0]) !== 0) {
            return 'invalid';
        }
        $type = strtolower(trim($types[0]));
        if (preg_match('~^application/pkcs7-mime *; *smime-type *= *(?:certs-only|"certs-only")$~D', $type) === 1) {
            return self::CERTS;
        }

        return $type === '' ? 'invalid' : $type;
    }

    private function validBody(string $type, string $body, bool $request = false): bool
    {
        if ($type === '') {
            return $body === '';
        }
        if ($body === '' || \strlen($body) > self::MAX_BYTES || stripos($body, 'PRIVATE KEY-----') !== false) {
            return false;
        }

        if (\in_array($type, [self::CMS, self::CERTS], true)) {
            return true;
        }

        return $this->validJson($body, $request && $type === self::JSON);
    }

    private function validJson(string $body, bool $checkFields): bool
    {
        $data = json_decode($body, false, 64);
        if (!$data instanceof stdClass) {
            return false;
        }
        if (!$checkFields) {
            return true;
        }

        return $this->validFields($data);
    }

    private function validFields(stdClass $data): bool
    {
        if ($this->operation === 'tpvr') {
            foreach (['agent-provided-proximity-registrar-cert', 'agent-signed-data'] as $name) {
                $value = $data->{$name} ?? null;
                if (!\is_string($value) || $value === '' || base64_decode($value, true) === false) {
                    return false;
                }
            }

            return true;
        }
        if ($this->operation === 'tper') {
            return ($data->{'enroll-type'} ?? null) === 'enroll-generic-cert';
        }

        return self::validStatus($data);
    }

    private static function validStatus(stdClass $data): bool
    {
        return \is_int($data->version ?? null) && $data->version >= 0 && \is_bool($data->status ?? null)
            && (!property_exists($data, 'reason') || \is_string($data->reason))
            && (!property_exists($data, 'reason-context') || \is_object($data->{'reason-context'}));
    }

    private function response(EndpointResult $result, string $type): EndpointResult
    {
        if ($result->statusCode >= 400) {
            return new EndpointResult($result->statusCode, self::HEADERS + ['Content-Type' => ['text/plain']], 'BRSKI request failed.');
        }
        if ($result->statusCode === 202 && $this->operation === 'requestvoucher') {
            $delay = $result->headers['Retry-After'][0] ?? '';
            if ($result->headers === ['Retry-After' => [$delay]] && preg_match('/\A(?:[1-9]|[1-5][0-9]|60)\z/', $delay) === 1 && $result->body === '') {
                return new EndpointResult(202, self::HEADERS + $result->headers);
            }
        }
        $headers = $type === '' ? [] : ['Content-Type' => [$type]];
        if ($result->statusCode !== 200 || ($result->headers !== [] && $result->headers !== $headers) || !$this->validBody($type, $result->body)) {
            return new EndpointResult(500, self::HEADERS);
        }

        return new EndpointResult(200, self::HEADERS + $headers, $result->body);
    }
}
