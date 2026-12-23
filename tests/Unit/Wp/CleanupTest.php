<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use PHPUnit\Framework\Attributes\DataProvider;
use WpSeo\Settings;
use WpSeo\Wp\CategoryAddresses;
use WpSeo\Wp\CleanAddresses;
use WpSeo\Wp\Cleanup;

final class CleanupTest extends WordPressTestCase
{
    /** @var array<string, \WP_Hook> */
    private array $hooks = [];
    private string $sent = '';

    protected function setUp(): void
    {
        /** @var array<string, \WP_Hook> $wp_filter */
        global $wp_filter;
        parent::setUp();
        $this->hooks = array_map(static fn(\WP_Hook $hook): \WP_Hook => clone $hook, $wp_filter);
        remove_all_filters('template_redirect');
        add_filter('wp_redirect', function (string $address): bool {
            $this->sent = $address;

            return false;
        });
    }

    protected function tearDown(): void
    {
        global $wp_filter;
        $wp_filter = $this->hooks;
        $_SERVER['REQUEST_URI'] = '/';
        wp_set_current_user(0);
        unregister_post_type('event');
        unregister_taxonomy('topic');
        delete_option('category_base');
    }

    public function testNothingChangesByItself(): void
    {
        $settings = new Settings([]);
        array_map(static fn(Cleanup|CleanAddresses|CategoryAddresses $part) => $part->register(), [new Cleanup($settings), new CleanAddresses($settings), new CategoryAddresses($settings)]);

        self::assertSame(10, has_action('wp_head', 'wp_generator'));
        self::assertFalse(has_filter('feed_links_show_posts_feed'));
        self::assertFalse(has_action('template_redirect'));
        self::assertFalse(has_filter('category_rewrite_rules'));
        self::assertSame('', $this->fromFeed(['feed' => 'feed'], []));
    }

    public function testWhatIsLeftOutOfEveryPage(): void
    {
        (new Cleanup(new Settings(['remove_generator' => true, 'remove_emoji_scripts' => true, 'remove_shortlinks' => true, 'remove_feed_global' => true, 'remove_pingback_header' => true])))->register();
        self::visit([]);
        do_action('wp');

        self::assertFalse(has_action('wp_head', 'wp_generator'));
        self::assertFalse(has_action('wp_head', 'print_emoji_detection_script'));
        self::assertFalse(has_action('wp_head', 'wp_shortlink_wp_head'));
        self::assertSame(10, has_action('wp_head', 'rsd_link'));
        self::assertFalse(apply_filters('feed_links_show_posts_feed', true));
        self::assertSame(['https://example.org', ['href' => 'https://example.net']], array_values((array) apply_filters('wp_resource_hints', ['https://example.org', 'https://s.w.org/x', ['href' => '//s.w.org'], ['href' => 'https://example.net']], 'dns-prefetch')));
    }

    public function testNothingIsLeftOutOfTheAdminPages(): void
    {
        set_current_screen('dashboard');
        (new Cleanup(new Settings(['remove_generator' => true])))->register();
        $GLOBALS['current_screen'] = null;

        self::assertSame(10, has_action('wp_head', 'wp_generator'));
    }

    public function testFeedsThatAreOff(): void
    {
        register_post_type('event', ['public' => true, 'has_archive' => 'events']);
        register_taxonomy('topic', 'post', ['public' => true]);
        $beans = self::term('Beans')->term_id;
        $tag = self::term('Paper', 'post_tag');
        $topic = self::term('Mugs', 'topic');
        $post = self::post(['post_title' => 'Parts', 'post_category' => [$beans]]);
        $feeds = [
            [['feed' => 'feed'], 'feed_global', 'https://example.com'],
            [['feed' => 'atom', 'cat' => $beans], 'atom_rdf_feeds', 'https://example.com'],
            [['feed' => 'feed', 'withcomments' => 1], 'feed_global_comments', 'https://example.com'],
            [['feed' => 'feed', 'p' => $post->ID], 'feed_post_comments', 'https://example.com/parts/'],
            [['feed' => 'feed', 'author' => 1], 'feed_authors', 'https://example.com/author/morgan/'],
            [['feed' => 'feed', 'cat' => $beans], 'feed_categories', 'https://example.com/category/beans/'],
            [['feed' => 'feed', 'tag_id' => $tag->term_id], 'feed_tags', 'https://example.com/tag/paper/'],
            [['feed' => 'feed', 'topic' => $topic->slug], 'feed_custom_taxonomies', get_term_link($topic)],
            [['feed' => 'feed', 'post_type' => 'event'], 'feed_post_types', get_post_type_archive_link('event')],
            [['feed' => 'feed', 's' => 'a b'], 'feed_search', 'https://example.com/?s=a%20b'],
        ];
        foreach ($feeds as [$query, $setting, $page]) {
            self::assertSame($page, $this->fromFeed($query, ["remove_{$setting}" => true]), $setting);
            self::assertSame('', $this->fromFeed($query, []), $setting);
        }
        self::assertSame('', $this->fromFeed(['cat' => $beans], ['remove_feed_categories' => true]), 'a page is no feed');
    }

