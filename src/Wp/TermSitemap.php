<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Settings;
use WpSeo\SitemapEntry;

/** Categories, tags and so on: a sitemap for each kind. */
final readonly class TermSitemap implements SitemapSource
{
    public function __construct(private Settings $settings, private int $size) {}

    #[\Override]
    public function index(): array
    {
        $maps = [];
        foreach (get_taxonomies(['public' => true], 'objects') as $taxonomy) {
            $terms = $this->isListed($taxonomy) ? get_terms(['taxonomy' => $taxonomy->name, 'hide_empty' => true, 'fields' => 'ids']) : [];
            foreach (array_chunk(is_array($terms) ? $terms : [], max(1, $this->size)) as $index => $ids) {
                $maps[] = new SitemapEntry(Sitemaps::address($taxonomy->name, $index + 1), self::modified($taxonomy, $ids));
            }
        }

        return $maps;
    }

    #[\Override]
    public function page(string $name, int $number): ?array
    {
        $taxonomy = get_taxonomy($name);
        if ($taxonomy === false || !$this->isListed($taxonomy)) {
            return null;
        }
        $terms = get_terms(['taxonomy' => $name, 'hide_empty' => true, 'offset' => ($number - 1) * $this->size, 'number' => $this->size]);
        if (!is_array($terms) || $terms === []) {
            return null;
        }
        $modified = Posts::modifiedByTerm($name);
        $entries = [];
        foreach ($terms as $term) {
            $fields = CurrentPage::fieldsOfTerm($term);
            $url = get_term_link($term);
            if (is_string($url) && $fields->index !== false && in_array($fields->canonical, ['', $url], true)) {
                $entries[] = new SitemapEntry($url, $modified[$term->term_id] ?? '', SitemapImages::inText($term->description));
            }
        }

        return $entries;
    }

    private function isListed(\WP_Taxonomy $taxonomy): bool
    {
        return $taxonomy->public
            && !in_array($taxonomy->name, ['link_category', 'nav_menu', 'wp_pattern_category'], true)
            && !$this->settings->flag("noindex-tax-{$taxonomy->name}")
            && !$this->settings->flag("disable-{$taxonomy->name}");
    }

    /**
     * When a post in one of these terms last changed, or else any post that could be in one.
     *
     * @param list<int> $terms
     */
    private static function modified(\WP_Taxonomy $taxonomy, array $terms): string
    {
        $types = array_values($taxonomy->object_type);
        $newest = get_posts(['post_type' => $types, 'tax_query' => [['taxonomy' => $taxonomy->name, 'terms' => $terms]], 'orderby' => 'modified', 'numberposts' => 1])[0] ?? null;

        return $newest !== null ? Posts::moment($newest->post_modified_gmt) : max(['', ...array_map(Posts::modified(...), $types)]);
    }
}
