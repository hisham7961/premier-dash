<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Research\Allowance;
use App\Models\AppSetting;

/**
 * What research into the law may take when no company asked for it.
 *
 * It is free reading of public sites, and it still has an end: so much a day for the whole installation and so
 * much for one walk. Money is not among these limits. It goes out only for a person who asked and answers for
 * it, under the ceiling the installation has for what models cost.
 */
final readonly class LawLimits
{
    public const SETTING = 'legal.research.limits';

    /** What a person may set, with what holds until somebody does and the most that can be set. */
    public const SHIPPED = [
        'pages_a_day' => ['usual' => 400, 'most' => 5_000],
        'megabytes_a_day' => ['usual' => 300, 'most' => 5_000],
        'renders_a_day' => ['usual' => 40, 'most' => 500],
        'searches_a_day' => ['usual' => 30, 'most' => 300],
        'pages_a_walk' => ['usual' => 40, 'most' => 200],
        'days_between_walks' => ['usual' => 7, 'most' => 90],
        'places_a_day' => ['usual' => 5, 'most' => 50],
        'days_between_looks' => ['usual' => 3, 'most' => 60],
    ];

    /** @param  array<string, int>  $limits */
    private function __construct(public bool $isUnattended, public array $limits, public ?int $setBy) {}

    public static function now(): self
    {
        $said = AppSetting::get(self::SETTING);
        $said = is_array($said) ? $said : [];
        $limits = [];

        foreach (self::SHIPPED as $name => $one) {
            $set = $said['limits'][$name] ?? null;
            $limits[$name] = is_int($set) ? max(1, min($one['most'], $set)) : $one['usual'];
        }

        return new self(($said['is_unattended'] ?? true) === true, $limits, is_int($said['by'] ?? null) ? $said['by'] : null);
    }

    /** @param  array<string, int>  $limits */
    public static function set(bool $isUnattended, array $limits, int $by): void
    {
        AppSetting::set(self::SETTING, ['is_unattended' => $isUnattended, 'limits' => array_intersect_key($limits, self::SHIPPED), 'by' => $by], 'legal', false, $by);
    }

    /** The most of one thing in a day, or null where nothing limits it but the walk itself. */
    public function aDay(string $unit): ?int
    {
        return match ($unit) {
            Allowance::PAGES => $this->limits['pages_a_day'],
            Allowance::BYTES => $this->limits['megabytes_a_day'] * 1_048_576,
            Allowance::RENDERS => $this->limits['renders_a_day'],
            Allowance::SEARCHES => $this->limits['searches_a_day'],
            default => null,
        };
    }
}
