<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire\Model;

use Alianet\WellKnown\Wire\Redacted;
use SensitiveParameter;

final readonly class JsonValue
{
    use Redacted;

    /**
     * Location points to the opening quote of a member name, otherwise the value.
     * @param list<self> $children
     * @internal Constructed by JsonParser.
     */
    public function __construct(
        public JsonKind $kind,
        public int $line,
        public int $byteOffset,
        #[SensitiveParameter]
        private ?string $name,
        #[SensitiveParameter]
        private string|bool|null $scalar = null,
        #[SensitiveParameter]
        private array $children = [],
    ) {}

    public function name(): ?string
    {
        return $this->name;
    }

    /** Numbers retain their original lexeme. */
    public function scalar(): string|bool|null
    {
        return $this->scalar;
    }

    /** @return list<self> */
    public function children(): array
    {
        return $this->children;
    }

    public function member(#[SensitiveParameter] string $name): ?self
    {
        foreach ($this->children as $child) {
            if ($child->name === $name) {
                return $child;
            }
        }

        return null;
    }
}
