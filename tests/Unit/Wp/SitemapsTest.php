<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use WpSeo\Settings;
use WpSeo\Wp\Sitemaps;

final class SitemapsTest extends WordPressTestCase
{
    private const DAY = '2026-01-15T10:00:00+00:00';

    protected function tearDown(): void
    {
        self::forget();
        $_SERVER['REQUEST_URI'] = '/';
        update_option('home', 'https://example.com');
        delete_user_meta(1, '_yoast_wpseo_profile_updated');
        delete_user_meta(1, 'wpseo_noindex_author');
    }

    private static function forget(): void
    {
        foreach (['wp_sitemaps_enabled', 'do_parse_request', 'wp_headers', 'template_include', 'wp_redirect'] as $hook) {
            remove_all_filters($hook);
        }
        remove_filter('redirect_canonical', '__return_false');
    }

    /**
     * @param array<string, mixed> $settings
     *
     * @return ?string what a visitor gets at this address; null when it isn't a sitemap
     */
    private static function answer(string $address, array $settings = [], int $size = 1000): ?string
    {
        self::forget();
        wp_cache_flush();
        (new Sitemaps(new Settings($settings), $size))->register();
        $_SERVER['REQUEST_URI'] = $address;
        if (apply_filters('do_parse_request', true) === true) {
            return null;
        }
        ob_start();
        $template = apply_filters('template_include', 'index.php');
        self::assertIsString($template);
        self::assertFileExists($template);
        include $template;

        return (string) ob_get_clean();
    }

    /**
     * @param array<string, mixed> $settings
     *
     * @return array<string, string> the date and the images by address, without the site's own
     */
    private static function entries(string $address, array $settings = [], int $size = 1000): array
    {
        $xml = simplexml_load_string(self::answer($address, $settings, $size) ?? '<none/>');
        self::assertNotFalse($xml);
        $found = [];
        foreach ($xml->children() ?? [] as $entry) {
            $images = [];
            foreach ($entry->children('image', true)->image ?? [] as $image) {
                $images[] = basename((string) $image->loc);
            }
            $found[str_replace('https://example.com', '', (string) $entry->loc)] = trim($entry->lastmod . ' ' . implode(' ', $images));
        }

        return $found;
    }

    /** A post last changed on this day of January. */
    private static function changed(int $day, string $title, string $type = 'post'): \WP_Post
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $post = self::post(['post_title' => $title, 'post_type' => $type]);
        $date = sprintf('2026-01-%02d 10:00:00', $day);
        $wpdb->update($wpdb->posts, ['post_modified' => $date, 'post_modified_gmt' => $date], ['ID' => $post->ID]);

