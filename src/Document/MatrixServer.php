<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;

/** @internal */
final class MatrixServer
{
    public static function encode(Fields $fields): string
    {
        $fields->only('server');
        $server = $fields->string('server');
        if (!EndpointUri::matrixServer($server)) {
            $fields->fail('server', 'invalid_server_name', 'Expected a Matrix server name with an optional port.');
        }

        return json_encode(['m.server' => $server], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }
}
