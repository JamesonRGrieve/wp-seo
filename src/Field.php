<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** One thing an editor can fill in, under Yoast's name for it. Left empty, it means the default. */
final readonly class Field
{
    /**
     * @param array<array-key, string> $options     what can be chosen, by the value that is stored; '' is the default
     * @param string                   $placeholder what holds while the field is empty
     * @param string                   $pictureId   for the address of a picture: where Yoast keeps the number of the upload
     */
    public function __construct(
        public string $name,
        public string $label,
        public Input $input = Input::Line,
        public array $options = [],
        public string $placeholder = '',
        public string $hint = '',
        public string $pictureId = '',
    ) {}

    /**
     * The chosen ones that exist, as Yoast stores them.
     *
     * @param array<array-key, string> $chosen
     */
    public function choice(array $chosen): string
    {
        return implode(',', array_filter($chosen, fn(string $one): bool => $one !== '' && isset($this->options[$one])));
    }
}
