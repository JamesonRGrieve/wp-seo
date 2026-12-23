<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\LlmsTxt;
use WpSeo\Settings;
use WpSeo\Stored;

/**
 * Answers for /llms.txt. Yoast writes a file once a week; here the text is made when somebody asks, so it is never old and
 * nothing stays behind. A file somebody put there by hand goes first: the web server sends it without asking WordPress.
 */
final readonly class ModelText
{
    private const EACH = 5;
    /** The pages a site can choose itself, by the names of Yoast's settings. */
    public const CHOSEN = ['about_us_page', 'contact_page', 'terms_page', 'privacy_policy_page', 'shop_page'];

    public function __construct(private Settings $settings) {}

    public function register(): void
    {
        add_filter('do_parse_request', $this->handle(...));
    }

    /** Says whether WordPress should look for a page at this address. */
    private function handle(bool $parse): bool
    {
        if (Answer::path() !== '/llms.txt') {
            return $parse;
        }
        Answer::with($this->text(), ['Content-Type' => 'text/plain; charset=UTF-8']);

        return false;
    }

    private function text(): string
    {
        $tagline = get_bloginfo('description');
        $sitemap = $this->settings->flag('enable_xml_sitemap') ? Sitemaps::indexAddress() : Stored::text(get_sitemap_url('index'));

        return LlmsTxt::of(
            get_bloginfo('name'),
            in_array($tagline, ['Just another WordPress site', __('Just another WordPress site')], true) ? '' : $tagline,
            $this->description($tagline),
            [...$this->types(), ...$this->terms(), ['Optional', $sitemap === '' ? [] : [['Sitemap index', $sitemap, '']]]],
        );
    }

    /** The home page's, unless that only repeats the tagline. */
    private function description(string $tagline): string
    {
        $front = get_option('show_on_front') === 'page' ? Stored::number(get_option('page_on_front')) : 0;
        $query = new \WP_Query();
        $query->query($front > 0 ? ['page_id' => $front] : []);
        $description = (new CurrentPage($this->settings, Shown::by($query)))->page()->description;

        return $description === $tagline ? '' : $description;
    }

    /** @return list<array{string, list<array{string, string, string}>}> pages first */
    private function types(): array
    {
        $types = get_post_types(['public' => true], 'objects');
        $lists = [];
        foreach (array_filter(['page' => $types['page'] ?? null] + $types) as $name => $type) {
            if ($this->settings->flag("disable-{$name}") || $this->settings->flag("noindex-{$name}")) {
                continue;
            }
            $chosen = $name === 'page' && $this->settings->text('llms_txt_selection_mode') === 'manual';
            $lists[] = [Stored::text($type->label), array_map(self::link(...), $chosen ? $this->chosen() : $this->picked($type))];
        }

        return $lists;
    }

    /** @return list<\WP_Post> the site's cornerstones, then what changed last */
    private function picked(\WP_Post_Type $type): array
    {
        $posts = $this->settings->flag('enable_cornerstone_content')
            ? self::posts($type->name, $type->hierarchical ? -1 : self::EACH, [['key' => '_yoast_wpseo_is_cornerstone', 'value' => '1']])
            : [];
        $new = count($posts) < self::EACH ? self::posts($type->name, self::EACH, [], $type->name === 'post') : [];
        $known = array_column($posts, 'ID');
        $new = array_filter($new, static fn(\WP_Post $post): bool => !in_array($post->ID, $known, true));

        return [...$posts, ...array_slice($new, 0, max(0, self::EACH - count($posts)))];
    }

    /**
     * @param list<array{key: string, value: string}> $meta
     * @param bool                                    $thisYear only what was published in the last year
     *
     * @return list<\WP_Post> what search engines may show, the last changed first
     */
    private static function posts(string $type, int $count, array $meta, bool $thisYear = false): array
    {
        $shown = ['relation' => 'OR', ['key' => '_yoast_wpseo_meta-robots-noindex', 'compare' => 'NOT EXISTS'], ['key' => '_yoast_wpseo_meta-robots-noindex', 'value' => '1', 'compare' => '!=']];

        return array_values(get_posts([
            'post_type' => $type,
            'post_status' => $type === 'attachment' ? 'inherit' : 'publish',
            'has_password' => false,
            'numberposts' => $count,
            'orderby' => 'modified',
            'order' => 'DESC',
            'meta_query' => [$shown, ...$meta],
            'date_query' => $thisYear ? [['column' => 'post_date_gmt', 'after' => '1 year ago', 'inclusive' => true]] : [],
        ]));
    }

    /** @return list<\WP_Post> */
    private function chosen(): array
    {
        $ids = [...array_map($this->settings->id(...), self::CHOSEN), ...array_map(Stored::number(...), $this->settings->texts('other_included_pages'))];
        $posts = array_map(static fn(int $id): ?\WP_Post => $id > 0 ? get_post($id) : null, $ids);

        return array_values(array_filter($posts, static fn(?\WP_Post $post): bool => $post !== null && $post->post_status === 'publish' && $post->post_password === '' && CurrentPage::fields($post)->index !== false));
    }

    /** @return array{string, string, string} */
    private static function link(\WP_Post $post): array
    {
        return [$post->post_title, CurrentPage::fields($post)->canonical ?: (string) get_permalink($post), $post->post_excerpt];
    }

    /** @return list<array{string, list<array{string, string, string}>}> the categories, tags and so on that most posts are in */
    private function terms(): array
    {
        $lists = [];
        foreach (get_taxonomies(['public' => true], 'objects') as $taxonomy) {
            if ($this->settings->flag("noindex-tax-{$taxonomy->name}")) {
                continue;
            }
            $terms = get_terms(['taxonomy' => $taxonomy->name, 'number' => self::EACH, 'orderby' => 'count', 'order' => 'DESC']);
            $links = [];
            foreach (is_array($terms) ? $terms : [] as $term) {
                $url = get_term_link($term);
                $links[] = [$term->name, is_string($url) ? $url : '', ''];
            }
            $lists[] = [Stored::text($taxonomy->label), $links];
        }

        return $lists;
    }
}
