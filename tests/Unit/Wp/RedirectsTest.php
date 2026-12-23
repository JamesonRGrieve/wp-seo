<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use WpSeo\Settings;
use WpSeo\Wp\Redirects;

final class RedirectsTest extends WordPressTestCase
{
    protected function tearDown(): void
    {
        remove_all_filters('wp_redirect');
        $_GET = [];
        $_SERVER['REQUEST_URI'] = '/';
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $settings
     */
    private static function target(array $query, array $settings = [], string $asked = '/'): ?string
    {
        $target = null;
        remove_all_filters('wp_redirect');
        remove_all_actions('template_redirect');
        add_filter('wp_redirect', static function (string $address) use (&$target): bool {
            $target = $address;

            return false; // so that the visit goes on
        });
        $_SERVER['REQUEST_URI'] = $asked;
        parse_str((string) wp_parse_url($asked, PHP_URL_QUERY), $_GET);
        (new Redirects(new Settings($settings)))->register();
        self::visit($query);
        do_action('template_redirect');

        return $target;
    }

    public function testAnUploadLeadsToItsFile(): void
    {
        $wide = self::picture();

        self::assertSame('https://example.com/wp-content/uploads/2026/01/wide.png', self::target(['attachment_id' => $wide]));
        self::assertNull(self::target(['attachment_id' => $wide], ['disable-attachment' => false]));
    }

    public function testListsThatAreSwitchedOffLeadHome(): void
    {
        $post = self::post();
        set_post_format($post, 'gallery');
        foreach (['disable-date' => ['year' => 2026], 'disable-author' => ['author' => 1], 'disable-post_format' => ['post_format' => 'post-format-gallery']] as $setting => $query) {
            self::assertNull(self::target($query), $setting);
            self::assertSame('https://example.com/', self::target($query, [$setting => true]), $setting);
        }
    }

    public function testAPageThatMoved(): void
    {
        $post = self::post(['meta_input' => ['_yoast_wpseo_redirect' => 'https://elsewhere.example/new/']]);

        self::assertSame('https://elsewhere.example/new/', self::target(['p' => $post->ID]));
        self::assertNull(self::target(['p' => self::post()->ID]));
    }

    public function testAddressesWithLeftovers(): void
    {
        $post = self::post();

        self::assertSame('https://example.com/a-plain-post/?x=1#comment-7', self::target(['p' => $post->ID], [], '/a-plain-post/?replytocom=7&x=1'));
        self::assertNull(self::target([], [], '/?replytocom=7'));
        self::assertSame('https://example.com/journal/', self::target([], [], '/journal/?cat=-1'));
    }
}
