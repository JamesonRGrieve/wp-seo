<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use WpSeo\Settings;
use WpSeo\Wp\Links;

final class LinksTest extends WordPressTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->tearDown();
        (new Links(new Settings([])))->register();
    }

    protected function tearDown(): void
    {
        array_map(remove_all_filters(...), ['post_link_category', 'comment_reply_link', 'loginout', 'register', 'oembed_response_data']);
    }

    public function testTheMainCategoryIsInTheAddress(): void
    {
        /** @var \WP_Rewrite $wp_rewrite */
        global $wp_rewrite;
        $wp_rewrite->set_permalink_structure('/%category%/%postname%/');
        $beans = self::term('Beans');
        $news = self::term('News');
        $post = self::post(['post_category' => [$beans->term_id, $news->term_id]]);

        self::assertSame('https://example.com/beans/a-plain-post/', get_permalink($post));
        update_post_meta($post->ID, '_yoast_wpseo_primary_category', (string) $news->term_id);
        self::assertSame('https://example.com/news/a-plain-post/', get_permalink($post));
    }

    public function testLinksThatSearchEnginesNeedNotFollow(): void
    {
        self::assertSame("<a href='#comment-7' x>Reply</a>", apply_filters('comment_reply_link', "<a href='https://example.com/a/?replytocom=7#respond' x>Reply</a>"));
        self::assertSame('<a rel="nofollow" href="/in">Log in</a>', apply_filters('loginout', '<a href="/in">Log in</a>'));
        self::assertSame('<a rel="nofollow" href="/up">Register</a>', apply_filters('register', '<a href="/up">Register</a>'));
    }

    public function testWhatOtherSitesShow(): void
    {
        $post = self::post(['meta_input' => ['_yoast_wpseo_opengraph-title' => 'Title for sharing', '_yoast_wpseo_metadesc' => 'Written']]);
        set_post_thumbnail($post, self::picture());

        self::assertSame([
            'title' => 'Title for sharing',
            'description' => 'Written',
            'thumbnail_url' => 'https://example.com/wp-content/uploads/2026/01/wide.png',
            'thumbnail_width' => 1600,
            'thumbnail_height' => 900,
            'type' => 'rich',
        ], apply_filters('oembed_response_data', ['title' => 'A plain post', 'type' => 'rich'], $post, 600, 338));
    }
}
