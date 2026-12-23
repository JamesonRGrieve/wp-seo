<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\SitemapEntry;

/** One kind of content that has sitemaps. */
interface SitemapSource
{
    /** @return list<SitemapEntry> its sitemaps */
    public function index(): array;

    /** @return ?list<SitemapEntry> what is in one of its sitemaps; null if it has no such sitemap */
    public function page(string $name, int $number): ?array;
}
