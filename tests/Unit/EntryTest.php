<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use WpSeo\Entry;

final class EntryTest extends TestCase
{
    /** @param list<string> $type */
    #[TestWith(['Article', 'None', ['Article']])]
    #[TestWith(['NewsArticle', 'None', ['NewsArticle']])]
    #[TestWith(['BlogPosting', 'None', ['Article', 'BlogPosting']])]
    #[TestWith(['None', 'Article', []])]
    #[TestWith(['Poem', 'Article', ['Article']])]
    #[TestWith(['Poem', 'None', []])]
    public function testArticleType(string $chosen, string $default, array $type): void
    {
        self::assertSame($type, Entry::articleType($chosen, $default));
    }
}
