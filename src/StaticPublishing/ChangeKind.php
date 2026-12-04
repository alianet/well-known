<?php

declare(strict_types=1);

namespace Alianet\WellKnown\StaticPublishing;

enum ChangeKind: string
{
    case Create = 'create';
    case Restore = 'restore';
    case Update = 'update';
    case Remove = 'remove';
    case Forget = 'forget';
    case Conflict = 'conflict';
}
