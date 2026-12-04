<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Publication;

use Alianet\WellKnown\Document\ValidationIssue;
use InvalidArgumentException;

final class UnsupportedPublication extends InvalidArgumentException
{
    public function __construct(public readonly string $id, public readonly ValidationIssue $issue)
    {
        parent::__construct($issue->message);
    }
}