    #[DataProvider('searches')]
    public function testSearches(string $words, string $kept, string $sent): void
    {
        global $wp_the_query;
        (new Cleanup(new Settings(['search_cleanup' => true, 'search_cleanup_emoji' => true, 'search_cleanup_patterns' => true, 'search_character_limit' => 8])))->register();
        $wp_the_query = new \WP_Query();
        $wp_the_query->query(['s' => $words]);

        self::assertSame([$kept, $sent], [$wp_the_query->get('s'), $this->sent]);
        self::assertSame('a long search', (new \WP_Query(['s' => 'a long search']))->get('s'), 'only what the visitor searched for');
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function searches(): iterable
    {
        yield 'ordinary' => ['café', 'café', ''];
        yield 'too long' => ['coffee beans', 'coffee b', ''];
        yield 'emoji' => ['☕', '☕', 'https://example.com'];
        yield 'spam' => ['QQ:123', 'QQ:123', 'https://example.com'];
    }

    public function testCleanAddresses(): void
    {
        $post = self::post(['post_title' => 'Parts', 'post_content' => 'One<!--nextpage-->Two']);
        $beans = self::term('Beans')->term_id;
        array_map(static fn(): \WP_Post => self::post(['post_category' => [$beans]]), range(1, 3));
        $clean = ['clean_permalinks' => true, 'clean_permalinks_extra_variables' => 'key, lang'];
        $pages = [
            ['/parts/?x=1&gclid=2&lang=en', ['p' => $post->ID], 'https://example.com/parts/?gclid=2&lang=en'],
            ['/parts/9/?x=1', ['p' => $post->ID, 'page' => 9], 'https://example.com/parts/2/'],
            ['/parts/?key=1', ['p' => $post->ID], ''],
            ['/?x=1', [], 'https://example.com/'],
            ['/category/beans/page/2/?x=1', ['cat' => $beans, 'paged' => 2], 'https://example.com/category/beans/page/2/'],
            ['/category/beans/feed/?x=1', ['cat' => $beans, 'feed' => 'feed'], 'https://example.com/category/beans/feed/'],
            ['/?s=a+b', ['s' => 'a b'], ''],
            ['/?s=a+b&post_type=product', ['s' => 'a b', 'post_type' => 'product'], ''],
            ['/?s=cut+short', ['s' => 'cut'], 'https://example.com/?s=cut'],
            ['/?s=plain&x=1&paged=2', ['s' => 'plain', 'paged' => 2], 'https://example.com/page/2/?s=plain'],
            ['/2026/01/?x=1', ['year' => 2026, 'monthnum' => 1], ''],
        ];
        foreach ($pages as [$asked, $query, $address]) {
            self::assertSame($address, $this->from($asked, $query, $clean), $asked);
        }
        wp_set_current_user(1);
        self::assertSame('', $this->from('/parts/?x=1', ['p' => $post->ID], $clean));
    }

    public function testCampaignsAndPrettySearches(): void
    {
        self::assertSame('https://example.com/#utm_source=news', $this->from('/?utm_source=news', [], ['clean_campaign_tracking_urls' => true]));
        $pretty = ['redirect_search_pretty_urls' => true];
        self::assertSame('https://example.com/?s=a%20b', $this->from('/search/a+b/', ['s' => 'a b'], $pretty));
        self::assertSame('https://example.com/page/2/?s=a&x=1', $this->from('/search/a/page/2/?x=1', ['s' => 'a', 'paged' => 2], $pretty));
        self::assertSame('', $this->from('/?s=a', ['s' => 'a'], $pretty));
        /** @var \WP_Rewrite $wp_rewrite */
        global $wp_rewrite;
        $wp_rewrite->set_permalink_structure('');
        self::assertSame('', $this->from('/?utm_source=news', [], ['clean_campaign_tracking_urls' => true]));
    }

    public function testCategoriesWithoutTheWord(): void
    {
        /** @var \WP_Rewrite $wp_rewrite */
        global $wp_rewrite;
        (new CategoryAddresses(new Settings(['stripcategorybase' => true])))->register();
        $beans = self::term('Beans');
        $light = self::term('Light', parent: $beans->term_id);

        self::assertSame('https://example.com/beans/light/', get_term_link($light));
        self::assertSame('https://example.com/tag/paper/', get_term_link(self::term('Paper', 'post_tag')));
        $rules = $wp_rewrite->rewrite_rules();
        self::assertSame('index.php?category_name=$matches[1]', $rules['(beans/light)/?$'] ?? '');
        self::assertContains('wpseo_category_redirect', (array) apply_filters('query_vars', []));
        self::assertSame(['p' => 1], apply_filters('request', ['p' => 1]));
        self::assertSame([], apply_filters('request', ['wpseo_category_redirect' => 'beans']));
        self::assertSame('https://example.com/beans/', $this->sent);

        update_option('rewrite_rules', ['old' => 'rule']);
        update_option('wpseo_titles', ['stripcategorybase' => false]);
        self::assertFalse(get_option('rewrite_rules'));
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $settings
     */
    private function fromFeed(array $query, array $settings): string
    {
        $this->sent = '';
        remove_all_filters('wp');
        self::visit($query);
        (new Cleanup(new Settings($settings)))->register();
        do_action('wp');

        return $this->sent;
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $settings
     */
    private function from(string $asked, array $query, array $settings): string
    {
        $this->sent = '';
        remove_all_filters('template_redirect');
        self::visit($query);
        $_SERVER['REQUEST_URI'] = $asked;
        (new CleanAddresses(new Settings($settings)))->register();
        do_action('template_redirect');

        return $this->sent;
    }
}
