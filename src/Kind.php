<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** The kinds of page Yoast tells apart. */
enum Kind
{
    case FrontPage; // a page chosen as the front page
    case LatestPosts; // the front page when it lists the posts
    case PostsPage; // the page chosen to list the posts
    case Single;
    case Term;
    case PostTypeArchive;
    case Author;
    case Date;
    case Search;
    case NotFound;

    public function isFront(): bool
    {
        return $this === self::FrontPage || $this === self::LatestPosts;
    }

    /** One post or page, so its author, dates and publisher are named. */
    public function isSingle(): bool
    {
        return $this === self::FrontPage || $this === self::Single;
    }

    public function socialType(): string
    {
        return match ($this) {
            self::Single, self::PostsPage, self::Term, self::Search => 'article',
            self::Author => 'profile',
            default => 'website',
        };
    }
}
