<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\Severity;
use InvalidArgumentException;
use SensitiveParameter;

/** @template-covariant T of object|null */
final readonly class ParseResult
{
    use Redacted;

    /**
     * @param T $value
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(
        public ParseOutcome $outcome,
        #[SensitiveParameter]
        private ?object $value,
        public array $diagnostics = [],
        private ?JwkSetAssessment $jwkSet = null,
        private ?GpcAssessment $gpc = null,
    ) {
        $parsed = $outcome === ParseOutcome::Parsed;
        if (!$parsed && ($jwkSet !== null || $gpc !== null)) {
            throw new InvalidArgumentException('An unsuccessful result cannot contain assessed keys.');
        }
        if ($parsed !== ($value !== null) || (!$parsed && $diagnostics === [])) {
            throw new InvalidArgumentException('Inconsistent parse result.');
        }
        foreach ($diagnostics as $issue) {
            if ($parsed && $issue->severity === Severity::Error) {
                throw new InvalidArgumentException('A parsed model cannot contain errors.');
            }
        }
    }

    /** @return array{outcome: string, diagnostics: list<array{code: string, line: int, severity: string, message: string}>} */
    public function __debugInfo(): array
    {
        return $this->safeDiagnostics();
    }

    /**
     * Explicit logging view. Never exports models or caller-supplied diagnostic text.
     * @return array{outcome: string, diagnostics: list<array{code: string, line: int, severity: string, message: string}>}
     */
    public function safeDiagnostics(): array
    {
        $diagnostics = [];
        foreach ($this->diagnostics as $issue) {
            $diagnostics[] = [
                'code' => $issue->code->value,
                'line' => $issue->line,
                'severity' => $issue->severity->value,
                'message' => str_replace('_', ' ', $issue->code->value) . '.',
            ];
        }

        return ['outcome' => $this->outcome->value, 'diagnostics' => $diagnostics];
    }

    /** Available only for a successfully parsed JWKS document. */
    public function jwkSet(): ?JwkSetAssessment
    {
        return $this->jwkSet;
    }

    /** Available only for a parsed GPC representation; null members mean unknown. */
    public function gpc(): ?GpcAssessment
    {
        return $this->gpc;
    }

    /** @return T */
    public function value(): ?object
    {
        return $this->value;
    }
}
