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
use WpSeo\Stored;
use WpSeo\Subject;

/** What the head of the page being shown is made of. */
final readonly class CurrentPage
{
    private Images $images;
    private \WP_Query $query;

    public function __construct(private Settings $settings, private Shown $shown)
    {
        $this->images = new Images($settings);
        $this->query = $shown->query;
    }

    public function page(): Page
    {
        $kind = $this->shown->kind;
        $post = $this->shown->post;
        $term = $this->shown->term;
        $author = $this->shown->author;
        $numbering = $this->shown->numbering;
        $subject = match (true) {
            $kind === Kind::Author => $this->author($author, $numbering),
            $post !== null => $this->post($kind, $post, $numbering, $this->shown->shop),
            $term !== null => $this->term($term, $numbering),
            default => $this->other($kind, $numbering),
        };
        /* translators: 1: the number of this page, 2: how many there are. */
        $variables = new Variables($this->settings->separator(), $numbering, __('Page %1$d of %2$d', 'wp-seo'), $post, $term, $author);

        return (new Composer($this->settings, $variables->value(...)))->page($subject);
    }

    private function post(Kind $kind, \WP_Post $post, Numbering $numbering, bool $shop): Subject
    {
        $fields = self::fields($post);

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
        $fields = self::fieldsOfTerm($term);
        $url = get_term_link($term);
        $asked = Stored::list($this->query->tax_query->queried_terms[$term->taxonomy] ?? null);

        return new Subject(
            Kind::Term,
            $term->taxonomy,
            $fields,
            url: is_string($url) ? $url : '',
            numbering: $numbering,
            summary: wp_strip_all_tags($term->description),
            mixed: count(Stored::list($asked['terms'] ?? null)) > 1,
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
        $type = $kind === Kind::PostTypeArchive ? Stored::firstText($this->query->get('post_type')) : '';

        $settings = $this->settings;
        $fields = $kind !== Kind::LatestPosts ? new Fields() : new Fields(
            description: $settings->text('metadesc-home-wpseo') ?: get_bloginfo('description'),
            socialTitle: $settings->text('open_graph_frontpage_title'),
            socialDescription: $settings->text('open_graph_frontpage_desc'),
            socialImage: $settings->text('open_graph_frontpage_image'),
            socialImageId: $settings->id('open_graph_frontpage_image_id'),
        );

        return new Subject(
            $kind,
            $type,
            $fields,
            url: match ($kind) {
                Kind::LatestPosts => home_url('/'),
                Kind::PostTypeArchive => (string) get_post_type_archive_link($type),
                Kind::Date => $this->dateAddress(),
                Kind::Search => get_search_query() === '' ? '' : get_search_link(),
                default => '',
            },
            numbering: $numbering,
            image: $this->images->chosen($fields) ?? $this->images->fallback(),
        );
    }

    private function dateAddress(): string
    {
        [$year, $month, $day] = array_map(
            fn(string $name): int => Stored::number($this->query->get($name)),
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
        $minutes = Stored::number(get_post_meta($post->ID, '_yoast_wpseo_estimated-reading-time-minutes', true)) ?: (int) round(str_word_count(wp_strip_all_tags($post->post_content)) / 200);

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

    public static function fields(\WP_Post $post): Fields
    {
        $fields = [];
        foreach (Stored::texts(get_post_custom_keys($post->ID) ?? []) as $key) {
            if (str_starts_with($key, '_yoast_wpseo_')) {
                $fields[substr($key, 13)] = Stored::text(get_post_meta($post->ID, $key, true));
            }
        }

        return Fields::ofPost($fields);
    }

    public static function fieldsOfTerm(\WP_Term $term): Fields
    {
        $stored = Stored::list(Stored::list(get_option('wpseo_taxonomy_meta'))[$term->taxonomy] ?? null);

        return Fields::ofTerm(Stored::list($stored[$term->term_id] ?? null));
    }

    /** A date in the database as the web writes it. */
    public static function moment(string $gmt): string
    {
        return (new \DateTimeImmutable($gmt, new \DateTimeZone('UTC')))->format(DATE_W3C);
    }
}
