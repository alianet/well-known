<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Capability;

enum PublicationMode: string
{
    case Static = 'static';
    case Dynamic = 'dynamic';
    case Redirect = 'redirect';
    case External = 'external';
}
