<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpSeo\Field;

final class FieldTest extends TestCase
{
    public function testOnlyWhatCanBeChosenIsKept(): void
    {
        $field = new Field('meta-robots-adv', 'Not', options: ['noarchive' => 'keep', 'nosnippet' => 'show', 7 => 'seven']);

        self::assertSame('noarchive,7', $field->choice(['', 'noarchive', 'made-up', '7']));
        self::assertSame('', $field->choice([]));
    }
}
