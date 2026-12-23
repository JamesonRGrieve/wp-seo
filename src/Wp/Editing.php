<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Settings;
use WpSeo\Stored;

/** Yoast's fields on the screens where posts, categories and people are edited, saved where Yoast keeps them. */
final readonly class Editing
{
    private const PROFILES = [
        'facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'myspace' => 'MySpace', 'pinterest' => 'Pinterest',
        'soundcloud' => 'SoundCloud', 'tumblr' => 'Tumblr', 'wikipedia' => 'Wikipedia', 'youtube' => 'YouTube',
    ];

    private FieldList $fields;

    public function __construct(private Settings $settings)
    {
        $this->fields = new FieldList($settings);
    }

    public function register(): void
    {
        add_action('add_meta_boxes', $this->addBox(...));
        add_action('save_post', $this->savePost(...));
        add_action('edit_attachment', $this->savePost(...));
        add_action('admin_init', $this->registerTerms(...)); // by then every taxonomy exists
        add_action('edited_term', $this->saveTerm(...), 10, 3);
        foreach (['show_user_profile', 'edit_user_profile'] as $screen) {
            add_action($screen, $this->showAuthor(...));
        }
        foreach (['personal_options_update', 'edit_user_profile_update'] as $saved) {
            add_action($saved, $this->saveAuthor(...));
        }
        add_filter('user_contactmethods', self::profiles(...));
    }

    private function addBox(string $type): void
    {
        $shown = is_post_type_viewable($type)
            && $this->settings->flag("display-metabox-pt-{$type}")
            && ($type !== 'attachment' || !$this->settings->flag('disable-attachment'));
        if ($shown) {
            add_meta_box('wp-seo', __('Search engines and sharing', 'wp-seo'), function (\WP_Post $post): void {
                echo $this->postForm($post)->html();
            }, $type);
        }
    }

    private function postForm(\WP_Post $post): Form
    {
        return new Form("post {$post->ID}", $this->fields->ofPost($post), static fn(string $name): string => Stored::text(get_post_meta($post->ID, "_yoast_wpseo_{$name}", true)));
    }

    private function savePost(int $id): void
    {
        $post = get_post($id);
        if ($post === null || $id < 1 || !current_user_can('edit_post', $id)) {
            return;
        }
        foreach ($this->postForm($post)->posted() as $name => $value) {
            if ($value === '') {
                delete_post_meta($id, "_yoast_wpseo_{$name}");
            } else {
                update_post_meta($id, "_yoast_wpseo_{$name}", wp_slash($value));
            }
        }
    }

    private function registerTerms(): void
    {
        foreach (get_taxonomies(['public' => true]) as $taxonomy) {
            if ($this->settings->flag("display-metabox-tax-{$taxonomy}")) {
                add_action("{$taxonomy}_edit_form", function (\WP_Term $term): void {
                    echo '<h2>' . esc_html__('Search engines and sharing', 'wp-seo') . '</h2>', $this->termForm($term->term_id, $term->taxonomy)->html();
                });
            }
        }
    }

    private function termForm(int $id, string $taxonomy): Form
    {
        $stored = self::ofTerm($id, $taxonomy);

        return new Form("term {$id}", $this->fields->ofTerm($taxonomy), static fn(string $name): string => Stored::text($stored["wpseo_{$name}"] ?? null));
    }

    /** @return array<array-key, mixed> */
    private static function ofTerm(int $id, string $taxonomy): array
    {
        return Stored::list(Stored::list(Stored::list(get_option('wpseo_taxonomy_meta'))[$taxonomy] ?? null)[$id] ?? null);
    }

    /** Yoast keeps the fields of all terms in one option. */
    private function saveTerm(int $id, int $_link, string $taxonomy): void
    {
        $posted = current_user_can('edit_term', $id) ? $this->termForm($id, $taxonomy)->posted() : [];
        if ($posted === []) {
            return;
        }
        $fields = self::ofTerm($id, $taxonomy);
        foreach ($posted as $name => $value) {
            $fields["wpseo_{$name}"] = $value;
        }
        $all = Stored::list(get_option('wpseo_taxonomy_meta'));
        $all[$taxonomy] = [$id => array_filter($fields, static fn(mixed $value): bool => $value !== '')] + Stored::list($all[$taxonomy] ?? null);
        update_option('wpseo_taxonomy_meta', $all);
    }

    private function authorForm(int $id): Form
    {
        return new Form("user {$id}", $this->fields->ofAuthor(), static fn(string $name): string => get_the_author_meta("wpseo_{$name}", $id));
    }

    private function showAuthor(\WP_User $user): void
    {
        if (current_user_can('edit_users')) {
            echo $this->authorForm($user->ID)->html();
        }
    }

    private function saveAuthor(int $id): void
    {
        $posted = current_user_can('edit_users') ? $this->authorForm($id)->posted() : [];
        foreach ($posted as $name => $value) {
            update_user_meta($id, "wpseo_{$name}", wp_slash($value));
        }
        if ($posted !== []) {
            update_user_meta($id, '_yoast_wpseo_profile_updated', time()); // the date in the sitemap of authors
        }
    }

    /**
     * @param array<string, string> $methods
     *
     * @return array<string, string>
     */
    private static function profiles(array $methods): array
    {
        /* translators: %s: the name of a website, such as Facebook. */
        $ours = array_map(static fn(string $site): string => sprintf(__('Address on %s', 'wp-seo'), $site), self::PROFILES);

        return $methods + $ours + ['twitter' => __('Name on X, without @', 'wp-seo')];
    }
}
