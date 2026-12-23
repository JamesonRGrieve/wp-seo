<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** One address in a sitemap. */
final readonly class SitemapEntry
{
    /**
     * @param string       $modified when it last changed, as the web writes it; an empty text when unknown
     * @param list<string> $images
     */
    public function __construct(public string $url, public string $modified = '', public array $images = []) {}
}
