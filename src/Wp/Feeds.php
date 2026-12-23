<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Settings;

/** Keeps feeds from competing with the pages they come from. */
final readonly class Feeds
{
    public function __construct(private Settings $settings) {}

    public function register(): void
    {
        add_filter('wp_headers', $this->headers(...));
        add_filter('get_bloginfo_rss', fn(string $text, string $what): string => $what === 'url' && is_feed() ? $this->page() : $text, 10, 2);
        add_filter('the_content_feed', $this->credited(...));
        add_filter('the_excerpt_rss', fn(string $text): string => $this->credited(wpautop($text), $text));
        add_filter('pre_handle_404', self::notFound(...));
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<string, string>
     */
    private function headers(array $headers): array
    {
        if (is_robots() || is_comment_feed()) {
            return ['X-Robots-Tag' => 'noindex, follow'] + $headers;
        }
        $page = is_feed(['feed', 'rss2', 'rss']) ? $this->page() : '';

        return $page !== '' && ($page !== home_url('/') || get_queried_object() === null) ? ['Link' => '<' . esc_url_raw($page) . '>; rel="canonical"'] + $headers : $headers;
    }

    /** The page this feed belongs to. */
    private function page(): string
    {
        return get_queried_object() === null ? home_url('/') : (new CurrentPage($this->settings, Shown::current()))->page()->canonical;
    }

    /** With the site's own words before and after it; whoever copies the feed copies the link back too. */
    private function credited(string $text, ?string $plain = null): string
    {
        $before = $this->settings->text('rssbefore');
        $after = $this->settings->text('rssafter');

        return $before === '' && $after === '' ? $plain ?? $text : self::filled($before) . $text . self::filled($after);
    }

    private static function filled(string $template): string
    {
        if ($template === '') {
            return '';
        }
        $post = get_post();
        $name = esc_html(get_bloginfo('name'));

        return wpautop(str_ireplace(
            ['%%AUTHORLINK%%', '%%POSTLINK%%', '%%BLOGLINK%%', '%%BLOGDESCLINK%%'],
            [
                $post === null ? '' : self::link(get_author_posts_url((int) $post->post_author), esc_html((string) get_the_author())),
                self::link((string) get_permalink(), esc_html(get_the_title())),
                self::link(home_url(), $name),
                self::link(home_url(), $name . ' - ' . esc_html(get_bloginfo('description'))),
            ],
            stripslashes(trim($template)),
        ));
    }

    private static function link(string $url, string $html): string
    {
        return '<a href="' . esc_url($url) . "\">{$html}</a>";
    }

    /** WordPress answers with an empty feed where the page itself doesn't exist. */
    private static function notFound(bool $handled): bool
    {
        /** @var \WP_Query $wp_query */
        global $wp_query;
        if (!$wp_query->is_feed() || $wp_query->posts !== [] || $wp_query->get_queried_object() !== null || (!$wp_query->is_archive() && !$wp_query->is_singular())) {
            return $handled;
        }
        $wp_query->is_feed = false;
        $wp_query->set_404();
        status_header(404);
        nocache_headers();
        add_filter('redirect_canonical', '__return_false');
        add_filter('wp_headers', static fn(array $headers): array => ['Content-Type' => 'text/html; charset=' . get_bloginfo('charset')] + $headers);

        return true;
    }
}
