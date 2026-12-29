<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire\Model;

enum JsonKind: string
{
    case Object = 'object';
    case Array = 'array';
    case Number = 'number';
    case String = 'string';
    case Boolean = 'boolean';
    case Null = 'null';
}
