<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Settings;
use WpSeo\Stored;

/** Sends visitors on from addresses that shouldn't have a page of their own. */
final readonly class Redirects
{
    public function __construct(private Settings $settings) {}

    public function register(): void
    {
        add_action('template_redirect', $this->redirect(...), 1); // before WordPress guesses an address itself
    }

    private function redirect(): void
    {
        $address = $this->address(Shown::current());
        if ($address !== '') {
            // Not only to this site: an upload may be served from another one, and an editor may choose any address.
            wp_redirect($address, 301, 'WP SEO') && exit;
        }
    }

    private function address(Shown $shown): string
    {
        $query = $shown->query;
        $chosen = $shown->post === null ? '' : Stored::text(get_post_meta($shown->post->ID, '_yoast_wpseo_redirect', true));
        $answered = Stored::text($_GET['replytocom'] ?? null);

        return match (true) {
            $query->is_date() && $this->settings->flag('disable-date'),
            $query->is_author() && $this->settings->flag('disable-author'),
            $query->is_tax('post_format') && $this->settings->flag('disable-post_format') => home_url('/'),
            $query->is_attachment() && $this->settings->flag('disable-attachment') => (string) wp_get_attachment_url($query->get_queried_object_id()),
            $chosen !== '' => $chosen,
            $answered !== '' && $query->is_singular() => remove_query_arg('replytocom', self::asked()) . '#comment-' . (int) $answered,
            Stored::text($_GET['cat'] ?? null) === '-1' => remove_query_arg('cat', self::asked()),
            default => '',
        };
    }

    private static function asked(): string
    {
        $origin = preg_replace('/^(https?:\/\/[^\/]+).*/', '$1', home_url()) ?? '';

        return esc_url_raw($origin . Stored::text($_SERVER['REQUEST_URI'] ?? null));
    }
}
