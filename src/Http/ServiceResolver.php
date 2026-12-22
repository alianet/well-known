<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\ValidationProfile;
use Closure;
use InvalidArgumentException;
use Throwable;

final readonly class ServiceResolver
{
    /**
     * @var array<string, array<string, array{ServiceDefinition, ServiceProvider}>>
     */
    private array $hosts;

    /** @param array<string, list<ServiceProvider>> $hosts */
    public function __construct(array $hosts = [], ValidationProfile $profile = ValidationProfile::Strict)
    {
        $indexed = [];
        foreach ($hosts as $origin => $providers) {
            $parsed = Origin::fromString($origin);
            $key = $parsed->key();
            if (isset($indexed[$key])) {
                throw new InvalidArgumentException('Duplicate service origin.');
            }
            $indexed[$key] = [];
            foreach ($providers as $provider) {
                $definition = $provider->definition();
                $issue = $provider instanceof PkiValidation ? PkiValidation::originIssue($parsed, $profile) : null;
                if ($profile === ValidationProfile::Strict && $issue !== null) {
                    throw new InvalidArgumentException($issue->message);
                }
                if ($definition->requiresHttps && $parsed->scheme !== 'https' && $profile === ValidationProfile::Strict) {
                    throw new InvalidArgumentException('This service requires HTTPS.');
                }
                $template = $definition->path->template;
                if (isset($indexed[$key][$template])) {
                    throw new InvalidArgumentException('Duplicate service template.');
                }
                $indexed[$key][$template] = [$definition, $provider];
            }
        }
        $this->hosts = $indexed;
    }

    /** @return iterable<array{origin: string, path: string}> */
    public function routes(): iterable
    {
        foreach ($this->hosts as $origin => $templates) {
            foreach (array_keys($templates) as $template) {
                yield ['origin' => $origin, 'path' => $template];
            }
        }
    }

    /** @param null|Closure(int): string $readBody Read at most the supplied number of bytes. */
    public function resolve(EndpointContext $request, ?Closure $readBody = null): ?EndpointResult
    {
        $origin = Origin::tryFromString($request->origin);
        if ($origin === null) {
            return null;
        }

        foreach ($this->hosts[$origin->key()] ?? [] as [$definition, $provider]) {
            $parameters = $definition->path->match($request->path);
            if ($parameters === null) {
                continue;
            }
            if (!\in_array($request->method, $definition->methods, true)) {
                return self::error(405, ['Allow' => [implode(', ', $definition->methods)]]);
            }

            return self::dispatch($definition, $provider, $parameters, $request, $readBody);
        }

        return null;
    }

    /**
     * @param array<string, string> $parameters
     * @param null|Closure(int): string $readBody
     */
    private static function dispatch(
        ServiceDefinition $definition,
        ServiceProvider $provider,
        array $parameters,
        EndpointContext $request,
        ?Closure $readBody,
    ): EndpointResult {
        try {
            if ($readBody !== null) {
                $request = new EndpointContext(
                    $request->origin,
                    $request->method,
                    $request->path,
                    $request->rawQuery,
                    $request->headers,
                    $readBody($definition->maxBodyBytes + 1),
                );
            }
            if (\strlen($request->body) > $definition->maxBodyBytes) {
                return self::error(413);
            }
            $result = $provider->handle($request, $parameters);
            if (!$definition->accepts($result)) {
                return self::error(500);
            }
            return $request->method === 'HEAD' || \in_array($result->statusCode, [204, 205, 304], true)
                ? new EndpointResult($result->statusCode, $result->headers)
                : $result;
        } catch (Throwable) {
            return self::error(500);
        }
    }

    /** @param array<string, list<string>> $headers */
    private static function error(int $status, array $headers = []): EndpointResult
    {
        return new EndpointResult($status, $headers + ['Cache-Control' => ['no-store']]);
    }
}
