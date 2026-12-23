<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use WpSeo\Kind;
use WpSeo\Page;
use WpSeo\Settings;
use WpSeo\Wp\CurrentPage;
use WpSeo\Wp\Shown;

final class CurrentPageTest extends WordPressTestCase
{
    /**
     * @param array<string, mixed>  $query
     * @param array<string, scalar> $settings
     */
    private static function page(array $query, array $settings = []): Page
    {
        return (new CurrentPage(new Settings($settings), Shown::by(self::visit($query))))->page();
    }

    public function testAPost(): void
    {
        wp_update_user(['ID' => 1, 'display_name' => 'Morgan Demo']);
        $post = self::post([
            'post_content' => 'One<!--nextpage-->Two<!--nextpage-->Three',
            'meta_input' => ['_yoast_wpseo_title' => 'Written %%title%% %%page%%', '_yoast_wpseo_metadesc' => 'Written.', '_yoast_wpseo_estimated-reading-time-minutes' => '3'],
        ]);
        $page = self::page(['p' => $post->ID, 'page' => 2], ['facebook_site' => 'https://www.facebook.com/example', 'twitter_site' => 'example']);

        self::assertSame(Kind::Single, $page->kind);
        self::assertSame(['Written A plain post - Page 2 of 3', 'Written.'], [$page->title, $page->description]);
        self::assertSame(
            ['https://example.com/a-plain-post/', 'https://example.com/a-plain-post/2/', 'https://example.com/a-plain-post/', 'https://example.com/a-plain-post/3/'],
            [$page->url, $page->canonical, $page->previous, $page->next],
        );
        self::assertSame(
            ['Morgan Demo', 'example', 'https://www.facebook.com/example', '2026-01-15T10:00:00+00:00', '3 minutes'],
            [$page->credits->author, $page->credits->creator, $page->credits->publisher, $page->credits->published, $page->credits->readingTime],
        );
    }

    public function testAPrivatePostIsKeptOut(): void
    {
        wp_set_current_user(1);
        $post = self::post(['post_status' => 'private']);

        self::assertFalse(self::page(['p' => $post->ID])->robots->index);
        wp_set_current_user(0);
    }

    public function testAPageNamesNoAuthor(): void
    {
        $post = self::post(['post_type' => 'page', 'post_content' => 'Words.', 'post_title' => 'About us']);
        $page = self::page(['page_id' => $post->ID], ['company_or_person' => 'person', 'company_or_person_user_id' => 1]);

        self::assertSame(['', '', '', '', 'Words.'], [$page->credits->author, $page->credits->published, $page->credits->publisher, $page->credits->readingTime, $page->socialDescription]);
    }

    public function testAFrontPageAndAPostsPage(): void
    {
        $front = self::post(['post_type' => 'page', 'post_title' => 'Welcome']);
        $posts = self::post(['post_type' => 'page', 'post_title' => 'Journal']);
        array_map(self::post(...), array_fill(0, 3, []));
        update_option('show_on_front', 'page');
        update_option('page_on_front', $front->ID);
        update_option('page_for_posts', $posts->ID);

        $page = self::page([]);
        self::assertSame([Kind::FrontPage, 'https://example.com/', 'Welcome - Sample Roastery'], [$page->kind, $page->canonical, $page->title]);
        $page = self::page(['page_id' => $posts->ID, 'paged' => 2]);
        self::assertSame(
            [Kind::PostsPage, 'https://example.com/journal/', 'https://example.com/journal/page/2/', 'https://example.com/journal/', '', 'Journal - Page 2 of 2 - Sample Roastery'],
            [$page->kind, $page->url, $page->canonical, $page->previous, $page->next, $page->title],
        );
    }

    public function testLatestPosts(): void
    {
        array_map(self::post(...), array_fill(0, 3, []));
        $page = self::page([]);

        self::assertSame([Kind::LatestPosts, 'https://example.com/', 'https://example.com/page/2/'], [$page->kind, $page->canonical, $page->next]);
    }

    public function testLatestPostsAreSharedAsTheSettingsSay(): void
    {
        update_option('blogdescription', 'Coffee');
        $page = self::page([], ['open_graph_frontpage_desc' => 'About %%sitename%%', 'open_graph_frontpage_image_id' => self::picture()]);

        self::assertSame(['Sample Roastery', 'About Sample Roastery'], [$page->socialTitle, $page->socialDescription]);
        self::assertStringEndsWith('/wide.png', $page->image->url ?? '');
        self::assertSame('Coffee', $page->description);
        self::assertSame('Written', self::page([], ['metadesc-home-wpseo' => 'Written'])->description);
        update_option('blogdescription', '');
    }

