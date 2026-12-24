<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit\Wp;

use PHPUnit\Framework\Attributes\DataProvider;
use WpSeo\Numbering;
use WpSeo\Wp\Variables;

final class VariablesTest extends WordPressTestCase
{
    private static function of(?\WP_Post $post = null, ?\WP_Term $term = null, int $author = 0, int $number = 1, int $count = 1): Variables
    {
        return new Variables('|', new Numbering($number, $count), 'Page %1$d of %2$d', $post, $term, $author);
    }

    public function testAPost(): void
    {
        update_option('date_format', 'F j, Y');
        $parent = self::post(['post_type' => 'page', 'post_title' => 'About us']);
        $beans = self::term('Beans', description: 'All <b>beans</b>.');
        $light = self::term('Light roast');
        $post = self::post([
            'post_parent' => $parent->ID, 'post_content' => '<p>Read [gallery]this.</p>', 'post_category' => [$beans->term_id, $light->term_id], 'tags_input' => ['filter'],
            'meta_input' => ['_yoast_wpseo_focuskw' => 'coffee', '_yoast_wpseo_primary_category' => (string) $light->term_id, 'origin' => 'Peru', 'list' => ['a']],
        ]);
        self::visit(['p' => $post->ID]);
        $variables = self::of($post);
        $expected = [
            'title' => 'A plain post', 'id' => (string) $post->ID, 'permalink' => 'https://example.com/a-plain-post/', 'excerpt' => 'Read this.', 'excerpt_only' => null,
            'caption' => null, 'post_content' => 'Read this.', 'parent_title' => 'About us', 'date' => 'January 15, 2026', 'post_year' => '2026', 'post_month' => 'January', 'post_day' => '15',
            'category' => 'Beans, Light roast', 'tag' => 'filter', 'primary_category' => 'Light roast', 'category_title' => 'Beans', 'focuskw' => 'coffee',
            'cf_origin' => 'Peru', 'cf_list' => null, 'cf_missing' => null, 'ct_category' => 'Beans, Light roast', 'ct_category%%single' => 'Beans', 'ct_desc_category' => 'All beans.',
            'pt_single' => 'Post', 'pt_plural' => 'Posts', 'no_such_variable' => null,
        ];

        self::assertSame($expected, array_combine(array_keys($expected), array_map($variables->value(...), array_keys($expected))));
        self::assertSame(mysql2date('F j, Y', $post->post_modified), $variables->value('modified'));
    }

    public function testAPageHasNoCategories(): void
    {
        $page = self::post(['post_type' => 'page']);

        self::assertNull(self::of($page)->value('category_title'));
        self::assertNull(self::of($page)->value('primary_category'));
        self::assertNull(self::of($page)->value('parent_title'));
    }

    public function testExcerpts(): void
    {
        $long = self::post(['post_content' => str_repeat('coffee ', 40)]);
        $written = self::post(['post_excerpt' => 'Written.', 'post_content' => 'Text.']);
        $closed = self::post(['post_excerpt' => 'Written.', 'post_password' => 'secret']);

        self::assertSame(rtrim(str_repeat('coffee ', 22)), self::of($long)->value('excerpt'));
        self::assertSame('Written.', self::of($written)->value('excerpt'));
        self::assertNull(self::of($closed)->value('excerpt'));
    }

    public function testATerm(): void
    {
        $beans = self::term('Beans');
        $light = self::term('Light roast', description: '<p>Bright.</p>', parent: $beans->term_id);
        add_term_meta($light->term_id, 'origin', 'Peru');
        $variables = self::of(term: $light);

        self::assertSame(
            ['Light roast', 'Bright.', 'Beans | Light roast', 'Peru', null],
            array_map($variables->value(...), ['term_title', 'category_description', 'term_hierarchy', 'cf_origin', 'title']),
        );
        self::assertNull(self::of(term: self::term('filter', 'post_tag'))->value('term_hierarchy'));
        self::assertNull(self::of()->value('cf_origin'));
    }

    public function testAnAuthor(): void
    {
        wp_update_user(['ID' => 1, 'display_name' => 'Morgan Demo', 'first_name' => 'Morgan', 'last_name' => 'Demo', 'description' => 'Roasts & writes.']);

        self::assertSame(
            ['Morgan Demo', 'Roasts &amp; writes.', 'Morgan', 'Demo', '1'], // WordPress stores the & this way
            array_map(self::of(author: 1)->value(...), ['name', 'user_description', 'author_first_name', 'author_last_name', 'userid']),
        );
    }

    public function testTheSite(): void
    {
        update_option('blogdescription', 'Fresh coffee');
        self::visit(['s' => 'coffee']);
        $variables = self::of(number: 2, count: 3);

        self::assertSame(
            ['|', 'Sample Roastery', 'Fresh coffee', '| Page 2 of 3', '2', '3', 'coffee', 'Archives'],
            array_map($variables->value(...), ['sep', 'sitename', 'sitedesc', 'page', 'pagenumber', 'pagetotal', 'searchphrase', 'archive_title']),
        );
        self::assertNull(self::of()->value('page'));
        self::assertSame(
            [wp_date('Y'), wp_date('F'), wp_date('j')],
            array_map($variables->value(...), ['currentyear', 'currentmonth', 'currentday']),
        );
        self::assertNotNull($variables->value('currentdate'));
        self::assertNotNull($variables->value('currenttime'));
    }

    public function testMidnightWrittenAsTheHourAloneIsStillATime(): void
    {
        update_option('time_format', '\\0'); // what the format G gives at midnight, at any hour

        self::assertSame('0', self::of()->value('currenttime'));
    }

    /** @return iterable<string, array{array<string, int|list<string>|string>, string, ?string}> */
    public static function queries(): iterable
    {
        yield 'month' => [['year' => 2026, 'monthnum' => 1], 'date', 'January 2026'];
        yield 'year' => [['year' => 2026], 'date', '2026'];
        yield 'day' => [['year' => 2026, 'monthnum' => 1, 'day' => 15], 'date', 'January 15, 2026'];
        yield 'not found' => [['name' => 'no-such-page'], 'term404', 'no such page'];
        yield 'archive of a post type' => [['post_type' => ['page']], 'pt_plural', 'Pages'];
        yield 'nothing asked' => [[], 'pt_plural', null];
    }

    /** @param array<string, int|list<string>|string> $query */
    #[DataProvider('queries')]
    public function testWhatWasAskedFor(array $query, string $name, ?string $expected): void
    {
        update_option('date_format', 'F j, Y');
        self::post();
        self::visit($query);

        self::assertSame($expected, self::of()->value($name));
    }
}
