<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use InvalidArgumentException;

final class InvalidDocument extends InvalidArgumentException
{
    public function __construct(public readonly ValidationIssue $issue)
    {
        parent::__construct($issue->message);
    }
}
