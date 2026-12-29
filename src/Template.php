<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** A title or description with variables such as %%title%%, filled in the way Yoast SEO does. The text has no HTML. */
final readonly class Template
{
    public function __construct(private string $text) {}

    /** @param callable(string): ?string $value the value of a variable, by its name without the percent signs */
    public function fill(callable $value): string
    {
        // The last percent sign is optional, and %%ct_genre%%single%% is one variable.
        if (preg_match_all('/%%([^%]+(?:%%single)?)%%?/iu', $this->text, $found) < 1) {
            return self::tidy($this->text);
        }
        $text = $this->text;
        $names = array_unique($found[1]);
        $values = [];
        foreach ($names as $name) {
            $values["%%{$name}%%"] = $value($name);
        }
        $known = array_filter($values, static fn(?string $value): bool => $value !== null);
        $text = str_replace(array_keys($known), array_values($known), $text);
        $text = str_replace(array_keys($values), '', $text); // the ones without a value

        return self::tidy(self::joinSeparators($text, $known['%%sep%%'] ?? ''));
    }

    /** A variable without a value can leave two separators side by side. */
    private static function joinSeparators(string $text, string $separator): string
    {
        if ($separator === '') {
            return $text;
        }
        $quoted = preg_quote($separator, '/');

        return preg_replace_callback("/{$quoted}(?:\\s*{$quoted})+/u", static fn(): string => $separator, $text) ?? $text;
    }

    /** One pass, as in Yoast: three spaces become two. */
    private static function tidy(string $text): string
    {
        return trim(str_replace('  ', ' ', str_replace(["\t", "\n", "\r", "\f"], ' ', $text)));
    }
}
