<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use DateTimeImmutable;
use SensitiveParameter;

/** @internal */
final class LookingGlassResponse
{
    private const array HEADERS = [
        'Cache-Control' => ['no-store'],
        'X-Content-Type-Options' => ['nosniff'],
        'Content-Type' => [LookingGlass::MEDIA_TYPE],
    ];

    public static function error(int $code): EndpointResult
    {
        return new EndpointResult($code, self::HEADERS, '{"status":"error","message":"Looking Glass request failed."}');
    }

    /**
     * @param array<string, mixed> $response
     * @param array<string, int|string> $arguments
     */
    public static function render(#[SensitiveParameter] array $response, string $command, array $arguments): EndpointResult
    {
        $body = json_encode($response, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE, 32);
        if (\strlen($body) > LookingGlass::MAX_BYTES || preg_match('/PRIVATE KEY-----|\\\\u00[01][a-f0-9]|\\\\[bf]|[\x{007f}-\x{009f}]/iu', $body) !== 0) {
            return self::error(500);
        }
        $status = $response['status'] ?? null;
        $data = $response['data'] ?? null;
        if ($status === 'error') {
            return self::applicationError($response, $body);
        }
        if (array_diff_key($response, ['status' => true, 'data' => true]) !== []) {
            return self::error(500);
        }
        if (!\in_array($status, ['success', 'fail'], true) || !self::timed($data)) {
            return self::error(500);
        }
        if ($status === 'success' && !self::validOutput($command, $data, $arguments)) {
            return self::error(500);
        }

        return new EndpointResult(200, self::HEADERS, $body);
    }

    /** @param array<string, mixed> $response */
    private static function applicationError(array $response, string $body): EndpointResult
    {
        if (array_diff_key($response, array_flip(['status', 'message', 'code', 'data'])) !== []) {
            return self::error(500);
        }
        $code = \array_key_exists('code', $response) ? $response['code'] : 500;
        if (!\in_array($code, [400, 500, 502, 504], true) || !self::text($response['message'] ?? null)) {
            return self::error(500);
        }
        if (\array_key_exists('data', $response) && !self::timed($response['data'])) {
            return self::error(500);
        }

        return new EndpointResult($code, self::HEADERS, $body);
    }

    /** @phpstan-assert-if-true array<string, mixed> $data */
    private static function timed(mixed $data): bool
    {
        if (!\is_array($data)) {
            return false;
        }
        $time = $data['performed_at'] ?? null;
        $runtime = $data['runtime'] ?? null;
        if (!\is_string($time) || preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|\+00:00)\z/', $time) !== 1) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', substr($time, 0, 19));

        return $date !== false && $date->format('Y-m-d\TH:i:s') === substr($time, 0, 19)
            && (\is_int($runtime) || \is_float($runtime)) && $runtime >= 0;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, int|string> $arguments
     */
    private static function validOutput(string $command, array $data, array $arguments): bool
    {
        return match ($command) {
            'routers' => self::listing($data['routers'] ?? null, false),
            'routers/{number}' => self::details($data, $arguments['number']),
            'cmd' => self::listing($data['commands'] ?? null, true),
            default => true,
        };
    }

    /** @param array<string, mixed> $data */
    private static function details(array $data, int|string $number): bool
    {
        return ($data['id'] ?? null) === $number && self::text($data['name'] ?? null);
    }

    private static function listing(mixed $list, bool $commands): bool
    {
        if (!\is_array($list) || !array_is_list($list)) {
            return false;
        }
        foreach ($list as $item) {
            if (!($commands ? self::command($item) : self::text($item))) {
                return false;
            }
        }

        return true;
    }

    private static function command(mixed $item): bool
    {
        return \is_array($item) && \is_string($item['arguments'] ?? null)
            && self::text($item['command'] ?? null) && self::text($item['description'] ?? null)
            && self::text($item['href'] ?? null);
    }

    private static function text(mixed $value): bool
    {
        return \is_string($value) && trim($value) !== '';
    }
}
