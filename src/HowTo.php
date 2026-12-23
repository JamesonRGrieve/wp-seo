<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo;

/** Instructions, from Yoast's how-to block. */
final readonly class HowTo
{
    /**
     * @param string     $duration as ISO 8601 writes it, such as P0DT1H30M
     * @param list<Step> $steps
     */
    private function __construct(public string $description, public string $duration, public array $steps) {}

    /**
     * @param array<array-key, mixed>  $block its attributes
     * @param \Closure(string): Image $image finds the picture at an address
     */
    public static function ofBlock(array $block, \Closure $image): self
    {
        [$days, $hours, $minutes] = array_map(static fn(string $unit): int => Stored::number($block[$unit] ?? null), ['days', 'hours', 'minutes']);
        $steps = array_map(static fn(mixed $step): Step => Step::ofBlock(Stored::list($step), $image), Stored::list($block['steps'] ?? null));

        return new self(
            Text::formatted(Stored::text($block['jsonDescription'] ?? null)),
            (bool) ($block['hasDuration'] ?? false) && $days + $hours + $minutes > 0 ? "P{$days}DT{$hours}H{$minutes}M" : '',
            array_values(array_filter($steps, static fn(Step $step): bool => !$step->isEmpty())),
        );
    }
}
