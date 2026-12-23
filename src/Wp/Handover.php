<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Stored;

/**
 * Yoast shows its own copy of each page's fields and only notices changes made while it is active. A copy from an older
 * version of Yoast it makes anew, so on the way back every copy is given one.
 */
final class Handover
{
    public static function register(string $file): void
    {
        register_activation_hook($file, CategoryAddresses::forget(...));
        register_deactivation_hook($file, self::toYoast(...));
        add_action('activate_wordpress-seo/wp-seo.php', self::toYoast(...));
    }

    private static function toYoast(): void
    {
        CategoryAddresses::forget();
        /** @var \wpdb $wpdb */
        global $wpdb;
        $table = "{$wpdb->prefix}yoast_indexable";
        if ($wpdb->get_var(Stored::text($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)))) === $table) {
            $wpdb->query(Stored::text($wpdb->prepare('UPDATE %i SET version = 0', $table)));
        }
    }
}
