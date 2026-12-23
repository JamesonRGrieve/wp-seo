<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** Who made one post or page, and when. Yoast names the author and the date of posts only. */
final readonly class Credits
{
    /**
     * @param string $creator     the author's X account
     * @param string $publisher   the site's Facebook page
     * @param string $modified    only when later than $published
     * @param string $readingTime in words, such as "3 minutes"
     */
    public function __construct(
        public string $author = '',
        public string $facebook = '',
        public string $creator = '',
        public string $publisher = '',
        public string $published = '',
        public string $modified = '',
        public string $readingTime = '',
    ) {}
}
