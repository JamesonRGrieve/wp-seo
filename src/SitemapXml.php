<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** Writes sitemaps the way sitemaps.org and Google describe them. */
final class SitemapXml
{
    private const START = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    private const NAMESPACE = 'xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';

    /** @param list<SitemapEntry> $maps */
    public static function index(array $maps): string
    {
        return self::START . '<sitemapindex ' . self::NAMESPACE . ">\n" . self::each('sitemap', $maps) . "</sitemapindex>\n";
    }

    /** @param list<SitemapEntry> $pages */
    public static function pages(array $pages): string
    {
        return self::START . '<urlset ' . self::NAMESPACE . ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n" . self::each('url', $pages) . "</urlset>\n";
    }

    /** @param list<SitemapEntry> $entries */
    private static function each(string $tag, array $entries): string
    {
        $xml = '';
        foreach ($entries as $entry) {
            $xml .= "<{$tag}>\n\t<loc>" . self::address($entry->url) . "</loc>\n"
                . ($entry->modified === '' ? '' : "\t<lastmod>{$entry->modified}</lastmod>\n")
                . implode('', array_map(static fn(string $image): string => "\t<image:image><image:loc>" . self::address($image) . "</image:loc></image:image>\n", $entry->images))
                . "</{$tag}>\n";
        }

        return $xml;
    }

    private static function address(string $url): string
    {
        $ascii = preg_replace_callback('/[^\x21-\x7e]|["<>]/', static fn(array $byte): string => rawurlencode($byte[0]), $url);

        return htmlspecialchars($ascii ?? '', ENT_QUOTES | ENT_XML1, 'UTF-8', false);
    }
}
