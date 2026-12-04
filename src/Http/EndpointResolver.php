<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class EndpointResolver
{
    /**
     * @var array<string, array<string, Endpoint>>
     */
    private array $hosts;

    /** @param array<string, list<Endpoint>> $hosts Explicit routes indexed by configured origin. */
    public function __construct(array $hosts = [])
    {
        $indexed = [];
        foreach ($hosts as $origin => $endpoints) {
            $key = Origin::fromString($origin)->key();
            if (isset($indexed[$key])) {
                throw new InvalidArgumentException('Duplicate publication origin.');
            }

            $indexed[$key] = [];
            foreach ($endpoints as $endpoint) {
                $id = $endpoint->pathFor($origin);
                if (isset($indexed[$key][$id])) {
                    throw new InvalidArgumentException('Duplicate endpoint for configured origin.');
                }

                $indexed[$key][$id] = $endpoint;
            }
        }

        $this->hosts = $indexed;
    }

    /** A null return allows the adapter to continue routing or issue its own 404. */
    public function resolve(EndpointContext $context, ?DateTimeImmutable $now = null): ?EndpointResult
    {
        $origin = Origin::tryFromString($context->origin);
        $endpoint = $origin === null ? null : $this->hosts[$origin->key()][$context->path] ?? null;
        if ($endpoint === null) {
            return null;
        }

        $policy = $endpoint->policy;
        $allow = $policy->allow();
        if (!\in_array($context->method, $policy->methods, true)) {
            $result = new EndpointResult(405, ['Allow' => [$allow], 'Cache-Control' => ['no-store']]);
        } elseif ($policy->preflightStatus !== null && $context->method === 'OPTIONS') {
            $result = new EndpointResult($policy->preflightStatus, ['Allow' => [$allow], 'Cache-Control' => ['no-store']]);
        } else {
            $result = $endpoint->respond($context, $now);
        }

        $cors = array_map(static fn(string $value): array => [$value], $policy->corsHeaders());

        return new EndpointResult(
            $result->statusCode,
            $result->headers + $cors,
            $context->method === 'HEAD' ? '' : $result->body,
        );
    }
}
