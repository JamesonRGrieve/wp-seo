<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** What someone filled in for one page in Yoast's fields. An empty text means: nothing filled in. */
final readonly class Fields
{
    /** @param ?bool $index null when the page follows the setting of its type */
    public function __construct(
        public string $title = '',
        public string $description = '',
        public string $canonical = '',
        public string $crumb = '',
        public string $socialTitle = '',
        public string $socialDescription = '',
        public string $socialImage = '',
        public int $socialImageId = 0,
        public string $xTitle = '',
        public string $xDescription = '',
        public string $xImage = '',
        public int $xImageId = 0,
        public ?bool $index = null,
        public bool $follow = true,
        public string $robots = '',
        public string $pageType = '',
        public string $articleType = '',
    ) {}

    /** @param array<array-key, mixed> $meta a post's fields, named without "_yoast_wpseo_" */
    public static function ofPost(array $meta): self
    {
        $texts = self::texts($meta);

        return self::read(
            $texts,
            'metadesc',
            match ($texts['meta-robots-noindex'] ?? '') {
                '1' => false,
                '2' => true,
                default => null,
            },
        );
    }

    /** @param array<array-key, mixed> $meta a term's part of the option wpseo_taxonomy_meta, with its "wpseo_" names */
    public static function ofTerm(array $meta): self
    {
        $named = [];
        foreach (self::texts($meta) as $name => $value) {
            $named[preg_replace('/^wpseo_/', '', (string) $name) ?? ''] = $value;
        }

        return self::read(
            $named,
            'desc',
            match ($named['noindex'] ?? '') {
                'noindex' => false,
                'index' => true,
                default => null,
            },
        );
    }

    public function robots(bool $indexByDefault): Robots
    {
        return Robots::fromStored($this->index ?? $indexByDefault, $this->follow, $this->robots);
    }

    /** @param array<array-key, string> $meta */
    private static function read(array $meta, string $description, ?bool $index): self
    {
        return new self(
            title: $meta['title'] ?? '',
            description: $meta[$description] ?? '',
            canonical: $meta['canonical'] ?? '',
            crumb: $meta['bctitle'] ?? '',
            socialTitle: $meta['opengraph-title'] ?? '',
            socialDescription: $meta['opengraph-description'] ?? '',
            socialImage: $meta['opengraph-image'] ?? '',
            socialImageId: (int) ($meta['opengraph-image-id'] ?? ''),
            xTitle: $meta['twitter-title'] ?? '',
            xDescription: $meta['twitter-description'] ?? '',
            xImage: $meta['twitter-image'] ?? '',
            xImageId: (int) ($meta['twitter-image-id'] ?? ''),
            index: $index,
            follow: ($meta['meta-robots-nofollow'] ?? '') !== '1',
            robots: $meta['meta-robots-adv'] ?? '',
            pageType: $meta['schema_page_type'] ?? '',
            articleType: $meta['schema_article_type'] ?? '',
        );
    }

    /**
     * @param array<array-key, mixed> $meta
     *
     * @return array<array-key, string>
     */
    private static function texts(array $meta): array
    {
        return array_map(strval(...), array_filter($meta, is_scalar(...)));
    }
}
