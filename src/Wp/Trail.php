<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Crumb;
use WpSeo\Kind;
use WpSeo\Settings;
use WpSeo\Stored;

/** The way from the home page to the page being shown, by Yoast's breadcrumb settings. */
final readonly class Trail
{
    public function __construct(private Settings $settings, private Shown $shown) {}

    /** @return non-empty-list<Crumb> */
    public function crumbs(): array
    {
        $home = $this->settings->text('breadcrumbs-home');
        $own = $this->own();
        if ($this->shown->kind->isFront()) {
            return [$home !== '' ? new Crumb($home, $own->url) : $own];
        }

        return [
            ...($home !== '' ? [new Crumb($home, home_url('/'))] : []),
            ...$this->blog(),
            ...$this->archive(),
            ...$this->ancestors(),
            $own,
        ];
    }

    private function own(): Crumb
    {
        $post = $this->shown->post;
        $term = $this->shown->term;
        $prefix = $this->settings->text('breadcrumbs-archiveprefix');

        return match (true) {
            $post !== null => self::ofPost($post),
            $term !== null => self::ofTerm($term),
            $this->shown->kind === Kind::PostTypeArchive => $this->ofType(Stored::firstText($this->shown->query->get('post_type'))),
            $this->shown->kind === Kind::Author => new Crumb($prefix . ' ' . get_the_author_meta('display_name', $this->shown->author), get_author_posts_url($this->shown->author)),
            $this->shown->kind === Kind::Date => new Crumb("{$prefix} {$this->date()}"),
            $this->shown->kind === Kind::Search => new Crumb($this->settings->text('breadcrumbs-searchprefix') . ' ' . get_search_query()),
            $this->shown->kind === Kind::NotFound => new Crumb($this->settings->text('breadcrumbs-404crumb')),
            default => new Crumb('', home_url('/')),
        };
    }

    private function date(): string
    {
        return match (true) {
            $this->shown->query->is_day() => (string) get_the_date(),
            $this->shown->query->is_month() => trim((string) single_month_title(' ', false)),
            default => (string) get_the_date('Y'),
        };
    }

    /** @return list<Crumb> the page that lists the posts, before a post, or before a category that belongs to posts */
    private function blog(): array
    {
        $id = get_option('show_on_front') === 'page' ? Stored::number(get_option('page_for_posts')) : 0;
        $belongs = $this->shown->term !== null
            ? $this->parentType($this->shown->term) === 'post'
            : $this->shown->post?->post_type === 'post' && $this->settings->flag('breadcrumbs-display-blog-page');
        $blog = $id > 0 && $belongs ? get_post($id) : null;

        return $blog === null ? [] : [self::ofPost($blog)];
    }

    /** @return list<Crumb> the list of all products before a product, and so on */
    private function archive(): array
    {
        $type = $this->shown->term !== null ? $this->parentType($this->shown->term) : $this->shown->post->post_type ?? '';
        $lists = !in_array($type, ['', 'post', 'page'], true) && (get_post_type_object($type)->has_archive ?? false) !== false;

        return $lists ? [$this->ofType($type)] : [];
    }

    private function parentType(\WP_Term $term): string
    {
        return $this->settings->text("taxonomy-{$term->taxonomy}-ptparent");
    }

    /** @return list<Crumb> */
    private function ancestors(): array
    {
        $term = $this->shown->term;
        $post = $this->shown->post;
        if ($term !== null) {
            return array_map(self::ofTerm(...), self::above($term));
        }
        if ($post === null) {
            return [];
        }
        $pages = array_values(array_filter(array_map(get_post(...), array_reverse(get_post_ancestors($post)))));
        $main = $this->mainTerm($pages[0] ?? $post);

        return [
            ...array_map(self::ofTerm(...), $main === null ? [] : [...self::above($main), $main]),
            ...array_map(self::ofPost(...), $pages),
        ];
    }

    /** The category chosen as the main one, or else the first of those furthest down. */
    private function mainTerm(\WP_Post $post): ?\WP_Term
    {
        $taxonomy = $this->settings->text("post_types-{$post->post_type}-maintax");
        if (!taxonomy_exists($taxonomy)) {
            return null;
        }
        $chosen = get_term(Stored::number(get_post_meta($post->ID, "_yoast_wpseo_primary_{$taxonomy}", true)), $taxonomy);
        if ($chosen instanceof \WP_Term) {
            return $chosen;
        }
        $terms = get_the_terms($post, $taxonomy);
        $deepest = null;
        foreach (is_array($terms) ? $terms : [] as $term) {
            if ($deepest === null || count(self::above($term)) > count(self::above($deepest))) {
                $deepest = $term;
            }
        }

        return $deepest;
    }

    /** @return list<\WP_Term> from the top down */
    private static function above(\WP_Term $term): array
    {
        $found = array_map(static fn(int $id): mixed => get_term($id, $term->taxonomy), array_reverse(get_ancestors($term->term_id, $term->taxonomy, 'taxonomy')));

        return array_values(array_filter($found, static fn(mixed $parent): bool => $parent instanceof \WP_Term));
    }

    private static function ofPost(\WP_Post $post): Crumb
    {
        $chosen = CurrentPage::fields($post)->crumb;

        return new Crumb($chosen !== '' ? $chosen : wp_strip_all_tags(get_the_title($post), true), (string) get_permalink($post));
    }

    private static function ofTerm(\WP_Term $term): Crumb
    {
        $chosen = CurrentPage::fieldsOfTerm($term)->crumb;
        $url = get_term_link($term);

        return new Crumb($chosen !== '' ? $chosen : $term->name, is_string($url) ? $url : '');
    }

    private function ofType(string $type): Crumb
    {
        $shop = $type === 'product' ? get_post(Stored::number(get_option('woocommerce_shop_page_id')) ?: -1) : null;
        if ($shop !== null) {
            return self::ofPost($shop);
        }
        $chosen = $this->settings->text("bctitle-ptarchive-{$type}");

        return new Crumb($chosen !== '' ? $chosen : (get_post_type_object($type)->label ?? ''), (string) get_post_type_archive_link($type));
    }
}
