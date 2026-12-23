<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Stored;

/** An answer that is no page, for an address WordPress knows nothing of. No rewrite rules to store or to clean up. */
final class Answer
{
    /** What was asked for, seen from the home page. */
    public static function path(): string
    {
        $path = Stored::text(wp_parse_url(Stored::text($_SERVER['REQUEST_URI'] ?? null), PHP_URL_PATH));
        $home = rtrim(Stored::text(wp_parse_url(home_url(), PHP_URL_PATH)), '/');

        return str_starts_with($path, "{$home}/") ? substr($path, strlen($home)) : '';
    }

    /** @param array<string, string> $headers */
    public static function with(string $text, array $headers): void
    {
        add_filter('wp_headers', static fn(array $sent): array => $headers + $sent);
        // Without a theme, nothing that replaces templates, such as WooCommerce's "coming soon" page, gets into the answer.
        add_filter('wp_using_themes', '__return_false');
        add_action('wp', static function () use ($text): void {
            echo $text;
        }, PHP_INT_MAX);
    }
}
