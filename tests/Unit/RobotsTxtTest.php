<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpSeo\RobotsTxt;
use WpSeo\Settings;

final class RobotsTxtTest extends TestCase
{
    private const CORE = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";

    public function testAddsTheSitemap(): void
    {
        self::assertSame("User-agent: *\nDisallow:\n\nSitemap: https://example.com/sitemap_index.xml\n", RobotsTxt::extended(self::CORE, new Settings([]), 'https://example.com/sitemap_index.xml'));
        self::assertSame("User-agent: Slow\nDisallow: /\n\nUser-agent: *\nDisallow:\n", RobotsTxt::extended(self::CORE . "User-agent: Slow\nDisallow: /\n", new Settings([]), ''));
    }

    public function testWhatCrawlersMaySkip(): void
    {
        $settings = new Settings(['deny_search_crawling' => true, 'deny_wp_json_crawling' => true, 'deny_adsbot_crawling' => true]);

        self::assertSame(
            "User-agent: *\nDisallow: /?s=\nDisallow: /page/*/?s=\nDisallow: /search/\nDisallow: /wp-json/\nDisallow: /?rest_route=\n\nUser-agent: AdsBot\nDisallow: /\n",
            RobotsTxt::extended('', $settings, ''),
        );
    }
}
