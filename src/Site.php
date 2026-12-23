<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** What structured data says about the whole site. It belongs to a company, to a person, or to nobody in particular. */
final readonly class Site
{
    /** @param string $url the home page, ending in a slash */
    public function __construct(
        public string $url,
        public string $name,
        public string $description = '',
        public string $language = 'en-US',
        public string $otherName = '',
        public ?Company $company = null,
        public ?Person $person = null,
    ) {}

    /** The id of the owner; an empty text for nobody. */
    public function owner(): string
    {
        return $this->company !== null ? "{$this->url}#organization" : ($this->person->id ?? '');
    }
}
