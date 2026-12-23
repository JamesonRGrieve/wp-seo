<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** The trail as visitors see it, in the markup Yoast's own styles and those of themes count on. */
final class BreadcrumbTrail
{
    /** @param list<Crumb> $crumbs their texts are HTML already */
    public static function html(array $crumbs, Settings $settings): string
    {
        $steps = [];
        foreach ($crumbs as $index => $crumb) {
            $text = trim($crumb->text);
            if ($text !== '') {
                $steps[] = match (true) {
                    $index === count($crumbs) - 1 => '<span class="breadcrumb_last" aria-current="page">' . ($settings->flag('breadcrumbs-boldlast') ? "<strong>{$text}</strong>" : $text) . '</span>',
                    $crumb->url !== '' => '<span><a href="' . htmlspecialchars($crumb->url, double_encode: false) . "\">{$text}</a></span>",
                    default => "<span>{$text}</span>",
                };
            }
        }
        if ($steps === []) {
            return '';
        }
        $prefix = $settings->text('breadcrumbs-prefix');

        return ($prefix === '' ? '' : "\t{$prefix}\n") . '<span>' . implode(" {$settings->text('breadcrumbs-sep')} ", $steps) . '</span>';
    }
}
