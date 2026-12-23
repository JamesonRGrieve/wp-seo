<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

final readonly class Person
{
    /**
     * @param string       $id    what other pieces call this person by
     * @param string       $url   the page with their posts, unless the site switched those pages off
     * @param list<string> $links their own site and social profiles
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?Image $picture = null,
        public string $description = '',
        public string $pronouns = '',
        public string $url = '',
        public array $links = [],
    ) {}
}
