<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\Http\WebFingerRecord;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EndpointTest extends TestCase
{
    #[DataProvider('invalidTargets')]
    public function testInvalidTarget(Route $route, string $target): void
    {
        $this->expectException(InvalidArgumentException::class);

        match ($route) {
            Route::MatrixClient => Endpoint::matrixClient($target),
            Route::MatrixServer => Endpoint::matrixServer($target),
            default => Endpoint::redirect($route, $target),
        };
    }

    /** @return iterable<array{Route, string}> */
    public static function invalidTargets(): iterable
    {
        $redirects = [
            '//other.example', '//other.example/a', '/%2fother.example', "/\r\nLocation: https://other.example",
            '/foo%0abar', '/foo?value=%0d', '/\\other.example', '/a/../destination', '/.well-known/caldav',
            'http://other.example', 'https://one.example@other.example', '/password#', 'https://999',
        ];
        foreach ($redirects as $target) {
            yield [Route::ChangePassword, $target];
        }

        yield [Route::WebFinger, '/profile'];
        yield [Route::MatrixClient, 'https://example.com?'];
        yield [Route::MatrixClient, 'https://user@example.com'];
        yield [Route::MatrixServer, 'example.com:65536'];
        yield [Route::MatrixServer, 'example.com:0'];
        yield [Route::MatrixServer, '2001:db8::1'];
        yield [Route::MatrixServer, 'https://example.com'];
    }

    public function testDuplicateRoutesFailAtConfigurationTime(): void
    {
        $endpoint = Endpoint::matrixServer('matrix.example');
        $this->expectException(InvalidArgumentException::class);
        new EndpointResolver(['https://one.example' => [$endpoint, $endpoint]]);
    }

    public function testOriginCannotContainCredentials(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new EndpointResolver(['https://user@one.example' => []]);
    }

    public function testWebFingerRecordRejectsInvalidLink(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new WebFingerRecord('acct:a@one.example', [['rel' => 'self', 'href' => 'relative']]);
    }
}
