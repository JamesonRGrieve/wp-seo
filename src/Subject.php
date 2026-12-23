<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** What WordPress knows about the page being shown, before any setting is applied. */
final readonly class Subject
{
    /**
     * @param string $type    the post type or taxonomy
     * @param string $listed  for a shop: the post type it lists, whose settings give its title and description
     * @param string $url     its address, without a page number
     * @param string $summary the text to share when nobody wrote a description: an excerpt, or a category's description
     * @param bool   $hidden  kept from search engines unless its own fields say otherwise, such as a private post
     * @param bool   $mixed   a list of several categories at once, which has no address of its own
     * @param ?Image $image   the image to share
     * @param ?Image $xImage  an image somebody chose for X only
     */
    public function __construct(
        public Kind $kind,
        public string $type = '',
        public Fields $fields = new Fields(),
        public string $listed = '',
        public string $url = '',
        public Numbering $numbering = new Numbering(),
        public string $summary = '',
        public bool $hidden = false,
        public bool $mixed = false,
        public ?Image $image = null,
        public ?Image $xImage = null,
        public Credits $credits = new Credits(),
    ) {}
}
