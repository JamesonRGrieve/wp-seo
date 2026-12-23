<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

use WpSeo\Settings;
use WpSeo\Stored;

/* What themes call for Yoast's breadcrumbs. Loaded only while Yoast isn't active. */

if (!function_exists('yoast_breadcrumb')) {
    function yoast_breadcrumb(string $before = '', string $after = '', bool $display = true): ?string
    {
        $settings = new Settings(Stored::list(get_option('wpseo_titles')));
        if (!current_theme_supports('yoast-seo-breadcrumbs') && !$settings->flag('breadcrumbs-enable')) {
            return null;
        }
        $html = $before . do_shortcode('[wpseo_breadcrumb]') . $after;
        if ($display) {
            echo wp_kses_post($html);

            return '';
        }

        return $html;
    }
}
