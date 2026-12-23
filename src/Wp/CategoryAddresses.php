<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\CategoryRules;
use WpSeo\Settings;
use WpSeo\Stored;

/** Addresses of categories without the word "category", for sites that chose so. */
final readonly class CategoryAddresses
{
    public function __construct(private Settings $settings) {}

    public function register(): void
    {
        foreach (['add_option_wpseo_titles', 'update_option_wpseo_titles'] as $changed) {
            add_action($changed, self::forget(...), 10, 0);
        }
        if (!$this->settings->flag('stripcategorybase')) {
            return;
        }
        foreach (['created_category', 'edited_category', 'delete_category'] as $changed) {
            add_action($changed, self::forget(...), 10, 0);
        }
        add_filter('term_link', self::link(...), 10, 3);
        add_filter('category_rewrite_rules', self::rules(...));
        add_filter('query_vars', static fn(array $names): array => [...$names, CategoryRules::OLD]);
        add_filter('request', self::request(...));
    }

    /** WordPress works its rules out again when they are gone. */
    public static function forget(): void
    {
        delete_option('rewrite_rules');
    }

    private static function link(string $link, \WP_Term $_term, string $taxonomy): string
    {
        $word = trim(Stored::text(get_option('category_base')), '/') ?: 'category';

        return $taxonomy === 'category' ? preg_replace('`(?<=/)' . preg_quote($word, '`') . '/`u', '', $link, 1) ?? $link : $link;
    }

    /** @return array<string, string> */
    private static function rules(): array
    {
        /** @var \WP_Rewrite $wp_rewrite */
        global $wp_rewrite;
        /** @var list<\WP_Term> $categories */
        $categories = get_categories(['hide_empty' => false]);
        $names = array_map(static function (\WP_Term $category): string {
            $parents = $category->parent > 0 ? get_category_parents($category->parent, false, '/', true) : '';

            return (is_string($parents) ? $parents : '') . $category->slug;
        }, $categories);
        $prefix = str_starts_with(Stored::text(get_option('permalink_structure')), '/blog/') && is_main_site() ? 'blog/' : '';

        return CategoryRules::of($names, $prefix, $wp_rewrite->pagination_base, array_values(Stored::texts($wp_rewrite->feeds)), Stored::text($wp_rewrite->get_category_permastruct()));
    }

    /**
     * Sends visitors on from the address with the word in it.
     *
     * @param array<array-key, mixed> $query
     *
     * @return array<array-key, mixed>
     */
    private static function request(array $query): array
    {
        $old = Stored::text($query[CategoryRules::OLD] ?? null);
        if ($old === '') {
            return $query;
        }
        wp_safe_redirect(home_url('/') . user_trailingslashit($old, 'category'), 301, 'WP SEO') && exit;

        return [];
    }
}
