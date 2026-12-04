<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

/** @internal */
final readonly class WebFingerQuery
{
    /** @param list<string> $relations */
    private function __construct(public string $resource, public array $relations) {}

    public static function validRelation(string $relation): bool
    {
        return EndpointUri::hasAbsoluteUriSyntax($relation) || preg_match('/\A[a-z][a-z0-9.-]*\z/i', $relation) === 1;
    }

    public function matchesRelation(string $relation): bool
    {
        return $this->relations === [] || \in_array(self::relationKey($relation), $this->relations, true);
    }

    public static function parse(string $query): ?self
    {
        if (\strlen($query) > 4096 || substr_count($query, '&') >= 32) {
            return null;
        }

        $resource = null;
        $relations = [];

        foreach (explode('&', $query) as $parameter) {
            $parsed = self::parseParameter($parameter);
            if ($parsed === null) {
                return null;
            }

            [$key, $value] = $parsed;
            if ($key === 'resource') {
                if ($resource !== null || !EndpointUri::hasAbsoluteUriSyntax($value)) {
                    return null;
                }
                $resource = $value;
                continue;
            }

            if ($key !== 'rel') {
                continue;
            }

            $relations[] = self::relationKey($value);
        }

        return $resource === null ? null : new self($resource, $relations);
    }

    private static function relationKey(string $relation): string
    {
        return str_contains($relation, ':') ? $relation : strtolower($relation);
    }

    /**
     * @return array{string, string}|null
     */
    private static function parseParameter(string $parameter): ?array
    {
        if (
            preg_match('/\A[!-~]+\z/D', $parameter) !== 1
            || preg_match('/%(?![a-f0-9]{2})/i', $parameter) === 1
        ) {
            return null;
        }

        [$key, $value] = array_pad(explode('=', $parameter, 2), 2, '');
        $decodedValue = rawurldecode($value);

        if (preg_match('/\A[\x20-\x7e]*\z/D', $decodedValue) !== 1 || str_contains($value, '=')) {
            return null;
        }

        $decodedKey = rawurldecode($key);
        if ($decodedKey === 'rel' && !self::validRelation($decodedValue)) {
            return null;
        }

        return [$decodedKey, $decodedValue];
    }
}
