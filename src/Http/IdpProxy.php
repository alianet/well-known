<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
use InvalidArgumentException;
use SensitiveParameter;

final readonly class IdpProxy implements ServiceProvider
{
    public const string ID = 'idp-proxy';
    public const array DEFAULT_PROTOCOLS = ['default'];
    public const string TEMPLATE = '/.well-known/idp-proxy/{protocol}';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc8827.html#section-7.5';
    public const string MEDIA_TYPE = 'text/javascript';
    public const array METHODS = ['GET', 'HEAD'];
    public const int MAX_BYTES = 1048576;
    private const array HEADERS = ['Cache-Control' => ['no-store'], 'X-Content-Type-Options' => ['nosniff']];

    private function __construct(private ServicePath $path, private IdpProxyHandler|string $source) {}

    /** @return list<ServicePath> */
    public static function paths(mixed $protocols = self::DEFAULT_PROTOCOLS): array
    {
        if (!\is_array($protocols) || !array_is_list($protocols) || $protocols === [] || \count($protocols) > 64) {
            throw new InvalidArgumentException('Expected a list of 1 to 64 IdP protocols.');
        }
        $paths = [];
        foreach ($protocols as $protocol) {
            if (!\is_string($protocol) || \strlen($protocol) > 255 || isset($paths['/' . $protocol])) {
                throw new InvalidArgumentException('Expected unique IdP protocols up to 255 bytes.');
            }
            $paths['/' . $protocol] = new ServicePath(self::ID, [$protocol]);
        }

        return array_values($paths);
    }

    /**
     * @param list<string> $protocols
     * @return list<self>
     */
    public static function providers(IdpProxyHandler|string $source, array $protocols = self::DEFAULT_PROTOCOLS): array
    {
        if (\is_string($source) && (!str_starts_with($source, 'https://') || !EndpointUri::isSafeRedirectTarget($source))) {
            throw new InvalidArgumentException('Expected a fixed HTTPS IdP proxy destination.');
        }

        return array_map(static fn(ServicePath $path): self => new self($path, $source), self::paths($protocols));
    }

    public static function originIssue(Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        return $origin->scheme === 'https' ? null : new ValidationIssue(
            'invalid_origin',
            $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
            '',
            'Strict IdP proxy publication requires HTTPS.',
            self::REFERENCE,
        );
    }

    public function definition(): ServiceDefinition
    {
        return new ServiceDefinition(
            $this->path,
            self::METHODS,
            \is_string($this->source) ? [307, 404] : [200, 404, 500],
            [...array_keys(self::HEADERS), \is_string($this->source) ? 'Location' : 'Content-Type'],
        );
    }

    /** @param array<string, string> $parameters */
    public function handle(#[SensitiveParameter] EndpointContext $request, array $parameters): EndpointResult
    {
        if ($parameters !== [] || $request->path !== $this->path->template) {
            return new EndpointResult(404, self::HEADERS);
        }
        if (\is_string($this->source)) {
            return new EndpointResult(307, self::HEADERS + ['Location' => [$this->source]]);
        }
        $protocol = substr($this->path->template, \strlen('/.well-known/idp-proxy/'));
        $script = $this->source->script(Origin::fromString($request->origin), $protocol);
        if ($script === null) {
            return new EndpointResult(404, self::HEADERS);
        }
        if (
            \strlen($script) > self::MAX_BYTES || trim($script) === ''
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F-\x9F]/u', $script) !== 0
            || stripos($script, 'PRIVATE KEY-----') !== false
        ) {
            return new EndpointResult(500, self::HEADERS);
        }

        return new EndpointResult(200, self::HEADERS + ['Content-Type' => [self::MEDIA_TYPE]], $script);
    }
}
