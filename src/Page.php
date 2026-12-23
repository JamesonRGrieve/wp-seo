<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** Everything the head of one page says, with its variables filled in. An empty text means: leave the tag out. */
final readonly class Page
{
    /**
     * @param string $url       the page's own address, without its page number
     * @param string $canonical the address search engines should use, with its page number
     * @param string $written   the canonical address somebody filled in
     * @param ?Image $xImage    an image somebody chose for X only
     * @param string $ownTitle  the title for structured data, which differs from $title for a shop only
     * @param string $ownUrl    the address for structured data, where that isn't $canonical: Yoast leaves the page number of a shop out
     */
    public function __construct(
        public Kind $kind,
        public Robots $robots = new Robots(),
        public string $title = '',
        public string $description = '',
        public string $url = '',
        public string $canonical = '',
        public string $written = '',
        public string $previous = '',
        public string $next = '',
        public string $socialTitle = '',
        public string $socialDescription = '',
        public ?Image $image = null,
        public string $xTitle = '',
        public string $xDescription = '',
        public ?Image $xImage = null,
        public Credits $credits = new Credits(),
        public string $ownTitle = '',
        public string $ownDescription = '',
        public string $ownUrl = '',
    ) {}
}
