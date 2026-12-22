<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal */
final class ReputeTemplate
{
    // A literal delimiter or a path/query operator must end the authority.
    private const string AUTHORITY = '~\Ahttps?://\{service\}(?::([0-9]{1,5}))?(?=[/?]|\{[/?])~';
    private const string LITERAL = '#\G(?:[a-zA-Z0-9._~!$&\'()*+,;=:@/?-]++|%[0-9A-Fa-f]{2})++#';
    private const string NAME_PART = '(?:[a-zA-Z0-9_]++|%[a-fA-F0-9]{2})++';
    private const string VARIABLE = '/\A(' . self::NAME_PART . '(?:\.' . self::NAME_PART . ')*+)(?:\*|:[1-9][0-9]{0,3})?\z/';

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
        while ($offset < \strlen($template)) {
            if (preg_match(self::LITERAL, $template, $literal, 0, $offset) === 1) {
                $offset += \strlen($literal[0]);
                continue;
            }

            // RFC 6570 §§2.2–2.4. Fragments are not sent in HTTP requests.
            if (preg_match('~\G\{[+./;?&]?([^{}]+)\}~', $template, $expression, 0, $offset) !== 1) {
                $fields->fail($path, 'invalid_template', 'Invalid URI template literal or expression.');
            }
            foreach (explode(',', $expression[1]) as $spec) {
                if (preg_match(self::VARIABLE, $spec, $variable) !== 1) {
                    $fields->fail($path, 'invalid_variable', 'Invalid URI template variable or modifier.');
                }
                unset($missing[$variable[1]]);
            }
            $offset += \strlen($expression[0]);
        }
        if ($missing === []) {
            return;
        }

        $fields->fail($path, 'missing_variable', 'Each template must include application and subject.');
    }
}
