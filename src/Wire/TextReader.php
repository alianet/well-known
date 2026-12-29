<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\Model\TextDocument;
use Alianet\WellKnown\Wire\Model\TextEntry;
use Alianet\WellKnown\Wire\Model\TextKind;
use SensitiveParameter;

/** @internal Single-use state for one representation. */
final class TextReader
{
    use Redacted;

    /**
     * @var list<TextEntry>
     */
    private array $entries = [];
    /**
     * @var list<Diagnostic>
     */
    private array $issues = [];
    /**
     * @var array<string,string>
     */
    private array $seen = [];
    private ParseOutcome $outcome = ParseOutcome::Parsed;
    private bool $signed = false;

    /** @param literal-string $reference */
    public function __construct(
        private readonly Standard $standard,
        private readonly ValidationProfile $profile,
        private readonly string $reference,
    ) {}

    /** @return ParseResult<TextDocument|null> */
    public function read(#[SensitiveParameter] string $bytes, ParseLimits $limits): ParseResult
    {
        $lines = $this->lines($bytes, $limits);
        if ($lines !== null) {
            foreach ($lines as $index => $line) {
                $this->record($line, $index + 1);
            }
            $this->required();
        }
        $model = $this->outcome === ParseOutcome::Parsed
            ? new TextDocument($this->standard, $bytes, $this->entries, $this->signed)
            : null;

        return new ParseResult($this->outcome, $model, $this->issues);
    }

    /** @return array<int,string>|null */
    private function lines(#[SensitiveParameter] string $bytes, ParseLimits $limits): ?array
    {
        if (str_starts_with($bytes, "\xef\xbb\xbf")) {
            $this->error(ParseCode::UnexpectedBom, 1, 'Unexpected byte order mark.');
            return null;
        }
        $separator = $this->standard === Standard::Trust ? '/\r\n?|\n/' : '/\r?\n/';
        $lines = preg_split($separator, $bytes, $limits->maxElements + 2);
        if ($lines === false) {
            $this->error(ParseCode::InvalidText, 1, 'Cannot split text.');
            return null;
        }
        if (end($lines) === '') {
            array_pop($lines);
        } elseif ($this->disclosure()) {
            $this->error(ParseCode::InvalidText, \count($lines), 'Missing final line ending.');
        }
        if (\count($lines) > $limits->maxElements) {
            $this->error(ParseCode::LineCountLimit, $limits->maxElements + 1, 'Too many lines.');
            $this->outcome = ParseOutcome::LimitExceeded;
            return null;
        }
        return $this->checkedLines($lines, $bytes);
    }

    /**
     * @param list<string> $lines
     * @return array<int,string>|null
     */
    private function checkedLines(#[SensitiveParameter] array $lines, #[SensitiveParameter] string $bytes): ?array
    {
        if ($this->standard === Standard::ReputeTemplate && preg_match('/(?<!\r)\n/', $bytes, $match, \PREG_OFFSET_CAPTURE) === 1) {
            $number = substr_count($bytes, "\n", 0, $match[0][1]) + 1;
            $this->error(ParseCode::InvalidText, $number, 'Expected CRLF separators.');
        }
        foreach ($lines as $index => $line) {
            if (preg_match('//u', $line) !== 1) {
                $this->error(ParseCode::InvalidUtf8, $index + 1, 'Invalid UTF-8.');
                return null;
            }
            if (preg_match('/(?!\t)\p{Cc}/u', $line) !== 0) {
                $this->error(ParseCode::InvalidText, $index + 1, 'Invalid control character.');
                return null;
            }
        }
        if ($this->disclosure() && ($lines[0] ?? '') === '-----BEGIN PGP SIGNED MESSAGE-----') {
            $this->signed = true;
            $lines = OpenPgpEnvelope::extract($lines);
            if ($lines === null) {
                $this->error(ParseCode::InvalidShape, 1, 'Malformed OpenPGP envelope.');
            }
        }

        return $lines;
    }

    private function disclosure(): bool
    {
        return $this->standard === Standard::Security || $this->standard === Standard::Probing;
    }

    private function record(#[SensitiveParameter] string $line, int $number): void
    {
        $trust = $this->standard === Standard::Trust;
        if ($trust || $this->standard === Standard::Atproto) {
            $line = trim($line, " \t");
        }
        if (($trust || $this->disclosure() || $this->standard === Standard::Atproto) && trim($line) === '') {
            return;
        }
        if (str_starts_with($line, '#') && ($trust || $this->disclosure()
            || $this->standard === Standard::TorRelayRsa || $this->standard === Standard::TorRelayEd25519)) {
            $this->entries[] = new TextEntry($number, TextKind::Comment, substr($line, 1));
            return;
        }

        if ($this->disclosure() || $trust || $this->standard === Standard::MtaSts) {
            $this->field($line, $number);
            return;
        }
        $this->item($line, $number);
    }

    private function field(#[SensitiveParameter] string $line, int $number): void
    {
        $pattern = match ($this->standard) {
            Standard::Trust => '/^([^\s=]+)=(.*)$/uD',
            Standard::MtaSts => '/^([a-zA-Z0-9][a-zA-Z0-9_.-]{0,31}):[ \t]*([^\t]+)$/D',
            default => '/^([!-9;-~]+): (.*)$/D',
        };
        if (preg_match($pattern, $this->standard === Standard::MtaSts ? rtrim($line) : $line, $parts) !== 1) {
            $this->error(ParseCode::InvalidField, $number, 'Malformed field.');
            return;
        }
        $name = $this->disclosure() ? strtolower($parts[1]) : $parts[1];
        $value = rtrim($parts[2], " \t");
        $this->declaration($name, $value, $number, $parts[1]);
    }

    private function declaration(string $name, #[SensitiveParameter] string $value, int $number, string $original): void
    {
        $kind = $this->kind($name, $number);
        if ($kind === TextKind::Extension && $this->standard === Standard::Trust) {
            $this->seen[$name] = $value;
        }
        if ($kind === TextKind::Field) {
            $this->seen[$name] ??= $value;
            if ($name === 'version' && preg_match('/^STSv[0-9]+$/D', $value) === 1 && $value !== 'STSv1') {
                $this->unsupported($number);
            } elseif (!TextSyntax::field($this->standard, $name, $value, $this->profile)) {
                $this->error(ParseCode::InvalidField, $number, 'Invalid field value.');
            }
        }
        $this->entries[] = new TextEntry($number, $kind, $value, $original);
    }

    private function kind(string $name, int $number): TextKind
    {
        if (!TextSyntax::known($this->standard, $name)) {
            return TextKind::Extension;
        }
        if (isset($this->seen[$name])) {
            if ($this->standard === Standard::MtaSts && $name !== 'mx') {
                return TextKind::IgnoredDuplicate;
            }
            if (\in_array($name, ['expires', 'preferred-languages', 'controlledby', 'datatrainingallowed'], true)) {
                $this->error(ParseCode::DuplicateField, $number, 'Repeated singleton field.');
            }
        }

        return TextKind::Field;
    }

    private function item(#[SensitiveParameter] string $line, int $number): void
    {
        $key = match ($this->standard) {
            Standard::TorRelayRsa => strtolower($line),
            Standard::TorRelayEd25519 => $line,
            Standard::Atproto => 'did',
            default => null,
        };
        if ($key !== null && isset($this->seen[$key])) {
            $this->error(ParseCode::DuplicateField, $number, 'Repeated identifier.');
        }
        $this->seen[$key ?? 'item'] = $line;
        if (!TextSyntax::item($this->standard, $line, $this->profile)) {
            $this->error(ParseCode::InvalidField, $number, 'Invalid list entry or identifier.');
        }
        $this->entries[] = new TextEntry($number, TextKind::Item, $line);
    }

    private function required(): void
    {
        if ($this->outcome === ParseOutcome::Unsupported) {
            return;
        }
        $required = $this->requiredNames();
        foreach ($required as $name) {
            if (isset($this->seen[$name])) {
                continue;
            }

            $this->error(ParseCode::MissingField, 1, MissingFieldMessages::text($name));
        }
        if ($required !== [] || $this->seen !== []) {
            return;
        }

        $this->error(ParseCode::MissingField, 1, 'Expected at least one entry.');
    }

    /** @return list<string> */
    private function requiredNames(): array
    {
        $required = match ($this->standard) {
            Standard::Security, Standard::Probing => ['contact', 'expires'],
            Standard::MtaSts => ['version', 'mode', 'max_age'],
            default => [],
        };
        if ($this->standard === Standard::MtaSts && ($this->seen['mode'] ?? 'none') !== 'none') {
            $required[] = 'mx';
        }
        return $required;
    }

    private function unsupported(int $number): void
    {
        if ($this->outcome === ParseOutcome::Parsed) {
            $this->outcome = ParseOutcome::Unsupported;
        }
        $this->issues[] = new Diagnostic(ParseCode::UnsupportedVersion, $number, 'Unsupported policy version.', $this->reference);
    }

    /** @param literal-string $message */
    private function error(ParseCode $code, int $number, string $message): void
    {
        $this->outcome = ParseOutcome::Invalid;
        $this->issues[] = new Diagnostic($code, $number, $message, $this->reference);
    }
}
