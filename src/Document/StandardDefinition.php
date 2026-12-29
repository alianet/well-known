<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Capability\DocumentMetadata;
use Alianet\WellKnown\Capability\PathStrategy;
use Closure;
use DateTimeImmutable;

/** @internal */
final readonly class StandardDefinition
{
    /**
     * @param list<string> $fileTypes
     * @param Closure(Fields, ValidationProfile, ?DateTimeImmutable): (array<array-key, mixed>|string|RenderedDocument) $validator
     * @param (Closure(Fields, ValidationProfile): string)|null $identifierResolver
     * @param (Closure(Fields, PublicationContext): void)|null $binding
     */
    public function __construct(
        public string $reference,
        public DocumentMetadata $metadata,
        private Closure $validator,
        public OriginRule $originRule,
        public ?string $originMessage,
        public string $mediaType = 'application/json',
        public PathStrategy $pathStrategy = PathStrategy::Fixed,
        public string $identifier = 'issuer',
        public ?string $originReference = null,
        public bool $cors = false,
        public string $cacheControl = 'no-store',
        public ?int $preflightStatus = null,
        public bool $catalogLink = false,
        private ?SizeLimit $limit = null,
        private ?string $privateKeyMessage = null,
        public bool $proof = false,
        public ?Closure $binding = null,
        private array $fileTypes = [],
        public ?Closure $identifierResolver = null,
    ) {}

    public function responseType(?Document $document): string
    {
        $type = $document?->fields['mediaType'] ?? null;

        return \in_array($type, $this->fileTypes, true) ? $type : $this->mediaType;
    }

    public function encode(Fields $fields, ?DateTimeImmutable $now, ValidationProfile $profile): RenderedDocument
    {
        $data = ($this->validator)($fields, $profile, $now);
        if (\is_array($data)) {
            $data = json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE) . "\n";
        }

        $document = \is_string($data) ? new RenderedDocument($this->mediaType, $data) : $data;
        if ($document->mediaType !== $this->mediaType && \in_array($document->mediaType, $this->fileTypes, true) === false) {
            $fields->fail('mediaType', 'invalid_media_type', 'Expected the configured document media type.');
        }
        if ($this->privateKeyMessage !== null && stripos($document->body, 'PRIVATE KEY-----') !== false) {
            $fields->fail('', 'private_key', $this->privateKeyMessage);
        }
        $this->limit?->check($fields, $document->body);

        return $document;
    }
}
