<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests\Fixtures;

use Alianet\WellKnown\Http\WebFingerProvider;
use Alianet\WellKnown\Http\WebFingerRecord;

final class TestWebFingerProvider implements WebFingerProvider
{
    /**
     * @var list<string>
     */
    private array $lookups = [];

    public function __construct(private readonly WebFingerRecord $record) {}

    public function find(string $resource): ?WebFingerRecord
    {
        $this->lookups[] = $resource;

        return $resource === $this->record->subject ? $this->record : null;
    }

    /** @return list<string> */
    public function lookups(): array
    {
        return $this->lookups;
    }
}
