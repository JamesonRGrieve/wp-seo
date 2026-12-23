<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpSeo\Question;

final class QuestionTest extends TestCase
{
    public function testAQuestionWithoutAnAnswerKeepsItsPlace(): void
    {
        $questions = Question::ofBlocks([
            ['questions' => [['id' => 'q1', 'jsonQuestion' => '<b>Fresh?</b>', 'jsonAnswer' => 'Yes, <em>weekly</em><img src="x">.'], ['id' => 'q2', 'jsonQuestion' => 'Open?']]],
            ['questions' => [['id' => 'q3', 'jsonQuestion' => 'Where?', 'jsonAnswer' => 'Here.']]],
            [],
        ]);

        self::assertSame(
            [['q1', 1, 'Fresh?', 'Yes, <em>weekly</em>.'], ['q3', 3, 'Where?', 'Here.']],
            array_map(static fn(Question $q): array => [$q->id, $q->position, $q->question, $q->answer], $questions),
        );
    }
}
