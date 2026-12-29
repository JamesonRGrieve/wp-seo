<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Settings;
use WpSeo\SitemapEntry;
use WpSeo\Stored;

/** The pages of the people who write. */
final readonly class AuthorSitemap implements SitemapSource
{
    public function __construct(private Settings $settings, private int $size) {}

    #[\Override]
    public function index(): array
    {
        $maps = [];
        foreach ($this->chunks() as $index => $users) {
            $maps[] = new SitemapEntry(Sitemaps::address('author', $index + 1), self::modified($users[0]));
        }

        return $maps;
    }

    #[\Override]
    public function page(string $name, int $number): ?array
    {
        $users = $name === 'author' ? $this->chunks()[$number - 1] ?? null : null;

        return $users === null ? null : array_map(static fn(int $user): SitemapEntry => new SitemapEntry(get_author_posts_url($user), self::modified($user)), $users);
    }

    /** @return list<non-empty-list<int>> the ids of the users in each sitemap, the last changed first */
    private function chunks(): array
    {
        if ($this->settings->flag('disable-author') || $this->settings->flag('noindex-author-wpseo')) {
            return [];
        }
        $who = $this->settings->flag('noindex-author-noposts-wpseo')
            ? ['fields' => 'ID', 'orderby' => 'ID', 'has_published_posts' => ['post']]
            : ['fields' => 'ID', 'orderby' => 'ID', 'capability' => ['edit_posts']];
        $found = array_values(array_map(Stored::number(...), Stored::list(get_users($who))));
        update_meta_cache('user', $found);
        $users = array_values(array_filter($found, static fn(int $user): bool => get_user_meta($user, 'wpseo_noindex_author', true) !== 'on'));
        usort($users, static fn(int $one, int $other): int => self::updated($other) <=> self::updated($one));

        return array_chunk($users, max(1, $this->size));
    }

    /** Yoast noted when a profile was last changed. */
    private static function updated(int $user): int
    {
        return Stored::number(get_user_meta($user, '_yoast_wpseo_profile_updated', true));
    }

    private static function modified(int $user): string
    {
        $updated = self::updated($user);

        return $updated > 0 ? gmdate(DATE_W3C, $updated) : '';
    }
}
