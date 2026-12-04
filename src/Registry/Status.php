<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Registry;

enum Status: string
{
    case Permanent = 'permanent';
    case Provisional = 'provisional';
    case Deprecated = 'deprecated';
    case Obsoleted = 'obsoleted';
}
