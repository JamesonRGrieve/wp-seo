<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use PHPUnit\Framework\TestCase;

/** Each test starts with an empty site with named addresses, and shows one page of it. */
abstract class WordPressTestCase extends TestCase
{
    private const OPTIONS = ['show_on_front', 'page_on_front', 'page_for_posts', 'woocommerce_shop_page_id', 'wpseo', 'wpseo_titles', 'wpseo_social', 'wpseo_taxonomy_meta'];

    protected function setUp(): void
    {
        global $wp_rewrite;
        foreach (get_posts(['post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1]) as $post) {
            wp_delete_post($post->ID, true);
        }
        array_map(delete_option(...), self::OPTIONS);
        update_option('posts_per_page', 2);
        $wp_rewrite->set_permalink_structure('/%postname%/');
        create_initial_taxonomies();
    }

    /** @param array<string, mixed> $post */
    protected static function post(array $post = []): \WP_Post
    {
        $day = '2026-01-15 10:00:00';
        $id = wp_insert_post($post + ['post_title' => 'A plain post', 'post_status' => 'publish', 'post_author' => 1, 'post_date' => $day, 'post_date_gmt' => $day], true);
        self::assertIsInt($id);

        return self::found($id);
    }

    protected static function found(int $id): \WP_Post
    {
        $post = get_post($id);
        self::assertInstanceOf(\WP_Post::class, $post);

        return $post;
    }

    protected static function term(string $name, string $taxonomy = 'category', string $description = '', int $parent = 0): \WP_Term
    {
        $old = get_term_by('name', $name, $taxonomy);
        if ($old instanceof \WP_Term) {
            wp_delete_term($old->term_id, $taxonomy);
        }
        $new = wp_insert_term($name, $taxonomy, ['description' => $description, 'parent' => $parent]);
        self::assertIsArray($new);
        $term = get_term($new['term_id']);
        self::assertInstanceOf(\WP_Term::class, $term);

        return $term;
    }

    /** An uploaded picture, without a file: only its record counts here. */
    protected static function picture(string $name = 'wide', int $bytes = 1000): int
    {
        $id = wp_insert_attachment(['post_title' => $name, 'post_mime_type' => 'image/png', 'guid' => "https://example.com/{$name}.png"], "2026/01/{$name}.png");
        self::assertIsInt($id);
        $large = ['file' => "{$name}-1024x576.png", 'width' => 1024, 'height' => 576, 'mime-type' => 'image/png', 'filesize' => 1000];
        wp_update_attachment_metadata($id, ['file' => "2026/01/{$name}.png", 'width' => 1600, 'height' => 900, 'filesize' => $bytes, 'sizes' => ['large' => $large]]);

        return $id;
    }

    /** @param array<string, mixed> $query */
    protected static function visit(array $query): \WP_Query
    {
        global $wp_query, $wp_the_query, $post;
        $wp_the_query = new \WP_Query($query);
        $wp_query = $wp_the_query;
        $post = $wp_query->post;

        return $wp_query;
    }
}