        return $post;
    }

    public function testTheIndex(): void
    {
        $beans = self::term('Beans');
        $post = self::changed(20, 'A plain post');
        wp_set_post_terms($post->ID, [$beans->term_id], 'category');
        self::changed(21, 'About us', 'page');
        update_user_meta(1, '_yoast_wpseo_profile_updated', '1768903200');

        self::assertSame([
            '/post-sitemap.xml' => '2026-01-20T10:00:00+00:00',
            '/page-sitemap.xml' => '2026-01-21T10:00:00+00:00',
            '/category-sitemap.xml' => '2026-01-20T10:00:00+00:00',
            '/author-sitemap.xml' => '2026-01-20T10:00:00+00:00',
        ], self::entries('/sitemap_index.xml'));
        self::assertSame(['/page-sitemap.xml'], array_keys(self::entries('/sitemap_index.xml', ['noindex-post' => true, 'noindex-tax-category' => true, 'disable-author' => true])));
        self::assertSame(['/author/morgan/' => '2026-01-20T10:00:00+00:00'], self::entries('/author-sitemap.xml?x=1'));
        self::assertSame(['/category/beans/' => '2026-01-20T10:00:00+00:00'], self::entries('/category-sitemap.xml'));
    }

    public function testManyPosts(): void
    {
        foreach (['One', 'Two', 'Three', 'Four', 'Five'] as $index => $title) {
            self::changed($index + 16, $title);
        }

        self::assertSame([
            '/post-sitemap.xml' => '2026-01-20T10:00:00+00:00',
            '/post-sitemap2.xml' => '2026-01-19T10:00:00+00:00',
            '/post-sitemap3.xml' => '2026-01-20T10:00:00+00:00',
        ], array_slice(self::entries('/sitemap_index.xml', [], 2), 0, 3));
        self::assertSame(['/', '/one/', '/two/'], array_keys(self::entries('/post-sitemap.xml', [], 2)));
        self::assertSame(['/five/'], array_keys(self::entries('/post-sitemap3.xml', [], 2)));
        self::assertNull(self::answer('/post-sitemap4.xml', [], 2));
    }

    public function testPostsThatStayOut(): void
    {
        self::post(['post_title' => 'Hidden', 'meta_input' => ['_yoast_wpseo_meta-robots-noindex' => '1']]);
        self::post(['post_title' => 'Copy', 'meta_input' => ['_yoast_wpseo_canonical' => 'https://example.com/original/']]);
        self::post(['post_title' => 'Itself', 'meta_input' => ['_yoast_wpseo_canonical' => 'https://example.com/itself/']]);
        self::post(['post_title' => 'Locked', 'post_password' => 'secret']);
        self::post(['post_title' => 'Draft', 'post_status' => 'draft']);
        self::post(['post_title' => 'Elsewhere']);
        $away = static fn(string $url): string => str_replace('https://example.com/elsewhere/', 'https://elsewhere.example/', $url);
        add_filter('post_link', $away);

        self::assertSame(['/', '/itself/'], array_keys(self::entries('/post-sitemap.xml')));
        remove_filter('post_link', $away);
    }

    public function testThePagesOfASiteWithABlog(): void
    {
        $front = self::post(['post_type' => 'page', 'post_title' => 'Welcome']);
        $blog = self::post(['post_type' => 'page', 'post_title' => 'Journal']);
        self::post(['post_type' => 'page', 'post_title' => 'About us']);
        self::changed(15, 'A plain post');
        self::assertSame('', self::entries('/page-sitemap.xml')['/'], 'the latest posts have no date of their own');
        update_option('show_on_front', 'page');
        update_option('page_on_front', $front->ID);

        self::assertSame(['/a-plain-post/'], array_keys(self::entries('/post-sitemap.xml')));
        update_option('page_for_posts', $blog->ID);
        self::assertSame(['/', '/about-us/'], array_keys(self::entries('/page-sitemap.xml')));
        self::assertNotSame('', self::entries('/page-sitemap.xml')['/']);
        self::assertSame(['/journal/' => self::DAY, '/a-plain-post/' => self::DAY], self::entries('/post-sitemap.xml'));
        self::assertSame(['/a-plain-post/'], array_keys(self::entries('/post-sitemap.xml', ['noindex-ptarchive-post' => true])));
        update_post_meta($blog->ID, '_yoast_wpseo_meta-robots-noindex', '1');
        self::assertSame(['/a-plain-post/'], array_keys(self::entries('/post-sitemap.xml')));
    }

    public function testTerms(): void
    {
        remove_filter('pre_term_description', 'wp_filter_kses');
        $beans = self::term('Beans', description: '<img src="/wp-content/uploads/2026/01/beans.png">');
        add_filter('pre_term_description', 'wp_filter_kses');
        $hidden = self::term('Hidden');
        $copy = self::term('Copy');
        self::term('Empty');
        self::post(['post_category' => [$beans->term_id, $hidden->term_id, $copy->term_id]]);
        update_option('wpseo_taxonomy_meta', ['category' => [
            $hidden->term_id => ['wpseo_noindex' => 'noindex'],
            $copy->term_id => ['wpseo_canonical' => 'https://example.com/original/'],
        ]]);

        self::assertSame(['/category/beans/'], array_keys(self::entries('/category-sitemap.xml')));
        self::assertStringEndsWith(' beans.png', self::entries('/category-sitemap.xml')['/category/beans/']);
        self::assertNull(self::answer('/category-sitemap2.xml'));
        self::assertNull(self::answer('/category-sitemap.xml', ['noindex-tax-category' => true]));
        self::assertNull(self::answer('/nav_menu-sitemap.xml'));
    }

    public function testATermThatOnlyHoldsPostsNobodySees(): void
    {
        $beans = self::term('Beans');
        $post = self::changed(18, 'A plain post');
        wp_set_post_terms($post->ID, [$beans->term_id], 'category');
        wp_update_post(['ID' => $post->ID, 'post_password' => 'secret']);
        self::assertSame(['/category/beans/' => ''], self::entries('/category-sitemap.xml'));

        register_taxonomy('roast', 'post', ['public' => true, 'update_count_callback' => '_update_generic_term_count']);
        $dark = self::term('Dark', 'roast');
        $draft = self::post(['post_title' => 'Draft', 'post_status' => 'draft']);
        wp_set_object_terms($draft->ID, $dark->term_id, 'roast');
        self::assertNotSame('', self::entries('/sitemap_index.xml')['/roast-sitemap.xml'] ?? '');
        unregister_taxonomy('roast');
    }

    public function testAuthors(): void
    {
        self::assertNull(self::answer('/author-sitemap.xml'), 'nobody has written anything');
        self::assertSame(['/author/morgan/' => ''], self::entries('/author-sitemap.xml', ['noindex-author-noposts-wpseo' => false]));
        self::post();
        self::assertSame(['/author/morgan/' => ''], self::entries('/author-sitemap.xml'));
        update_user_meta(1, 'wpseo_noindex_author', 'on');
        self::assertNull(self::answer('/author-sitemap.xml'));
    }

    public function testImages(): void
    {
        $uploads = 'https://example.com/wp-content/uploads/2026/01/';
        $post = self::post();
        $wide = self::picture();
        $inside = self::picture('inside');
        $apart = self::picture('apart');
        wp_update_post(['ID' => $apart, 'post_parent' => $post->ID]);
        set_post_thumbnail($post, $wide);
        wp_update_post(['ID' => $post->ID, 'post_content' => "<img class='size-large wp-image-{$inside}' src='{$uploads}inside-300x200.png?v=2'>"
            . "<img class='size-full wp-image-{$inside}' src='//example.com/small.png'><img src='https://elsewhere.example/no.png'><img src='https://example.com/a b.png'><img>"
            . "[gallery ids=\"{$wide}\"][gallery][gallery exclude=\"{$apart}\"]"]);

        self::assertSame('wide.png inside.png?v=2 small.png wide.png apart.png', explode(' ', self::entries('/post-sitemap.xml')['/a-plain-post/'], 2)[1] ?? '');

        $uploaded = self::entries('/attachment-sitemap.xml', ['disable-attachment' => false]);
        self::assertCount(1, $uploaded, 'an upload is listed with a post only');
        self::assertStringEndsWith(' apart.png', implode('', $uploaded));
        self::assertNull(self::answer('/attachment-sitemap.xml'));
    }

    public function testOtherAddressesLeadToTheSitemaps(): void
    {
        $asked = [];
        foreach (['/sitemap.xml', '/wp-sitemap.xml', '/wp-sitemap-posts-post-1.xml', '/wp-sitemap-taxonomies-post_tag-2.xml', '/wp-sitemap-users-1.xml', '/page-sitemap1.xml'] as $address) {
            self::forget();
            add_filter('wp_redirect', static function (string $to) use (&$asked): bool {
                $asked[] = str_replace('https://example.com', '', $to);

                return false;
            });
            (new Sitemaps(new Settings([])))->register();
            $_SERVER['REQUEST_URI'] = $address;
            self::assertFalse(apply_filters('do_parse_request', true));
        }

        self::assertSame(['/sitemap_index.xml', '/sitemap_index.xml', '/post-sitemap.xml', '/post_tag-sitemap.xml', '/author-sitemap.xml', '/page-sitemap.xml'], $asked);
    }

    public function testAnythingElseIsLeftToWordPress(): void
    {
        foreach (['/', '/a-plain-post/', '/nothing-sitemap.xml', '/deep/post-sitemap.xml'] as $address) {
            self::assertNull(self::answer($address), $address);
        }
        self::assertNull(self::answer('/sitemap_index.xml'), 'a site without anything to list');
        self::assertFalse(apply_filters('wp_sitemaps_enabled', true));
    }

    public function testASiteInAFolder(): void
    {
        self::post();
        update_option('home', 'https://example.com/shop');

        self::assertNull(self::answer('/post-sitemap.xml'));
        self::assertStringContainsString('<loc>https://example.com/shop/post-sitemap.xml</loc>', self::answer('/shop/sitemap_index.xml') ?? '');
        self::assertSame(['Content-Type' => 'text/xml; charset=UTF-8', 'X-Robots-Tag' => 'noindex, follow'], apply_filters('wp_headers', ['Content-Type' => 'text/html']));
    }
}
