<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Configuration;

use Alianet\WellKnown\Capability\PublicationMode;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\ResponsePolicy;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\Publication\PublicationAssessment;
use Alianet\WellKnown\Publication\PublicationAssessor;

final readonly class RedirectRoute
{
    public ResponsePolicy $policy;

    private function __construct(public Route $route, public string $location)
    {
        $this->policy = ResponsePolicy::forRoute($route);
    }

    /** @internal */
    public static function fromSettings(Route $route, mixed $settings): ?self
    {
        if (!$route->isRedirect()) {
            throw self::error($route, 'application_service_required', '', 'This route requires an application service.');
        }

        if (!\is_array($settings) || array_diff_key($settings, array_flip(['enabled', 'mode', 'location'])) !== []) {
            throw self::error($route, 'invalid_route_settings', '', 'Expected only enabled, mode and location.');
        }

        $enabled = self::enabled($route, $settings);
        if (!$enabled && !\array_key_exists('location', $settings)) {
            return null;
        }

        $location = $settings['location'] ?? null;
        if (!\is_string($location) || !EndpointUri::isSafeRedirectTarget($location)) {
            throw self::error($route, 'invalid_redirect_target', '.location', 'Expected a safe redirect target.');
        }

        return $enabled ? new self($route, $location) : null;
    }

    public function assess(string $origin, ValidationProfile $profile = ValidationProfile::Strict): PublicationAssessment
    {
        return PublicationAssessor::route($this->route, $origin, $this->location, $profile);
    }

    /** @param array<array-key, mixed> $settings */
    private static function enabled(Route $route, array $settings): bool
    {
        $enabled = \array_key_exists('enabled', $settings) ? $settings['enabled'] : false;
        if (!\is_bool($enabled)) {
            throw self::error($route, 'invalid_enabled', '.enabled', 'Expected a boolean enabled flag.');
        }

        if (($enabled || \array_key_exists('mode', $settings)) && ($settings['mode'] ?? null) !== PublicationMode::Redirect->value) {
            throw self::error($route, 'unsupported_publication_mode', '.mode', 'Expected redirect mode.');
        }

        return $enabled;
    }

    private static function error(Route $route, string $code, string $suffix, string $message): InvalidRouteConfiguration
    {
        return new InvalidRouteConfiguration(new ValidationIssue(
            $code,
            Severity::Error,
            'endpoints.' . $route->value . $suffix,
            $message,
            ResourceCatalog::get($route->value)->specificationReference ?? '',
        ));
    }
}
