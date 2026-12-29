<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** Turns what somebody wrote in the editor into the plain text that structured data takes, as Yoast does. */
final class Text
{
    private const CYRILLIC = 'абвгдеёжзийклмнопрстуфхцчшщъыьэюяґєіїАБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯҐЄІЇ';
    private const KEPT = '<h1><h2><h3><h4><h5><h6><br><ol><ul><li><a><p><b><strong><i><em>';

    /** Without tags, but with a space where a paragraph ended. */
    public static function plain(string $html): string
    {
        $spaced = self::replace(['/<br\s*\/?>|[\r\n]/i' => ' ', '/<\/(p|div|h\d)>/i' => '</$1> ', '/(<li[^>]*>)/i' => '$1• '], $html);

        return trim(self::replace(['/\s+/' => ' '], self::strip($spaced)));
    }

    /** With only the tags search engines accept in an answer. */
    public static function formatted(string $html): string
    {
        return strip_tags($html, self::KEPT);
    }

    public static function strip(string $html): string
    {
        return trim(strip_tags(self::replace(['@<(script|style)[^>]*?>.*?</\\1>@si' => ''], $html)));
    }

    public static function words(string $title, string $html): int
    {
        $text = self::strip(self::replace(['@<(pre|code)[^>]*?>.*?</\\1>@si' => '', '@><@' => '> <'], "{$title} {$html}"));
        $letters = preg_match('/[а-я]/ui', $text) === 1 ? self::CYRILLIC : '';

        return count(str_word_count(self::replace(['/&[a-z0-9]+;/i' => ' '], htmlentities($text)), 1, $letters));
    }

    /** @param array<non-empty-string, string> $rules */
    private static function replace(array $rules, string $text): string
    {
        return preg_replace(array_keys($rules), array_values($rules), $text) ?? $text;
    }
}
