<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Settings;
use WpSeo\Stored;

/** The addresses and links WordPress makes, where Yoast chose others. */
final readonly class Links
{
    public function __construct(private Settings $settings) {}

    public function register(): void
    {
        add_filter('post_link_category', self::mainCategory(...), 10, 3);
        add_filter('comment_reply_link', self::toComment(...));
        add_filter('loginout', self::notFollowed(...));
        add_filter('register', self::notFollowed(...));
        if ($this->settings->flag('opengraph')) {
            add_filter('oembed_response_data', $this->embedded(...), 10, 2);
        }
    }

    /**
     * The category in a post's address is the one chosen as its main one.
     *
     * @param array<array-key, \WP_Term> $categories
     */
    private static function mainCategory(\WP_Term $category, array $categories, \WP_Post $post): \WP_Term
    {
        $main = Stored::number(get_post_meta($post->ID, '_yoast_wpseo_primary_category', true));
        foreach ($categories as $one) {
            if ($one->term_id === $main) {
                return $one;
            }
        }

        return $category;
    }

    /** Without an address of its own for every "Reply". */
    private static function toComment(string $link): string
    {
        return preg_replace('/href=(["\'])(?:.*(?:\?|&|&#038;)replytocom=(\d+)#respond)/', 'href=$1#comment-$2', $link) ?? $link;
    }

    private static function notFollowed(string $link): string
    {
        return str_replace('<a ', '<a rel="nofollow" ', $link);
    }

    /**
     * What another site shows when somebody pastes a link to this post there.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function embedded(array $data, \WP_Post $post): array
    {
        $query = new \WP_Query(['p' => $post->ID, 'post_type' => $post->post_type]);
        $page = (new CurrentPage($this->settings, Shown::by($query)))->page();
        $image = $page->image;

        return array_filter([
            'title' => $page->socialTitle ?: $page->title,
            'description' => $page->socialDescription ?: $page->description,
            'thumbnail_url' => $image->url ?? '',
            'thumbnail_width' => $image->width ?? 0,
            'thumbnail_height' => $image->height ?? 0,
        ]) + $data;
    }
}
