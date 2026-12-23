<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

/**
 * Plugin Name: WP SEO
 * Description: Takes over from Yoast SEO: the same titles, descriptions and social tags, from the settings and texts Yoast stored.
 * Version: 0.0.1
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Author: Jameson Grieve
 * License: AGPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/agpl-3.0.html
 * Text Domain: wp-seo
 */

if (!defined('ABSPATH')) {
    return;
}

require_once __DIR__ . '/vendor/autoload.php';

WpSeo\Wp\Handover::register(__FILE__);
add_action('plugins_loaded', static fn() => WpSeo\Wp\Plugin::boot(defined('WPSEO_VERSION')));
