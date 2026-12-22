<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
use InvalidArgumentException;

final readonly class PkiValidation implements ServiceProvider
{
    public const string ID = 'pki-validation';
    public const string REFERENCE = 'https://cabforum.org/working-groups/server/baseline-requirements/documents/CA-Browser-Forum-TLS-BR-2.3.2.pdf';
    public const string FILENAME_PATTERN = '(?![A-Za-z0-9._-]*\.\.)[A-Za-z0-9_-][A-Za-z0-9._-]{0,254}';
    public const string MEDIA_TYPE = 'text/plain';
    public const array METHODS = ['GET', 'HEAD'];
    private const array HEADERS = ['Cache-Control' => ['no-store'], 'X-Content-Type-Options' => ['nosniff']];

    public function __construct(private PkiValidationHandler|string $source)
    {
        if ($source instanceof PkiValidationHandler) {
            return;
        }
        if (str_contains($source, '?') || (parse_url($source, \PHP_URL_PORT) ?? 443) !== 443) {
            throw new InvalidArgumentException('Expected a pki-validation redirect base on the default port without a query.');
        }
        self::validateTarget($source);
        self::validateTarget(self::destination($source, str_repeat('a', 255)));
    }

    public static function path(): ServicePath
    {
        return new ServicePath(self::ID, [new PathParameter('filename', self::FILENAME_PATTERN)]);
    }

    public static function originIssue(Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        if ($origin->isQualifiedDnsHost() && $origin->port === ($origin->scheme === 'https' ? 443 : 80)) {
            return null;
        }

        return new ValidationIssue(
            'invalid_origin',
            $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
            '',
            'Strict domain validation requires a qualified DNS name and HTTP port 80 or HTTPS port 443.',
            self::REFERENCE,
        );
    }

    public function definition(): ServiceDefinition
    {
        return new ServiceDefinition(
            self::path(),
            self::METHODS,
            [200, 307, 404],
            ['Cache-Control', 'X-Content-Type-Options', 'Content-Type', 'Location'],
            requiresHttps: false,
        );
    }

    /** @param array<string, string> $parameters */
    public function handle(EndpointContext $request, array $parameters): EndpointResult
    {
        $filename = $parameters['filename'] ?? '';
        if ($request->path !== '/.well-known/pki-validation/' . $filename || self::path()->match($request->path) !== $parameters) {
            return new EndpointResult(404, self::HEADERS);
        }
        if (\is_string($this->source)) {
            return new EndpointResult(307, self::HEADERS + ['Location' => [self::destination($this->source, $filename)]]);
        }
        $origin = Origin::fromString($request->origin);
        $proof = $this->source->lookup($origin, $filename);
        if ($proof === null || !$proof->matches($origin, $filename, $request)) {
            return new EndpointResult(404, self::HEADERS);
        }

        return new EndpointResult(200, self::HEADERS + ['Content-Type' => [self::MEDIA_TYPE]], $proof->body);
    }

    private static function destination(string $base, string $filename): string
    {
        return rtrim($base, '/') . '/' . $filename;
    }

    private static function validateTarget(string $uri): void
    {
        if (!EndpointUri::isSafeRedirectTarget($uri)) {
            throw new InvalidArgumentException('Unsafe pki-validation redirect target.');
        }
    }
}
