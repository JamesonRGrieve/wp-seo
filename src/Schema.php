<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/**
 * The structured data of a page: pieces that refer to each other by id, in Yoast's order.
 *
 * @phpstan-type Piece array<string, mixed>
 */
final readonly class Schema
{
    private string $address;
    private Site $site;

    public function __construct(private Facts $facts)
    {
        $this->site = $facts->site;
        $page = $facts->page;
        $this->address = $page->kind === Kind::Search ? '' : ($page->ownUrl ?: $page->canonical); // Yoast gives a search none
    }

    /** @return list<Piece> */
    public function graph(): array
    {
        $entry = $this->facts->entry;
        if ($entry !== null && $entry->locked) {
            return [$this->lockedPage($entry), $this->website(), ...$this->company()];
        }

        return [
            ...($entry !== null && $entry->articleType !== [] ? [$this->article($entry)] : []),
            ...($this->facts->page->kind === Kind::NotFound ? [] : [$this->page()]),
            ...($this->facts->picture !== null ? [$this->image("{$this->address}#primaryimage", $this->facts->picture)] : []),
            ...($this->hasTrail() ? [$this->trail()] : []),
            $this->website(),
            ...$this->company(),
            ...$this->people(),
            ...array_map($this->question(...), $entry->questions ?? []),
            ...array_map($this->howTo(...), $entry->howTos ?? [], array_keys($entry->howTos ?? [])),
        ];
    }

    /** @return Piece */
    private function article(Entry $entry): array
    {
        $author = $this->facts->author;

        return self::filled([
            '@type' => self::one($entry->articleType),
            '@id' => "{$this->address}#article",
            'isPartOf' => self::ref($this->facts->id),
            'author' => $author === null ? null : ['name' => Text::plain($author->name), '@id' => $author->id],
            'headline' => Text::plain($entry->headline),
            'datePublished' => $entry->published,
            'dateModified' => $entry->modified,
            'mainEntityOfPage' => self::ref($this->facts->id),
            'wordCount' => $entry->words,
            'commentCount' => $entry->comments,
            'publisher' => self::ref($this->site->owner()),
            'image' => $this->pictureRef(),
            'thumbnailUrl' => $this->facts->thumbnail,
            'keywords' => $entry->keywords,
            'articleSection' => $entry->sections,
            'inLanguage' => $this->site->language,
            'potentialAction' => $entry->commentable ? [['@type' => 'CommentAction', 'name' => 'Comment', 'target' => ["{$this->address}#respond"]]] : null,
        ]);
    }

    /** @return Piece */
    private function page(): array
    {
        $page = $this->facts->page;
        $entry = $this->facts->entry;
        $types = $this->types();
        $owner = $this->site->owner();
        $author = $entry?->isPost === true && $owner === '' ? $this->facts->author : null;
        $answered = array_map(fn(Question $question): ?array => self::ref("{$this->address}#{$question->id}"), $entry->questions ?? []);

        return self::filled([
            '@type' => self::one($types),
            '@id' => $this->facts->id,
            'url' => $this->address !== '' ? $this->address : $this->facts->id,
            'name' => Text::plain($page->ownTitle),
            'isPartOf' => self::ref("{$this->site->url}#website"),
            'about' => $page->kind->isFront() ? self::ref($owner) : null,
            'primaryImageOfPage' => $this->pictureRef(),
            'image' => $this->pictureRef(),
            'thumbnailUrl' => $this->facts->thumbnail,
            'datePublished' => $entry->published ?? '',
            'dateModified' => $entry->modified ?? '',
            'author' => self::ref($author->id ?? ''),
            'description' => Text::plain($page->ownDescription),
            'breadcrumb' => $this->hasTrail() ? self::ref("{$this->address}#breadcrumb") : null,
            'mainEntity' => $answered,
            'inLanguage' => $this->site->language,
            'potentialAction' => in_array('CollectionPage', $types, true) ? null : [['@type' => 'ReadAction', 'target' => [$this->address]]],
        ]);
    }

    /** @return Piece */
    private function lockedPage(Entry $entry): array
    {
        return self::filled([
            '@type' => 'WebPage',
            '@id' => $this->facts->id,
            'url' => $this->address,
            'name' => Text::plain($this->facts->page->ownTitle),
            'isPartOf' => self::ref("{$this->site->url}#website"),
            'datePublished' => $entry->published,
            'dateModified' => $entry->modified,
            'breadcrumb' => self::ref("{$this->address}#breadcrumb"),
            'inLanguage' => $this->site->language,
        ]);
    }

    /** @return list<string> */
    private function types(): array
    {
        $entry = $this->facts->entry;

        return match ($this->facts->page->kind) {
            Kind::Search => ['CollectionPage', 'SearchResultsPage'],
            Kind::Author => ['ProfilePage'],
            Kind::LatestPosts, Kind::Date, Kind::Term, Kind::PostTypeArchive => ['CollectionPage'],
            default => array_values(array_unique(array_filter([
                'WebPage',
                $entry->pageType ?? '',
                $this->facts->page->kind === Kind::PostsPage ? 'CollectionPage' : '',
                $entry?->questions !== null ? 'FAQPage' : '',
            ], static fn(string $type): bool => $type !== ''))),
        };
    }

    /** A trail of one step says nothing, except on the home page, where Yoast keeps it. */
    private function hasTrail(): bool
    {
        $kind = $this->facts->page->kind;

        return $kind !== Kind::NotFound && ($kind->isFront() || count($this->facts->trail) > 1);
    }

    /** @return Piece */
    private function trail(): array
    {
        $crumbs = array_values(array_filter($this->facts->trail, static fn(Crumb $crumb): bool => $crumb->text !== ''));
        $last = count($crumbs) - 1;

        return [
            '@type' => 'BreadcrumbList',
            '@id' => "{$this->address}#breadcrumb",
            'itemListElement' => array_map(static fn(Crumb $crumb, int $index): array => self::filled([
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => Text::plain($crumb->text),
                'item' => $index < $last ? $crumb->url : '',
            ]), $crumbs, array_keys($crumbs)),
        ];
    }

    /** @return Piece */
    private function website(): array
    {
        return self::filled([
            '@type' => 'WebSite',
            '@id' => "{$this->site->url}#website",
            'url' => $this->site->url,
            'name' => Text::plain($this->site->name),
            'publisher' => self::ref($this->site->owner()),
            'alternateName' => Text::plain($this->site->otherName),
            'potentialAction' => [[
                '@type' => 'SearchAction',
                'target' => ['@type' => 'EntryPoint', 'urlTemplate' => "{$this->site->url}?s={search_term_string}"],
                'query-input' => ['@type' => 'PropertyValueSpecification', 'valueRequired' => true, 'valueName' => 'search_term_string'],
            ]],
            'inLanguage' => $this->site->language,
        ]) + ['description' => $this->site->description];
    }

    /** @return list<Piece> */
    private function company(): array
    {
        $company = $this->site->company;
        if ($company === null) {
            return [];
        }
        $logo = "{$this->site->url}#/schema/logo/image/";

        return [self::filled([
            '@type' => 'Organization',
            '@id' => $this->site->owner(),
            'name' => Text::plain($company->name),
            'alternateName' => $company->otherName,
            'url' => $this->site->url,
            'logo' => $this->image($logo, $company->logo),
            'image' => self::ref($logo),
            'sameAs' => $company->links,
            'mainEntityOfPage' => $this->isProfile() ? self::ref($this->facts->id) : null,
        ])];
    }

    /** @return list<Piece> the site's owner, and the author of this page if that is somebody else */
    private function people(): array
    {
        $owner = $this->site->person;
        $kind = $this->facts->page->kind;
        $author = $kind === Kind::Author || ($this->facts->entry->articleType ?? []) !== [] ? $this->facts->author : null;
        $same = $owner !== null && $owner->id === $author?->id;
        $single = $this->facts->entry !== null;

        return array_values(array_filter([
            $owner === null || $same ? null : $this->person($owner, true, $this->isProfile(), false),
            $author === null ? null : $this->person($owner !== null && $same ? $owner : $author, $same, $kind === Kind::Author || $this->isProfile(), $single),
        ]));
    }

    /**
     * @param bool $owns  the site is theirs, so they stand for an organization too
     * @param bool $main  this page is about them
     * @param bool $links whether to name the page with their posts
     *
     * @return Piece
     */
    private function person(Person $person, bool $owns, bool $main, bool $links): array
    {
        $picture = $person->picture;

        return self::filled([
            '@type' => $owns ? ['Person', 'Organization'] : 'Person',
            '@id' => $person->id,
            'name' => Text::plain($person->name),
            'pronouns' => Text::plain($person->pronouns),
            'image' => $picture === null ? null : $this->image($picture->url, $picture),
            'logo' => $owns ? self::ref($picture->url ?? "{$this->site->url}#/schema/person/image/") : null,
            'description' => Text::plain($person->description),
            'sameAs' => $person->links,
            'mainEntityOfPage' => $main ? self::ref($this->facts->id) : null,
            'url' => $links ? $person->url : '',
        ]);
    }

    /** Somebody chose "profile page" for this post or page, so it is about the site's owner. */
    private function isProfile(): bool
    {
        return $this->facts->entry?->pageType === 'ProfilePage';
    }

    /** @return Piece */
    private function question(Question $question): array
    {
        $address = "{$this->address}#{$question->id}";

        return [
            '@type' => 'Question',
            '@id' => $address,
            'position' => $question->position,
            'url' => $address,
            'name' => $question->question,
            'answerCount' => 1,
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $question->answer, 'inLanguage' => $this->site->language],
            'inLanguage' => $this->site->language,
        ];
    }

    /** @return Piece */
    private function howTo(HowTo $howTo, int $index): array
    {
        $entry = $this->facts->entry ?? new Entry();

        return self::filled([
            '@type' => 'HowTo',
            '@id' => "{$this->address}#howto-" . ($index + 1),
            'name' => Text::plain($entry->headline),
            'mainEntityOfPage' => self::ref($this->facts->id . ($entry->articleType !== [] ? '#article' : '')),
            'totalTime' => $howTo->duration,
            'step' => array_map($this->step(...), $howTo->steps),
            'inLanguage' => $this->site->language,
        ]) + ['description' => $howTo->description];
    }

    /** @return Piece */
    private function step(Step $step): array
    {
        $image = $step->image === null ? null : $this->image("{$this->address}#schema-image-" . md5($step->image->url), $step->image);
        $both = $step->name !== '' && $step->text !== '';

        return self::filled([
            '@type' => 'HowToStep',
            'url' => "{$this->address}#{$step->id}",
            'name' => $both ? $step->name : '',
            'text' => $both ? '' : $step->name . $step->text,
            'itemListElement' => $both ? [['@type' => 'HowToDirection', 'text' => Text::strip(html_entity_decode($step->text))]] : null,
            'image' => $step->name !== '' && !$both ? null : $image,
        ]);
    }

    /** @return Piece */
    private function image(string $id, Image $image): array
    {
        return self::filled([
            '@type' => 'ImageObject',
            'inLanguage' => $this->site->language,
            '@id' => $id,
            'url' => $image->url,
            'contentUrl' => $image->url,
            'width' => $image->width > 0 ? $image->width : null,
            'height' => $image->height > 0 ? $image->height : null,
            'caption' => Text::plain($image->caption),
        ]);
    }

    /** @return ?array{'@id': string} */
    private function pictureRef(): ?array
    {
        return $this->facts->picture === null ? null : self::ref("{$this->address}#primaryimage");
    }

    /** @return ?array{'@id': string} */
    private static function ref(string $id): ?array
    {
        return $id === '' ? null : ['@id' => $id];
    }

    /**
     * @param list<string> $types
     *
     * @return list<string>|string
     */
    private static function one(array $types): array|string
    {
        return count($types) === 1 ? $types[0] : $types;
    }

    /**
     * Without what is unknown. A count of 0 is known.
     *
     * @param Piece $piece
     *
     * @return Piece
     */
    private static function filled(array $piece): array
    {
        return array_filter($piece, static fn(mixed $value): bool => $value !== null && $value !== '' && $value !== []);
    }
}
