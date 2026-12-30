<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\DidConfiguration;
use Alianet\WellKnown\Document\Document;
use Alianet\WellKnown\Document\Fields;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\OpenIdFederation;
use Alianet\WellKnown\Document\PublicationPolicy;
use Alianet\WellKnown\Document\RenderedDocument;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use DateTimeImmutable;
use InvalidArgumentException;

final readonly class Endpoint
{
    private function __construct(
        public Route $route,
        private string|RenderedDocument|WebFingerProvider|null $data,
        public ResponsePolicy $policy,
        private ?string $documentPath = null,
        private ?string $documentOrigin = null,
        private ValidationProfile $profile = ValidationProfile::Strict,
        private ?DateTimeImmutable $expiresAt = null,
    ) {}

    public static function discovery(
        Document $document,
        string $origin,
        ValidationProfile $profile = ValidationProfile::Strict,
        ?DateTimeImmutable $now = null,
    ): self {
        $standard = Standard::tryFrom($document->endpoint);
        $route = Route::tryFrom($document->endpoint);
        if ($standard === null || $route === null) {
            throw new InvalidArgumentException('Expected an HTTP discovery document.');
        }

        $rendered = self::renderDiscovery($standard, $document, $now, $profile);
        $path = $standard->publicationPath($document, $origin, $profile);

        return new self(
            $route,
            $rendered,
            ResponsePolicy::forRoute($route, $document),
            $path,
            $origin,
            expiresAt: match (true) {
                $standard === Standard::OpenIdFederation => OpenIdFederation::expiresAt(new Fields($document->fields, $standard->reference())),
                $standard === Standard::DidConfiguration => DidConfiguration::expiresAt(new Fields($document->fields, $standard->reference())),
                self::hasExpiry($standard) && $rendered !== null => (new Fields($document->fields, $standard->reference()))->date('expires'),
                default => null,
            },
        );
    }

    /** @internal */
    public function pathFor(string $origin): string
    {
        $parsed = Origin::fromString($origin);
        if ($this->documentOrigin !== null) {
            if (Origin::fromString($this->documentOrigin)->key() !== $parsed->key()) {
                throw new InvalidArgumentException('Discovery document belongs to a different publication origin.');
            }
        } else {
            $issue = PublicationPolicy::issue($this->route, $parsed, $this->profile);
            if ($issue?->severity === Severity::Error) {
                throw new InvalidArgumentException($issue->message);
            }
        }

        return $this->documentPath ?? '/.well-known/' . $this->route->value;
    }

    public static function redirect(
        Route $route,
        string $location,
        ValidationProfile $profile = ValidationProfile::Strict,
    ): self {
        if (!$route->isRedirect() || !EndpointUri::isSafeRedirectTarget($location)) {
            throw new InvalidArgumentException('Expected an HTTPS or root-relative discovery redirect target.');
        }

        return new self($route, $location, ResponsePolicy::forRoute($route), profile: $profile);
    }

    public static function matrixClient(
        string $homeserver,
        ?string $identityServer = null,
        ValidationProfile $profile = ValidationProfile::Strict,
    ): self {
        $standard = Standard::MatrixClient;
        $fields = ['homeserver' => $homeserver];
        if ($identityServer !== null) {
            $fields['identity_server'] = $identityServer;
        }

        return new self(
            Route::MatrixClient,
            $standard->render($standard->provide($fields), profile: $profile),
            ResponsePolicy::forRoute(Route::MatrixClient),
            profile: $profile,
        );
    }

    public static function matrixServer(string $server, ValidationProfile $profile = ValidationProfile::Strict): self
    {
        $standard = Standard::MatrixServer;

        return new self(
            Route::MatrixServer,
            $standard->render($standard->provide(['server' => $server]), profile: $profile),
            ResponsePolicy::forRoute(Route::MatrixServer),
            profile: $profile,
        );
    }

    public static function webFinger(
        WebFingerProvider $provider,
        ValidationProfile $profile = ValidationProfile::Strict,
    ): self {
        return new self(Route::WebFinger, $provider, ResponsePolicy::forRoute(Route::WebFinger), profile: $profile);
    }

    /** @internal The resolver applies method checks, HEAD and CORS. */
    public function respond(EndpointContext $context, ?DateTimeImmutable $now = null): EndpointResult
    {
        if ($this->data === null || ($this->expiresAt !== null && $this->expiresAt <= ($now ?? new DateTimeImmutable()))) {
            return new EndpointResult(503, ['Cache-Control' => ['no-store']]);
        }

        if (\is_string($this->data)) {
            return new EndpointResult(
                $this->policy->successStatus,
                [
                    'Location' => [$this->data],
                    'Cache-Control' => [$this->policy->cacheControl],
                ],
            );
        }

        if ($this->data instanceof RenderedDocument) {
            return $this->renderedResponse($this->data);
        }

        return $this->webFingerResponse($this->data, $context);
    }

    private static function hasExpiry(Standard $standard): bool
    {
        return \in_array($standard, [
            Standard::OpenIdFederation, Standard::DidConfiguration, Standard::Security, Standard::Probing,
        ], true);
    }

    private static function renderDiscovery(
        Standard $standard,
        Document $document,
        ?DateTimeImmutable $now,
        ValidationProfile $profile,
    ): ?RenderedDocument {
        try {
            return $standard->render($document, $now, $profile);
        } catch (InvalidDocument $error) {
            if (!self::hasExpiry($standard) || $error->issue->code !== 'expired') {
                throw $error;
            }

            return null;
        }
    }

    private function renderedResponse(RenderedDocument $document): EndpointResult
    {
        return new EndpointResult(200, array_map(
            static fn(string $value): array => [$value],
            ['Content-Type' => $document->mediaType] + $this->policy->successHeaders(),
        ), $document->body);
    }

    private function webFingerResponse(WebFingerProvider $provider, EndpointContext $context): EndpointResult
    {
        $query = WebFingerQuery::parse($context->rawQuery);
        if ($query === null) {
            return new EndpointResult(400, ['Cache-Control' => ['no-store']]);
        }

        $record = $provider->find($query->resource);
        if ($record === null) {
            return new EndpointResult(404, ['Cache-Control' => ['no-store']]);
        }

        $links = array_values(array_filter(
            $record->links,
            static fn(array $link): bool => $query->matchesRelation($link['rel']),
        ));

        return $this->renderedResponse(
            self::json(Route::WEBFINGER_MEDIA_TYPE, ['subject' => $record->subject, 'links' => $links]),
        );
    }

    /** @param array<string, mixed> $fields */
    private static function json(string $mediaType, array $fields): RenderedDocument
    {
        return new RenderedDocument($mediaType, json_encode($fields, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
    }
}
