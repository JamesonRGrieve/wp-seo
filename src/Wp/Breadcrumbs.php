<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\BreadcrumbTrail;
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
        return wp_kses_post(BreadcrumbTrail::html((new Trail($this->settings, Shown::current()))->crumbs(), $this->settings));
    }

    /** @param array<array-key, mixed> $attributes */
    private function block(array $attributes): string
    {
        $class = trim('yoast-breadcrumbs ' . Stored::text($attributes['className'] ?? null));

        return '<div class="' . esc_attr($class) . '">' . $this->html() . '</div>';
    }
}
