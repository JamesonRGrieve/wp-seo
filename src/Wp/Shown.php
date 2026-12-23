<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Kind;
use WpSeo\Numbering;
use WpSeo\Stored;

/** What a query of WordPress shows. */
final readonly class Shown
{
    /**
     * @param int  $author who wrote the post, or whose posts are listed; 0 for nobody
     * @param bool $shop   the page chosen as WooCommerce's shop, which lists the products
     */
    private function __construct(
        public \WP_Query $query,
        public Kind $kind,
        public ?\WP_Post $post,
        public ?\WP_Term $term,
        public int $author,
        public bool $shop,
        public Numbering $numbering,
    ) {}

    /** What the visitor asked for, whatever lists the page itself went on to show. */
    public static function current(): self
    {
        /** @var \WP_Query $wp_the_query */
        global $wp_the_query;

        return self::by($wp_the_query);
    }

    public static function by(\WP_Query $query): self
    {
        $shop = self::shop($query);
        $kind = match (true) {
            $shop === null => self::kind($query),
            $query->is_page => Kind::FrontPage, // WooCommerce says so only there, not at the shop's own address
            default => Kind::Single,
        };
        $object = $shop ?? $query->get_queried_object();
        $post = $object instanceof \WP_Post ? $object : null;

        return new self(
            $query,
            $kind,
            $post,
            $object instanceof \WP_Term ? $object : null,
            $post !== null ? (int) $post->post_author : ($kind === Kind::Author ? (int) $query->get_queried_object_id() : 0),
            $shop !== null,
            self::numbering($query, $kind, $shop !== null),
        );
    }

    private static function kind(\WP_Query $query): Kind
    {
        return match (true) {
            $query->is_search() => Kind::Search,
            $query->is_posts_page => Kind::PostsPage,
            $query->is_home() => Kind::LatestPosts,
            $query->is_front_page() => Kind::FrontPage,
            $query->is_singular() => Kind::Single,
            $query->is_post_type_archive() => Kind::PostTypeArchive,
            $query->is_tax() || $query->is_tag() || $query->is_category() => Kind::Term,
            $query->is_author() => Kind::Author,
            $query->is_date() => Kind::Date,
            default => Kind::NotFound,
        };
    }

    /** WooCommerce shows its products in place of the page chosen as the shop. That page's fields hold, as with Yoast. */
    private static function shop(\WP_Query $query): ?\WP_Post
    {
        $id = Stored::number(get_option('woocommerce_shop_page_id'));

        return $id > 0 && $query->is_post_type_archive('product') && !$query->is_search() ? get_post($id) : null;
    }

    private static function numbering(\WP_Query $query, Kind $kind, bool $shop): Numbering
    {
        /** @var \WP_Rewrite $wp_rewrite */
        global $wp_rewrite;
        $post = $query->get_queried_object();
        $parts = $kind->isSingle() && !$shop;
        $number = max(1, Stored::number($query->get($parts ? 'page' : 'paged')));
        $count = $parts ? substr_count($post instanceof \WP_Post ? $post->post_content : '', '<!--nextpage-->') + 1 : max(1, $query->max_num_pages);
        // A list in the page, made with the Query Loop block, has its page number in an address like ?query-3-page=2.
        $loop = Stored::text(array_values(preg_grep('/^query-\d+-page$/D', array_map(strval(...), array_keys($_GET))) ?: [])[0] ?? null);
        $turned = $loop === '' ? 0 : Stored::number($_GET[$loop] ?? null);

        return new Numbering(
            $number,
            $count,
            $kind !== Kind::Single || $shop,
            $wp_rewrite->pagination_base,
            $wp_rewrite->using_permalinks(),
            $wp_rewrite->use_trailing_slashes,
            $loop,
            $turned > 1 && ($parts ? $turned <= $count : $number === 1) ? $turned : 0,
        );
    }
}
