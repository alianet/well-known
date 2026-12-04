<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

enum ValidationProfile: string
{
    case Strict = 'strict';
    case Development = 'development';
    case Testing = 'testing';
}
