<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Composer;
use WpSeo\Credits;
use WpSeo\Fields;
use WpSeo\Kind;
use WpSeo\Numbering;
use WpSeo\Page;
use WpSeo\Settings;
use WpSeo\Subject;

/** Asks WordPress what is being shown, for the main query of the request. */
final readonly class CurrentPage
{
    private Images $images;

    public function __construct(private Settings $settings, private \WP_Query $query)
    {
        $this->images = new Images($settings);
    }

    public function page(): Page
    {
        $shop = $this->shop();
        $kind = $shop === null ? $this->kind() : Kind::Single;
        $shown = $shop ?? $this->query->get_queried_object();
        $post = $shown instanceof \WP_Post ? $shown : null;
        $term = $shown instanceof \WP_Term ? $shown : null;
        $author = $post !== null ? (int) $post->post_author : ($kind === Kind::Author ? (int) $this->query->get_queried_object_id() : 0);
        $numbering = $this->numbering($kind, $shop !== null);
        $subject = match (true) {
            $kind === Kind::Author => $this->author($author, $numbering),
            $post !== null => $this->post($kind, $post, $numbering, $shop !== null),
            $term !== null => $this->term($term, $numbering),
            default => $this->other($kind, $numbering),
        };
        /* translators: 1: the number of this page, 2: how many there are. */
        $variables = new Variables($this->settings->separator(), $numbering, __('Page %1$d of %2$d', 'wp-seo'), $post, $term, $author);

        return (new Composer($this->settings, $variables->value(...)))->page($subject);
    }

    private function kind(): Kind
    {
        $query = $this->query;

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
    private function shop(): ?\WP_Post
    {
        $id = get_option('woocommerce_shop_page_id');

        return is_numeric($id) && $this->query->is_post_type_archive('product') && !$this->query->is_search() ? get_post((int) $id) : null;
    }

    private function numbering(Kind $kind, bool $shop): Numbering
    {
        /** @var \WP_Rewrite $wp_rewrite */
        global $wp_rewrite;
        $post = $this->query->get_queried_object();
        $parts = $kind->isSingle() && !$shop;
        $number = $this->query->get($parts ? 'page' : 'paged');

        return new Numbering(
            max(1, is_numeric($number) ? (int) $number : 1),
            $parts ? substr_count($post instanceof \WP_Post ? $post->post_content : '', '<!--nextpage-->') + 1 : max(1, $this->query->max_num_pages),
            $kind !== Kind::Single || $shop,
            $wp_rewrite->pagination_base,
            $wp_rewrite->using_permalinks(),
            $wp_rewrite->use_trailing_slashes,
        );
    }

    private function post(Kind $kind, \WP_Post $post, Numbering $numbering, bool $shop): Subject
    {
        $fields = Fields::ofPost(self::fields($post));

        return new Subject(
            $kind,
            $post->post_type,
            $fields,
            $shop ? 'product' : '',
            (string) get_permalink($post),
            $numbering,
            wp_strip_all_tags(strip_shortcodes(get_the_excerpt($post))),
            $post->post_status === 'private',
            image: $this->images->ofPost($post, $fields),
            xImage: Images::forX($fields),
            credits: $this->credits($post),
        );
    }

    private function term(\WP_Term $term, Numbering $numbering): Subject
    {
        $all = get_option('wpseo_taxonomy_meta');
        $stored = is_array($all) && is_array($all[$term->taxonomy] ?? null) ? $all[$term->taxonomy][$term->term_id] ?? null : null;
        $fields = Fields::ofTerm(is_array($stored) ? $stored : []);
        $url = get_term_link($term);
        $asked = $this->query->tax_query->queried_terms[$term->taxonomy] ?? null;
        $asked = is_array($asked) ? $asked['terms'] ?? null : null;

        return new Subject(
            Kind::Term,
            $term->taxonomy,
            $fields,
            url: is_string($url) ? $url : '',
            numbering: $numbering,
            summary: wp_strip_all_tags($term->description),
            mixed: is_array($asked) && count($asked) > 1,
            image: $this->images->ofTerm($term, $fields),
            xImage: Images::forX($fields),
        );
    }

    private function author(int $user, Numbering $numbering): Subject
    {
        return new Subject(
            Kind::Author,
            fields: new Fields(
                get_the_author_meta('wpseo_title', $user),
                get_the_author_meta('wpseo_metadesc', $user),
                index: get_the_author_meta('wpseo_noindex_author', $user) === 'on' ? false : null,
            ),
            url: get_author_posts_url($user),
            numbering: $numbering,
            hidden: $this->settings->flag('noindex-author-noposts-wpseo') && (int) count_user_posts($user, 'post', true) === 0,
            image: $this->images->ofAuthor($user),
        );
    }

    private function other(Kind $kind, Numbering $numbering): Subject
    {
        $type = $this->query->get('post_type');
        $type = is_array($type) ? reset($type) : $type;
        $type = $kind === Kind::PostTypeArchive && is_string($type) ? $type : '';

        return new Subject(
            $kind,
            $type,
            url: match ($kind) {
                Kind::LatestPosts => home_url('/'),
                Kind::PostTypeArchive => (string) get_post_type_archive_link($type),
                Kind::Date => $this->dateAddress(),
                Kind::Search => get_search_query() === '' ? '' : get_search_link(),
                default => '',
            },
            numbering: $numbering,
            image: $this->images->fallback(),
        );
    }

    private function dateAddress(): string
    {
        [$year, $month, $day] = array_map(
            fn(string $name): int => is_numeric($value = $this->query->get($name)) ? (int) $value : 0,
            ['year', 'monthnum', 'day'],
        );

        return match (true) {
            $this->query->is_day() => get_day_link($year, $month, $day),
            $this->query->is_month() => get_month_link($year, $month),
            default => get_year_link($year),
        };
    }

    private function credits(\WP_Post $post): Credits
    {
        $author = (int) $post->post_author;
        $isPost = $post->post_type === 'post';
        $stored = get_post_meta($post->ID, '_yoast_wpseo_estimated-reading-time-minutes', true);
        $minutes = is_numeric($stored) ? (int) $stored : (int) round(str_word_count(wp_strip_all_tags($post->post_content)) / 200);

        return new Credits(
            $isPost ? get_the_author_meta('display_name', $author) : '',
            $isPost ? get_the_author_meta('facebook', $author) : '',
            $isPost ? get_the_author_meta('twitter', $author) ?: $this->settings->text('twitter_site') : '',
            $this->publisher(),
            $isPost ? self::moment($post->post_date_gmt) : '',
            $post->post_modified_gmt > $post->post_date_gmt ? self::moment($post->post_modified_gmt) : '',
            /* translators: %s: how many minutes reading the post takes. */
            $minutes > 0 ? sprintf(_n('%s minute', '%s minutes', $minutes, 'wp-seo'), $minutes) : '',
        );
    }

    private function publisher(): string
    {
        return $this->settings->text('company_or_person') === 'person'
            ? get_the_author_meta('facebook', $this->settings->id('company_or_person_user_id'))
            : $this->settings->text('facebook_site');
    }

    private static function moment(string $gmt): string
    {
        return (new \DateTimeImmutable($gmt, new \DateTimeZone('UTC')))->format(DATE_W3C);
    }

    /** @return array<string, mixed> Yoast's fields of a post, without the start they share */
    private static function fields(\WP_Post $post): array
    {
        $fields = [];
        foreach (get_post_custom_keys($post->ID) ?? [] as $key) {
            if (str_starts_with($key, '_yoast_wpseo_')) {
                $fields[substr($key, 13)] = get_post_meta($post->ID, $key, true);
            }
        }

        return $fields;
    }
}
