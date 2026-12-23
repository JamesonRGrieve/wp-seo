<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use WpSeo\Settings;
use WpSeo\Wp\Breadcrumbs;

final class BreadcrumbsTest extends WordPressTestCase
{
    private const TRAIL = '<span><span><a href="https://example.com/">Home</a></span> » <span class="breadcrumb_last" aria-current="page">Mugs &amp; more</span></span>';

    protected function setUp(): void
    {
        parent::setUp();
        (new Breadcrumbs(new Settings([])))->register();
        self::visit(['p' => self::post(['post_title' => 'Mugs & more'])->ID]);
    }

    protected function tearDown(): void
    {
        unregister_block_type('yoast-seo/breadcrumbs');
        remove_theme_support('yoast-seo-breadcrumbs');
    }

    public function testInAPage(): void
    {
        self::assertSame(self::TRAIL, do_shortcode('[wpseo_breadcrumb]'));
        self::assertSame('<div class="yoast-breadcrumbs wide">' . self::TRAIL . '</div>', do_blocks('<!-- wp:yoast-seo/breadcrumbs {"className":"wide"} /-->'));
    }

    public function testThePageNumberIsAStep(): void
    {
        self::visit(['p' => self::post(['post_title' => 'Parts', 'post_content' => 'One<!--nextpage-->Two'])->ID, 'page' => 2]);

        self::assertStringEndsWith('<span><a href="https://example.com/parts/">Parts</a></span> » <span class="breadcrumb_last" aria-current="page">Page 2</span></span>', do_shortcode('[wpseo_breadcrumb]'));
    }

    public function testTheNumberOfAListInAPostInPartsIsAStep(): void
    {
        $_GET = ['query-3-page' => '2'];
        self::visit(['p' => self::post(['post_title' => 'Parts', 'post_content' => 'One<!--nextpage-->Two'])->ID]);
        $inParts = do_shortcode('[wpseo_breadcrumb]');
        self::visit(['p' => self::post(['post_title' => 'Whole'])->ID]);
        $whole = do_shortcode('[wpseo_breadcrumb]');
        $_GET = [];

        self::assertStringContainsString('>Page 2</span>', $inParts);
        self::assertStringNotContainsString('Page 2', $whole);
    }

    public function testInATheme(): void
    {
        self::assertSame('<nav>' . self::TRAIL . '</nav>', yoast_breadcrumb('<nav>', '</nav>', false));
        ob_start();
        self::assertSame('', yoast_breadcrumb('<p>', '</p>'));
        self::assertSame('<p>' . self::TRAIL . '</p>', ob_get_clean());

        update_option('wpseo_titles', ['breadcrumbs-enable' => false]);
        self::assertNull(yoast_breadcrumb());
        add_theme_support('yoast-seo-breadcrumbs');
        self::assertSame(self::TRAIL, yoast_breadcrumb(display: false));
    }
}
