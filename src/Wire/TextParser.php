<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\Model\TextDocument;
use SensitiveParameter;

/** @implements WireParser<TextDocument> */
final readonly class TextParser implements WireParser
{
    private const array REFERENCES = [
        Standard::Security->value => 'RFC 9116 §§2,4',
        Standard::Probing->value => 'RFC 9511 §2.2 / RFC 9116 §4',
        Standard::MtaSts->value => 'RFC 8461 §3.2',
        Standard::Trust->value => 'JournalList 1.5 pp. 9–11',
        Standard::Csvm->value => 'CSVW Model §5.3 / RFC 6570 §2',
        Standard::ReputeTemplate->value => 'RFC 7072 §3.2 / RFC 6570 §2',
        Standard::Funding->value => 'funding.json §wellknown',
        Standard::IcDomains->value => 'ICP Custom domains, step 2',
        Standard::Atproto->value => 'AT Protocol Handle §HTTPS Well-Known Method',
        Standard::TorRelayRsa->value => 'Tor proposal 326, relay files',
        Standard::TorRelayEd25519->value => 'Tor proposal 326, relay files',
    ];

    public function __construct(
        private Standard $standard,
        private ValidationProfile $profile = ValidationProfile::Strict,
    ) {}

    /** @return ParseResult<TextDocument|null> */
    public function parse(#[SensitiveParameter] string $bytes, ParseContext $context): ParseResult
    {
        if (\strlen($bytes) > $context->limits->maxBytes) {
            return new ParseResult(ParseOutcome::LimitExceeded, null, [
                new Diagnostic(ParseCode::InputBytesLimit, 1, 'Input exceeds the byte limit.', 'Wire profile v1'),
            ]);
        }
        if ($context->profileVersion !== 1) {
            return new ParseResult(ParseOutcome::Unsupported, null, [
                new Diagnostic(ParseCode::UnsupportedVersion, 1, 'Unsupported Wire profile version.', 'Wire profile v1'),
            ]);
        }

        $reference = self::REFERENCES[$this->standard->value] ?? null;
        if ($reference === null || !$this->accepts($context)) {
            return new ParseResult(ParseOutcome::Unsupported, null, [
                new Diagnostic(ParseCode::UnsupportedRepresentation, 1, 'Unsupported text representation.', 'Wire profile v1'),
            ]);
        }

        return (new TextReader($this->standard, $this->profile, $reference))->read($bytes, $context->limits);
    }

    private function accepts(ParseContext $context): bool
    {
        if ($this->standard === Standard::Atproto || $context->mediaType() === null) {
            return true;
        }
        foreach ($context->parameters() as $key => $value) {
            if (strcasecmp($key, 'charset') === 0 && !\in_array(strtolower($value), ['utf-8', 'us-ascii'], true)) {
                return false;
            }
        }

        return ResponseHeaderPolicy::forStandard($this->standard)->contentType->matchesValues([$context->mediaType()]);
    }
}
