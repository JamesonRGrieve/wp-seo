<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use WpSeo\Settings;
use WpSeo\Wp\ModelText;

final class ModelTextTest extends WordPressTestCase
{
    protected function tearDown(): void
    {
        array_map(remove_all_filters(...), ['do_parse_request', 'wp_headers', 'wp_using_themes', 'wp']);
        unset($_SERVER['REQUEST_URI']);
        update_option('blogdescription', '');
    }

    /** @param array<string, mixed> $settings */
    private static function text(array $settings = [], string $address = '/llms.txt'): string
    {
        $_SERVER['REQUEST_URI'] = $address;
        remove_all_filters('do_parse_request');
        remove_all_filters('wp');
        (new ModelText(new Settings($settings)))->register();
        ob_start();
        $parse = apply_filters('do_parse_request', true);
        do_action('wp');
        $text = (string) ob_get_clean();
        self::assertSame($text === '', $parse);

        return $text;
    }

    public function testAnotherAddressIsNotOurs(): void
    {
        self::assertSame('', self::text([], '/journal/llms.txt'));
    }

    public function testWhatIsOnTheSite(): void
    {
        update_option('blogdescription', 'Coffee & more');
        $now = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
        self::post(['post_title' => 'About us', 'post_type' => 'page', 'post_excerpt' => 'Who we are']);
        self::post(['post_title' => 'New', 'post_date_gmt' => $now, 'post_date' => $now]);
        self::post(['post_title' => 'Elsewhere', 'post_date_gmt' => $now, 'post_date' => $now, 'meta_input' => ['_yoast_wpseo_canonical' => 'https://example.org/original/']]);
        self::post(['post_title' => 'Hidden', 'post_date_gmt' => $now, 'post_date' => $now, 'meta_input' => ['_yoast_wpseo_meta-robots-noindex' => '1']]);
        self::post(['post_title' => 'Locked', 'post_date_gmt' => $now, 'post_date' => $now, 'post_password' => 'demo']);
        self::post(['post_title' => 'Old', 'post_date_gmt' => '2020-01-15 10:00:00', 'post_date' => '2020-01-15 10:00:00']);
        self::post(['post_title' => 'Old but dear', 'post_date_gmt' => '2020-01-15 10:00:00', 'post_date' => '2020-01-15 10:00:00', 'meta_input' => ['_yoast_wpseo_is_cornerstone' => '1']]);
        $term = self::term('Dark roast');
        wp_set_post_categories(self::post(['post_title' => 'Sorted', 'post_date_gmt' => $now, 'post_date' => $now])->ID, [$term->term_id]);
        $text = self::text(['metadesc-home-wpseo' => 'All about beans']);

        self::assertStringContainsString(': Coffee \& more' . "\n\n> All about beans\n", $text);
        self::assertStringContainsString("## Pages\n- [About us](https://example.com/about-us/): Who we are\n", $text);
        self::assertStringContainsString("## Posts\n- [Old but dear](https://example.com/old-but-dear/)\n", $text);
        self::assertStringContainsString('- [Elsewhere](https://example.org/original/)', $text);
        self::assertStringContainsString('- [Dark roast](' . get_category_link($term) . ')', $text);
        self::assertStringContainsString("## Optional\n- [Sitemap index](https://example.com/sitemap_index.xml)\n", $text);
        self::assertStringNotContainsString('[Hidden]', $text);
        self::assertStringNotContainsString('[Locked]', $text);
        self::assertStringNotContainsString('[Old]', $text);
    }

    public function testWhatSearchEnginesMayNotShowIsLeftOut(): void
    {
        self::post(['post_title' => 'About us', 'post_type' => 'page']);
        $text = self::text(['noindex-page' => true, 'noindex-tax-category' => true, 'enable_xml_sitemap' => false, 'enable_cornerstone_content' => false]);

        self::assertStringNotContainsString('## Pages', $text);
        self::assertStringNotContainsString('## Categories', $text);
        self::assertStringNotContainsString('sitemap_index.xml', $text);
    }

    public function testPagesChosenByHand(): void
    {
        $front = self::post(['post_title' => 'Welcome', 'post_type' => 'page', 'meta_input' => ['_yoast_wpseo_metadesc' => 'Come in']]);
        update_option('show_on_front', 'page');
        update_option('page_on_front', $front->ID);
        $contact = self::post(['post_title' => 'Contact', 'post_type' => 'page']);
        $other = self::post(['post_title' => 'Other', 'post_type' => 'page']);
        $draft = self::post(['post_title' => 'Draft', 'post_type' => 'page', 'post_status' => 'draft']);
        $text = self::text(['llms_txt_selection_mode' => 'manual', 'contact_page' => $contact->ID, 'other_included_pages' => [$other->ID, $draft->ID]]);

        self::assertStringContainsString("> Come in\n", $text);
        self::assertStringContainsString("## Pages\n- [Contact](https://example.com/contact/)\n- [Other](https://example.com/other/)\n\n", $text);
    }
}
