<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use PHPUnit\Framework\Attributes\DataProvider;
use WpSeo\Settings;
use WpSeo\Stored;
use WpSeo\Wp\SettingsPage;

final class SettingsPageTest extends WordPressTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        wp_set_current_user(1);
        add_filter('wp_redirect', '__return_false');
    }

    protected function tearDown(): void
    {
        $_GET = $_POST = [];
        wp_set_current_user(0);
        unregister_post_type('event');
        unregister_taxonomy('topic');
        foreach (['wp_redirect', 'admin_menu', 'admin_post_wp_seo', self::hook()] as $hook) {
            remove_all_filters($hook);
        }
    }

    public function testShowsWhatHolds(): void
    {
        $html = self::shown('content', ['title-post' => '%%title%% & more', 'noindex-post' => true]);

        self::assertStringContainsString('name="wp_seo[title-post]" value="%%title%% &amp; more"', $html);
        self::assertStringContainsString('name="wp_seo[title-page]" value="%%title%% %%page%% %%sep%% %%sitename%%"', $html);
        self::assertStringContainsString('id="wp-seo-noindex-post" name="wp_seo[noindex-post]" value="1" checked=\'checked\'', $html);
        self::assertStringContainsString('id="wp-seo-noindex-page" name="wp_seo[noindex-page]" value="1">', $html);
        self::assertStringNotContainsString('Saved.', $html);
    }

    /** @param list<string> $names */
    #[DataProvider('tabs')]
    public function testEachTab(string $tab, array $names): void
    {
        register_post_type('event', ['public' => true, 'has_archive' => true, 'label' => 'Events']);
        register_taxonomy('topic', 'event', ['public' => true, 'label' => 'Topics']);
        $_GET['saved'] = '1';
        $html = self::shown($tab);

        self::assertStringContainsString('Saved.', $html);
        foreach ($names as $name) {
            self::assertStringContainsString("wp_seo[{$name}]", $html);
        }
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function tabs(): iterable
    {
        yield 'site' => ['site', ['website_name', 'separator', 'company_logo', 'company_or_person_user_id', 'other_social_urls']];
        yield 'unknown' => ['made-up', ['website_name']];
        yield 'content' => ['content', ['disable-attachment', 'title-event', 'title-ptarchive-event', 'bctitle-ptarchive-event', 'schema-article-type-post']];
        yield 'groups' => ['groups', ['disable-post_format', 'title-tax-category', 'noindex-tax-topic']];
        yield 'other' => ['other', ['title-home-wpseo', 'open_graph_frontpage_image', 'disable-author', 'title-404-wpseo']];
        yield 'breadcrumbs' => ['breadcrumbs', ['breadcrumbs-sep', 'post_types-post-maintax', 'taxonomy-topic-ptparent']];
        yield 'cleanup' => ['cleanup', ['remove_shortlinks', 'remove_feed_search', 'search_character_limit', 'stripcategorybase']];
        yield 'ai' => ['ai', ['enable_llms_txt', 'llms_txt_selection_mode', 'about_us_page', 'other_included_pages']];
        yield 'more' => ['more', ['enable_schema', 'rssafter', 'deny_adsbot_crawling', 'googleverify']];
    }

    public function testAFixedFrontPageHasItsOwnFields(): void
    {
        update_option('show_on_front', 'page');

        self::assertStringNotContainsString('home-wpseo', self::shown('other'));
    }

    public function testSavesOnlyWhatChanged(): void
    {
        $picture = self::picture();
        $stored = ['company_logo' => 'https://example.com/old.png', 'company_logo_id' => 5, 'company_logo_meta' => ['width' => 1], 'website_name' => 'Kept', 'something_new' => 'kept'];
        update_option('wpseo_titles', $stored);
        self::send('site', [
            'website_name' => 'Kept', 'separator' => 'sc-dash', 'company_logo' => (string) wp_get_attachment_url($picture), 'company_or_person_user_id' => '1',
            'other_social_urls' => "https://example.org/one\r\nnonsense\r\nhttps://example.org/two", 'twitter_site' => 'example',
        ], $stored);

        self::assertEquals(['company_logo' => wp_get_attachment_url($picture), 'company_logo_id' => $picture, 'website_name' => 'Kept', 'something_new' => 'kept', 'company_or_person_user_id' => 1], get_option('wpseo_titles'));
        self::assertEquals(['other_social_urls' => ['https://example.org/one', 'https://example.org/two'], 'twitter_site' => 'example'], get_option('wpseo_social'));
        self::assertFalse(get_option('wpseo'));
    }

    public function testSwitchesMarkupAndNothing(): void
    {
        self::send('more', ['enable_schema' => '', 'deny_search_crawling' => '1', 'enable_xml_sitemap' => '1', 'rssbefore' => '<b>Hi</b><script>x</script>', 'googleverify' => 'code']);
        self::assertSame(['enable_schema' => false, 'deny_search_crawling' => true, 'googleverify' => 'code'], get_option('wpseo'));
        self::assertSame(['rssbefore' => '<b>Hi</b>'], get_option('wpseo_titles'));

        self::send('breadcrumbs', ['post_types-post-maintax' => ''], ['post_types-post-maintax' => 'category']);
        self::assertSame(['post_types-post-maintax' => 0, 'rssbefore' => '<b>Hi</b>'], get_option('wpseo_titles'));
        self::send('site', ['other_social_urls' => ''], ['other_social_urls' => ['https://example.org/one']]);
        self::assertSame(['other_social_urls' => []], get_option('wpseo_social'));
    }

    public function testTheCleanup(): void
    {
        self::send('cleanup', ['search_character_limit' => '40', 'remove_generator' => '1', 'stripcategorybase' => '1']);

        self::assertEquals(['search_character_limit' => 40, 'remove_generator' => true], get_option('wpseo'));
        self::assertSame(['stripcategorybase' => true], get_option('wpseo_titles'));
    }

    public function testPagesForTheSummary(): void
    {
        $about = self::post(['post_title' => 'About us', 'post_type' => 'page'])->ID;
        $nameless = self::post(['post_title' => '', 'post_content' => 'Words', 'post_type' => 'page'])->ID;
        $before = ['contact_page' => $about, 'shop_page' => 999999, 'other_included_pages' => [999999, $about]];
        $html = self::shown('ai', $before);
        self::assertStringContainsString("<option value=\"{$about}\" selected='selected'>About us</option>", $html);
        self::assertStringContainsString("> #{$nameless}</label>", $html);

        self::send('ai', ['contact_page' => (string) $about, 'shop_page' => '', 'other_included_pages' => ['', (string) $about]], $before);
        self::assertFalse(get_option('wpseo_llmstxt'));

        self::send('ai', ['enable_llms_txt' => '1', 'llms_txt_selection_mode' => 'manual', 'about_us_page' => (string) $about, 'contact_page' => '', 'other_included_pages' => ['', (string) $nameless]], $before);
        self::assertEquals(['llms_txt_selection_mode' => 'manual', 'about_us_page' => $about, 'contact_page' => 0, 'other_included_pages' => [$nameless]], get_option('wpseo_llmstxt'));
        self::assertSame(['enable_llms_txt' => true], get_option('wpseo'));

        self::send('ai', ['other_included_pages' => ['']], $before);
        self::assertSame([], Stored::list(get_option('wpseo_llmstxt'))['other_included_pages'] ?? null);
    }

    public function testOnlySomeoneWhoManagesTheSite(): void
    {
        wp_set_current_user(0);
        self::send('site', ['website_name' => 'New']);

        self::assertFalse(get_option('wpseo_titles'));
    }

    /**
     * What WordPress calls the page; the first word depends on whether its menu is loaded.
     *
     * @return non-empty-string
     */
    private static function hook(): string
    {
        return get_plugin_page_hookname('wp-seo', 'options-general.php');
    }

    /** @param array<string, mixed> $settings */
    private static function shown(string $tab, array $settings = []): string
    {
        (new SettingsPage(new Settings($settings)))->register();
        do_action('admin_menu');
        $_GET['tab'] = $tab;
        ob_start();
        do_action(self::hook());

        return (string) ob_get_clean();
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $settings
     */
    private static function send(string $tab, array $fields, array $settings = []): void
    {
        remove_all_filters('admin_post_wp_seo');
        (new SettingsPage(new Settings($settings)))->register();
        $_POST = ['tab' => $tab, 'wp_seo_nonce' => wp_create_nonce("wp-seo settings {$tab}"), 'wp_seo' => wp_slash($fields)];
        do_action('admin_post_wp_seo');
    }
}
