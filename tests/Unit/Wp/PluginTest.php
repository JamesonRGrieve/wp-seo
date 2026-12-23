<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use PHPUnit\Framework\Attributes\DataProvider;
use WpSeo\Wp\Plugin;

final class PluginTest extends WordPressTestCase
{
    protected function tearDown(): void
    {
        foreach (['init', 'wp_head', 'pre_get_document_title', 'wp_robots', 'woocommerce_open_graph_tags', 'locale', 'admin_notices', 'robots_txt', 'do_parse_request', 'wp', 'wp_using_themes', 'wp_sitemaps_enabled', 'template_redirect', 'wp_headers', 'pre_handle_404', 'the_content_feed', 'the_excerpt_rss', 'get_bloginfo_rss', 'post_link_category', 'comment_reply_link', 'loginout', 'register', 'oembed_response_data', 'category_description', 'term_description'] as $hook) {
            remove_all_filters($hook);
        }
        unset($_SERVER['REQUEST_URI']);
    }

    /** @param array<string, mixed> $query */
    private static function start(array $query, bool $yoastIsActive = false): void
    {
        remove_all_filters('init');
        if (\WP_Block_Type_Registry::get_instance()->is_registered('yoast-seo/breadcrumbs')) {
            unregister_block_type('yoast-seo/breadcrumbs');
        }
        remove_all_filters('wp_head');
        Plugin::boot($yoastIsActive);
        do_action('init');
        self::visit($query);
    }

    /** @param non-empty-string $hook */
    private static function printed(string $hook): string
    {
        ob_start();
        do_action($hook);

        return (string) ob_get_clean();
    }

    public function testTheHeadOfAPost(): void
    {
        update_option('wpseo_titles', ['separator' => 'sc-pipe', 'metadesc-post' => 'Fresh "beans" & more']);
        self::start(['p' => self::post()->ID]);
        $head = self::printed('wp_head');

        self::assertStringContainsString('<meta name="description" content="Fresh &quot;beans&quot; &amp; more" />', $head);
        self::assertStringContainsString('<link rel="canonical" href="https://example.com/a-plain-post/" />', $head);
        self::assertStringContainsString('<meta property="og:title" content="A plain post | Sample Roastery" />', $head);
        self::assertSame('A plain post | Sample Roastery', wp_get_document_title());
    }

    public function testTextIsNoAddressAndAnAddressCannotLeaveItsTag(): void
    {
        self::start(['p' => self::post(['post_title' => 'https explained: "a & b"', 'post_name' => 'чай'])->ID]);
        $head = self::printed('wp_head');

        self::assertStringContainsString('<meta property="og:title" content="https explained: &quot;a &amp; b&quot; - Sample Roastery" />', $head);
        self::assertStringContainsString('<meta property="og:url" content="https://example.com/чай/" />', $head);
        self::visit(['s' => '"><script>x']);
        self::assertStringNotContainsString('"><script>x', self::printed('wp_head'));
    }

    public function testTheSummaryForAiToolsIsOffUntilAskedFor(): void
    {
        self::start([]);
        $_SERVER['REQUEST_URI'] = '/llms.txt';
        self::assertTrue(apply_filters('do_parse_request', true));

        update_option('wpseo', ['enable_llms_txt' => true]);
        self::start([]);
        self::assertFalse(apply_filters('do_parse_request', true));
    }

    public function testRobotsTxtNamesTheSitemap(): void
    {
        self::start([]);
        self::assertSame("User-agent: *\nDisallow:\n\nSitemap: https://example.com/sitemap_index.xml\n", apply_filters('robots_txt', '', true));
        self::assertFalse(apply_filters('wp_sitemaps_enabled', true));
        remove_all_filters('robots_txt');
        remove_all_filters('wp_sitemaps_enabled');
        update_option('wpseo', ['enable_xml_sitemap' => false]);
        self::start([]);
        self::assertSame("User-agent: *\nDisallow:\n", apply_filters('robots_txt', '', true));
        self::assertTrue(apply_filters('wp_sitemaps_enabled', true));
    }

