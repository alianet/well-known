<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal */
final class Csvm
{
    public static function encode(Fields $fields): string
    {
        $fields->only('templates');
        $templates = $fields->strings('templates');
        foreach ($templates as $index => $template) {
            $path = "templates.$index";
            if (stripos(rawurldecode($template), 'PRIVATE KEY-----') !== false) {
                $fields->fail($path, 'private_key', 'Private keys are forbidden in CSV metadata templates.');
            }
            if (preg_match('~^(?:[a-z][a-z0-9+.-]*:)?//[^/?#]*@~i', $template) === 1) {
                $fields->fail($path, 'userinfo', 'Credentials are forbidden in CSV metadata templates.');
            }
            if (preg_match('/[\p{Zl}\p{Zp}\p{Cn}\x{FFF0}-\x{FFFF}\x{E0000}-\x{E0FFF}]/u', $template) !== 0) {
                $fields->fail($path, 'invalid_literal', 'Invalid character in CSV metadata template.');
            }
            UriTemplate::validate($fields, $path, $template);
        }

        return implode("\n", $templates);
    }
}
