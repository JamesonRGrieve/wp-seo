<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** An address somebody asked for. */
final readonly class Address
{
    /** What campaigns add to an address, which stays. Yoast's list. */
    private const CAMPAIGN = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'gtm_debug'];

    public function __construct(private string $address) {}

    /** The same page with the campaign after a "#", where search engines don't see it. An empty text when there is none. */
    public function withCampaignAside(): string
    {
        [$page, $query] = [...explode('?', $this->address, 2), ''];
        $parts = explode('&', $query);
        $campaign = array_filter($parts, static fn(string $part): bool => stripos($part, 'utm_') === 0);
        $rest = implode('&', array_diff($parts, $campaign));

        return $campaign === [] ? '' : $page . ($rest === '' ? '' : "?{$rest}") . '#' . implode('&', $campaign);
    }

    /**
     * What was added to the address, in two parts.
     *
     * @param list<string> $allowed besides what campaigns add
     *
     * @return array{array<array-key, mixed>, array<array-key, mixed>} what may stay, always in the same order, and the rest
     */
    public function added(array $allowed): array
    {
        parse_str((string) parse_url($this->address, PHP_URL_QUERY), $query);
        $names = array_flip([...self::CAMPAIGN, ...array_map(trim(...), $allowed)]);

        return [array_replace(array_intersect_key($names, $query), array_intersect_key($query, $names)), array_diff_key($query, $names)];
    }
}
