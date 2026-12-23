<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Address;
use WpSeo\Kind;
use WpSeo\Settings;
use WpSeo\Stored;

/** Sends visitors on from addresses with something added that the page doesn't use, for sites that chose so. */
final readonly class CleanAddresses
{
    public function __construct(private Settings $settings) {}

    public function register(): void
    {
        if (Stored::text(get_option('permalink_structure')) === '') {
            return;
        }
        if ($this->settings->flag('clean_campaign_tracking_urls')) {
            add_action('template_redirect', static fn() => self::send((new Address(self::asked()))->withCampaignAside()), 0);
        }
        if ($this->settings->flag('clean_permalinks')) {
            add_action('template_redirect', fn() => self::send($this->clean(Shown::current())), 2); // after the redirects every site has
        }
        if ($this->settings->flag('redirect_search_pretty_urls')) {
            add_action('template_redirect', static fn() => self::send(self::search(Shown::current())), 2);
        }
    }

    /** The address the browser asked for, with the site's name. */
    public static function asked(): string
    {
        $origin = preg_replace('/^(https?:\/\/[^\/]+).*/', '$1', home_url()) ?? '';

        return esc_url_raw($origin . Stored::text($_SERVER['REQUEST_URI'] ?? null));
    }

    private static function send(string $address): void
    {
        if ($address !== '') {
            wp_safe_redirect($address, 301, 'WP SEO') && exit;
        }
    }

    private function clean(Shown $shown): string
    {
        $asked = self::asked();
        $search = $shown->kind === Kind::Search ? ['post_type'] : []; // a shop searches its products only
        [$stays, $rest] = (new Address($asked))->added([...explode(',', $this->settings->text('clean_permalinks_extra_variables')), ...$search]);
        $page = $rest === [] || is_user_logged_in() ? '' : self::page($shown);
        $clean = $page === '' ? '' : add_query_arg(map_deep($stays, static fn(mixed $value): string => rawurlencode(Stored::text($value))), $page);

        return $clean === $asked ? '' : $clean;
    }

    /** The address of what is shown. Lists of products and the like use what is added, to sort and to filter. */
    private static function page(Shown $shown): string
    {
        $number = $shown->query->post_count > 0 ? Stored::number($shown->query->get('paged')) : 0;
        $list = $number > 0 ? "page/{$number}/" : '';
        $numbering = $shown->numbering;
        $term = $shown->term;
        $url = match (true) {
            $shown->shop => '',
            $shown->kind === Kind::Search => home_url("/{$list}?s=") . rawurlencode(get_search_query(false)),
            $shown->kind === Kind::LatestPosts => home_url('/'),
            $shown->post !== null && $shown->kind->isSingle() && $numbering->number > 1 => $numbering->address((string) get_permalink($shown->post), min($numbering->number, $numbering->count)),
            $shown->post !== null => (string) get_permalink($shown->post),
            $term !== null => $shown->query->is_feed() ? get_term_feed_link($term->term_id, $term->taxonomy) : get_term_link($term),
            default => '',
        };
        if (!is_string($url) || $url === '' || $list === '' || $shown->kind === Kind::Search) {
            return is_string($url) ? $url : '';
        }

        return user_trailingslashit(trailingslashit($url) . rtrim($list, '/'));
    }

    /** From /search/coffee/ to /?s=coffee. */
    private static function search(Shown $shown): string
    {
        $asked = Stored::text($_SERVER['REQUEST_URI'] ?? null);
        if ($shown->kind !== Kind::Search || stripos($asked, '/search/') !== 0) {
            return '';
        }
        [, $added] = (new Address($asked))->added([]);
        $number = Stored::number($shown->query->get('paged'));
        unset($added['paged']);

        return add_query_arg(map_deep(['s' => get_search_query(false)] + $added, static fn(mixed $value): string => rawurlencode(Stored::text($value))), home_url($number > 1 ? "/page/{$number}/" : '/'));
    }
}
