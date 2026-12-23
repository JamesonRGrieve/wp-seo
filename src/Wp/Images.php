<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Fields;
use WpSeo\Image;
use WpSeo\Settings;

/** Finds the image to share, in Yoast's order. */
final readonly class Images
{
    private const TYPES = ['image/jpeg', 'image/gif', 'image/png', 'image/webp'];
    private const SIZES = ['full', 'large', 'medium_large'];
    private const MAX_BYTES = 2_097_152;

    public function __construct(private Settings $settings) {}

    public function ofPost(\WP_Post $post, Fields $fields): ?Image
    {
        if (post_password_required($post)) {
            return null;
        }

        return $this->chosen($fields)
            ?? self::upload((int) get_post_thumbnail_id($post))
            ?? self::at(self::inGallery($post))
            ?? self::at(self::inContent($post->post_content))
            ?? $this->fallback();
    }

    public function ofTerm(\WP_Term $term, Fields $fields): ?Image
    {
        return $this->chosen($fields) ?? self::at(self::inContent(term_description($term->term_id))) ?? $this->fallback();
    }

    public function ofAuthor(int $user): ?Image
    {
        $picture = get_avatar_url($user, ['size' => 500, 'scheme' => 'https']);

        return is_string($picture) ? self::at($picture) : $this->fallback();
    }

    public function fallback(): ?Image
    {
        return self::upload($this->settings->id('og_default_image_id')) ?? self::at($this->settings->text('og_default_image'));
    }

    /** X takes the file as uploaded, however large. */
    public static function forX(Fields $fields): ?Image
    {
        $url = $fields->xImageId > 0 ? wp_get_attachment_image_url($fields->xImageId, 'full') : false;

        return self::plain(is_string($url) ? $url : $fields->xImage);
    }

    private function chosen(Fields $fields): ?Image
    {
        return self::upload($fields->socialImageId) ?? self::plain($fields->socialImage);
    }

    /** The largest version of an upload that isn't too heavy to share. */
    private static function upload(int $id): ?Image
    {
        if ($id < 1 || !in_array(get_post_mime_type($id), self::TYPES, true)) {
            return null;
        }
        foreach (self::SIZES as $size) {
            $source = wp_get_attachment_image_src($id, $size);
            $file = $size === 'full' ? get_attached_file($id) : self::fileOf($id, $size);
            if (is_array($source) && (!is_string($file) || wp_filesize($file) <= self::MAX_BYTES)) {
                return new Image($source[0], $source[1], $source[2], (string) get_post_mime_type($id));
            }
        }

        return null;
    }

    private static function fileOf(int $id, string $size): string
    {
        $version = image_get_intermediate_size($id, $size);

        return is_array($version) ? path_join(wp_get_upload_dir()['basedir'], $version['path'] ?? '') : '';
    }

    /** An address in the site's own library says more about the image than an address alone. */
    private static function at(string $url): ?Image
    {
        return $url === '' ? null : self::upload(attachment_url_to_postid($url)) ?? self::plain($url);
    }

    private static function plain(string $url): ?Image
    {
        return $url === '' ? null : new Image($url);
    }

    private static function inGallery(\WP_Post $post): string
    {
        $first = has_shortcode($post->post_content, 'gallery') ? get_post_gallery_images($post)[0] ?? null : null;

        return is_string($first) ? $first : '';
    }

    private static function inContent(string $html): string
    {
        $tags = new \WP_HTML_Tag_Processor($html);
        while ($tags->next_tag('img')) {
            $source = $tags->get_attribute('src');
            if (is_string($source) && filter_var($source, FILTER_VALIDATE_URL) !== false) {
                return $source;
            }
        }

        return '';
    }
}
