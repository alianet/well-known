<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Configuration;

use Alianet\WellKnown\Document\ValidationIssue;
use InvalidArgumentException;

final class InvalidRouteConfiguration extends InvalidArgumentException
{
    public function __construct(public readonly ValidationIssue $issue)
    {
        parent::__construct($issue->message);
    }
}
