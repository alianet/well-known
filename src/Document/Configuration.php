<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Configuration\RedirectRoute;
use Alianet\WellKnown\Http\Coap;
use Alianet\WellKnown\Http\CoapEap;
use Alianet\WellKnown\Http\Dots;
use Alianet\WellKnown\Http\Edhoc;
use Alianet\WellKnown\Http\Masque;
use Alianet\WellKnown\Http\Mercure;
use Alianet\WellKnown\Http\Rd;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\Http\Thread;
use InvalidArgumentException;

final readonly class Configuration
{
    /**
     * @param array<string, Document> $documents
     * @param array<string, RedirectRoute> $routes
     */
    private function __construct(public array $documents, public array $routes) {}

    /** @param array<array-key, mixed> $config */
    public static function fromArray(array $config): self
    {
        if (array_diff_key($config, ['endpoints' => true]) !== []) {
            throw new InvalidArgumentException('Unknown configuration key.');
        }

        $endpoints = \array_key_exists('endpoints', $config) ? $config['endpoints'] : [];
        if (!\is_array($endpoints)) {
            throw new InvalidArgumentException('Endpoints must be an associative array.');
        }

        $documents = [];
        $routes = [];
        foreach ($endpoints as $id => $settings) {
            $route = self::standaloneRoute($id);
            if ($route !== null) {
                $redirect = RedirectRoute::fromSettings($route, $settings);
                if ($redirect !== null) {
                    $routes[$route->value] = $redirect;
                }

                continue;
            }

            $document = self::enabledDocument($id, $settings);
            if ($document === null) {
                continue;
            }

            $documents[$document->endpoint] = $document;
        }

        ksort($documents);
        ksort($routes);
        return new self($documents, $routes);
    }

    private static function standaloneRoute(int|string $id): ?Route
    {
        $external = [
            Masque::ID => Masque::NOTICE,
            Mercure::ID => Mercure::NOTICE,
            Dots::ID => Dots::NOTICE,
            Edhoc::ID => Edhoc::NOTICE,
            Rd::ID => Rd::NOTICE,
            Thread::ID => Thread::NOTICE,
            CoapEap::ID => CoapEap::NOTICE,
            Coap::ID => Coap::NOTICE . ' Omit coap from document and redirect configuration.',
        ];
        if (isset($external[$id])) {
            throw new InvalidArgumentException($external[$id]);
        }

        $route = \is_string($id) ? Route::tryFrom($id) : null;

        return $route === Route::WebFinger || $route?->isRedirect() === true ? $route : null;
    }

    private static function enabledDocument(int|string $id, mixed $settings): ?Document
    {
        $standard = \is_string($id) ? Standard::tryFrom($id) : null;
        if ($standard === null || !\is_array($settings)) {
            throw new InvalidArgumentException('Expected a supported endpoint mapped to its configuration.');
        }

        $enabled = \array_key_exists('enabled', $settings) ? $settings['enabled'] : false;
        $mode = \array_key_exists('mode', $settings) ? $settings['mode'] : 'static';
        if (!\is_bool($enabled) || $mode !== 'static') {
            throw new InvalidArgumentException('Expected a boolean enabled flag and static mode.');
        }

        if (!$enabled) {
            return null;
        }

        unset($settings['enabled'], $settings['mode']);
        return $standard->provide($settings);
    }
}
