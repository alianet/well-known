<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

final class Thread
{
    public const string ID = 'thread';
    public const string REFERENCE = 'https://www.threadgroup.org/support#specifications';
    public const string NOTICE = 'Thread requires an external service. The format is not validated.';

    public static function path(): ServicePath
    {
        return new ServicePath(self::ID);
    }
}
