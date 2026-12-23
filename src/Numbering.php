<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** Which part of a page or list is shown, and the addresses of the others. */
final readonly class Numbering
{
    /**
     * @param bool   $list   a list's parts are at /page/2/, a post's at /2/
     * @param string $base   the word before the number in the address of a list, "page" unless the site changed it
     * @param bool   $pretty whether the site's addresses are names instead of ?p=1
     * @param bool   $slash  whether they end in a slash
     */
    public function __construct(
        public int $number = 1,
        public int $count = 1,
        private bool $list = true,
        private string $base = 'page',
        private bool $pretty = true,
        private bool $slash = true,
    ) {}

    public function address(string $first, int $number): string
    {
        if ($number < 2 || $first === '') {
            return $first;
        }
        if (!$this->pretty) {
            return $first . (str_contains($first, '?') ? '&' : '?') . "page={$number}";
        }
        [$path, $query] = [...explode('?', $first, 2), ''];

        return rtrim($path, '/') . ($this->list ? "/{$this->base}" : '') . "/{$number}" . ($this->slash ? '/' : '') . ($query === '' ? '' : "?{$query}");
    }
}
