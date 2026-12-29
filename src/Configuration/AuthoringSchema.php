<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Configuration;

use Alianet\WellKnown\Capability\PublicationMode;
use Alianet\WellKnown\Capability\ResourceCapability;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Ashrae;
use Alianet\WellKnown\Http\Coap;
use Alianet\WellKnown\Http\CoapEap;
use Alianet\WellKnown\Http\Dots;
use Alianet\WellKnown\Http\Edhoc;
use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Masque;
use Alianet\WellKnown\Http\Mercure;
use Alianet\WellKnown\Http\Rd;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\Http\Thread;
use JsonException;
use LogicException;

final class AuthoringSchema
{
    public const int VERSION = 1;

    public const string DIALECT = 'https://json-schema.org/draft/2020-12/schema';

    /** @param array<string, array<string, mixed>> $documents */
    private function __construct(private readonly array $documents) {}

    /** @throws JsonException */
    public static function load(): self
    {
        $json = file_get_contents(__DIR__ . '/../../resources/authoring-fields.json');
        if ($json === false) {
            throw new LogicException('Authoring metadata is unavailable.');
        }

        /** @var array<string, array<string, mixed>> $documents */
        $documents = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        /** @var array<string, mixed> $properties */
        $properties = $documents[Standard::JwtVcIssuer->value]['properties'];
        $properties['jwks'] = $documents[Standard::Jwks->value];
        $documents[Standard::JwtVcIssuer->value]['properties'] = $properties;

        /** @var array<string, array<string, mixed>> $oauth */
        $oauth = $documents[Standard::OAuthServer->value]['properties'];
        foreach (array_keys($oauth) as $name) {
            if ($name === 'response_types_supported') {
                continue;
            }

            unset($oauth[$name]['minItems']);
        }
        /** @var array<string, mixed> $uma */
        $uma = $documents[Standard::Uma2Configuration->value]['properties'];
        $documents[Standard::Uma2Configuration->value]['properties'] = $oauth + $uma;

        return new self($documents);
    }

    /** @return array<string, mixed> Draft 2020-12 schema for normalized document fields. */
    public function fields(Standard $standard): array
    {
        return $this->documents[$standard->value]
            ?? throw new LogicException('Missing authoring schema for ' . $standard->value);
    }

    /** @return array{enabled: false} */
    public static function disabledEndpoint(): array
    {
        return ['enabled' => false];
    }

    /** @return array<string, mixed> */
    public function catalog(): array
    {
        $resources = [];
        foreach (ResourceCatalog::all() as $resource) {
            $resources[$resource->id] = $this->resource($resource);
        }

        return [
            'version' => self::VERSION,
            'kind' => 'well-known-authoring',
            'fieldDialect' => self::DIALECT,
            'profiles' => array_column(ValidationProfile::cases(), 'value'),
            'defaultProfile' => ValidationProfile::Strict->value,
            'endpointDefaults' => self::disabledEndpoint(),
            'assessment' => [
                'document' => 'PublicationAssessor::document',
                'route' => 'PublicationAssessor::route',
                'profiles' => 'The selected profile applies to Core assessment of fields, origin and publication mode.',
                'scope' => 'Structural checks cover the authoring shape. Core checks field semantics and publication context.',
            ],
            'resources' => $resources,
        ];
    }

    /**
     * @param list<Standard> $standards
     * @return array<string, mixed>
     */
    public function staticConfiguration(array $standards): array
    {
        return $this->buildConfiguration($standards, false);
    }

    /**
     * @param list<Standard> $standards
     * @return array<string, mixed>
     */
    public function configuration(array $standards): array
    {
        return $this->buildConfiguration($standards, true);
    }

    /**
     * @param list<Standard> $standards
     * @return array<string, mixed>
     */
    private function buildConfiguration(array $standards, bool $includeRoutes): array
    {
        $endpoints = [];
        $settings = [
            'enabled' => ['type' => 'boolean', 'default' => self::disabledEndpoint()['enabled']],
            'mode' => ['const' => 'static', 'default' => 'static'],
        ];
        foreach ($standards as $standard) {
            $active = $this->fields($standard);
            /** @var array<string, mixed> $properties */
            $properties = $active['properties'] ?? [];
            $active['properties'] = $settings + $properties;
            // Document examples describe fields only and must not suggest activating a template.
            unset($active['examples']);
            $endpoints[$standard->value] = [
                'type' => 'object',
                'description' => $standard->reference(),
                'properties' => $settings,
                'if' => ['required' => ['enabled'], 'properties' => ['enabled' => ['const' => true]]],
                'then' => $active,
            ];
        }

        if ($includeRoutes) {
            foreach (Route::cases() as $route) {
                if (!$route->isRedirect()) {
                    continue;
                }

                $endpoints[$route->value] = self::redirectSettings();
            }
        }

        return [
            '$schema' => self::DIALECT,
            'x-authoring-version' => self::VERSION,
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'endpoints' => [
                    'type' => 'object',
                    'properties' => (object) $endpoints,
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function redirectSettings(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'enabled' => ['type' => 'boolean', 'default' => self::disabledEndpoint()['enabled']],
                'mode' => ['const' => PublicationMode::Redirect->value],
                'location' => ['type' => 'string', 'minLength' => 1, 'maxLength' => EndpointUri::MAX_REDIRECT_LENGTH],
            ],
            'if' => ['required' => ['enabled'], 'properties' => ['enabled' => ['const' => true]]],
            'then' => ['required' => ['mode', 'location']],
        ];
    }

    /** @return array<string, mixed> */
    private function resource(ResourceCapability $resource): array
    {
        $standard = $resource->standard;
        $status = match (true) {
            $standard !== null => 'document',
            $resource->publicationModes() !== [] => 'adapter-options',
            default => 'catalog-only',
        };

        return [
            'specificationVersion' => $resource->specificationVersion,
            'reference' => $resource->specificationReference,
            'modes' => array_column($resource->publicationModes(), 'value'),
            'status' => $status,
            'fields' => $standard === null ? null : $this->fields($standard),
            'schemaReason' => match ($status) {
                'document' => null,
                'adapter-options' => 'Route inputs depend on the HTTP adapter.',
                'catalog-only' => self::catalogReason($resource),
            },
        ] + self::routeMetadata($resource->httpRoute);
    }

    private static function catalogReason(ResourceCapability $resource): string
    {
        return [
            CoapEap::ID => CoapEap::NOTICE,
            Dots::ID => Dots::NOTICE,
            Masque::ID => Masque::NOTICE,
            Mercure::ID => Mercure::NOTICE,
            Edhoc::ID => Edhoc::NOTICE,
            Rd::ID => Rd::NOTICE,
            Thread::ID => Thread::NOTICE,
            Coap::ID => Coap::NOTICE,
            Ashrae::ID => Ashrae::NOTICE,
        ][$resource->id] ?? 'No authoring or publication capability.';
    }

    /** @return array<string, mixed> */
    private static function routeMetadata(?Route $route): array
    {
        return match (true) {
            $route === Route::WebFinger => ['requiresApplicationService' => true],
            $route?->isRedirect() === true => ['routeSettings' => self::redirectSettings()],
            default => [],
        };
    }
}
