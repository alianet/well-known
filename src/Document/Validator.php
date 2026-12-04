<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

interface Validator
{
    public function validate(Document $document): ValidationResult;
}
