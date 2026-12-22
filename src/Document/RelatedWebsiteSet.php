<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\Origin;
use stdClass;

/** @internal */
final readonly class RelatedWebsiteSet
{
    private function __construct(private Fields $fields, private ValidationProfile $profile) {}

    public static function file(Fields $fields, ValidationProfile $profile, SizeLimit $limit): RenderedDocument
    {
        $fields->only('content', 'mediaType', 'role');
        $file = DocumentEncoder::fileContent($fields, ['application/json'], $limit);
        $data = JsonObjectFile::decode($fields, $file);
        $set = new self($fields, $profile);
        $primary = $set->site($data->primary ?? null);
        if ($set->isPrimary($data)) {
            $set->checkMembers($data, $primary);
        }

        return $file;
    }

    public static function bind(Fields $fields, PublicationContext $context, SizeLimit $limit): void
    {
        $file = DocumentEncoder::fileContent($fields, ['application/json'], $limit);
        $data = JsonObjectFile::decode($fields, $file);
        $set = new self($fields, $context->profile);
        $same = $set->site($data->primary ?? null) === Origin::fromString($context->origin)->key();
        if ($same === $set->isPrimary($data)) {
            return;
        }

        $fields->fail('content', 'origin_mismatch', 'Only the primary site may name itself as primary.');
    }

    private function isPrimary(stdClass $data): bool
    {
        $details = array_intersect(['associatedSites', 'serviceSites', 'ccTLDs', 'rationaleBySite'], array_keys((array) $data));
        if (!$this->fields->has('role')) {
            return $details !== [];
        }

        $role = $this->fields->string('role', '/\A(primary|member)\z/');
        if ($role === 'member' && $details !== []) {
            $this->fields->fail('content', 'invalid_member', 'Member files cannot declare primary site details.');
        }

        return $role === 'primary';
    }

    private function site(mixed $value): string
    {
        $origin = \is_string($value) ? Origin::tryFromString($value) : null;
        if ($origin === null) {
            $this->fields->fail('content', 'invalid_site', 'Expected a site origin without a path.');
        }
        if ($origin->scheme !== 'https') {
            if ($this->profile === ValidationProfile::Strict) {
                $this->fields->fail('content', 'insecure_site', 'Related websites require HTTPS.');
            }
            if ($this->fields->warnings === []) {
                $this->fields->warn('content', 'insecure_site', 'Related websites require HTTPS.');
            }
        }

        return $origin->key();
    }

    private function checkMembers(stdClass $data, string $primary): void
    {
        $sites = [$primary => true];
        foreach (['associatedSites', 'serviceSites'] as $name) {
            if (!property_exists($data, $name)) {
                continue;
            }

            $this->addSites($sites, $data->{$name});
        }

        $unexplained = $sites;
        unset($unexplained[$primary]);
        foreach ($this->map($data, 'rationaleBySite') as $site => $reason) {
            $key = $this->site($site);
            if (!isset($unexplained[$key]) || !\is_string($reason) || trim($reason) === '') {
                $this->fields->fail('content', 'invalid_rationale', 'Expected one explanation per associated or service site.');
            }
            unset($unexplained[$key]);
        }
        if ($unexplained !== []) {
            $this->fields->fail('content', 'missing_rationale', 'Provide rationaleBySite for each associated and service site.');
        }

        $remaining = $sites;
        foreach ($this->map($data, 'ccTLDs') as $site => $aliases) {
            $key = $this->site($site);
            if (!isset($remaining[$key])) {
                $this->fields->fail('content', 'invalid_alias', 'Expected a unique set site as the ccTLDs key.');
            }
            unset($remaining[$key]);
            $this->addSites($sites, $aliases);
        }
    }

    /** @return array<array-key, mixed> */
    private function map(stdClass $data, string $name): array
    {
        if (!property_exists($data, $name)) {
            return [];
        }
        if (!$data->{$name} instanceof stdClass) {
            $this->fields->fail('content', 'invalid_map', 'Expected an object keyed by site.');
        }

        return (array) $data->{$name};
    }

    /** @param array<string, true> $sites */
    private function addSites(array &$sites, mixed $values): void
    {
        if (!\is_array($values)) {
            $this->fields->fail('content', 'invalid_sites', 'Expected an array of sites.');
        }
        foreach ($values as $value) {
            $key = $this->site($value);
            if (isset($sites[$key])) {
                $this->fields->fail('content', 'duplicate_site', 'Each site must appear only once.');
            }
            $sites[$key] = true;
        }
    }
}
