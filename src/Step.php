<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** One step of Yoast's how-to block. */
final readonly class Step
{
    public function __construct(public string $id, public string $name = '', public string $text = '', public ?Image $image = null) {}

    /**
     * @param array<array-key, mixed>  $step
     * @param \Closure(string): Image $image finds the picture at an address
     */
    public static function ofBlock(array $step, \Closure $image): self
    {
        $address = '';
        foreach (array_map(Stored::list(...), Stored::list($step['images'] ?? $step['text'] ?? null)) as $part) {
            if (($part['type'] ?? null) === 'img') {
                $address = Stored::text(Stored::list($part['props'] ?? null)['src'] ?? null);
            }
        }

        return new self(
            Stored::text($step['id'] ?? null),
            Text::plain(Stored::text($step['jsonName'] ?? null)),
            Text::formatted(Stored::text($step['jsonText'] ?? null)),
            $address === '' ? null : $image($address),
        );
    }

    public function isEmpty(): bool
    {
        return $this->name === '' && $this->text === '' && $this->image === null;
    }
}
