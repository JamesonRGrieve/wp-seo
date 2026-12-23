<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Company;
use WpSeo\Entry;
use WpSeo\Facts;
use WpSeo\HowTo;
use WpSeo\Image;
use WpSeo\Kind;
use WpSeo\Page;
use WpSeo\Person;
use WpSeo\Question;
use WpSeo\Settings;
use WpSeo\Site;
use WpSeo\Stored;
use WpSeo\Text;

/** Collects what the structured data of the page being shown is made of. */
final readonly class Known
{
    private const PROFILES = ['facebook', 'instagram', 'linkedin', 'pinterest', 'twitter', 'myspace', 'youtube', 'soundcloud', 'tumblr', 'wikipedia'];

    private Images $images;

    public function __construct(private Settings $settings, private Shown $shown)
    {
        $this->images = new Images($settings);
    }

    public function facts(Page $page): Facts
    {
        $crumbs = (new Trail($this->settings, $this->shown))->crumbs();
        $post = $this->shown->post;
        $address = $this->images->main($this->shown);

        return new Facts(
            $page,
            $this->site(),
            $this->shown->kind === Kind::Search ? home_url('/') . '?s=' . rawurlencode(get_search_query()) : $page->url,
            $this->losesItsLastStep() ? array_slice($crumbs, 0, -1) : $crumbs,
            $post === null ? null : $this->entry($post),
            $this->person($this->shown->author),
            $address === '' ? null : Images::whole($address),
            $address,
        );
    }

    /** Yoast takes the last step for a page number here, even where there is none, as in an address that ends in /page/2/. */
    private function losesItsLastStep(): bool
    {
        $numbering = $this->shown->numbering;

        if ($this->shown->shop) {
            return $numbering->number > 1;
        }

        return $this->shown->kind === Kind::Single && $numbering->current() === 1 && ($numbering->count > 1 || $this->shown->query->is_paged());
    }

    private function site(): Site
    {
        $name = $this->settings->text('website_name') ?: get_bloginfo('name');
        $owner = $this->settings->text('company_or_person');

        return new Site(
            home_url('/'),
            $name,
            get_bloginfo('description'),
            get_bloginfo('language'),
            $this->settings->text('alternate_website_name'),
            $owner === 'company' ? $this->company($name) : null,
            $owner === 'person' ? $this->owner() : null,
        );
    }

    /** A company without a logo isn't named. */
    private function company(string $siteName): ?Company
    {
        $logo = $this->images->logo('company_logo');
        if ($logo === null) {
            return null;
        }
        $name = $this->settings->text('company_name') ?: $siteName;
        $x = $this->settings->text('twitter_site');

        return new Company($name, $logo->captioned($name), $this->settings->text('company_alternate_name'), self::links([
            urldecode($this->settings->text('facebook_site')),
            $x === '' ? '' : "https://x.com/{$x}",
            ...array_map(urldecode(...), $this->settings->texts('other_social_urls')),
        ]));
    }

    private function owner(): ?Person
    {
        return $this->person($this->settings->id('company_or_person_user_id'), $this->images->logo('person_logo'));
    }

    private function person(int $id, ?Image $picture = null): ?Person
    {
        $user = get_userdata($id);
        if ($user === false) {
            return null;
        }
        $avatar = (bool) get_option('show_avatars') ? get_avatar_url($user->user_email) : false;
        $links = array_map(static function (string $profile) use ($id): string {
            $link = get_the_author_meta($profile, $id);

            return $profile === 'twitter' && $link !== '' ? "https://x.com/{$link}" : $link;
        }, self::PROFILES);

        return new Person(
            home_url('/') . '#/schema/person/' . Stored::text(wp_hash($user->user_login . $id)),
            $user->display_name,
            ($picture ?? (is_string($avatar) ? new Image($avatar) : null))?->captioned($user->display_name),
            get_the_author_meta('description', $id),
            get_the_author_meta('wpseo_pronouns', $id),
            $this->settings->flag('disable-author') ? '' : get_author_posts_url($id),
            self::links([$user->user_url, ...$links]),
        );
    }

    private function entry(\WP_Post $post): Entry
    {
        $fields = CurrentPage::fields($post);
        $default = "schema-article-type-{$post->post_type}";
        $title = get_the_title($post);
        $blocks = parse_blocks($post->post_content);
        $questions = self::blocks($blocks, 'yoast/faq-block');
        $picture = static fn(string $address): Image => Images::whole($address);

        return new Entry(
            $title !== '' ? $title : __('No title', 'wp-seo'),
            CurrentPage::moment($post->post_date_gmt),
            $post->post_modified_gmt > $post->post_date_gmt ? CurrentPage::moment($post->post_modified_gmt) : '',
            $post->post_type === 'post',
            post_password_required($post),
            $fields->pageType ?: $this->settings->text("schema-page-type-{$post->post_type}"),
            post_type_supports($post->post_type, 'author') ? Entry::articleType($fields->articleType ?: $this->settings->text($default), $post->post_type === 'post' ? 'Article' : 'None') : [],
            Text::words($post->post_title, $post->post_content),
            $post->comment_status === 'open' ? (int) $post->comment_count : null,
            $post->comment_status === 'open' && post_type_supports($post->post_type, 'comments'),
            self::names($post, 'post_tag'),
            self::names($post, 'category'),
            $questions === [] ? null : Question::ofBlocks($questions),
            array_map(static fn(array $block): HowTo => HowTo::ofBlock($block, $picture), self::blocks($blocks, 'yoast/how-to-block')),
        );
    }

    /**
     * @param array<array-key, mixed> $parsed
     *
     * @return list<array<array-key, mixed>> the attributes of each block with this name, inside other blocks too
     */
    private static function blocks(array $parsed, string $name): array
    {
        $found = [];
        foreach (array_map(Stored::list(...), $parsed) as $block) {
            if (($block['blockName'] ?? null) === $name) {
                $found[] = Stored::list($block['attrs'] ?? null);
            }
            $found = [...$found, ...self::blocks(Stored::list($block['innerBlocks'] ?? null), $name)];
        }

        return $found;
    }

    /** @return list<string> without the category WordPress gives a post that has none */
    private static function names(\WP_Post $post, string $taxonomy): array
    {
        $terms = get_the_terms($post, $taxonomy);
        $names = is_array($terms) ? array_column($terms, 'name') : [];

        return array_values(array_diff($names, [__('Uncategorized')]));
    }

    /**
     * @param list<string> $links
     *
     * @return list<string>
     */
    private static function links(array $links): array
    {
        return array_values(array_unique(array_filter($links, static fn(string $link): bool => $link !== '')));
    }
}
