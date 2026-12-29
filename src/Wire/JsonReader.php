<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\Model\JsonValue;
use DomainException;
use JsonException;
use LengthException;
use SensitiveParameter;

/** @internal Single-use cursor. No partial tree escapes on failure. */
final class JsonReader
{
    use Redacted;

    private int $offset = 0;
    private int $line = 1;
    private int $elements = 0;

    /**
     * @var list<Diagnostic>
     */
    private array $issues = [];

    public function __construct(
        #[SensitiveParameter]
        private readonly string $bytes,
        private readonly ParseLimits $limits,
    ) {}

    /** @return ParseResult<JsonValue|null> */
    public function read(): ParseResult
    {
        if (str_starts_with($this->bytes, "\xEF\xBB\xBF")) {
            $this->issues[] = new Diagnostic(ParseCode::UnexpectedBom, 1, 'Unexpected byte order mark.', 'RFC 8259 §8.1');
            $this->offset = 3;
        }
        if (preg_match('//u', $this->bytes) !== 1) {
            $this->issues[] = new Diagnostic(ParseCode::InvalidUtf8, $this->invalidLine(), 'Invalid UTF-8.', 'RFC 8259 §8.1');

            return new ParseResult(ParseOutcome::Invalid, null, $this->issues);
        }

        try {
            $this->whitespace();
            $root = $this->value(0, null, $this->line, $this->offset);
            $this->whitespace();
            if ($this->offset !== \strlen($this->bytes)) {
                throw new DomainException();
            }
            if ($this->issues === []) {
                return new ParseResult(ParseOutcome::Parsed, $root);
            }
        } catch (DomainException) {
            $this->syntaxError();
        } catch (LengthException) {
            return new ParseResult(ParseOutcome::LimitExceeded, null, $this->issues);
        }

        return new ParseResult(ParseOutcome::Invalid, null, $this->issues);
    }

    private function invalidLine(): int
    {
        $line = 1;
        $bytes = str_replace(["\r\n", "\r"], "\n", $this->bytes);
        $start = 0;
        $end = strpos($bytes, "\n", $start);
        while ($end !== false) {
            if (preg_match('//u', substr($bytes, $start, $end - $start)) !== 1) {
                break;
            }
            ++$line;
            $start = $end + 1;
            $end = strpos($bytes, "\n", $start);
        }

        return $line;
    }

    private function value(int $depth, #[SensitiveParameter] ?string $name, int $line, int $start): JsonValue
    {
        $first = $this->bytes[$this->offset] ?? '';
        if ($first === '{' || $first === '[') {
            if ($depth >= $this->limits->maxDepth) {
                $this->issues[] = new Diagnostic(ParseCode::DepthLimit, $this->line, 'Container nesting exceeds the limit.', 'RFC 8259 §9');
                throw new LengthException();
            }
            ++$this->offset;
            $kind = $first === '{' ? JsonKind::Object : JsonKind::Array;

            return new JsonValue($kind, $line, $start, $name, children: $this->children($depth + 1, $kind));
        }
        if ($first === '"') {
            return new JsonValue(JsonKind::String, $line, $start, $name, $this->quoted());
        }

        return $this->literal($name, $line, $start);
    }

    private function literal(#[SensitiveParameter] ?string $name, int $line, int $start): JsonValue
    {
        $length = strcspn($this->bytes, " \t\r\n,]}", $this->offset);
        if ($length === 0) {
            throw new DomainException();
        }
        $token = substr($this->bytes, $this->offset, $length);
        $this->offset += $length;
        if ($token === 'true' || $token === 'false') {
            return new JsonValue(JsonKind::Boolean, $line, $start, $name, $token === 'true');
        }
        if ($token === 'null') {
            return new JsonValue(JsonKind::Null, $line, $start, $name);
        }
        if (preg_match('/\A-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?\z/', $token) !== 1) {
            $this->syntaxError();
        }

        return new JsonValue(JsonKind::Number, $line, $start, $name, $token);
    }

    /** @return list<JsonValue> */
    private function children(int $depth, JsonKind $kind): array
    {
        $end = $kind === JsonKind::Object ? '}' : ']';
        $seen = [];
        $children = [];
        $this->whitespace();
        if ($this->take($end)) {
            return [];
        }

        do {
            $this->whitespace();
            if (++$this->elements > $this->limits->maxElements) {
                $this->issues[] = new Diagnostic(ParseCode::ElementLimit, $this->line, 'Too many JSON elements.', 'RFC 8259 §9');
                throw new LengthException();
            }
            $start = $this->offset;
            $line = $this->line;
            $name = null;
            if ($kind === JsonKind::Object) {
                $name = $this->memberName($seen);
            }
            $children[] = $this->value($depth, $name, $line, $start);
            $this->whitespace();
        } while ($this->take(','));

        if (!$this->take($end)) {
            throw new DomainException();
        }

        return $children;
    }

    /** @param array<string,true> $seen */
    private function memberName(#[SensitiveParameter] array &$seen): ?string
    {
        $name = $this->quoted();
        if ($name !== null) {
            // Prefix to prevent PHP from converting numeric keys.
            if (isset($seen[':' . $name])) {
                $this->issues[] = new Diagnostic(ParseCode::DuplicateMember, $this->line, 'Repeated object member.', 'RFC 8259 §4');
            }
            $seen[':' . $name] = true;
        }
        $this->whitespace();
        if (!$this->take(':')) {
            throw new DomainException();
        }
        $this->whitespace();

        return $name;
    }

    private function quoted(): ?string
    {
        $start = $this->offset;
        if (!$this->take('"')) {
            throw new DomainException();
        }
        while ($this->offset < \strlen($this->bytes)) {
            $this->offset += strcspn($this->bytes, "\"\\\r\n", $this->offset);
            if ($this->take('"')) {
                // Decode one token only. Object decoding would discard duplicate names.
                try {
                    $decoded = json_decode(substr($this->bytes, $start, $this->offset - $start), flags: \JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    $decoded = null;
                }
                if (!\is_string($decoded)) {
                    $this->syntaxError();

                    return null;
                }

                return $decoded;
            }
            if (!$this->take('\\') || !isset($this->bytes[$this->offset])
                || $this->bytes[$this->offset] === "\r" || $this->bytes[$this->offset] === "\n") {
                throw new DomainException();
            }
            ++$this->offset;
        }

        throw new DomainException();
    }

    private function take(string $character): bool
    {
        if (($this->bytes[$this->offset] ?? '') !== $character) {
            return false;
        }
        ++$this->offset;

        return true;
    }

    private function whitespace(): void
    {
        while (isset($this->bytes[$this->offset])) {
            $c = $this->bytes[$this->offset];
            if ($c === "\r" || ($c === "\n" && ($this->offset === 0 || $this->bytes[$this->offset - 1] !== "\r"))) {
                ++$this->line;
            } elseif ($c !== ' ' && $c !== "\t" && $c !== "\n") {
                return;
            }
            ++$this->offset;
        }
    }

    private function syntaxError(): void
    {
        $this->issues[] = new Diagnostic(ParseCode::InvalidJson, $this->line, 'Invalid JSON syntax.', 'RFC 8259 §§2–8');
    }
}
