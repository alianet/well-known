<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

enum Severity: string
{
    case Error = 'error';
    case Warning = 'warning';
}
