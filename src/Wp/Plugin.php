<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Head;
use WpSeo\Kind;
use WpSeo\Page;
use WpSeo\Phrases;
use WpSeo\RobotsTxt;
use WpSeo\Schema;
use WpSeo\Settings;
use WpSeo\Stored;
use WpSeo\Tag;

final class Plugin
{
    private ?Page $page = null;

    private function __construct(private readonly Settings $settings) {}

    /** Two plugins printing the same tags would be worse than either, so Yoast goes first while it is active. */
    public static function boot(bool $yoastIsActive): void
    {
        if ($yoastIsActive) {
            add_action('admin_notices', static function (): void {
                wp_admin_notice(esc_html__('WP SEO does nothing while Yoast SEO is active. Deactivate Yoast SEO to let it take over; its settings stay as they are.', 'wp-seo'), ['type' => 'warning']);
            });

            return;
        }
        add_action('init', static function (): void {
            (new self(self::settings()))->register();
        }, 0); // before WordPress sets up its own sitemaps
    }

    public function register(): void
    {
        remove_action('wp_head', 'rel_canonical');
        add_action('wp_head', $this->printTags(...), 1);
        add_filter('pre_get_document_title', $this->title(...), 15);
        if ($this->settings->flag('opengraph')) {
            add_filter('woocommerce_open_graph_tags', self::withoutType(...));
        }
        add_filter('wp_robots', $this->robots(...), PHP_INT_MAX - 10);
        add_filter('category_description', 'do_shortcode');
        add_filter('term_description', 'do_shortcode');
        (new Breadcrumbs($this->settings))->register();
        (new CategoryAddresses($this->settings))->register();
        (new CleanAddresses($this->settings))->register();
        (new Cleanup($this->settings))->register();
        (new Editing($this->settings))->register();
        (new Feeds($this->settings))->register();
        (new Links($this->settings))->register();
        (new Redirects($this->settings))->register();
        (new SettingsPage($this->settings))->register();
        $sitemap = $this->settings->flag('enable_xml_sitemap') ? Sitemaps::indexAddress() : '';
        if ($sitemap !== '') {
            (new Sitemaps($this->settings))->register();
        }
        add_filter('robots_txt', fn(string $robots): string => RobotsTxt::extended($robots, $this->settings, $sitemap), 99999);
    }

    /**
     * WooCommerce adds tags for its products. The type of the page is already there, and a page has one.
     *
     * @param array<array-key, mixed> $tags
     *
     * @return list<mixed>
     */
    private static function withoutType(array $tags): array
    {
        return array_values(array_filter($tags, static fn(mixed $tag): bool => !isset(Stored::list($tag)['og:type'])));
    }

    private static function settings(): Settings
    {
        $stored = [];
        foreach (['wpseo', 'wpseo_titles', 'wpseo_social'] as $option) {
            $stored += (array) get_option($option, []);
        }

        return new Settings($stored, new Phrases(
            /* translators: 1: the author's name, 2: the site's name. */
            __('%1$s, Author at %2$s', 'wp-seo'),
            /* translators: %s: what was searched for. */
            __('You searched for %s', 'wp-seo'),
            __('Page not found', 'wp-seo'),
            /* translators: %s: a kind of content, such as Events. */
            __('%s Archive', 'wp-seo'),
            /* translators: %s: the name of a category or tag. */
            __('%s Archives', 'wp-seo'),
            /* translators: 1: a link to the post, 2: a link to the site. */
            __('The post %1$s appeared first on %2$s.', 'wp-seo'),
            __('Home', 'wp-seo'),
            __('Error 404: Page not found', 'wp-seo'),
            __('Archives for', 'wp-seo'),
            __('You searched for', 'wp-seo'),
        ));
    }

    private function page(): Page
    {
        return $this->page ??= (new CurrentPage($this->settings, Shown::current()))->page();
    }

    private function title(string $title): string
    {
        if ($this->page()->kind === Kind::NotFound && !is_404()) {
            return $title; // a feed of the whole site is no page
        }

        return $this->page()->title !== '' ? esc_html($this->page()->title) : $title;
    }

    /**
     * WordPress's own rules stay, such as a site that asks not to be indexed at all.
     *
     * @param array<string, bool|string> $robots
     *
     * @return array<array-key, bool|string>
     */
    private function robots(array $robots): array
    {
        $rules = [];
        foreach (explode(', ', $this->page()->robots->content()) as $rule) {
            [$name, $value] = [...explode(':', $rule, 2), true];
            $rules[$name] = $value;
        }
        if (($robots['noindex'] ?? false) === true && isset($rules['index'])) {
            $rules = ['noindex' => true, isset($rules['nofollow']) || ($robots['nofollow'] ?? false) === true ? 'nofollow' : 'follow' => true];
        }

        return $rules;
    }

    private function printTags(): void
    {
        $head = new Head($this->settings, wp_strip_all_tags(get_bloginfo('name')), self::locale(), __('Written by', 'wp-seo'), __('Est. reading time', 'wp-seo'));
        foreach ($head->tags($this->page()) as $tag) {
            echo self::html($tag), "\n";
        }
        if ($this->settings->flag('enable_schema')) {
            $graph = (new Schema((new Known($this->settings, Shown::current()))->facts($this->page())))->graph();
            // JSON_HEX_TAG: a "</script>" in somebody's text can't end the script.
            wp_print_inline_script_tag((string) wp_json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG), ['type' => 'application/ld+json']);
        }
    }

    /** The tag as printed, escaped. */
    private static function html(Tag $tag): string
    {
        $address = $tag->kind === 'link' || in_array($tag->name, ['og:image', 'twitter:image'], true); // not og:url, which is meant to be read
        $value = $address ? esc_url($tag->value) : esc_attr($tag->value);

        return $tag->kind === 'link'
            ? sprintf('<link rel="%s" href="%s" />', esc_attr($tag->name), $value)
            : sprintf('<meta %s="%s" content="%s" />', $tag->kind, esc_attr($tag->name), $value);
    }

    /** Facebook wants a country with every language. */
    private static function locale(): string
    {
        $locale = get_locale();
        $countries = ['ca' => 'ES', 'en' => 'US', 'el' => 'GR', 'et' => 'EE', 'ja' => 'JP', 'sq' => 'AL', 'uk' => 'UA', 'vi' => 'VN', 'zh' => 'CN'];

        $language = substr($locale, 0, 2);

        return preg_match('/^[a-z]{2}_[A-Z]{2}$/', $locale) === 1 ? $locale : $language . '_' . ($countries[$language] ?? strtoupper($language));
    }
}
