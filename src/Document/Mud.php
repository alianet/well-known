<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal */
final class Mud
{
    public const array TYPES = ['application/mud+json', 'application/json'];

    public static function file(Fields $fields, SizeLimit $limit): RenderedDocument
    {
        $file = DocumentEncoder::file($fields, self::TYPES, $limit);
        JsonObjectFile::decode($fields, $file);

        return $file;
    }
}
