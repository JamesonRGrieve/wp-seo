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
        $suffix = self::suffix($subject);
        $title = $this->title($fields, $suffix);
        $description = $this->description($fields, $suffix);
        // Yoast shares a shop with the title of a page, not with the one it gives the shop itself.
        $socialTitle = $this->fill($fields->socialTitle) ?: ($subject->listed !== '' ? $title : '');
        $social = $this->fill($fields->socialDescription) ?: ($subject->listed !== '' ? $description : '');
        $numbering = $subject->numbering;
        $address = fn(int $number): string => $numbering->has($number) ? $numbering->address($subject->url, $number) : '';

        return new Page(
            kind: $subject->kind,
            robots: $this->robots($subject),
            title: $subject->listed !== '' ? $this->title($fields, $subject->listed) : $title,
            description: $subject->listed !== '' ? $this->description($fields, $subject->listed) : $description,
            url: $subject->url,
            canonical: $fields->canonical !== '' ? $fields->canonical : ($address($numbering->current()) ?: $subject->url),
            written: $fields->canonical,
            previous: $address($numbering->current() - 1),
            next: $address($numbering->current() + 1),
            socialTitle: $socialTitle,
            socialDescription: $social !== '' || $this->describes($fields, $suffix) ? $social : $subject->summary,
            image: $subject->image,
            xTitle: $this->fill($fields->xTitle),
            xDescription: $this->fill($fields->xDescription),
            xImage: $subject->xImage,
            credits: $subject->credits,
            ownTitle: $title,
            ownDescription: $description,
            ownUrl: $subject->listed !== '' ? ($fields->canonical ?: $subject->url) : '',
        );
    }

    private function title(Fields $fields, string $suffix): string
    {
        return $this->fill($fields->title !== '' ? $fields->title : $this->settings->title("title-{$suffix}"));
    }

    private function description(Fields $fields, string $suffix): string
    {
        return $this->fill($fields->description !== '' ? $fields->description : $this->settings->text("metadesc-{$suffix}"));
    }

    /** A description that comes out empty still counts as one: behind a password, Yoast shares no excerpt in its place. */
    private function describes(Fields $fields, string $suffix): bool
    {
        return $fields->description !== '' || $this->settings->text("metadesc-{$suffix}") !== '';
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
