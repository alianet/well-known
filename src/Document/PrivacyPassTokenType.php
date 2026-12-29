<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** Privacy Pass token types defined in RFC 9578 §8.2. */
enum PrivacyPassTokenType: int
{
    case Voprf = 1;
    case BlindRsa = 2;

    public function description(): string
    {
        return match ($this) {
            self::Voprf => 'Privately verifiable token using VOPRF (P-384, SHA-384)',
            self::BlindRsa => 'Publicly verifiable token using Blind RSA (2048-bit, SHA-384)',
        };
    }
}
