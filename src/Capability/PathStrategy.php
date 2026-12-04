<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Capability;

enum PathStrategy: string
{
    case Fixed = 'fixed';
    case WellKnownBeforeIdentifierPath = 'well-known-before-identifier-path';
    case WellKnownAfterIdentifierPath = 'well-known-after-identifier-path';
}