    public function testStructuredData(): void
    {
        self::start(['p' => self::post(['post_title' => 'Beans <!--</script>--> & more'])->ID]);
        $head = self::printed('wp_head');
        self::assertSame(1, preg_match('/<script type="application\/ld\+json">\s*(.*?)\s*<\/script>/s', $head, $found));
        $data = json_decode($found[1] ?? '', true);
        self::assertIsArray($data);
        self::assertSame('https://schema.org', $data['@context']);
        self::assertIsArray($data['@graph']);
        self::assertSame(['Article', 'WebPage', 'BreadcrumbList', 'WebSite', 'Person'], array_column($data['@graph'], '@type'));

        update_option('wpseo', ['enable_schema' => false]);
        self::start(['p' => self::post()->ID]);
        self::assertStringNotContainsString('ld+json', self::printed('wp_head'));
    }

    public function testTheFeedOfTheSiteKeepsItsTitle(): void
    {
        update_option('show_on_front', 'page');
        update_option('page_on_front', self::post(['post_type' => 'page'])->ID);
        self::start(['feed' => 'feed']);
        self::assertStringNotContainsString('not found', wp_get_document_title());
        self::start(['p' => 987654]);
        self::assertStringContainsString('not found', wp_get_document_title());
    }

    public function testAnEmptyTitleLeavesTheThemesOwn(): void
    {
        update_option('wpseo_titles', ['title-post' => '%%focuskw%%']);
        self::start(['p' => self::post()->ID]);

        self::assertSame('Theme', apply_filters('pre_get_document_title', 'Theme'));
    }

    /** @return iterable<string, array{array{meta_input?: array<string, string>}, array<string, bool>, array<string, bool|string>}> the post, WordPress's rules, the result */
    public static function robots(): iterable
    {
        $shown = ['max-image-preview' => 'large', 'max-snippet' => '-1', 'max-video-preview' => '-1'];
        yield 'shown' => [[], [], ['index' => true, 'follow' => true, ...$shown]];
        yield 'a site that asks not to be indexed' => [[], ['noindex' => true, 'nofollow' => true], ['noindex' => true, 'nofollow' => true]];
        yield 'noindex from elsewhere' => [[], ['noindex' => true], ['noindex' => true, 'follow' => true]];
        yield 'kept out itself' => [['meta_input' => ['_yoast_wpseo_meta-robots-noindex' => '1']], [], ['noindex' => true, 'follow' => true]];
    }

    /**
     * @param array{meta_input?: array<string, string>} $post
     * @param array<string, bool>                       $before
     * @param array<string, bool|string>                $after
     */
    #[DataProvider('robots')]
    public function testRobots(array $post, array $before, array $after): void
    {
        self::start(['p' => self::post($post)->ID]);

        self::assertEquals($after, apply_filters('wp_robots', $before));
    }

    public function testWooCommerceAddsNoSecondType(): void
    {
        $tags = [['og:type' => 'product'], ['product:price:amount' => '18.00']];
        self::start([]);
        self::assertSame([['product:price:amount' => '18.00']], apply_filters('woocommerce_open_graph_tags', $tags));

        remove_all_filters('woocommerce_open_graph_tags');
        update_option('wpseo_social', ['opengraph' => false]);
        self::start([]);
        self::assertSame($tags, apply_filters('woocommerce_open_graph_tags', $tags));
    }

    /** @return iterable<string, array{string, string}> */
    public static function locales(): iterable
    {
        yield 'as it is' => ['fr_CA', 'fr_CA'];
        yield 'language only' => ['ja', 'ja_JP'];
        yield 'language that is its own country' => ['fi', 'fi_FI'];
        yield 'form of a language' => ['de_DE_formal', 'de_DE'];
        yield 'a country Facebook does not list' => ['en_CA', 'en_US'];
        yield 'nor its language' => ['zh_SG', 'en_US'];
    }

    #[DataProvider('locales')]
    public function testLocales(string $site, string $printed): void
    {
        self::start([]);
        add_filter('locale', static fn(): string => $site);

        self::assertStringContainsString("<meta property=\"og:locale\" content=\"{$printed}\" />", self::printed('wp_head'));
    }

    public function testItStaysOutOfYoastsWay(): void
    {
        self::start([], yoastIsActive: true);

        self::assertStringNotContainsString('og:locale', self::printed('wp_head'));
        self::assertStringContainsString('Yoast SEO is active', self::printed('admin_notices'));
    }
}
