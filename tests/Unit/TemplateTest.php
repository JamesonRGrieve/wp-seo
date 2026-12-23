<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WpSeo\Template;

/** titles() holds what Yoast SEO 29.1 printed (builder-tooling wordpress-seo-compare); rules() follows its source. */
final class TemplateTest extends TestCase
{
    /** @return iterable<string, array{string, array<string, string>, string}> */
    public static function titles(): iterable
    {
        $site = ['sep' => '-', 'sitename' => 'Sample Roastery'];
        yield 'first page' => ['%%title%% %%page%% %%sep%% %%sitename%%', ['title' => 'A plain post'] + $site, 'A plain post - Sample Roastery'];
        yield 'second page' => ['%%title%% %%page%% %%sep%% %%sitename%%', ['title' => 'Journal', 'page' => '- Page 2 of 3'] + $site, 'Journal - Page 2 of 3 - Sample Roastery'];
        yield 'percent sign in a value' => ['%%title%% %%page%% %%sep%% %%sitename%%', ['title' => 'Café « crème » – 100 % arabica'] + $site, 'Café « crème » – 100 % arabica - Sample Roastery'];
        yield 'text between' => ['%%name%%, Author at %%sitename%% %%page%% ', ['name' => 'Morgan Demo'] + $site, 'Morgan Demo, Author at Sample Roastery'];
    }

    /** @return iterable<string, array{string, array<string, string>, string}> */
    public static function rules(): iterable
    {
        yield 'no variables' => ["  Fresh\tcoffee ", [], 'Fresh coffee'];
        yield 'nothing between separators' => ['%%title%% %%sep%% %%category%% %%sep%% %%sitename%%', ['title' => 'A', 'sep' => '|', 'sitename' => 'B'], 'A | B'];
        yield 'separator that is special in a pattern' => ['A %%sep%% %%none%% %%sep%% B', ['sep' => '*'], 'A * B'];
        yield 'last percent sign missing' => ['%%title% and more', ['title' => 'A'], '%%title% and more'];
        yield 'one term of a taxonomy' => ['%%ct_genre%%single%% x', ['ct_genre%%single' => 'Jazz'], 'Jazz x'];
        yield 'three spaces' => ['a   b', [], 'a  b'];
        yield 'the same variable twice' => ['%%title%% %%title%%', ['title' => 'A'], 'A A'];
    }

    /** @param array<string, string> $values */
    #[DataProvider('titles')]
    #[DataProvider('rules')]
    public function testFillsAsYoastDoes(string $template, array $values, string $expected): void
    {
        self::assertSame($expected, (new Template($template))->fill(static fn(string $name): ?string => $values[$name] ?? null));
    }
}
