<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use WpSeo\Crumb;
use WpSeo\Settings;
use WpSeo\Wp\Shown;
use WpSeo\Wp\Trail;

final class TrailTest extends WordPressTestCase
{
    /**
     * @param array<string, mixed>  $query
     * @param array<string, scalar> $settings
     */
    private static function trail(array $query, array $settings = []): string
    {
        $crumbs = (new Trail(new Settings($settings), Shown::by(self::visit($query))))->crumbs();

        return implode(' > ', array_map(static fn(Crumb $crumb): string => $crumb->text . ' ' . str_replace('https://example.com', '', $crumb->url), $crumbs));
    }

    public function testAPostUnderItsMainCategory(): void
    {
        $blog = self::post(['post_type' => 'page', 'post_title' => 'Journal']);
        update_option('show_on_front', 'page');
        update_option('page_for_posts', $blog->ID);
        $beans = self::term('Beans');
        $light = self::term('Light roast', parent: $beans->term_id);
        $news = self::term('News');
        $post = self::post(['post_category' => [$beans->term_id, $light->term_id, $news->term_id]]);
        $main = ['post_types-post-maintax' => 'category'];

        self::assertSame('Home / > Journal /journal/ > A plain post /a-plain-post/', self::trail(['p' => $post->ID]));
        self::assertSame('Home / > A plain post /a-plain-post/', self::trail(['p' => $post->ID], ['breadcrumbs-display-blog-page' => false]));
        self::assertSame(
            'Start / > Journal /journal/ > Beans /category/beans/ > Light roast /category/beans/light-roast/ > A plain post /a-plain-post/',
            self::trail(['p' => $post->ID], ['breadcrumbs-home' => 'Start', ...$main]),
        );
        update_post_meta($post->ID, '_yoast_wpseo_primary_category', (string) $news->term_id);
        update_post_meta($post->ID, '_yoast_wpseo_bctitle', 'Short');
        self::assertSame('Journal /journal/ > News /category/news/ > Short /a-plain-post/', self::trail(['p' => $post->ID], ['breadcrumbs-home' => '', ...$main]));
        wp_set_post_terms($post->ID, [], 'post_tag');
        self::assertSame('Home / > Journal /journal/ > Short /a-plain-post/', self::trail(['p' => $post->ID], ['post_types-post-maintax' => 'post_tag']));

        update_option('wpseo_taxonomy_meta', ['category' => [$beans->term_id => ['wpseo_bctitle' => 'All beans']]]);
        self::assertSame('Home / > All beans /category/beans/ > Light roast /category/beans/light-roast/', self::trail(['cat' => $light->term_id]));
        self::assertStringStartsWith('Home / > Journal /journal/ > ', self::trail(['cat' => $beans->term_id], ['taxonomy-category-ptparent' => 'post']));
    }

    public function testPages(): void
    {
        $about = self::post(['post_type' => 'page', 'post_title' => 'About us']);
        $child = self::post(['post_type' => 'page', 'post_title' => 'Our roastery', 'post_parent' => $about->ID]);
        self::assertSame('Home / > About us /about-us/ > Our roastery /about-us/our-roastery/', self::trail(['page_id' => $child->ID]));

        self::assertSame('Home /', self::trail([]));
        update_option('show_on_front', 'page');
        update_option('page_on_front', $about->ID);
        self::assertSame('Start /', self::trail([], ['breadcrumbs-home' => 'Start']));
        self::assertSame('About us /', self::trail([], ['breadcrumbs-home' => '']));
    }

    public function testLists(): void
    {
        wp_update_user(['ID' => 1, 'display_name' => 'Morgan Demo']);
        self::post();

        self::assertSame('Home / > Archives for Morgan Demo /author/morgan/', self::trail(['author' => 1]));
        self::assertSame('Home / > Archives for 2026 ', self::trail(['year' => 2026]));
        self::assertSame('Home / > Archives for January 2026 ', self::trail(['year' => 2026, 'monthnum' => 1]));
        self::assertSame('Home / > Archives for January 15, 2026 ', self::trail(['year' => 2026, 'monthnum' => 1, 'day' => 15]));
        self::assertSame('Home / > You searched for coffee ', self::trail(['s' => 'coffee']));
        self::assertSame('Home / > Error 404: Page not found ', self::trail(['name' => 'no-such-page']));
    }

    public function testAShop(): void
    {
        register_post_type('product', ['public' => true, 'has_archive' => 'shop', 'labels' => ['name' => 'Products']]);
        /** @var \WP_Rewrite $wp_rewrite */
        global $wp_rewrite;
        $wp_rewrite->flush_rules(false);
        $mug = self::post(['post_type' => 'product', 'post_title' => 'Mug']);

        self::assertSame('Home / > Products /shop/', self::trail(['post_type' => 'product']));
        self::assertSame('Home / > Goods /shop/ > Mug /product/mug/', self::trail(['p' => $mug->ID, 'post_type' => 'product'], ['bctitle-ptarchive-product' => 'Goods']));
        update_option('woocommerce_shop_page_id', self::post(['post_type' => 'page', 'post_title' => 'Shop'])->ID);
        self::assertSame('Home / > Shop /shop/ > Mug /product/mug/', self::trail(['p' => $mug->ID, 'post_type' => 'product']));
        unregister_post_type('product');
    }
}
