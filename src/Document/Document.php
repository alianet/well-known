<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use InvalidArgumentException;

final readonly class Document
{
    /**
     * @var array<array-key, mixed>
     */
    public array $fields;

    /** @param array<array-key, mixed> $fields */
    public function __construct(public string $endpoint, array $fields)
    {
        $this->fields = self::snapshot($fields, 0);
    }

    /**
     * @param array<array-key, mixed> $fields
     * @return array<array-key, mixed>
     */
    private static function snapshot(array $fields, int $depth): array
    {
        if ($depth > 16) {
            throw new InvalidArgumentException('Document configuration exceeds the nesting limit.');
        }

        $copy = [];
        foreach ($fields as $key => $value) {
            if (\is_array($value)) {
                $copy[$key] = self::snapshot($value, $depth + 1);
            } elseif (\is_scalar($value) || $value === null) {
                $copy[$key] = $value;
            } else {
                throw new InvalidArgumentException('Document configuration accepts only arrays and scalar values.');
            }
        }

        return $copy;
    }
}
