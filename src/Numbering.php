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
     * @param string $loop   what the address calls the page number of a Query Loop block's list, where it has one
     * @param int    $turned the page number for the addresses, where that list has another than the page
     */
    public function __construct(
        public int $number = 1,
        public int $count = 1,
        private bool $list = true,
        private string $base = 'page',
        private bool $pretty = true,
        private bool $slash = true,
        private string $loop = '',
        private int $turned = 0,
    ) {}

    /** The page whose neighbours the head names. */
    public function current(): int
    {
        return $this->turned > 0 ? $this->turned : $this->number;
    }

    /** Nobody counted the pages of a list in a page, so its number is taken from the address on trust, as Yoast does. */
    public function has(int $number): bool
    {
        return $number >= 1 && $number <= max($this->count, $this->turned);
    }

    public function address(string $first, int $number): string
    {
        if ($number < 2 || $first === '') {
            return $first;
        }
        if (!$this->pretty || $this->loop !== '') {
            return $first . (str_contains($first, '?') ? '&' : '?') . ($this->loop !== '' ? $this->loop : 'page') . "={$number}";
        }
        $parts = explode('?', $first, 2);
        $query = $parts[1] ?? '';

        return rtrim($parts[0], '/') . ($this->list ? "/{$this->base}" : '') . "/{$number}" . ($this->slash ? '/' : '') . ($query === '' ? '' : "?{$query}");
    }
}
