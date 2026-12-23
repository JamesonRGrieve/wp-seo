<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use WpSeo\Settings;
use WpSeo\Wp\Feeds;

final class FeedsTest extends WordPressTestCase
{
    private const HOOKS = ['wp_headers', 'get_bloginfo_rss', 'the_content_feed', 'the_excerpt_rss', 'pre_handle_404'];

    protected function setUp(): void
    {
        parent::setUp();
        array_map(remove_all_filters(...), self::HOOKS);
    }

    protected function tearDown(): void
    {
        array_map(remove_all_filters(...), self::HOOKS);
        remove_filter('redirect_canonical', '__return_false');
        self::visit([]);
    }

    /** @param array<string, mixed> $settings */
    private static function start(array $settings = []): void
    {
        (new Feeds(new Settings($settings)))->register();
    }

    public function testAFeedNamesItsPage(): void
    {
        $beans = self::term('Beans');
        $post = self::post(['post_category' => [$beans->term_id]]);
        self::start();
        $kind = ['Content-Type' => 'application/rss+xml'];

        self::visit(['feed' => 'feed']);
        self::assertSame(['Link' => '<https://example.com/>; rel="canonical"', ...$kind], apply_filters('wp_headers', $kind));
        self::visit(['cat' => $beans->term_id, 'feed' => 'rss2']);
        self::assertSame(['Link' => '<https://example.com/category/beans/>; rel="canonical"'], apply_filters('wp_headers', []));
        self::assertSame('https://example.com/category/beans/', get_bloginfo_rss('url'));
        self::assertSame('Sample Roastery', get_bloginfo_rss('name'));
        self::visit(['cat' => $beans->term_id, 'feed' => 'atom']);
        self::assertSame([], apply_filters('wp_headers', []));
        self::visit(['p' => $post->ID, 'feed' => 'feed']);
        self::assertSame(['X-Robots-Tag' => 'noindex, follow'], apply_filters('wp_headers', []), 'the comments on a post');
        self::visit(['robots' => '1']);
        self::assertSame(['X-Robots-Tag' => 'noindex, follow'], apply_filters('wp_headers', []));
        self::visit(['p' => $post->ID]);
        self::assertSame([], apply_filters('wp_headers', []));
        self::assertSame('https://example.com', get_bloginfo_rss('url'));
    }

    public function testCredits(): void
    {
        wp_update_user(['ID' => 1, 'display_name' => 'Morgan Demo']);
        $post = self::post();
        self::visit(['p' => $post->ID]);
        $GLOBALS['authordata'] = get_userdata(1);
        self::start();
        $credit = "<p>The post <a href=\"https://example.com/a-plain-post/\">A plain post</a> appeared first on <a href=\"https://example.com\">Sample Roastery</a>.</p>\n";

        self::assertSame("<p>Text</p>{$credit}", apply_filters('the_content_feed', '<p>Text</p>'));
        self::assertSame("<p>Text</p>\n{$credit}", apply_filters('the_excerpt_rss', 'Text'));

        array_map(remove_all_filters(...), self::HOOKS);
        self::start(['rssbefore' => 'By %%authorlink%%: %%BLOGDESCLINK%%', 'rssafter' => '']);
        $credited = apply_filters('the_content_feed', '');
        self::assertIsString($credited);
        self::assertStringStartsWith('<p>By <a href="https://example.com/author/morgan/">Morgan Demo</a>: <a href="https://example.com">Sample Roastery - ', $credited);

        array_map(remove_all_filters(...), self::HOOKS);
        self::start(['rssafter' => '']);
        self::assertSame('Text', apply_filters('the_excerpt_rss', 'Text'));
    }

    public function testAFeedOfNothing(): void
    {
        self::start();
        self::post();
        foreach ([['year' => 2026, 'feed' => 'feed'], ['year' => 2020], ['s' => 'nothing', 'feed' => 'feed']] as $query) {
            self::visit($query);
            self::assertFalse(apply_filters('pre_handle_404', false));
        }
        $query = self::visit(['year' => 2020, 'feed' => 'feed']);
        self::assertTrue(apply_filters('pre_handle_404', false));
        self::assertSame([true, false], [$query->is_404(), $query->is_feed()]);
        self::assertSame(['Content-Type' => 'text/html; charset=UTF-8'], apply_filters('wp_headers', ['Content-Type' => 'application/rss+xml']));
    }
}
