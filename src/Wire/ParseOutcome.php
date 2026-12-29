<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

enum ParseOutcome: string
{
    case Parsed = 'parsed';
    case Invalid = 'invalid';
    case Unsupported = 'unsupported';
    case LimitExceeded = 'limit_exceeded';
}
