<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpSeo\CategoryRules;

final class CategoryRulesTest extends TestCase
{
    public function testRules(): void
    {
        self::assertSame([
            'blog/(beans/light)/(?:feed/)?(feed|atom)/?$' => 'index.php?category_name=$matches[1]&feed=$matches[2]',
            'blog/(beans/light)/page/?([0-9]{1,})/?$' => 'index.php?category_name=$matches[1]&paged=$matches[2]',
            'blog/(beans/light)/?$' => 'index.php?category_name=$matches[1]',
            'category/(.+)$' => 'index.php?wpseo_category_redirect=$matches[1]',
        ], CategoryRules::of(['beans/light'], 'blog/', 'page', ['feed', 'atom'], '/category/%category%/'));
    }

    public function testEncodedNamesInBothWritings(): void
    {
        $rules = CategoryRules::of(['drinks/caf%c3%a9'], '', 'page', ['feed'], '/category/%category%');

        self::assertArrayHasKey('(drinks/caf%c3%a9)/?$', $rules);
        self::assertArrayHasKey('(drinks/CAF%C3%A9)/?$', $rules);
    }
}
