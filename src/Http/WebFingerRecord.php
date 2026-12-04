<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;

final readonly class WebFingerRecord
{
    /**
     * @var list<array{rel: string, href?: string, type?: string}>
     */
    public array $links;

    /** @param array<array-key, mixed> $links */
    public function __construct(public string $subject, array $links = [])
    {
        if (!EndpointUri::hasAbsoluteUriSyntax($subject) || !array_is_list($links)) {
            throw new InvalidArgumentException('Expected an absolute WebFinger subject and a list of links.');
        }

        $validated = [];
        foreach ($links as $link) {
            $validated[] = self::link($link);
        }

        $this->links = $validated;
    }

    /** @return array{rel: string, href?: string, type?: string} */
    private static function link(mixed $link): array
    {
        if (!\is_array($link) || array_diff_key($link, ['rel' => true, 'href' => true, 'type' => true]) !== []) {
            throw new InvalidArgumentException('Invalid WebFinger link.');
        }

        $relation = $link['rel'] ?? null;
        if (!\is_string($relation) || !WebFingerQuery::validRelation($relation)) {
            throw new InvalidArgumentException('Invalid WebFinger link relation.');
        }

        $entry = ['rel' => $relation];
        if (\array_key_exists('href', $link)) {
            if (!\is_string($link['href']) || !EndpointUri::hasAbsoluteUriSyntax($link['href'])) {
                throw new InvalidArgumentException('Expected an absolute WebFinger link URI.');
            }

            $entry['href'] = $link['href'];
        }

        if (\array_key_exists('type', $link)) {
            if (!\is_string($link['type']) || preg_match('~\A[\w.+-]+/[\w.+-]+\z~D', $link['type']) !== 1) {
                throw new InvalidArgumentException('Invalid WebFinger link media type.');
            }

            $entry['type'] = $link['type'];
        }

        return $entry;
    }
}
