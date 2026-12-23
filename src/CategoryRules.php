<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** Tells WordPress which addresses are categories when nothing in the address says so. */
final class CategoryRules
{
    /** What an old address, with the word before it, is remembered under. Yoast's own name. */
    public const OLD = 'wpseo_category_redirect';

    /**
     * @param list<string> $names  such as "beans/light-roast"
     * @param string       $prefix what comes before every address, such as "blog/"
     * @param string       $paged  the word before a page number
     * @param list<string> $feeds
     * @param string       $old    how addresses of categories looked before, with "%category%" for the name
     *
     * @return array<string, string> the query by pattern
     */
    public static function of(array $names, string $prefix, string $paged, array $feeds, string $old): array
    {
        $rules = [];
        foreach ($names as $name) {
            foreach (array_unique([$name, self::upper($name)]) as $written) {
                $start = "{$prefix}({$written})";
                $rules["{$start}/(?:feed/)?(" . implode('|', $feeds) . ')/?$'] = 'index.php?category_name=$matches[1]&feed=$matches[2]';
                $rules["{$start}/{$paged}/?([0-9]{1,})/?$"] = 'index.php?category_name=$matches[1]&paged=$matches[2]';
                $rules["{$start}/?$"] = 'index.php?category_name=$matches[1]';
            }
        }

        return $rules + [trim(str_replace('%category%', '(.+)', $old), '/') . '$' => 'index.php?' . self::OLD . '=$matches[1]'];
    }

    /** Browsers write encoded letters in capitals, WordPress stores them in small ones. */
    private static function upper(string $name): string
    {
        return implode('/', array_map(static fn(string $part): string => str_contains($part, '%') ? strtoupper($part) : $part, explode('/', $name)));
    }
}
