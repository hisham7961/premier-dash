<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Models\EnterpriseExperiment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Two groups held against each other by their rates, so that groups of unlike size can be compared, and only from a number
 * of people and results on. Chance decided who was left out, or it is told as what was observed: nothing else makes a
 * difference the work of what was changed.
 */
final readonly class ExperimentReading
{
    /** People each group needs, and results and people without one in each. Fewer, and chance alone does this every day. */
    public const LEAST_PEOPLE = 100;

    public const LEAST_RESULTS = 10;

    /** The middle 95 of a hundred. */
    private const WIDE = 1.959964;

    /** Drawn groups are off by more than this once in a thousand draws. */
    private const OFF = 10.828;

    /**
     * @param  'randomised'|'observed'  $result
     * @param  'more'|'less'|'no_difference'|'too_little'|'not_compared'  $verdict
     * @param  ?array{rate_shown: string, rate_left_out: string, difference: string, from: string, to: string, lift: ?string, extra: string}  $measured  rates and differences out of a hundred people, `lift` out of a hundred of what those left out did, `extra` the results beyond what those shown it would have had at the other rate
     */
    private function __construct(public string $result, public string $verdict, public ?array $measured, public ?bool $drawHeld, public ?string $whyObserved) {}

    /**
     * @param  list<array{key: string, name: string, people: int, results: int}>  $groups  `shown`, and `left_out` where there is one
     * @param  ?int  $leftOutPercent  how many of a hundred were to be left out; without it nobody can tell whether the groups are as drawn
     * @param  bool  $wasWrittenBefore  whether the plan stood when its first day came
     */
    public static function of(array $groups, string $control, ?int $leftOutPercent, bool $wasWrittenBefore): self
    {
        $by = array_column($groups, null, 'key');
        [$shown, $out] = [$by['shown'], $by['left_out'] ?? null];
        $isDrawn = $control === EnterpriseExperiment::CHANCE && $out !== null;
        $held = $isDrawn && $leftOutPercent === null ? null : (! $isDrawn || self::isAsDrawn($shown['people'], $out['people'], $leftOutPercent));
        $why = match (true) {
            ! $isDrawn => null, ! $wasWrittenBefore => 'written_late', $held === null => 'no_share', ! $held => 'draw', default => null
        };
        $result = $isDrawn && $why === null ? EnterpriseExperiment::RANDOMISED : EnterpriseExperiment::OBSERVED;

        if ($out === null) {
            return new self($result, 'not_compared', null, $held, $why);
        }

        $isEnough = array_all([$shown, $out], static fn (array $one): bool => $one['people'] >= self::LEAST_PEOPLE && $one['results'] >= self::LEAST_RESULTS && $one['people'] - $one['results'] >= self::LEAST_RESULTS);

        if ($shown['people'] === 0 || $out['people'] === 0) {
            return new self($result, 'too_little', null, $held, $why);
        }

        [$with, $without] = [$shown['results'] / $shown['people'], $out['results'] / $out['people']];
        $apart = $with - $without;
        $off = self::WIDE * sqrt($with * (1 - $with) / $shown['people'] + $without * (1 - $without) / $out['people']);
        $measured = [
            'rate_shown' => self::told($with * 100), 'rate_left_out' => self::told($without * 100), 'difference' => self::told($apart * 100), 'from' => self::told(($apart - $off) * 100), 'to' => self::told(($apart + $off) * 100),
            // Against nought there is no share.
            'lift' => $out['results'] === 0 ? null : self::told(($with / $without - 1) * 100), 'extra' => self::told($apart * $shown['people'], 1),
        ];

        return new self($result, match (true) {
            ! $isEnough => 'too_little', $apart - $off > 0 => 'more', $apart + $off < 0 => 'less', default => 'no_difference',
        }, $measured, $held, $why);
    }

    /** Whether the groups are as large as a draw of this kind makes them. */
    private static function isAsDrawn(int $shown, int $out, int $percent): bool
    {
        $all = $shown + $out;

        if ($all === 0) {
            return true;
        }

        [$mustOut, $mustShown] = [$all * $percent / 100, $all * (100 - $percent) / 100];

        return ($out - $mustOut) ** 2 / $mustOut + ($shown - $mustShown) ** 2 / $mustShown <= self::OFF;
    }

    private static function told(float $one, int $digits = 2): string
    {
        return (string) BigDecimal::of(sprintf('%.6F', $one))->toScale($digits, RoundingMode::HalfUp);
    }
}
