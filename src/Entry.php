<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** What structured data says about one post or page. */
final readonly class Entry
{
    private const ARTICLES = [
        'Article', 'BlogPosting', 'SocialMediaPosting', 'NewsArticle', 'AdvertiserContentArticle', 'SatiricalArticle', 'ScholarlyArticle',
        'TechArticle', 'Report', 'None',
    ];

    /**
     * @param bool            $isPost      a post names its author on the page itself
     * @param bool            $locked      behind a password, so it says little
     * @param string          $pageType    such as AboutPage
     * @param list<string>    $articleType empty when it isn't an article
     * @param string          $modified    only when later than $published
     * @param ?int            $comments    null when comments are closed
     * @param bool            $commentable whether visitors can add one
     * @param list<string>    $keywords
     * @param list<string>    $sections
     * @param ?list<Question> $questions   null without an FAQ block
     * @param list<HowTo>     $howTos
     */
    public function __construct(
        public string $headline = '',
        public string $published = '',
        public string $modified = '',
        public bool $isPost = false,
        public bool $locked = false,
        public string $pageType = '',
        public array $articleType = [],
        public int $words = 0,
        public ?int $comments = null,
        public bool $commentable = false,
        public array $keywords = [],
        public array $sections = [],
        public ?array $questions = null,
        public array $howTos = [],
    ) {}

    /**
     * @param string $chosen  for this post, or else for its type
     * @param string $default for its type, when what was chosen doesn't exist
     *
     * @return list<string> a kind of article that doesn't say so in its name gets "Article" as well
     */
    public static function articleType(string $chosen, string $default): array
    {
        $type = in_array($chosen, self::ARTICLES, true) ? $chosen : $default;

        return match (true) {
            $type === 'None' => [],
            str_contains($type, 'Article') => [$type],
            default => ['Article', $type],
        };
    }
}
