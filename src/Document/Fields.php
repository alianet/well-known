<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use DateTimeImmutable;

/** @internal */
final class Fields
{
    /**
     * @var list<ValidationIssue>
     */
    public array $warnings = [];

    /** @param array<array-key, mixed> $values */
    public function __construct(
        private readonly array $values,
        private readonly string $reference,
        private readonly string $path = '',
    ) {}

    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->values);
    }

    public function only(string ...$keys): void
    {
        foreach (array_keys($this->values) as $key) {
            if (\in_array($key, $keys, true)) {
                continue;
            }

            $this->fail((string) $key, 'unknown_field', 'Unknown document field.');
        }
    }

    public function string(string $key, ?string $pattern = null): string
    {
        $value = $this->text($this->values[$key] ?? null, $key);
        if ($pattern !== null && preg_match($pattern, $value) !== 1) {
            $this->fail($key, 'invalid_format', 'Invalid string format.');
        }

        return $value;
    }

    public function isString(string $key): bool
    {
        return \is_string($this->values[$key] ?? null);
    }

    public function rawString(string $key): string
    {
        $value = $this->values[$key] ?? null;
        if (!\is_string($value) || $value === '') {
            $this->fail($key, 'string_required', 'Expected a non-empty string.');
        }

        return $value;
    }

    public function bool(string $key): bool
    {
        $value = $this->values[$key] ?? null;
        if (!\is_bool($value)) {
            $this->fail($key, 'boolean_required', 'Expected a boolean.');
        }

        return $value;
    }

    public function number(string $key): float|int
    {
        $value = $this->values[$key] ?? null;
        if ((!\is_int($value) && !\is_float($value)) || !is_finite($value)) {
            $this->fail($key, 'number_required', 'Expected a finite number.');
        }

        return $value;
    }

    public function int(string $key): int
    {
        $value = $this->values[$key] ?? null;
        if (!\is_int($value)) {
            $this->fail($key, 'integer_required', 'Expected an integer.');
        }

        return $value;
    }

    /** @return non-empty-list<mixed> */
    public function list(string $key): array
    {
        $value = $this->values[$key] ?? null;
        if (!\is_array($value) || !array_is_list($value) || $value === []) {
            $this->fail($key, 'list_required', 'Expected a non-empty list.');
        }

        return $value;
    }

    /** @return non-empty-list<string> */
    public function strings(string $key, ?string $pattern = null): array
    {
        $strings = [];
        foreach ($this->list($key) as $index => $value) {
            $path = "$key.$index";
            $value = $this->text($value, $path);
            if ($pattern !== null && preg_match($pattern, $value) !== 1) {
                $this->fail($path, 'invalid_format', 'Invalid list item format.');
            }

            $strings[] = $value;
        }

        return $strings;
    }

    /** @return array<array-key, mixed> */
    public function map(string $key): array
    {
        $value = $this->values[$key] ?? null;
        if (!\is_array($value)) {
            $this->fail($key, 'object_required', 'Expected a map.');
        }

        return $value;
    }

    public function object(string $key): self
    {
        return $this->record($this->values[$key] ?? null, $key);
    }

    public function record(mixed $value, string $key): self
    {
        if (!\is_array($value) || array_is_list($value)) {
            $this->fail($key, 'object_required', 'Expected a non-empty associative array.');
        }

        return new self($value, $this->reference, $this->path . $key . '.');
    }

    /** @return array<string, string> */
    public function stringMap(string $key): array
    {
        $record = $this->object($key);
        $map = [];
        foreach ($record->values as $name => $value) {
            if (!\is_string($name)) {
                $record->fail((string) $name, 'invalid_key', 'Expected a string key.');
            }

            $map[$record->text($name, $name)] = $record->text($value, $name);
        }

        return $map;
    }

    public function date(string $key, bool $allowDateOnly = false): DateTimeImmutable
    {
        $value = $this->string($key);
        $date = '[0-9]{4}-[0-9]{2}-[0-9]{2}';
        $time = '[Tt](?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](?:\.[0-9]{1,6})?'
            . '(?:[Zz]|[+-](?:[01][0-9]|2[0-3]):[0-5][0-9])';
        $pattern = $allowDateOnly ? "(?:$time)?" : $time;
        if (preg_match("/^$date$pattern$/D", $value) !== 1) {
            $this->fail($key, 'invalid_date', 'Expected an RFC 3339 date or date-time in the supported profile.');
        }

        $parsed = new DateTimeImmutable(\strlen($value) === 10 ? $value . 'T00:00:00Z' : $value);
        if (DateTimeImmutable::getLastErrors() !== false) {
            $this->fail($key, 'invalid_date', 'Invalid calendar date or time.');
        }

        return $parsed;
    }

    public function fail(string $key, string $code, string $message): never
    {
        throw new InvalidDocument(new ValidationIssue(
            $code,
            Severity::Error,
            $this->path . $key,
            $message,
            $this->reference,
        ));
    }

    public function warn(string $key, string $code, string $message): void
    {
        $this->warnings[] = new ValidationIssue(
            $code,
            Severity::Warning,
            $this->path . $key,
            $message,
            $this->reference,
        );
    }

    private function text(mixed $value, string $key): string
    {
        if (!\is_string($value) || $value === '' || preg_match('/^[^\p{Cc}]+$/uD', $value) !== 1) {
            $this->fail($key, 'string_required', 'Expected a non-empty UTF-8 string without control characters.');
        }

        return $value;
    }
}
