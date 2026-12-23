<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Numbering;

/** The values of Yoast's title variables on one page. Whatever has no value there is left out of the title. */
final readonly class Variables
{
    /** @param string $pageOf "Page %1$d of %2$d", translated */
    public function __construct(
        private string $separator,
        private Numbering $numbering,
        private string $pageOf,
        private ?\WP_Post $post = null,
        private ?\WP_Term $term = null,
        private int $author = 0,
    ) {}

    public function value(string $name): ?string
    {
        $value = match (true) {
            str_starts_with($name, 'cf_') => $this->customField(substr($name, 3)),
            str_starts_with($name, 'ct_desc_') => $this->firstTerm(substr($name, 8))->description ?? '',
            str_starts_with($name, 'ct_') => str_ends_with($name, '%%single')
                ? $this->firstTerm(substr($name, 3, -8))->name ?? ''
                : $this->termNames(substr($name, 3)),
            default => $this->ofPost($name) ?? $this->ofTerm($name) ?? $this->ofAuthor($name) ?? $this->ofSite($name) ?? '',
        };
        $value = wp_strip_all_tags($value);

        return $value === '' ? null : $value;
    }

    private function ofSite(string $name): ?string
    {
        $number = $this->numbering->number;
        $count = $this->numbering->count;

        return match ($name) {
            'sep' => $this->separator,
            'sitename' => get_bloginfo('name'),
            'sitedesc' => get_bloginfo('description'),
            'page' => $number > 1 && $count > 1 ? $this->separator . ' ' . sprintf($this->pageOf, $number, $count) : '',
            'pagenumber' => (string) $number,
            'pagetotal' => (string) $count,
            'searchphrase' => get_search_query(),
            'archive_title' => get_the_archive_title(),
            'date' => self::archiveDate(),
            'pt_single' => self::text($this->postType()->labels->singular_name ?? ''),
            'pt_plural' => self::text($this->postType()->labels->name ?? ''),
            'term404' => sanitize_text_field(str_replace('-', ' ', self::query('pagename') ?: self::query('name'))),
            'currentdate' => wp_date(self::format('date_format')) ?: '',
            'currenttime' => wp_date(self::format('time_format')) ?: '',
            'currentday' => wp_date('j') ?: '',
            'currentmonth' => wp_date('F') ?: '',
            'currentyear' => wp_date('Y') ?: '',
            default => null,
        };
    }

    private function ofPost(string $name): ?string
    {
        $post = $this->post;
        if ($post === null) {
            return null;
        }
        $open = !post_password_required($post);

        return match ($name) {
            'title' => $post->post_title,
            'id' => (string) $post->ID,
            'permalink' => get_permalink($post) ?: '',
            'excerpt' => $open ? self::excerpt($post) : '',
            'excerpt_only', 'caption' => $open ? $post->post_excerpt : '',
            'post_content' => $open ? strip_shortcodes($post->post_content) : '',
            'parent_title' => $post->post_parent > 0 ? get_the_title($post->post_parent) : '',
            'date' => self::date(self::format('date_format'), $post->post_date),
            'modified' => self::date(self::format('date_format'), $post->post_modified),
            'post_year' => self::date('Y', $post->post_date),
            'post_month' => self::date('F', $post->post_date),
            'post_day' => self::date('d', $post->post_date),
            'category' => $this->termNames('category'),
            'tag' => $this->termNames('post_tag'),
            'primary_category' => $this->primaryCategory($post),
            'category_title' => $this->firstHierarchicalTerm($post),
            'focuskw' => self::text(get_post_meta($post->ID, '_yoast_wpseo_focuskw', true)),
            default => null,
        };
    }

    private function ofTerm(string $name): ?string
    {
        $term = $this->term;

        return $term === null ? null : match ($name) {
            'term_title', 'category', 'tag' => $term->name,
            'term_description', 'category_description', 'tag_description' => $term->description,
            'term_hierarchy' => $this->hierarchy($term),
            default => null,
        };
    }

    private function ofAuthor(string $name): ?string
    {
        $field = match ($name) {
            'name' => 'display_name',
            'user_description' => 'description',
            'author_first_name' => 'first_name',
            'author_last_name' => 'last_name',
            'userid' => 'ID',
            default => null,
        };

        return $field === null ? null : get_the_author_meta($field, $this->author);
    }

    /** What Yoast makes of the text when nobody wrote an excerpt: cut at the last space before the limit. */
    private static function excerpt(\WP_Post $post): string
    {
        if ($post->post_excerpt !== '') {
            return $post->post_excerpt;
        }
        $limit = get_locale() === 'ja' ? 80 : 156;
        $text = wp_strip_all_tags(strip_shortcodes($post->post_content));
        if (mb_strlen($text) <= $limit) {
            return $text;
        }
        $cut = wp_html_excerpt($text, $limit);

        return substr($cut, 0, strrpos($cut, ' ') ?: null);
    }

    private function customField(string $name): string
    {
        return sanitize_text_field(self::text(match (true) {
            $this->post !== null => get_post_meta($this->post->ID, $name, true),
            $this->term !== null => get_term_meta($this->term->term_id, $name, true),
            default => '',
        }));
    }

    /** @return list<\WP_Term> */
    private function terms(string $taxonomy): array
    {
        $terms = $this->post === null ? false : get_the_terms($this->post, $taxonomy);

        return is_array($terms) ? array_values($terms) : [];
    }

    private function firstTerm(string $taxonomy): ?\WP_Term
    {
        return $this->terms($taxonomy)[0] ?? null;
    }

    private function termNames(string $taxonomy): string
    {
        return implode(', ', array_column($this->terms($taxonomy), 'name'));
    }

    private function primaryCategory(\WP_Post $post): string
    {
        $primary = (int) self::text(get_post_meta($post->ID, '_yoast_wpseo_primary_category', true));

        return array_column($this->terms('category'), 'name', 'term_id')[$primary] ?? '';
    }

    private function firstHierarchicalTerm(\WP_Post $post): string
    {
        foreach (get_object_taxonomies($post) as $taxonomy) {
            $term = is_taxonomy_hierarchical($taxonomy) ? $this->firstTerm($taxonomy) : null;
            if ($term !== null) {
                return $term->name;
            }
        }

        return '';
    }

    private function hierarchy(\WP_Term $term): string
    {
        $names = [$term->name];
        foreach (get_ancestors($term->term_id, $term->taxonomy, 'taxonomy') as $id) {
            $parent = get_term($id);
            $names[] = $parent instanceof \WP_Term ? $parent->name : '';
        }

        return is_taxonomy_hierarchical($term->taxonomy) ? implode(" {$this->separator} ", array_reverse($names)) : '';
    }

    private function postType(): ?\WP_Post_Type
    {
        $type = get_query_var('post_type');
        $type = is_array($type) ? reset($type) : $type;

        return get_post_type_object(is_string($type) && $type !== '' ? $type : $this->post->post_type ?? '');
    }

    private static function archiveDate(): string
    {
        $month = single_month_title(' ', false);

        return match (true) {
            is_day() => (string) get_the_date(),
            is_string($month) && $month !== '' => trim($month),
            default => self::query('year'),
        };
    }

    private static function date(string $format, string $moment): string
    {
        return self::text(mysql2date($format, $moment));
    }

    private static function query(string $name): string
    {
        return self::text(get_query_var($name));
    }

    private static function format(string $option): string
    {
        return self::text(get_option($option));
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
