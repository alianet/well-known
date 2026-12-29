<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire\Model;

use Alianet\WellKnown\Wire\Redacted;
use SensitiveParameter;

final readonly class TextEntry
{
    use Redacted;

    public function __construct(
        public int $line,
        public TextKind $kind,
        #[SensitiveParameter]
        private string $value,
        #[SensitiveParameter]
        private ?string $name = null,
    ) {}

    public function name(): ?string
    {
        return $this->name;
    }

    public function value(): string
    {
        return $this->value;
    }
}
