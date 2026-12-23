<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** Yoast's part of robots.txt: what crawlers may skip, and where the sitemap is. */
final class RobotsTxt
{
    private const CORE = '`User-agent: \*[\r\n]+Disallow: /wp-admin/[\r\n]+Allow: /wp-admin/admin-ajax\.php[\r\n]+`';

    /** @param string $sitemap the address of the sitemap index, or an empty text for none */
    public static function extended(string $robots, Settings $settings, string $sitemap): string
    {
        $skipped = [
            ...($settings->flag('deny_search_crawling') ? ['/?s=', '/page/*/?s=', '/search/'] : []),
            ...($settings->flag('deny_wp_json_crawling') ? ['/wp-json/', '/?rest_route='] : []),
        ];
        $lines = ['User-agent: *', ...($skipped === [] ? ['Disallow:'] : array_map(static fn(string $path): string => "Disallow: {$path}", $skipped)), ''];
        if ($settings->flag('deny_adsbot_crawling')) {
            $lines = [...$lines, 'User-agent: AdsBot', 'Disallow: /', ''];
        }
        if ($sitemap !== '') {
            $lines[] = "Sitemap: {$sitemap}";
        }

        return trim((preg_replace(self::CORE, '', $robots) ?? $robots) . "\n" . implode("\n", $lines)) . "\n";
    }
}
