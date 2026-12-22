<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
use SensitiveParameter;

final readonly class StunKey implements ServiceProvider
{
    public const string ID = 'stun-key';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc7635.html#section-4.1.1';
    public const array METHODS = ['GET', 'HEAD'];
    public const string MEDIA_TYPE = 'application/json';
    private const array HEADERS = [
        'Cache-Control' => ['private, no-store'],
        'X-Content-Type-Options' => ['nosniff'],
        'X-Accel-Buffering' => ['no'],
    ];

    public function __construct(#[SensitiveParameter] private StunKeyHandler $handler) {}

    /** @return list<ServicePath> */
    public static function paths(): array
    {
        return [new ServicePath(self::ID)];
    }

    public static function originIssue(Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        return $origin->scheme === 'https' ? null : new ValidationIssue(
            'invalid_origin',
            Severity::Error,
            '',
            'STUN key delivery requires HTTPS and mutual TLS in the ' . $profile->value . ' profile.',
            self::REFERENCE,
        );
    }

    public function definition(): ServiceDefinition
    {
        return new ServiceDefinition(self::paths()[0], self::METHODS, [200, 400, 403, 404, 500], [...array_keys(self::HEADERS), 'Content-Type']);
    }

    /** @param array<string, string> $parameters */
    public function handle(#[SensitiveParameter] EndpointContext $request, array $parameters): EndpointResult
    {
        if ($parameters !== [] || $request->path !== self::paths()[0]->template) {
            return new EndpointResult(404, self::HEADERS);
        }
        $origin = Origin::fromString($request->origin);
        $query = self::query($request->rawQuery);
        if ($query === null || $request->body !== '' || !\in_array($request->method, self::METHODS, true)) {
            return new EndpointResult(400, self::HEADERS);
        }
        [$service, $name] = $query;
        if ($origin->scheme !== 'https' || !$this->handler->authorizeClientCertificate($origin, $service, $name)) {
            return new EndpointResult(403, self::HEADERS);
        }
        $headers = self::HEADERS + ['Content-Type' => [self::MEDIA_TYPE]];
        if ($request->method === 'HEAD') {
            return new EndpointResult(200, $headers);
        }

        return self::response($this->handler->issue($origin, $service, $name));
    }

    /** @return array{string, string}|null */
    private static function query(#[SensitiveParameter] string $raw): ?array
    {
        if (\strlen($raw) > 1024 || substr_count($raw, '&') !== 1 || preg_match('/%(?![\da-f]{2})/i', $raw) !== 0) {
            return null;
        }
        $values = [];
        foreach (explode('&', $raw) as $pair) {
            [$key, $value] = explode('=', $pair, 2) + [1 => ''];
            $values[rawurldecode($key)] = rawurldecode($value);
        }
        $service = $values['service'] ?? '';
        $name = $values['name'] ?? '';
        if (!\in_array($service, ['stun', 'turn'], true) || preg_match('/\A[A-Za-z0-9._@:+-]{1,255}\z/', $name) !== 1) {
            return null;
        }

        return [$service, $name];
    }

    /** @param array<string, mixed> $material */
    private static function response(#[SensitiveParameter] array $material): EndpointResult
    {
        $key = $material['key'] ?? null;
        $kid = $material['kid'] ?? null;
        $exp = $material['exp'] ?? null;
        if (!\is_string($key) || \strlen($key) !== 32 || stripos($key, 'PRIVATE KEY-----') !== false
            || !\is_string($kid) || preg_match('~\A[A-Za-z0-9+/_=-]{1,128}\z~', $kid) !== 1
            || !\is_int($exp) || $exp <= time()) {
            return new EndpointResult(500, self::HEADERS);
        }
        $body = json_encode([
            'k' => rtrim(strtr(base64_encode($key), '+/', '-_'), '='),
            'exp' => $exp,
            'kid' => $kid,
            'enc' => 'A256GCM',
        ], \JSON_THROW_ON_ERROR);

        return new EndpointResult(200, self::HEADERS + ['Content-Type' => [self::MEDIA_TYPE]], $body);
    }
}
