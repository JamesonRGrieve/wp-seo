<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use WpSeo\Wp\Handover;

final class HandoverTest extends WordPressTestCase
{
    public function testYoastMakesItsCopiesAnew(): void
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        Handover::register(WP_PLUGIN_DIR . '/wp-seo/wp-seo.php');
        do_action('activate_wordpress-seo/wp-seo.php'); // a site that never had Yoast
        self::assertSame('', $wpdb->last_error);

        $wpdb->query('CREATE TABLE wp_yoast_indexable (id int, version int)');
        foreach (['activate_wordpress-seo/wp-seo.php', 'deactivate_wp-seo/wp-seo.php'] as $hook) {
            $wpdb->query('DELETE FROM wp_yoast_indexable');
            $wpdb->query('INSERT INTO wp_yoast_indexable VALUES (1, 2), (2, 1)');
            do_action($hook);
            self::assertSame(['0', '0'], $wpdb->get_col('SELECT version FROM wp_yoast_indexable'));
        }
        $wpdb->query('DROP TABLE wp_yoast_indexable');
    }
}
