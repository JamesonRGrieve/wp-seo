<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Stored;

/**
 * The pages before and after the one shown, of a list that somebody put in a page with the Query Loop block. A block theme
 * makes the page before its head, so the list's own buttons know them by then. In other themes the head comes first.
 */
final class ListLinks
{
    private bool $ownList = false;
    private string $next = '';
    private string $previous = '';

    public function register(): void
    {
        add_filter('render_block', $this->read(...), 1, 2);
    }

    /** @param array<array-key, mixed> $block */
    private function read(string $html, array $block): string
    {
        $query = Stored::list(Stored::list($block['attrs'] ?? null)['query'] ?? null);
        match ($block['blockName'] ?? null) {
            'core/query' => $this->ownList = $this->ownList || ($query['inherit'] ?? null) === false,
            'core/query-pagination-next' => $this->next = $html,
            'core/query-pagination-previous' => $this->previous = $html,
            default => null,
        };

        return $html;
    }

    /** @param string $page the address of the page the list is in */
    public function next(string $page): string
    {
        return $this->ownList ? self::target($this->next, $page) : '';
    }

    public function previous(string $page): string
    {
        return $this->ownList ? self::target($this->previous, $page) : '';
    }

    private static function target(string $button, string $page): string
    {
        $html = new \WP_HTML_Tag_Processor($button);
        $address = $html->next_tag('a') ? Stored::text($html->get_attribute('href')) : '';

        return match (true) {
            str_starts_with($address, 'http') => $address,
            str_starts_with($address, '/') => $page . substr((string) strrchr($address, '/'), 1),
            default => '',
        };
    }
}
