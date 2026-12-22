<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal */
final class ReputeTemplate
{
    // A literal delimiter or a path/query operator must end the authority.
    private const string AUTHORITY = '~\Ahttps?://\{service\}(?::([0-9]{1,5}))?(?=[/?]|\{[/?])~';

    public static function encode(Fields $fields): string
    {
        $fields->only('templates');
        $templates = $fields->strings('templates');
        foreach ($templates as $index => $template) {
            $path = "templates.$index";
            if (stripos(rawurldecode($template), 'PRIVATE KEY-----') !== false) {
                $fields->fail($path, 'private_key', 'Private keys are forbidden in reputation templates.');
            }
            if (
                preg_match(self::AUTHORITY, $template, $authority) !== 1
                || (isset($authority[1]) && ((int) $authority[1] < 1 || (int) $authority[1] > 65535))
            ) {
                $fields->fail($path, 'invalid_service', 'Expected an HTTP(S) template with {service} as the entire host.');
            }
            self::validateTarget($fields, $path, $template, \strlen($authority[0]));
        }

        return implode("\r\n", $templates);
    }

    private static function validateTarget(Fields $fields, string $path, string $template, int $offset): void
    {
        $missing = ['application' => true, 'subject' => true];
        foreach (UriTemplate::validate($fields, $path, $template, $offset, httpTarget: true) as $name) {
            unset($missing[$name]);
        }
        if ($missing === []) {
            return;
        }

        $fields->fail($path, 'missing_variable', 'Each template must include application and subject.');
    }
}
