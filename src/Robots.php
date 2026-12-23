<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** What search engines may do with a page: the content of its robots tag. */
final readonly class Robots
{
    public function __construct(
        public bool $index = true,
        public bool $follow = true,
        public bool $imageIndex = true,
        public bool $archive = true,
        public bool $snippet = true,
    ) {}

    /** @param string $advanced Yoast's stored list, such as "noarchive,nosnippet" */
    public static function fromStored(bool $index, bool $follow, string $advanced): self
    {
        $refused = explode(',', $advanced);

        return new self(
            $index,
            $follow,
            !in_array('noimageindex', $refused, true),
            !in_array('noarchive', $refused, true),
            !in_array('nosnippet', $refused, true),
        );
    }

    /** The other rules only matter for a page that may be indexed. */
    public function content(): string
    {
        $rules = [$this->index ? 'index' : 'noindex', $this->follow ? 'follow' : 'nofollow'];
        if ($this->index) {
            $rules[] = $this->imageIndex ? 'max-image-preview:large' : 'max-image-preview:none';
            $rules[] = $this->snippet ? 'max-snippet:-1' : null;
            $rules[] = 'max-video-preview:-1';
            $rules[] = $this->imageIndex ? null : 'noimageindex';
            $rules[] = $this->archive ? null : 'noarchive';
            $rules[] = $this->snippet ? null : 'nosnippet';
        }

        return implode(', ', array_filter($rules, is_string(...)));
    }
}
