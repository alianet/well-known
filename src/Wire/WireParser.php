<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use SensitiveParameter;

/** @template T of object */
interface WireParser
{
    /** @return ParseResult<T|null> */
    public function parse(#[SensitiveParameter] string $bytes, ParseContext $context): ParseResult;
}
