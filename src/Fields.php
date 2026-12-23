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
        return self::read(
            $meta,
            'metadesc',
            match (self::text($meta, 'meta-robots-noindex')) {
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
        foreach ($meta as $name => $value) {
            $named[preg_replace('/^wpseo_/', '', (string) $name) ?? ''] = $value;
        }

        return self::read(
            $named,
            'desc',
            match (self::text($named, 'noindex')) {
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

    /** @param array<array-key, mixed> $meta */
    private static function read(array $meta, string $description, ?bool $index): self
    {
        return new self(
            title: self::text($meta, 'title'),
            description: self::text($meta, $description),
            canonical: self::text($meta, 'canonical'),
            crumb: self::text($meta, 'bctitle'),
            socialTitle: self::text($meta, 'opengraph-title'),
            socialDescription: self::text($meta, 'opengraph-description'),
            socialImage: self::text($meta, 'opengraph-image'),
            socialImageId: (int) self::text($meta, 'opengraph-image-id'),
            xTitle: self::text($meta, 'twitter-title'),
            xDescription: self::text($meta, 'twitter-description'),
            xImage: self::text($meta, 'twitter-image'),
            xImageId: (int) self::text($meta, 'twitter-image-id'),
            index: $index,
            follow: self::text($meta, 'meta-robots-nofollow') !== '1',
            robots: self::text($meta, 'meta-robots-adv'),
            pageType: self::text($meta, 'schema_page_type'),
            articleType: self::text($meta, 'schema_article_type'),
        );
    }

    /** @param array<array-key, mixed> $meta */
    private static function text(array $meta, string $name): string
    {
        $value = $meta[$name] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }
}
