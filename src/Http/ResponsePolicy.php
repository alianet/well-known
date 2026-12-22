<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Capability\ResourceCapability;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Definitions;
use Alianet\WellKnown\Document\Document;
use Alianet\WellKnown\Document\Standard;
use InvalidArgumentException;

final readonly class ResponsePolicy
{
    /** @param non-empty-list<string> $methods */
    private function __construct(
        public array $methods,
        public ?string $mediaType,
        public string $cacheControl,
        public bool $allowsAnyOrigin,
        public ?int $preflightStatus,
        public bool $requiresRequestHandler,
        public ?string $catalogAnchor,
        public int $successStatus,
    ) {}

    /** Document policy is bound after publication has validated the document and its configured origin. */
    public static function forResource(ResourceCapability $resource, ?Document $document = null): self
    {
        $route = $resource->httpRoute;
        $methods = $route?->methods() ?? ['GET', 'HEAD'];
        if ($resource->standard !== null) {
            $definition = Definitions::get($resource->standard);

            return new self(
                $methods,
                $definition->responseType($document),
                $definition->cacheControl,
                $definition->cors,
                $definition->preflightStatus,
                false,
                $definition->catalogLink ? self::catalogAnchor($document) : null,
                200,
            );
        }

        return new self(
            $methods,
            $resource->mediaType,
            self::cacheControl($route),
            $route === Route::WebFinger,
            null,
            $route !== null,
            null,
            self::successStatus($route),
        );
    }

    /** @internal */
    public static function forRoute(Route $route, ?Document $document = null): self
    {
        return self::forResource(ResourceCatalog::get($route->value)
            ?? throw new InvalidArgumentException('Unknown HTTP resource.'), $document);
    }

    public function allow(): string
    {
        return implode(', ', $this->methods);
    }

    /** @return array<string, string> */
    public function corsHeaders(): array
    {
        $headers = $this->allowsAnyOrigin ? ['Access-Control-Allow-Origin' => '*'] : [];
        if ($this->preflightStatus !== null) {
            $headers['Access-Control-Allow-Methods'] = $this->allow();
            $headers['Access-Control-Allow-Headers'] = 'X-Requested-With, Content-Type, Authorization';
        }

        return $headers;
    }

    /** @return array<string, string> Success headers other than Content-Type. */
    public function successHeaders(): array
    {
        $headers = ['Cache-Control' => $this->cacheControl] + $this->corsHeaders();
        if ($this->catalogAnchor !== null) {
            $headers['Link'] = '<' . $this->catalogAnchor . '>; rel="api-catalog"';
        }

        return $headers;
    }

    private static function cacheControl(?Route $route): string
    {
        return match ($route) {
            Route::CalDav, Route::CardDav => 'no-cache',
            default => 'no-store',
        };
    }

    private static function successStatus(?Route $route): int
    {
        return match ($route) {
            Route::ChangePassword => 302,
            Route::CalDav, Route::CardDav => 307,
            default => 200,
        };
    }

    private static function catalogAnchor(?Document $document): string
    {
        $path = Standard::ApiCatalog->path();
        $anchor = $document?->fields['anchor'] ?? null;
        if (
            !\is_string($anchor) || !str_ends_with($anchor, $path)
            || Origin::tryFromString(substr($anchor, 0, -\strlen($path))) === null
        ) {
            throw new InvalidArgumentException('Expected a validated API Catalog anchor.');
        }

        return $anchor;
    }
}
