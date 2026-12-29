<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Stored;

/** Finds the images a sitemap names with a page: those of the site itself, in full size. */
final class SitemapImages
{
    /** @return list<string> */
    public static function ofPost(\WP_Post $post): array
    {
        return array_values(array_filter([
            self::upload((int) get_post_thumbnail_id($post)),
            ...self::inText($post->post_content, $post->ID),
            wp_attachment_is_image($post) ? self::upload($post->ID) : '',
        ], static fn(string $url): bool => $url !== ''));
    }

    /** @return list<string> */
    public static function inText(string $html, int $post = 0): array
    {
        $found = [];
        $host = str_replace('www.', '', Stored::text(wp_parse_url(home_url(), PHP_URL_HOST)));
        $tags = new \WP_HTML_Tag_Processor($html);
        while ($tags->next_tag('img')) {
            $url = self::whole(Stored::text($tags->get_attribute('src')), Stored::text($tags->get_attribute('class')));
            if (str_contains($url, $host) && $url === esc_url($url, null, 'attribute')) {
                $found[] = $url;
            }
        }

        return [...$found, ...self::inGalleries($html, $post)];
    }

    /** The address of the upload behind an image WordPress placed in the text, or else the image's own. */
    private static function whole(string $url, string $class): string
    {
        if ($url !== '' && !str_contains($class, 'size-full') && preg_match('/wp-image-(\d+)/', $class, $id) === 1 && get_post_status((int) $id[1]) !== false) {
            $query = Stored::text(wp_parse_url($url, PHP_URL_QUERY));
            $url = self::upload((int) $id[1]) . ($query === '' ? '' : "?{$query}");
        }

        return match (true) {
            str_starts_with($url, '//') => (string) wp_parse_url(home_url(), PHP_URL_SCHEME) . ":{$url}",
            str_starts_with($url, '/') => home_url() . $url,
            default => $url,
        };
    }

    /** @return list<string> */
    private static function inGalleries(string $html, int $post): array
    {
        $ids = [];
        preg_match_all('/' . get_shortcode_regex(['gallery']) . '/s', $html, $galleries);
        foreach ($galleries[3] as $text) {
            $chosen = Stored::list(shortcode_parse_atts($text));
            $listed = wp_parse_id_list(Stored::text($chosen['ids'] ?? $chosen['include'] ?? null));
            $parent = Stored::number($chosen['id'] ?? $post);
            if ($listed !== [] || $parent > 0) {
                $ids = [...$ids, ...($listed !== []
                    ? get_posts(['post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => -1, 'fields' => 'ids', 'post__in' => $listed])
                    : get_posts(['post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => -1, 'fields' => 'ids', 'post_parent' => $parent, 'post__not_in' => wp_parse_id_list(Stored::text($chosen['exclude'] ?? null))]))];
            }
        }

        return array_map(self::upload(...), array_values(array_unique($ids)));
    }

    private static function upload(int $id): string
    {
        return $id > 0 ? (string) wp_get_attachment_url($id) : '';
    }
}
