<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal */
final class UriTemplate
{
    private const string HTTP_LITERAL = '#\G(?:[a-zA-Z0-9._~!$&\'()*+,;=:@/?-]++|%[0-9A-Fa-f]{2})++#';
    private const string NAME_PART = '(?:[a-zA-Z0-9_]++|%[a-fA-F0-9]{2})++';
    private const string VARIABLE = '/\A(' . self::NAME_PART . '(?:\.' . self::NAME_PART . ')*+)(?:\*|:[1-9][0-9]{0,3})?\z/';

    // RFC 6570 §2.1 with erratum 6937. Fields already checks UTF-8 and control characters.
    private const string CSV_LITERAL = '~\G(?:[^ "%<>\\\\^`{|}]++|%[a-fA-F0-9]{2})++~';

    /** @return list<string> */
    public static function validate(
        Fields $fields,
        string $path,
        string $template,
        int $offset = 0,
        bool $httpTarget = false,
    ): array {
        $names = [];
        $literalPattern = $httpTarget ? self::HTTP_LITERAL : self::CSV_LITERAL;
        $expressionPattern = $httpTarget ? '~\G\{[+./;?&]?([^{}]+)\}~' : '~\G\{[+#./;?&]?([^{}]+)\}~';
        while ($offset < \strlen($template)) {
            if (preg_match($literalPattern, $template, $literal, 0, $offset) === 1) {
                $offset += \strlen($literal[0]);
                continue;
            }

            // RFC 6570 §§2.2–2.4. Fragments are not sent in HTTP requests.
            if (preg_match($expressionPattern, $template, $expression, 0, $offset) !== 1) {
                $fields->fail($path, 'invalid_template', 'Invalid URI template literal or expression.');
            }
            foreach (explode(',', $expression[1]) as $spec) {
                if (preg_match(self::VARIABLE, $spec, $variable) !== 1) {
                    $fields->fail($path, 'invalid_variable', 'Invalid URI template variable or modifier.');
                }
                $names[] = $variable[1];
            }
            $offset += \strlen($expression[0]);
        }

        return $names;
    }
}
