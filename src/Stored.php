<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** Gives a value from WordPress the type it should have. A damaged or missing value becomes an empty one. */
final class Stored
{
    public static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** The id of a post, term, user or image, or a count; 0 for none. */
    public static function number(mixed $value): int
    {
        return is_numeric($value) ? max(0, (int) $value) : 0;
    }

    /** @return array<array-key, mixed> */
    public static function list(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** WordPress takes one name or a list of them in the same place. */
    public static function firstText(mixed $value): string
    {
        return self::text(self::list($value)[0] ?? $value);
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, string>
     */
    public static function texts(array $values): array
    {
        return array_map(self::text(...), $values);
    }
}
