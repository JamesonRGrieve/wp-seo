<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use WpSeo\Settings;
use WpSeo\Wp\Editing;

final class EditingTest extends WordPressTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        wp_set_current_user(1);
    }

    protected function tearDown(): void
    {
        global $wp_meta_boxes;
        $wp_meta_boxes = [];
        $_POST = [];
        wp_set_current_user(0);
        foreach (['add_meta_boxes', 'save_post', 'edit_attachment', 'admin_init', 'edited_term', 'category_edit_form', 'show_user_profile', 'personal_options_update', 'user_contactmethods'] as $hook) {
            remove_all_filters($hook);
        }
    }

    public function testAPostShowsWhatIsStored(): void
    {
        self::start();
        $post = self::post(['meta_input' => ['_yoast_wpseo_title' => 'Beans & "more"', '_yoast_wpseo_meta-robots-noindex' => '1', '_yoast_wpseo_meta-robots-adv' => 'noarchive']]);
        $html = self::box($post);

        self::assertStringContainsString('name="wp_seo[title]" value="Beans &amp; &quot;more&quot;" placeholder="%%title%% %%page%% %%sep%% %%sitename%%"', $html);
        self::assertStringContainsString('<option value="">Default (Show)</option><option value="2">Show</option><option value="1" selected=\'selected\'>Do not show</option>', $html);
        self::assertStringContainsString('value="noarchive" checked=\'checked\'', $html);
        self::assertStringContainsString('Default (Article)', $html);
        self::assertStringNotContainsString('wp_seo[primary_category]', $html);
    }

    public function testAPictureIsChosenByWhoeverMayUpload(): void
    {
        self::start();
        wp_dequeue_script('wp-seo-picture');
        $button = '<button type="button" class="button hide-if-no-js" data-wp-seo-picture="wp-seo-opengraph-image">Choose a picture</button>';
        add_filter('user_has_cap', $refuse = static fn(array $may): array => ['upload_files' => false] + $may);
        self::assertStringNotContainsString('data-wp-seo-picture', self::box(self::post()));
        self::assertFalse(wp_script_is('wp-seo-picture'));
        remove_filter('user_has_cap', $refuse);

        self::assertStringContainsString($button, self::box(self::post()));
        self::assertTrue(wp_script_is('wp-seo-picture'));
        $script = wp_scripts()->query('wp-seo-picture');
        self::assertInstanceOf(\_WP_Dependency::class, $script);
        self::assertStringEndsWith('/assets/js/picture.js', (string) $script->src);
    }

    public function testAPostIsSavedInYoastsFields(): void
    {
        self::start();
        $picture = self::picture();
        $post = self::post(['meta_input' => ['_yoast_wpseo_canonical' => 'https://example.com/old/', '_yoast_wpseo_focuskw' => 'beans', '_yoast_wpseo_bctitle' => 'Kept']]);
        self::send("post {$post->ID}", [
            'title' => ' %%date%% <b>Beans</b> \\ "more" ',
            'metadesc' => "One\nTwo",
            'canonical' => '',
            'opengraph-image' => (string) wp_get_attachment_url($picture),
            'twitter-image' => 'javascript:alert(1)',
            'meta-robots-noindex' => '1',
            'meta-robots-adv' => ['', 'noarchive', 'nosnippet'],
            'schema_page_type' => 'MadeUp',
            'focuskw' => 'not on the form',
        ]);
        do_action('save_post', $post->ID, $post, true);

        self::assertSame([
            '_yoast_wpseo_bctitle' => 'Kept',
            '_yoast_wpseo_focuskw' => 'beans',
            '_yoast_wpseo_meta-robots-adv' => 'noarchive,nosnippet',
            '_yoast_wpseo_meta-robots-noindex' => '1',
            '_yoast_wpseo_metadesc' => 'One Two',
            '_yoast_wpseo_opengraph-image' => wp_get_attachment_url($picture),
            '_yoast_wpseo_opengraph-image-id' => (string) $picture,
            '_yoast_wpseo_title' => '%%date%% Beans \\ "more"',
        ], self::stored($post));
    }

    public function testAnotherFormOrPersonChangesNothing(): void
    {
        self::start();
        $post = self::post();
        self::send('post 1', ['title' => 'New']);
        do_action('save_post', $post->ID, $post, true);
        wp_set_current_user(0);
        self::send("post {$post->ID}", ['title' => 'New']);
        do_action('save_post', $post->ID, $post, true);

        self::assertSame([], self::stored($post));
    }

    public function testTheMainCategoryIsOneOfThePostsOwn(): void
    {
        self::start();
        $beans = self::term('Beans')->term_id;
        $post = self::post(['post_category' => [$beans, self::term('Mugs')->term_id]]);
        self::assertStringContainsString("<option value=\"{$beans}\">Beans</option>", self::box($post));

        self::send("post {$post->ID}", ['primary_category' => (string) $beans]);
        do_action('save_post', $post->ID, $post, true);
        self::assertSame(['_yoast_wpseo_primary_category' => (string) $beans], self::stored($post));
    }

    public function testAuthorsDontGetTheAdvancedFields(): void
    {
        $post = self::post();
        wp_set_current_user(0);
        self::start();
        self::assertStringNotContainsString('wp_seo[canonical]', self::box($post));

        self::tearDown();
        self::start(['disableadvanced_meta' => false, 'breadcrumbs-enable' => false, 'twitter' => false]);
        $html = self::box($post);
        self::assertStringContainsString('wp_seo[canonical]', $html);
        self::assertStringNotContainsString('wp_seo[bctitle]', $html);
        self::assertStringNotContainsString('wp_seo[twitter-title]', $html);
    }

    public function testSwitchedOffForAKindOfContent(): void
    {
        self::start(['display-metabox-pt-post' => false]);

        self::assertSame('', self::box(self::post()));
        self::assertSame('', self::box(self::found(self::picture())));
    }

    public function testACategory(): void
    {
        $term = self::term('Beans');
        update_option('wpseo_taxonomy_meta', ['category' => [$term->term_id => ['wpseo_desc' => 'Old', 'wpseo_focuskw' => 'beans'], 987 => ['wpseo_title' => 'Another']]]);
        self::start();
        do_action('admin_init');
        self::assertStringContainsString('name="wp_seo[desc]" placeholder="">Old</textarea>', self::printed('category_edit_form', $term));

        self::send("term {$term->term_id}", ['title' => 'It\'s beans', 'desc' => '', 'noindex' => 'noindex']);
        do_action('edited_term', $term->term_id, $term->term_taxonomy_id, 'category');
        self::assertEquals(['category' => [
            $term->term_id => ['wpseo_focuskw' => 'beans', 'wpseo_title' => "It's beans", 'wpseo_noindex' => 'noindex'],
            987 => ['wpseo_title' => 'Another'],
        ]], get_option('wpseo_taxonomy_meta'));

        $_POST = [];
        update_option('wpseo_taxonomy_meta', 'untouched');
        do_action('edited_term', $term->term_id, $term->term_taxonomy_id, 'category');
        self::assertSame('untouched', get_option('wpseo_taxonomy_meta'));
    }

    public function testAnAuthor(): void
    {
        self::start();
        $user = wp_get_current_user();
        self::assertStringContainsString('wp_seo[noindex_author]', self::printed('show_user_profile', $user));

        self::send('user 1', ['title' => 'Morgan', 'noindex_author' => 'on', 'pronouns' => '']);
        do_action('personal_options_update', 1);
        self::assertSame(['Morgan', 'on', ''], array_map(static fn(string $name): string => get_the_author_meta($name, 1), ['wpseo_title', 'wpseo_noindex_author', 'wpseo_pronouns']));
        self::assertEqualsWithDelta(time(), (int) get_the_author_meta('_yoast_wpseo_profile_updated', 1), 60);
        foreach (['wpseo_title', 'wpseo_noindex_author', 'wpseo_pronouns', '_yoast_wpseo_profile_updated'] as $name) {
            delete_user_meta(1, $name);
        }

        wp_set_current_user(0);
        self::assertSame('', self::printed('show_user_profile', $user));
        do_action('personal_options_update', 1);
        self::assertSame('', get_the_author_meta('wpseo_title', 1));
    }

    public function testWithoutAuthorPagesOnlyThePronounsAreLeft(): void
    {
        self::start(['disable-author' => true]);
        $html = self::printed('show_user_profile', wp_get_current_user());

        self::assertStringContainsString('wp_seo[pronouns]', $html);
        self::assertStringNotContainsString('wp_seo[title]', $html);
    }

    public function testProfilesOnOtherSites(): void
    {
        self::start();
        $methods = wp_get_user_contact_methods();

        self::assertSame('Address on YouTube', $methods['youtube'] ?? '');
        self::assertSame('Name on X, without @', $methods['twitter'] ?? '');
    }

    /** @param array<string, mixed> $settings */
    private static function start(array $settings = []): void
    {
        (new Editing(new Settings($settings)))->register();
    }

    /** @param array<string, mixed> $fields */
    private static function send(string $about, array $fields): void
    {
        $_POST = ['wp_seo_nonce' => wp_create_nonce("wp-seo {$about}"), 'wp_seo' => wp_slash($fields)];
    }

    private static function box(\WP_Post $post): string
    {
        do_action('add_meta_boxes', $post->post_type, $post);
        ob_start();
        do_meta_boxes($post->post_type, 'advanced', $post);
        $html = (string) ob_get_clean();

        return str_contains($html, 'wp_seo_nonce') ? $html : '';
    }

    /** @param non-empty-string $hook */
    private static function printed(string $hook, object $about): string
    {
        ob_start();
        do_action($hook, $about);

        return (string) ob_get_clean();
    }

    /** @return array<array-key, string> Yoast's fields of the post, by name */
    private static function stored(\WP_Post $post): array
    {
        $fields = [];
        foreach (get_post_custom_keys($post->ID) ?? [] as $key) {
            if (str_starts_with($key, '_yoast_')) {
                $value = get_post_meta($post->ID, $key, true);
                self::assertIsString($value);
                $fields[$key] = $value;
            }
        }
        ksort($fields);

        return $fields;
    }
}
