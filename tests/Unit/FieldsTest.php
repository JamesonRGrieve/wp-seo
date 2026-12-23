<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WpSeo\Fields;

final class FieldsTest extends TestCase
{
    public function testAPostsFields(): void
    {
        $fields = Fields::ofPost([
            'title' => 'Written title %%sep%% %%sitename%%', 'metadesc' => 'Written.', 'canonical' => 'https://example.com/original/', 'bctitle' => 'Short',
            'opengraph-title' => 'OG', 'opengraph-description' => 'OG text', 'opengraph-image' => 'https://example.com/a.png', 'opengraph-image-id' => '7',
            'twitter-title' => 'X', 'twitter-description' => 'X text', 'twitter-image' => 'https://example.com/b.png', 'twitter-image-id' => '8',
            'schema_page_type' => 'AboutPage', 'schema_article_type' => 'BlogPosting',
        ]);

        self::assertEquals(new Fields(
            'Written title %%sep%% %%sitename%%',
            'Written.',
            'https://example.com/original/',
            'Short',
            'OG',
            'OG text',
            'https://example.com/a.png',
            7,
            'X',
            'X text',
            'https://example.com/b.png',
            8,
            pageType: 'AboutPage',
            articleType: 'BlogPosting',
        ), $fields);
    }

    public function testATermsFields(): void
    {
        $fields = Fields::ofTerm(['wpseo_title' => 'Beans, written', 'wpseo_desc' => 'A written category description.', 'wpseo_opengraph-image-id' => 7, 'wpseo_noindex' => 'index']);

        self::assertEquals(new Fields('Beans, written', 'A written category description.', socialImageId: 7, index: true), $fields);
    }

    public function testNothingFilledIn(): void
    {
        self::assertEquals(new Fields(), Fields::ofPost([]));
        self::assertEquals(new Fields(), Fields::ofTerm(['wpseo_title' => '', 'wpseo_noindex' => 'default', 'wpseo_desc' => ['damaged']]));
    }

    /** @return iterable<string, array{array<string, string>, bool, non-empty-string}> stored fields, the type's setting, the tag's start */
    public static function robots(): iterable
    {
        yield 'follows a type that is shown' => [['meta-robots-noindex' => '0'], true, 'index, follow'];
        yield 'follows a type that is kept out' => [[], false, 'noindex, follow'];
        yield 'kept out itself' => [['meta-robots-noindex' => '1', 'meta-robots-nofollow' => '1'], true, 'noindex, nofollow'];
        yield 'shown itself' => [['meta-robots-noindex' => '2'], false, 'index, follow'];
    }

    /**
     * @param array<string, string> $meta
     * @param non-empty-string      $expected
     */
    #[DataProvider('robots')]
    public function testRobots(array $meta, bool $indexByDefault, string $expected): void
    {
        self::assertStringStartsWith($expected, Fields::ofPost($meta)->robots($indexByDefault)->content());
    }

    public function testTermsKeptOut(): void
    {
        self::assertSame('noindex, follow', Fields::ofTerm(['wpseo_noindex' => 'noindex'])->robots(true)->content());
    }
}
