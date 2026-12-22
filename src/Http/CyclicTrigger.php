<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Throwable;

final readonly class CyclicTrigger implements ServiceProvider
{
    public const string ID = 'cyclic-trigger';
    public const string REFERENCE = 'https://github.com/SmartStandards/.well-known.cyclic-trigger/blob/29ae35d6c057896f2e0d68a33f3a5a45e6c5d31e/README.md';
    public const string MEDIA_TYPE = 'application/json';
    private const array HEADERS = [
        'Content-Type' => [self::MEDIA_TYPE],
        'Cache-Control' => ['no-store'],
        'X-Content-Type-Options' => ['nosniff'],
    ];

    public function __construct(private CyclicTriggerHandler $handler) {}

    public static function path(): ServicePath
    {
        return new ServicePath(self::ID, ['go']);
    }

    public function definition(): ServiceDefinition
    {
        return new ServiceDefinition(self::path(), ['POST'], [200], array_keys(self::HEADERS), 1024, requiresHttps: false);
    }

    /** @param array<string, string> $parameters */
    public function handle(EndpointContext $request, array $parameters): EndpointResult
    {
        if (
            $request->method !== 'POST' || $request->path !== self::path()->template || $parameters !== []
            || $request->rawQuery !== '' || $request->body !== '{}' || !self::jsonType($request)
        ) {
            return new EndpointResult(200, self::HEADERS, '{"fault":"Invalid trigger request."}');
        }

        try {
            $this->handler->trigger(Origin::fromString($request->origin)->key());
        } catch (Throwable) {
            return new EndpointResult(200, self::HEADERS, '{"fault":"Trigger unavailable."}');
        }

        return new EndpointResult(200, self::HEADERS, '{}');
    }

    private static function jsonType(EndpointContext $request): bool
    {
        $types = [];
        foreach ($request->headers as $name => $values) {
            if (strcasecmp($name, 'Content-Type') !== 0) {
                continue;
            }
            array_push($types, ...$values);
        }

        return \count($types) === 1 && preg_match('/\A *application\/json *(?:; *charset=(?:utf-8|"utf-8") *)?\z/i', $types[0]) === 1;
    }
}
