<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Capability;

enum HandlingKind: string
{
    case Document = 'document';
    case Proof = 'proof';
    case Route = 'route';
    case Service = 'service';
    case ExternalService = 'external-service';
}
