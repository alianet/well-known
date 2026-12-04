<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Capability;

enum ConsumerLevel: string
{
    case Catalog = 'C0';
    case BoundedResponse = 'C1';
    case TypedReader = 'C2';
    case Discovery = 'C3';
}
