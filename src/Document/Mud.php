<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use stdClass;

/** @internal */
final class Mud
{
    public const array TYPES = ['application/mud+json', 'application/json'];

    public static function file(Fields $fields, SizeLimit $limit): RenderedDocument
    {
        $file = DocumentEncoder::file($fields, self::TYPES, $limit);
        $data = json_decode($file->body, false, 64);
        if (!$data instanceof stdClass) {
            $fields->fail('content', 'invalid_json', 'Expected a UTF-8 JSON object.');
        }

        // A duplicate member can hide an earlier value from json_decode while both remain in the file.
        // Count separators outside strings after removing escaped backslashes and quotes.
        $unescaped = str_replace(['\\\\', '\\"'], '', $file->body);
        $structure = preg_replace('/"[^"]*"/', '', $unescaped);
        if ($structure === null || substr_count($structure, ':') !== self::checkContent($fields, $data)) {
            $fields->fail('content', 'duplicate_member', 'JSON object members must be unique.');
        }

        return $file;
    }

    /** @param array<array-key, mixed>|stdClass $data */
    private static function checkContent(Fields $fields, array|stdClass $data): int
    {
        if ($data instanceof stdClass && isset($data->kty) && (isset($data->d) || isset($data->k))) {
            $fields->fail('content', 'private_key', 'Private key material is forbidden.');
        }

        $members = 0;
        foreach ((array) $data as $key => $value) {
            if ($data instanceof stdClass) {
                ++$members;
                self::checkText($fields, (string) $key);
            }
            if (\is_array($value) || $value instanceof stdClass) {
                $members += self::checkContent($fields, $value);
            } elseif (\is_string($value)) {
                self::checkText($fields, $value);
            }
        }

        return $members;
    }

    private static function checkText(Fields $fields, string $text): void
    {
        if (preg_match('/\p{Cc}/u', $text) === 0 && stripos($text, 'PRIVATE KEY-----') === false) {
            return;
        }

        $fields->fail('content', 'invalid_content', 'File contains forbidden content.');
    }
}
