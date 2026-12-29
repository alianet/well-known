<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire\Model;

enum TextKind: string
{
    case Field = 'field';
    case Extension = 'extension';
    case IgnoredDuplicate = 'ignored_duplicate';
    case Comment = 'comment';
    case Item = 'item';
}
