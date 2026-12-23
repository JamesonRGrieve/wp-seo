<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** Decides what the head of a page says: its own fields first, then the setting for its kind. */
final readonly class Composer
{
    /** @param \Closure(string): ?string $variable the value of a title variable on this page */
    public function __construct(private Settings $settings, private \Closure $variable) {}

    public function page(Subject $subject): Page
    {
        $fields = $subject->fields;
        $title = $this->fill($fields->title !== '' ? $fields->title : $this->settings->title('title-' . self::suffix($subject)));
        $description = $this->fill($fields->description !== '' ? $fields->description : $this->settings->text('metadesc-' . self::suffix($subject)));
        $social = $this->fill($fields->socialDescription);
        $numbering = $subject->numbering;
        $list = $subject->kind !== Kind::Single;
        $address = fn(int $number): string => $number >= 1 && $number <= $numbering->count ? $numbering->address($subject->url, $number, $list) : '';

        return new Page(
            kind: $subject->kind,
            robots: $this->robots($subject),
            title: $title,
            description: $description,
            url: $subject->url,
            canonical: $fields->canonical !== '' ? $fields->canonical : ($address($numbering->number) ?: $subject->url),
            written: $fields->canonical,
            previous: $address($numbering->number - 1),
            next: $address($numbering->number + 1),
            socialTitle: $this->fill($fields->socialTitle),
            socialDescription: $social !== '' || $description !== '' ? $social : $subject->summary,
            image: $subject->image,
            xTitle: $this->fill($fields->xTitle),
            xDescription: $this->fill($fields->xDescription),
            xImage: $subject->xImage,
            credits: $subject->credits,
        );
    }

    private function fill(string $template): string
    {
        return (new Template($template))->fill($this->variable);
    }

    private function robots(Subject $subject): Robots
    {
        if ($subject->mixed) {
            return new Robots(index: false);
        }
        $refused = match ($subject->kind) {
            Kind::Search, Kind::NotFound => true,
            Kind::LatestPosts => false,
            default => $this->settings->flag('noindex-' . self::suffix($subject)),
        };

        return $subject->fields->robots(!$refused && !$subject->hidden);
    }

    /** How Yoast ends the names of the settings for this kind of page. */
    private static function suffix(Subject $subject): string
    {
        return match ($subject->kind) {
            Kind::FrontPage, Kind::PostsPage, Kind::Single => $subject->type,
            Kind::Term => "tax-{$subject->type}",
            Kind::PostTypeArchive => "ptarchive-{$subject->type}",
            Kind::LatestPosts => 'home-wpseo',
            Kind::Author => 'author-wpseo',
            Kind::Date => 'archive-wpseo',
            Kind::Search => 'search-wpseo',
            Kind::NotFound => '404-wpseo',
        };
    }
}
