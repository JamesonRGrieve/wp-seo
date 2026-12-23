<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** One tag in the head: <meta name>, <meta property> or <link rel>. */
final readonly class Tag
{
    private function __construct(public string $kind, public string $name, public string $value) {}

    public static function name(string $name, string $value): self
    {
        return new self('name', $name, $value);
    }

    public static function property(string $name, string $value): self
    {
        return new self('property', $name, $value);
    }

    public static function link(string $name, string $value): self
    {
        return new self('link', $name, $value);
    }
}
