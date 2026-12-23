<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Settings;
use WpSeo\SitemapXml;
use WpSeo\Stored;

/**
 * Answers for the sitemaps at the addresses Yoast gave them. It reads the address itself, so there are no rewrite rules
 * to store and nothing to clean up when the plugin goes.
 */
final readonly class Sitemaps
{
    private const INDEX = '/sitemap_index.xml';

    /** @param int $size how many addresses go in one sitemap */
    public function __construct(private Settings $settings, private int $size = 1000) {}

    public static function address(string $name, int $number): string
    {
        return home_url("/{$name}-sitemap" . ($number > 1 ? $number : '') . '.xml');
    }

    public static function indexAddress(): string
    {
        return home_url(self::INDEX);
    }

    public function register(): void
    {
        add_filter('wp_sitemaps_enabled', '__return_false');
        add_filter('do_parse_request', $this->handle(...));
    }

    /** Says whether WordPress should look for a page at this address. */
    private function handle(bool $parse): bool
    {
        $path = self::path();
        $elsewhere = self::elsewhere($path);
        $xml = $elsewhere === '' ? $this->xml($path) : '';
        if ($xml === null) {
            return $parse;
        }
        if ($elsewhere !== '') {
            wp_safe_redirect(home_url($elsewhere), 301, 'WP SEO');
        }
        add_filter('wp_headers', static fn(array $headers): array => ['Content-Type' => 'text/xml; charset=UTF-8', 'X-Robots-Tag' => 'noindex, follow'] + $headers);
        // Without a theme, nothing that replaces templates, such as WooCommerce's "coming soon" page, gets into the answer.
        add_filter('wp_using_themes', '__return_false');
        add_action('wp', static function () use ($xml): void {
            echo $xml;
        }, PHP_INT_MAX);

        return false;
    }

    /** What was asked for, seen from the home page. */
    private static function path(): string
    {
        $path = Stored::text(wp_parse_url(Stored::text($_SERVER['REQUEST_URI'] ?? null), PHP_URL_PATH));
        $home = rtrim(Stored::text(wp_parse_url(home_url(), PHP_URL_PATH)), '/');

        return str_starts_with($path, "{$home}/") ? substr($path, strlen($home)) : '';
    }

    /** Where an old, a guessed or WordPress's own address of a sitemap leads now. */
    private static function elsewhere(string $path): string
    {
        return match (true) {
            in_array($path, ['/sitemap.xml', '/wp-sitemap.xml'], true) => self::INDEX,
            preg_match('/^\/wp-sitemap-users-\d+\.xml$/', $path) === 1 => '/author-sitemap.xml',
            preg_match('/^\/wp-sitemap-(?:posts|taxonomies)-([\w-]+)-\d+\.xml$/', $path, $name) === 1,
            preg_match('/^\/([^\/]+)-sitemap[01]\.xml$/', $path, $name) === 1 => "/{$name[1]}-sitemap.xml",
            default => '',
        };
    }

    /** @return list<SitemapSource> in the order of the index */
    private function sources(): array
    {
        return [new PostSitemap($this->settings, $this->size), new TermSitemap($this->settings, $this->size), new AuthorSitemap($this->settings, $this->size)];
    }

    private function xml(string $path): ?string
    {
        if ($path === self::INDEX) {
            $maps = [];
            foreach ($this->sources() as $source) {
                $maps = [...$maps, ...$source->index()];
            }

            return $maps === [] ? null : SitemapXml::index($maps);
        }
        if (preg_match('/^\/([^\/]+?)-sitemap(\d*)\.xml$/', $path, $asked) !== 1) {
            return null;
        }
        foreach ($this->sources() as $source) {
            $entries = $source->page($asked[1], max(1, (int) $asked[2]));
            if ($entries !== null) {
                return SitemapXml::pages($entries);
            }
        }

        return null;
    }
}
