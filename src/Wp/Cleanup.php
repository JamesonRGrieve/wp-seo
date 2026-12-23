<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Settings;
use WpSeo\Stored;

/** Leaves out what WordPress adds to every page and nobody uses, for sites that chose so. */
final readonly class Cleanup
{
    /** Where WordPress prints it, by Yoast's name for the setting. */
    private const PRINTED = [
        'remove_shortlinks' => [['wp_head', 'wp_shortlink_wp_head', 10], ['template_redirect', 'wp_shortlink_header', 11]],
        'remove_rest_api_links' => [['wp_head', 'rest_output_link_wp_head', 10], ['template_redirect', 'rest_output_link_header', 11]],
        'remove_rsd_wlw_links' => [['wp_head', 'rsd_link', 10], ['xmlrpc_rsd_apis', 'rest_output_rsd', 10], ['wp_head', 'wlwmanifest_link', 10]],
        'remove_oembed_links' => [['wp_head', 'wp_oembed_add_discovery_links', 10]],
        'remove_generator' => [['wp_head', 'wp_generator', 10]],
        'remove_emoji_scripts' => [['wp_head', 'print_emoji_detection_script', 7], ['wp_print_styles', 'print_emoji_styles', 10]],
    ];
    /** The links to feeds in the head of a page. */
    private const LINKED = [
        'remove_feed_global' => 'feed_links_show_posts_feed',
        'remove_feed_global_comments' => 'feed_links_show_comments_feed',
        'remove_feed_post_comments' => 'feed_links_extra_show_post_comments_feed',
        'remove_feed_authors' => 'feed_links_extra_show_author_feed',
        'remove_feed_categories' => 'feed_links_extra_show_category_feed',
        'remove_feed_tags' => 'feed_links_extra_show_tag_feed',
        'remove_feed_custom_taxonomies' => 'feed_links_extra_show_tax_feed',
        'remove_feed_post_types' => 'feed_links_extra_show_post_type_archive_feed',
        'remove_feed_search' => 'feed_links_extra_show_search_feed',
    ];
    /** Yoast's signs of a search nobody typed. */
    private const SPAM = ['/[：（）【】［］]+/u', '/(TALK|QQ)\:/iu'];

    public function __construct(private Settings $settings) {}

    public function register(): void
    {
        if (is_admin()) {
            return;
        }
        foreach (self::PRINTED as $setting => $places) {
            foreach ($this->settings->flag($setting) ? $places : [] as [$hook, $function, $priority]) {
                remove_action($hook, $function, $priority);
            }
        }
        foreach (self::LINKED as $setting => $hook) {
            if ($this->settings->flag($setting)) {
                add_filter($hook, '__return_false');
            }
        }
        if ($this->settings->flag('remove_emoji_scripts')) {
            add_filter('wp_resource_hints', self::withoutEmoji(...), 1);
        }
        add_action('wp', $this->headers(...), 0);
        add_action('wp', $this->feed(...), -10_000);
        if ($this->settings->flag('search_cleanup')) {
            add_action('pre_get_posts', $this->search(...));
        }
    }

    /**
     * @param array<array-key, mixed> $hints
     *
     * @return array<array-key, mixed>
     */
    private static function withoutEmoji(array $hints): array
    {
        return array_filter($hints, static fn(mixed $hint): bool => !str_contains(Stored::text(Stored::list($hint)['href'] ?? $hint), '//s.w.org'));
    }

    private function headers(): void
    {
        foreach (['remove_powered_by_header' => 'X-Powered-By', 'remove_pingback_header' => 'X-Pingback'] as $setting => $name) {
            if ($this->settings->flag($setting) && !headers_sent()) {
                header_remove($name);
            }
        }
    }

    /** From a feed that is switched off to the page it belongs to. */
    private function feed(): void
    {
        $shown = Shown::current();
        $address = $shown->query->is_feed() ? $this->pageOfFeed($shown->query) : '';
        if (is_string($address) && $address !== '') {
            array_map(header_remove(...), ['Content-Type', 'Last-Modified', 'Link', 'X-Robots-Tag']); // they were about the feed
            wp_safe_redirect($address, 301, 'WP SEO') && exit;
        }
    }

    private function pageOfFeed(\WP_Query $query): string|\WP_Error|false
    {
        $off = fn(string $what): bool => $this->settings->flag("remove_{$what}");
        $comments = $query->is_comment_feed();
        $whole = in_array($query->query, [['feed' => 'feed'], ['feed' => 'atom'], ['feed' => 'rdf']], true);
        $id = (int) $query->get_queried_object_id();

        return match (true) {
            $off('atom_rdf_feeds') && in_array($query->get('feed'), ['atom', 'rdf'], true),
            $off('feed_global') && $whole,
            $off('feed_global_comments') && $comments && !$query->is_singular() => home_url(),
            ($off('feed_post_comments') || $off('feed_global_comments')) && $comments => get_permalink($id),
            $off('feed_authors') && $query->is_author() => get_author_posts_url($id),
            $off('feed_categories') && $query->is_category(),
            $off('feed_tags') && $query->is_tag(),
            $off('feed_custom_taxonomies') && $query->is_tax() => get_term_link($id),
            $off('feed_post_types') && $query->is_post_type_archive() => get_post_type_archive_link(Stored::firstText($query->get('post_type'))),
            $off('feed_search') && $query->is_search() => home_url('/?s=') . rawurlencode(Stored::text($query->get('s'))),
            default => '',
        };
    }

    private function search(\WP_Query $query): void
    {
        if (!$query->is_search() || !$query->is_main_query()) {
            return;
        }
        $words = Stored::text(wp_unslash($query->get('s')));
        $plain = rawurldecode($words);
        $spam = $this->settings->flag('search_cleanup_patterns') && array_filter(self::SPAM, static fn(string $sign): bool => preg_match($sign, $plain) === 1) !== [];
        if ($spam || ($this->settings->flag('search_cleanup_emoji') && preg_match('/[^-\p{L}\x00-\x7F]/u', $plain) === 1)) {
            wp_safe_redirect(home_url(), 301, 'WP SEO') && exit;
        }
        $limit = (int) $this->settings->text('search_character_limit');
        if (mb_strlen($words, 'UTF-8') > $limit) {
            $query->set('s', wp_slash(mb_substr($words, 0, $limit, 'UTF-8')));
        }
    }
}
