<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Publication;

enum AssessmentStatus: string
{
    case Accepted = 'accepted';
    case Invalid = 'invalid';
    case Unsupported = 'unsupported';
    case NotEvaluated = 'not_evaluated';
}