    public function testATerm(): void
    {
        $beans = self::term('Beans', description: 'All beans.');
        $light = self::term('Light roast');
        self::post(['post_category' => [$beans->term_id, $light->term_id]]);

        $page = self::page(['cat' => $beans->term_id]);
        self::assertSame(
            [Kind::Term, 'Beans Archives - Sample Roastery', 'All beans.', 'https://example.com/category/beans/', true],
            [$page->kind, $page->title, $page->socialDescription, $page->canonical, $page->robots->index],
        );
        update_option('wpseo_taxonomy_meta', ['category' => [$beans->term_id => ['wpseo_title' => 'Beans, written', 'wpseo_noindex' => 'noindex']]]);
        $page = self::page(['cat' => $beans->term_id]);
        self::assertSame(['Beans, written', false], [$page->title, $page->robots->index]);
        self::assertFalse(self::page(['category_name' => 'light-roast,beans'])->robots->index);
    }

    public function testAnAuthor(): void
    {
        wp_update_user(['ID' => 1, 'display_name' => 'Morgan Demo']);
        self::assertFalse(self::page(['author' => 1])->robots->index, 'an author without posts');
        self::post();
        $page = self::page(['author' => 1]);
        self::assertSame(
            [Kind::Author, 'Morgan Demo, Author at Sample Roastery', 'https://example.com/author/morgan/', true],
            [$page->kind, $page->title, $page->canonical, $page->robots->index],
        );
        update_user_meta(1, 'wpseo_noindex_author', 'on');
        self::assertFalse(self::page(['author' => 1])->robots->index);
        delete_user_meta(1, 'wpseo_noindex_author');
    }

    public function testDates(): void
    {
        self::post();

        self::assertSame('https://example.com/2026/', self::page(['year' => 2026])->url);
        self::assertSame('https://example.com/2026/01/', self::page(['year' => 2026, 'monthnum' => 1])->url);
        $page = self::page(['year' => 2026, 'monthnum' => 1, 'day' => 15]);
        self::assertSame([Kind::Date, 'https://example.com/2026/01/15/'], [$page->kind, $page->url]);
    }

    public function testSearchAndNotFound(): void
    {
        $page = self::page(['s' => 'coffee']);
        self::assertSame([Kind::Search, 'You searched for coffee - Sample Roastery', 'https://example.com/search/coffee/'], [$page->kind, $page->title, $page->url]);
        self::assertSame('', self::page(['s' => ''])->url);
        self::assertSame(Kind::NotFound, self::page(['name' => 'no-such-page'])->kind);
    }

    public function testAShopIsThePageChosenForIt(): void
    {
        register_post_type('product', ['public' => true, 'has_archive' => 'shop', 'labels' => ['name' => 'Products']]);
        /** @var \WP_Rewrite $wp_rewrite */
        global $wp_rewrite;
        $wp_rewrite->flush_rules(false);
        array_map(static fn(): \WP_Post => self::post(['post_type' => 'product']), range(1, 3));

        $page = self::page(['post_type' => 'product']);
        self::assertSame([Kind::PostTypeArchive, 'Products Archive - Sample Roastery', 'https://example.com/shop/'], [$page->kind, $page->title, $page->url]);
        update_option('woocommerce_shop_page_id', self::post(['post_type' => 'page', 'post_title' => 'Shop'])->ID);
        $page = self::page(['post_type' => 'product', 'paged' => 2], ['title-product' => '%%title%% of mugs', 'title-page' => '%%title%% |']);
        self::assertSame([Kind::Single, 'Shop of mugs', 'Shop |', 'https://example.com/shop/page/2/', 'https://example.com/shop/'], [$page->kind, $page->title, $page->socialTitle, $page->canonical, $page->ownUrl]);
        $front = self::visit(['post_type' => 'product']);
        $front->is_page = true; // as WooCommerce does when the shop is the front page
        self::assertSame(Kind::FrontPage, Shown::by($front)->kind);
        unregister_post_type('product');
    }
}
