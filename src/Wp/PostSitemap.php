<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Settings;
use WpSeo\SitemapEntry;
use WpSeo\Stored;

/** Posts, pages, products and so on: a sitemap for each type. */
final readonly class PostSitemap implements SitemapSource
{
    public function __construct(private Settings $settings, private int $size) {}

    #[\Override]
    public function index(): array
    {
        $maps = [];
        foreach (array_filter(array_values(get_post_types(['public' => true])), $this->isListed(...)) as $type) {
            $last = (int) ceil(Posts::count($type) / $this->size);
            for ($number = 1; $number <= $last; $number++) {
                $maps[] = new SitemapEntry(Sitemaps::address($type, $number), $number === 1 || $number === $last ? Posts::modified($type) : $this->modified($type, $number));
            }
        }

        return $maps;
    }

    #[\Override]
    public function page(string $name, int $number): ?array
    {
        $offset = ($number - 1) * $this->size;
        if (!post_type_exists($name) || !$this->isListed($name) || ($offset > 0 && Posts::count($name) <= $offset)) {
            return null;
        }
        $apart = $name === 'page' ? [Stored::number(get_option('page_on_front')), Stored::number(get_option('page_for_posts'))] : [];
        $entries = $number === 1 ? $this->first($name) : [];
        foreach (Posts::some($name, $offset, $this->size) as $post) {
            $entry = in_array($post->ID, $apart, true) || CurrentPage::fields($post)->index === false ? null : self::entry($post);
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    private function isListed(string $type): bool
    {
        return is_post_type_viewable($type) && !$this->settings->flag("disable-{$type}") && !$this->settings->flag("noindex-{$type}");
    }

    /** The posts are in order of change, so the last one on a page is its newest. */
    private function modified(string $type, int $number): string
    {
        $last = Posts::some($type, $number * $this->size - 1, 1)[0] ?? null;

        return $last === null ? '' : Posts::moment($last->post_modified_gmt);
    }

    /** @return list<SitemapEntry> the home page before the pages, or the page that lists all posts of a type before those */
    private function first(string $type): array
    {
        if ($type === 'page') {
            $id = Stored::number(get_option('page_on_front'));
            $front = $id > 0 ? get_post($id) : null;

            return [($front === null ? null : self::entry($front)) ?? new SitemapEntry(home_url('/'))];
        }
        $url = $this->archive($type);

        return $url === '' ? [] : [new SitemapEntry($url, Posts::modified($type))];
    }

    private function archive(string $type): string
    {
        if ($type === 'post') {
            if (get_option('show_on_front') !== 'page') {
                return home_url('/');
            }
            $blog = get_post(Stored::number(get_option('page_for_posts')) ?: -1);
            if ($blog === null || CurrentPage::fields($blog)->index === false) {
                return '';
            }
        }

        return $this->settings->flag("noindex-ptarchive-{$type}") ? '' : (string) get_post_type_archive_link($type);
    }

    /** Nothing for a post that names another address as the real one, or whose link leads to another site. */
    private static function entry(\WP_Post $post): ?SitemapEntry
    {
        $url = (string) get_permalink($post);
        $canonical = CurrentPage::fields($post)->canonical;
        if (($canonical !== '' && $canonical !== $url) || wp_parse_url($url, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) {
            return null;
        }

        return new SitemapEntry($url, Posts::moment(max($post->post_modified_gmt, $post->post_date_gmt)), SitemapImages::ofPost($post));
    }
}
