<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** One question with its answer, from Yoast's FAQ block. */
final readonly class Question
{
    private function __construct(public string $id, public int $position, public string $question, public string $answer) {}

    /**
     * @param list<array<array-key, mixed>> $blocks the attributes of each FAQ block on the page
     *
     * @return list<self> only those with an answer
     */
    public static function ofBlocks(array $blocks): array
    {
        $found = [];
        $position = 0;
        foreach ($blocks as $block) {
            foreach (array_map(Stored::list(...), Stored::list($block['questions'] ?? null)) as $question) {
                ++$position;
                $answer = Stored::text($question['jsonAnswer'] ?? null);
                if ($answer !== '') {
                    $found[] = new self(Stored::text($question['id'] ?? null), $position, Text::plain(Stored::text($question['jsonQuestion'] ?? null)), Text::formatted($answer));
                }
            }
        }

        return $found;
    }
}
