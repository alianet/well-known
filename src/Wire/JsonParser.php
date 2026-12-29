<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Wire\Model\JsonValue;
use SensitiveParameter;

/** @implements WireParser<JsonValue> */
final class JsonParser implements WireParser
{
    /** @return ParseResult<JsonValue|null> */
    public function parse(#[SensitiveParameter] string $bytes, ParseContext $context): ParseResult
    {
        if (\strlen($bytes) > $context->limits->maxBytes) {
            return new ParseResult(ParseOutcome::LimitExceeded, null, [
                new Diagnostic(ParseCode::InputBytesLimit, 1, 'Input exceeds the byte limit.', 'RFC 8259 §9'),
            ]);
        }

        if ($context->profileVersion !== 1) {
            return new ParseResult(ParseOutcome::Unsupported, null, [
                new Diagnostic(ParseCode::UnsupportedVersion, 1, 'Unsupported Wire profile version.', 'Wire profile v1'),
            ]);
        }

        $type = $context->mediaType();
        if ($type !== null && strcasecmp($type, 'application/json') !== 0) {
            return new ParseResult(ParseOutcome::Unsupported, null, [
                new Diagnostic(ParseCode::UnsupportedRepresentation, 1, 'Expected application/json.', 'RFC 8259 §11'),
            ]);
        }

        return (new JsonReader($bytes, $context->limits))->read();
    }
}
