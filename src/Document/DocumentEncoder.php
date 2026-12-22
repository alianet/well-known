<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal */
final class DocumentEncoder
{
    /** @param non-empty-list<string> $lines */
    public static function lines(Fields $fields, array $lines, bool $crlf = false): string
    {
        foreach ($lines as $index => $line) {
            if (preg_match('/\A[^\p{Cc}]*\z/u', $line) === 1) {
                continue;
            }

            $fields->fail((string) $index, 'invalid_line', 'Expected UTF-8 text without control characters.');
        }

        $separator = $crlf ? "\r\n" : "\n";

        return implode($separator, $lines) . $separator;
    }

    /** @param non-empty-list<string> $allowedTypes */
    public static function file(Fields $fields, array $allowedTypes, SizeLimit $limit): RenderedDocument
    {
        $fields->only('content', 'mediaType');

        return self::fileContent($fields, $allowedTypes, $limit);
    }

    /** @param non-empty-list<string> $allowedTypes */
    public static function fileContent(Fields $fields, array $allowedTypes, SizeLimit $limit): RenderedDocument
    {
        $type = $fields->string('mediaType');
        $name = '[A-Za-z0-9][A-Za-z0-9!#$&^_.+-]{0,126}';
        if (!\in_array($type, $allowedTypes, true) || preg_match("~\\A$name/$name\\z~", $type) !== 1) {
            $fields->fail('mediaType', 'invalid_media_type', 'Expected an allowed file media type.');
        }

        $body = $fields->rawString('content');
        $limit->check($fields, $body);
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $body) !== 0 || stripos($body, 'PRIVATE KEY-----') !== false) {
            $fields->fail('content', 'invalid_content', 'File contains forbidden content.');
        }

        return new RenderedDocument($type, $body);
    }
}
