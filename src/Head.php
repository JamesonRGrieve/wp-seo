<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** The tags of a page's head, in Yoast's order. WordPress prints the title and the robots tag itself, from Page. */
final readonly class Head
{
    private const VERIFICATION = [
        'ahrefsverify' => 'ahrefs-site-verification',
        'baiduverify' => 'baidu-site-verification',
        'msverify' => 'msvalidate.01',
        'googleverify' => 'google-site-verification',
        'pinterestverify' => 'p:domain_verify',
        'yandexverify' => 'yandex-verification',
    ];

    /** @param string $locale as Facebook writes it, such as en_US */
    public function __construct(
        private Settings $settings,
        private string $siteName,
        private string $locale,
        private string $writtenBy = 'Written by',
        private string $readingTime = 'Est. reading time',
    ) {}

    /**
     * @param string $before the page before this one of a list in the page, for a page that has none itself
     * @param string $after  the one after it
     *
     * @return list<Tag>
     */
    public function tags(Page $page, string $before = '', string $after = ''): array
    {
        $openGraph = $this->settings->flag('opengraph');
        $tags = [Tag::name('description', $page->description)];
        if ($page->kind === Kind::NotFound) {
            $tags = [...$tags, ...($openGraph ? $this->notFound($page) : [])];
        } else {
            $tags = [
                ...$tags,
                ...($page->robots->index ? $this->addresses($page, $before, $after) : []),
                ...($openGraph ? $this->openGraph($page) : []),
                ...$this->author($page, $openGraph),
                ...($this->settings->flag('twitter') ? $this->x($page, $openGraph) : []),
                ...($this->settings->flag('enable_enhanced_slack_sharing') ? $this->labels($page) : []),
                ...($page->kind->isFront() ? $this->verification() : []),
            ];
        }

        return array_values(array_filter($tags, static fn(Tag $tag): bool => $tag->value !== ''));
    }

    /** @return list<Tag> only for a page that search engines may show; only the first is readable in every alphabet, as with Yoast */
    private function addresses(Page $page, string $before, string $after): array
    {
        return [Tag::link('canonical', urldecode($page->canonical)), Tag::link('prev', $page->previous !== '' ? $page->previous : $before), Tag::link('next', $page->next !== '' ? $page->next : $after)];
    }

    /** @return list<Tag> */
    private function notFound(Page $page): array
    {
        return [
            Tag::property('og:locale', $this->locale),
            Tag::property('og:title', $this->socialTitle($page)),
            Tag::property('og:site_name', $this->siteName),
        ];
    }

    /** @return list<Tag> */
    private function openGraph(Page $page): array
    {
        $single = $page->kind->isSingle();
        $image = $page->image ?? new Image('');

        return [
            Tag::property('og:locale', $this->locale),
            Tag::property('og:type', $page->kind->socialType()),
            Tag::property('og:title', $this->socialTitle($page)),
            Tag::property('og:description', $this->socialDescription($page)),
            Tag::property('og:url', urldecode($page->written !== '' && $page->kind !== Kind::PostsPage ? $page->written : $page->url)), // readable, as Yoast prints it
            Tag::property('og:site_name', $this->siteName),
            Tag::property('article:publisher', $single ? $page->credits->publisher : ''),
            Tag::property('article:author', $single ? $page->credits->facebook : ''),
            Tag::property('article:published_time', $single ? $page->credits->published : ''),
            Tag::property('article:modified_time', $single ? $page->credits->modified : ''),
            Tag::property('og:image', $image->url),
            Tag::property('og:image:width', self::size($image->width)),
            Tag::property('og:image:height', self::size($image->height)),
            Tag::property('og:image:type', $image->type),
        ];
    }

    /** @return list<Tag> Yoast prints the author's name as part of its Open Graph tags */
    private function author(Page $page, bool $openGraph): array
    {
        return $openGraph && $page->kind->isSingle() ? [Tag::name('author', $page->credits->author)] : [];
    }

    /** @return list<Tag> X reads the Open Graph tags, so its own are only for what differs */
    private function x(Page $page, bool $openGraph): array
    {
        $title = $openGraph && $this->socialTitle($page) !== '' ? '' : $page->title;
        $description = $openGraph && $this->socialDescription($page) !== '' ? '' : ($page->description !== '' ? $page->description : $page->socialDescription);
        $image = $openGraph && $page->image !== null ? null : $page->image;

        return [
            Tag::name('twitter:card', 'summary_large_image'), // whatever the setting says
            Tag::name('twitter:title', $page->xTitle !== '' ? $page->xTitle : ($page->kind === Kind::Search ? $page->title : $title)),
            Tag::name('twitter:description', $page->xDescription !== '' ? $page->xDescription : $description),
            Tag::name('twitter:image', ($page->xImage ?? $image)->url ?? ''),
            Tag::name('twitter:creator', $page->kind->isSingle() ? self::account($page->credits->creator) : ''),
            Tag::name('twitter:site', self::account($this->settings->text('twitter_site'))),
        ];
    }

    /** @return list<Tag> */
    private function labels(Page $page): array
    {
        if ($page->kind !== Kind::Single) {
            return [];
        }
        $labels = array_filter([$this->writtenBy => $page->credits->author, $this->readingTime => $page->credits->readingTime]);
        $tags = [];
        foreach (array_keys($labels) as $index => $label) {
            $tags[] = Tag::name('twitter:label' . ($index + 1), (string) $label);
            $tags[] = Tag::name('twitter:data' . ($index + 1), $labels[$label]);
        }

        return $tags;
    }

    /** @return list<Tag> */
    private function verification(): array
    {
        return array_map(
            fn(string $setting, string $name): Tag => Tag::name($name, $this->settings->text($setting)),
            array_keys(self::VERIFICATION),
            array_values(self::VERIFICATION),
        );
    }

    private function socialTitle(Page $page): string
    {
        return $page->socialTitle !== '' ? $page->socialTitle : $page->title;
    }

    private function socialDescription(Page $page): string
    {
        return $page->socialDescription !== '' ? $page->socialDescription : $page->description;
    }

    private static function size(int $pixels): string
    {
        return $pixels > 0 ? (string) $pixels : '';
    }

    /** An account may be stored as a name, @name or address. */
    private static function account(string $stored): string
    {
        return preg_match('/[A-Za-z0-9_]{1,25}$/', $stored, $match) === 1 ? '@' . $match[0] : '';
    }
}
