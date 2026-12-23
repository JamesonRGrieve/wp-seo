<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\BreadcrumbTrail;
use WpSeo\Crumb;
use WpSeo\Kind;
use WpSeo\Settings;
use WpSeo\Stored;

/** Shows the breadcrumbs wherever a site placed Yoast's: by shortcode, by block or from the theme. */
final readonly class Breadcrumbs
{
    public function __construct(private Settings $settings) {}

    public function register(): void
    {
        add_shortcode('wpseo_breadcrumb', $this->html(...));
        register_block_type('yoast-seo/breadcrumbs', [
            'api_version' => 3,
            'title' => __('Breadcrumbs', 'wp-seo'),
            'attributes' => ['className' => ['type' => 'string']],
            'render_callback' => $this->block(...),
        ]);
        require_once dirname(__DIR__) . '/functions.php';
    }

    private function html(): string
    {
        $shown = Shown::current();
        $crumbs = (new Trail($this->settings, $shown))->crumbs();
        // Of a list in a page, only a post in parts names the page.
        $number = $shown->kind->isSingle() ? $shown->numbering->current() : $shown->numbering->number;
        if ($number > 1 && !$shown->shop && $shown->kind !== Kind::PostsPage) {
            /* translators: %s: the number of this page of a list. */
            $crumbs[] = new Crumb(sprintf(__('Page %s', 'wp-seo'), $number));
        }

        return BreadcrumbTrail::html(array_map(static fn(Crumb $crumb): Crumb => new Crumb(wp_kses_post($crumb->text), $crumb->url), $crumbs), $this->settings);
    }

    /** @param array<array-key, mixed> $attributes */
    private function block(array $attributes): string
    {
        $class = trim('yoast-breadcrumbs ' . Stored::text($attributes['className'] ?? null));

        return '<div class="' . esc_attr($class) . '">' . $this->html() . '</div>';
    }
}
