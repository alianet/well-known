<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire\Model;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Wire\Redacted;
use SensitiveParameter;

final readonly class TextDocument
{
    use Redacted;

    /** @param list<TextEntry> $entries */
    public function __construct(
        public Standard $standard,
        #[SensitiveParameter]
        private string $bytes,
        #[SensitiveParameter]
        private array $entries,
        public bool $hasOpenPgpEnvelope,
    ) {}

    public function bytes(): string
    {
        return $this->bytes;
    }

    /** @return list<TextEntry> */
    public function entries(): array
    {
        return $this->entries;
    }

    /** @return list<string> Effective values of a known field in wire order. */
    public function values(string $name): array
    {
        $values = [];
        $fold = $this->standard === Standard::Security || $this->standard === Standard::Probing;
        foreach ($this->entries as $entry) {
            $key = $entry->name();
            if ($entry->kind !== TextKind::Field || $key === null) {
                continue;
            }
            if (!($fold ? strcasecmp($key, $name) === 0 : $key === $name)) {
                continue;
            }

            $values[] = $entry->value();
        }

        return $values;
    }
}
