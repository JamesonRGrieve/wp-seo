<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use WpSeo\Entry;
use WpSeo\Facts;
use WpSeo\Image;
use WpSeo\Kind;
use WpSeo\Page;
use WpSeo\Settings;
use WpSeo\Wp\Known;
use WpSeo\Wp\Shown;

final class KnownTest extends WordPressTestCase
{
    private const UPLOADS = 'https://example.com/wp-content/uploads/2026/01/';

    protected function tearDown(): void
    {
        delete_option('site_logo');
        wp_update_user(['ID' => 1, 'user_url' => '', 'description' => '']);
        delete_user_meta(1, 'twitter');
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $settings
     */
    private static function facts(array $query, array $settings = []): Facts
    {
        $shown = Shown::by(self::visit($query));

        return (new Known(new Settings($settings), $shown))->facts(new Page($shown->kind, url: 'https://example.com/x/'));
    }

    public function testAPost(): void
    {
        $tag = self::term('Paper filters', 'post_tag');
        $post = self::post(['post_content' => 'Four more words here', 'tags_input' => [$tag->name], 'meta_input' => ['_yoast_wpseo_schema_page_type' => 'AboutPage', '_yoast_wpseo_schema_article_type' => 'BlogPosting']]);
        $facts = self::facts(['p' => $post->ID]);

        self::assertEquals(
            new Entry('A plain post', '2026-01-15T10:00:00+00:00', $facts->entry->modified ?? '', true, false, 'AboutPage', ['Article', 'BlogPosting'], 7, 0, true, ['Paper filters']),
            $facts->entry,
        );
        self::assertSame(['https://example.com/x/', '', null, 2], [$facts->id, $facts->thumbnail, $facts->picture, count($facts->trail)]);
    }

    public function testAPageIsNoArticle(): void
    {
        $page = self::post(['post_type' => 'page', 'post_title' => '', 'post_content' => 'Words.']);
        $entry = self::facts(['page_id' => $page->ID])->entry;

        self::assertSame(['No title', [], 'WebPage', false, false], [$entry?->headline, $entry?->articleType, $entry?->pageType, $entry?->locked, $entry?->isPost]);
    }

    public function testBehindAPassword(): void
    {
        self::assertTrue(self::facts(['p' => self::post(['post_password' => 'secret'])->ID])->entry?->locked);
    }

    public function testBlocks(): void
    {
        $question = '<!-- wp:yoast/faq-block {"questions":[{"id":"q1","jsonQuestion":"Fresh?","jsonAnswer":"Weekly."}]} /-->';
        $steps = '<!-- wp:yoast/how-to-block {"steps":[{"id":"s1","jsonName":"Pour","images":[{"type":"img","props":{"src":"https://elsewhere.example/pour.png"}}]}]} /-->';
        $post = self::post(['post_content' => "<!-- wp:group -->{$question}<!-- /wp:group -->{$question}{$steps}"]);
        $entry = self::facts(['p' => $post->ID])->entry;

        self::assertSame([2, 'https://elsewhere.example/pour.png'], [count($entry->questions ?? []), $entry?->howTos[0]->steps[0]->image?->url]);
    }

    public function testTheLastStepYoastLosesOnAPostInParts(): void
    {
        $post = self::post(['post_content' => 'One<!--nextpage-->Two']);

        self::assertCount(1, self::facts(['p' => $post->ID])->trail);
        self::assertCount(2, self::facts(['p' => $post->ID, 'page' => 2])->trail);
        self::assertCount(1, self::facts(['page_id' => self::post(['post_type' => 'page'])->ID, 'paged' => 2])->trail);
        $_GET = ['query-3-page' => '2'];
        $facts = self::facts(['p' => $post->ID]);
        $_GET = [];
        self::assertCount(2, $facts->trail);
    }

    public function testTheSecondPageOfTheShop(): void
    {
        register_post_type('product', ['public' => true, 'has_archive' => 'shop']);
        update_option('woocommerce_shop_page_id', self::post(['post_type' => 'page', 'post_title' => 'Shop'])->ID);

        self::assertCount(2, self::facts(['post_type' => 'product'])->trail);
        self::assertCount(1, self::facts(['post_type' => 'product', 'paged' => 2])->trail);
        unregister_post_type('product');
    }

    public function testTheMainImage(): void
    {
        $wide = self::picture();
        update_post_meta($wide, '_wp_attachment_image_alt', 'Picture of wide');
        $post = self::post(['post_content' => '<img src="' . self::UPLOADS . 'wide-300x200.png">']);
        $whole = new Image(self::UPLOADS . 'wide.png', 1600, 900, caption: 'Picture of wide');

        $facts = self::facts(['p' => $post->ID]);
        self::assertEquals([self::UPLOADS . 'wide-300x200.png', $whole], [$facts->thumbnail, $facts->picture]);
        self::assertSame('', self::facts(['author' => 1])->thumbnail, 'a list looks at featured images only');
        self::assertSame('', self::facts(['name' => 'no-such-page'])->thumbnail);
        set_post_thumbnail($post, $wide);
        self::assertSame(self::UPLOADS . 'wide.png', self::facts(['author' => 1])->thumbnail);
        self::assertSame('', self::facts([])->thumbnail, 'the latest posts have no image of their own');
        self::assertEquals(new Image('https://elsewhere.example/x.png'), self::facts(['p' => self::post(['post_content' => '<img src="https://elsewhere.example/x.png">'])->ID])->picture);
    }

    public function testACompany(): void
    {
        self::assertNull(self::facts([], ['company_name' => 'Roastery Ltd'])->site->company, 'without a logo');
        update_option('site_logo', self::picture('logo'));
        $company = self::facts([])->site->company;
        self::assertSame(['Sample Roastery', self::UPLOADS . 'logo.png', 'Sample Roastery', []], [$company?->name, $company?->logo->url, $company?->logo->caption, $company?->links]);

        $company = self::facts([], [
            'company_name' => 'Roastery Ltd',
            'company_logo_id' => self::picture('chosen'),
            'facebook_site' => 'https://www.facebook.com/caf%C3%A9',
            'twitter_site' => 'example',
            'other_social_urls' => ['https://www.instagram.com/example/', ''],
        ])->site->company;
        self::assertSame(
            ['Roastery Ltd', self::UPLOADS . 'chosen.png', ['https://www.facebook.com/café', 'https://x.com/example', 'https://www.instagram.com/example/']],
            [$company?->name, $company?->logo->url, $company?->links],
        );
    }

    public function testAPerson(): void
    {
        wp_update_user(['ID' => 1, 'display_name' => 'Morgan Demo', 'user_url' => 'https://morgan.example', 'description' => 'Roasts.']);
        update_user_meta(1, 'twitter', 'morgan');
        $settings = ['company_or_person' => 'person', 'company_or_person_user_id' => 1, 'disable-author' => true];
        $person = self::facts([], $settings)->site->person;

        self::assertSame('https://example.com/#/schema/person/' . wp_hash('morgan1'), $person?->id);
        self::assertSame(['Morgan Demo', 'Roasts.', '', ['https://morgan.example', 'https://x.com/morgan']], [$person->name, $person->description, $person->url, $person->links]);
        self::assertStringStartsWith('https://secure.gravatar.com/avatar/', $person->picture->url ?? '');
        update_option('site_logo', self::picture('logo'));
        self::assertSame(self::UPLOADS . 'logo.png', self::facts([], $settings)->site->person?->picture?->url);
        self::assertNull(self::facts([], ['company_or_person' => 'person'])->site->person);
    }

    public function testASearch(): void
    {
        $facts = self::facts(['s' => 'dark roast'], ['website_name' => 'Roastery']);

        self::assertSame([Kind::Search, 'https://example.com/?s=dark%20roast', 'Roastery', null], [$facts->page->kind, $facts->id, $facts->site->name, $facts->entry]);
    }
}
