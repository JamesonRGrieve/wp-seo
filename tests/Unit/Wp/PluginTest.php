<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use WpSeo\Wp\Plugin;

final class PluginTest extends WordPressTestCase
{
    protected function tearDown(): void
    {
        foreach (['init', 'wp_head', 'pre_get_document_title', 'wp_robots', 'locale', 'admin_notices'] as $hook) {
            remove_all_filters($hook);
        }
    }

    /** @param array<string, mixed> $query */
    private static function start(array $query): void
    {
        remove_all_filters('init');
        remove_all_filters('wp_head');
        Plugin::boot();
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

    /** @return iterable<string, array{string, string}> */
    public static function locales(): iterable
    {
        yield 'as it is' => ['fr_CA', 'fr_CA'];
        yield 'language only' => ['ja', 'ja_JP'];
        yield 'language that is its own country' => ['fi', 'fi_FI'];
        yield 'form of a language' => ['de_DE_formal', 'de_DE'];
    }

    #[DataProvider('locales')]
    public function testLocales(string $site, string $printed): void
    {
        self::start([]);
        add_filter('locale', static fn(): string => $site);

        self::assertStringContainsString("<meta property=\"og:locale\" content=\"{$printed}\" />", self::printed('wp_head'));
    }

    #[RunInSeparateProcess]
    public function testItStaysOutOfYoastsWay(): void
    {
        define('WPSEO_VERSION', '29.1');
        require_once ABSPATH . 'wp-admin/includes/admin.php';
        self::start([]);

        self::assertStringNotContainsString('og:locale', self::printed('wp_head'));
        self::assertStringContainsString('Yoast SEO is active', self::printed('admin_notices'));
    }
}
