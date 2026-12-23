<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use WpSeo\Fields;
use WpSeo\Image;
use WpSeo\Settings;
use WpSeo\Wp\Images;

final class ImagesTest extends WordPressTestCase
{
    private const UPLOADS = 'https://example.com/wp-content/uploads/2026/01/';

    protected function tearDown(): void
    {
        remove_all_filters('pre_wp_filesize');
    }

    /** @param array<string, scalar> $settings */
    private static function images(array $settings = []): Images
    {
        return new Images(new Settings($settings));
    }

    private static function wide(string $name = 'wide'): Image
    {
        return new Image(self::UPLOADS . "{$name}.png", 1600, 900, 'image/png');
    }

    public function testTheOrderForAPost(): void
    {
        $chosen = self::picture('chosen');
        $featured = self::picture('featured');
        $post = self::post(['post_content' => '<p>Text</p><img alt=""><img src="/relative.png"><img src="https://elsewhere.example/in-text.png">']);
        $images = self::images(['og_default_image_id' => self::picture('default')]);

        self::assertEquals(new Image('https://elsewhere.example/in-text.png'), $images->ofPost($post, new Fields()));
        set_post_thumbnail($post, $featured);
        self::assertEquals(self::wide('featured'), $images->ofPost($post, new Fields()));
        self::assertEquals(new Image('https://elsewhere.example/chosen.png'), $images->ofPost($post, new Fields(socialImage: 'https://elsewhere.example/chosen.png')));
        self::assertEquals(self::wide('chosen'), $images->ofPost($post, new Fields(socialImageId: $chosen)));
        self::assertEquals(self::wide('default'), $images->ofPost(self::post(), new Fields()));
    }

    public function testAGallery(): void
    {
        $picture = self::picture();

        self::assertEquals(self::wide(), self::images()->ofPost(self::post(['post_content' => "[gallery ids=\"{$picture}\" size=\"full\"]"]), new Fields()));
        self::assertNull(self::images()->ofPost(self::post(['post_content' => '[gallery ids="999999"]']), new Fields()));
    }

    public function testBehindAPasswordNoImageIsShared(): void
    {
        self::assertNull(self::images(['og_default_image' => 'https://example.com/default.png'])->ofPost(self::post(['post_password' => 'secret']), new Fields()));
    }

    public function testATerm(): void
    {
        $term = self::term('Beans', description: '');
        $images = self::images(['og_default_image' => 'https://elsewhere.example/default.png']);

        self::assertEquals(new Image('https://elsewhere.example/default.png'), $images->ofTerm($term, new Fields()));
        self::assertEquals(self::wide(), $images->ofTerm($term, new Fields(socialImageId: self::picture())));
    }

    public function testAnAuthorsPicture(): void
    {
        self::assertStringStartsWith('https://secure.gravatar.com/avatar/', self::images()->ofAuthor(1)->url ?? '');
        add_filter('get_avatar_url', '__return_false');
        self::assertNull(self::images()->ofAuthor(1));
        remove_filter('get_avatar_url', '__return_false');
    }

    public function testAnUploadTooHeavyToShareIsSharedSmaller(): void
    {
        $picture = self::picture();
        add_filter('pre_wp_filesize', static fn(mixed $size, string $path): int => str_ends_with($path, '/wide.png') ? 3_000_000 : 1000, 10, 2);
        self::assertEquals(new Image(self::UPLOADS . 'wide-1024x576.png', 1024, 576, 'image/png'), self::images(['og_default_image_id' => $picture])->fallback());

        remove_all_filters('pre_wp_filesize');
        add_filter('pre_wp_filesize', static fn(): int => 3_000_000);
        self::assertNull(self::images(['og_default_image_id' => $picture])->fallback());
    }

    public function testForX(): void
    {
        self::assertNull(Images::forX(new Fields()));
        self::assertEquals(new Image('https://example.com/x.png'), Images::forX(new Fields(xImage: 'https://example.com/x.png')));
        self::assertEquals(new Image(self::UPLOADS . 'wide.png'), Images::forX(new Fields(xImageId: self::picture())));
    }
}
