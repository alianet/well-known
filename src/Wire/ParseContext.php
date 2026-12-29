<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use DateTimeImmutable;
use InvalidArgumentException;
use SensitiveParameter;

final readonly class ParseContext
{
    use Redacted;

    /**
     * evaluatedAt and specificationRevision are informational caller metadata.
     * profileVersion selects the Wire contract, not a document protocol version.
     *
     * @param array<string,string> $parameters Parsed media type parameters.
     */
    public function __construct(
        public ?DateTimeImmutable $evaluatedAt = null,
        public ?string $specificationRevision = null,
        public int $profileVersion = 1,
        #[SensitiveParameter]
        private ?string $retrievalUri = null,
        #[SensitiveParameter]
        private ?string $mediaType = null,
        #[SensitiveParameter]
        private array $parameters = [],
        public ParseLimits $limits = new ParseLimits(),
    ) {
        if (($specificationRevision !== null && trim($specificationRevision) === '')
            || $profileVersion < 1 || ($mediaType === null && $parameters !== [])) {
            throw new InvalidArgumentException('Invalid parser context.');
        }
    }

    public function retrievalUri(): ?string
    {
        return $this->retrievalUri;
    }

    public function mediaType(): ?string
    {
        return $this->mediaType;
    }

    /** @return array<string,string> */
    public function parameters(): array
    {
        return $this->parameters;
    }
}
