<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** Everything the structured data of one page is made of. */
final readonly class Facts
{
    /**
     * @param string      $id        the page's own address, by which the pieces refer to it
     * @param list<Crumb> $trail     from the home page to this page
     * @param ?Person     $author    who wrote the post, or whose posts are listed
     * @param ?Image      $picture   the page's main image
     * @param string      $thumbnail its address as the page shows it, which may be a smaller version
     */
    public function __construct(
        public Page $page,
        public Site $site,
        public string $id = '',
        public array $trail = [],
        public ?Entry $entry = null,
        public ?Person $author = null,
        public ?Image $picture = null,
        public string $thumbnail = '',
    ) {}
}
