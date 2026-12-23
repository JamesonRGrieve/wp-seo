<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** The words in Yoast's default settings. src/Wp/ passes the translated ones; %s and %1$s stand for a variable. */
final readonly class Phrases
{
    public function __construct(
        public string $author = '%1$s, Author at %2$s',
        public string $search = 'You searched for %s',
        public string $notFound = 'Page not found',
        public string $archive = '%s Archive',
        public string $archives = '%s Archives',
        public string $feedCredit = 'The post %1$s appeared first on %2$s.',
        public string $crumbHome = 'Home',
        public string $crumbNotFound = 'Error 404: Page not found',
        public string $crumbArchive = 'Archives for',
        public string $crumbSearch = 'You searched for',
    ) {}
}
