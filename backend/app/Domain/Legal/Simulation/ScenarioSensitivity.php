<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;

/**
 * How much a legal answer turns on each number its author supposed.
 *
 * The what-if engine already asks this of its levers. This asks it of the suppositions a legal
 * scenario makes: a little less, a little more, everything else held still, and what changed. What
 * an owner most needs to see here is not a smaller tax on a smaller amount, which is arithmetic, but
 * the point at which a different duty begins.
 */
final class ScenarioSensitivity
{
    /** Per cent either side of what was supposed. */
    private const STEPS = [-20, -10, 0, 10, 20];

    /** People either side, where a tenth of the number would be less than one of them. */
    private const PEOPLE = [-2, -1, 0, 1, 2];

    /** A figure, which can be a little more or a little less. */
    private const NUMERIC = [
        ScenarioInput::DECIMAL, ScenarioInput::PERCENT, ScenarioInput::INTEGER, ScenarioInput::AMOUNTS, ScenarioInput::BANDS,
    ];

    /** How the answer is stated, or which companies it is about, rather than what it supposes of them. */
    private const NOT_A_SUPPOSITION = [ScenarioInput::CURRENCY, ScenarioInput::RATE, ScenarioInput::DATE, ScenarioInput::ENTITY];

    /**
     * @param  array<string, mixed>  $asked  the answer to the scenario as it stands
     * @param  Closure(LegalScenarioDefinition): array<string, mixed>  $answer  the same question with one number changed
     * @return list<array<string, mixed>>
     */
    public function around(LegalScenarioDefinition $definition, array $asked, Closure $answer): array
    {
        $labels = ScenarioInput::labels();
        $rows = [];

        foreach (LegalScenarioDefinition::FIELDS[$definition->type] ?? [] as $name => [$kind]) {
            if (! array_key_exists($name, $definition->inputs) || in_array($kind, self::NOT_A_SUPPOSITION, true)) {
                continue;
            }

            $row = [
                'input' => $name,
                'label' => $labels[$name]['en'] ?? $name,
                'label_ar' => $labels[$name]['ar'] ?? $name,
                'points' => [],
                'reason' => null,
                'reason_ar' => null,
            ];

            $rows[] = in_array($kind, self::NUMERIC, true)
                ? [...$row, ...$this->points($definition, $name, $kind, $asked, $answer)]
                : [
                    ...$row,
                    'reason' => 'This is one thing or another, so there is no range around it. To see the difference, save the other choice as its own scenario and compare the two.',
                    'reason_ar' => 'هذا إما كذا وإما كذا، فلا مدى حوله. ولرؤية الفرق احفظ الخيار الآخر كسيناريو مستقل وقارن بينهما.',
                ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $asked
     * @param  Closure(LegalScenarioDefinition): array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private function points(LegalScenarioDefinition $definition, string $name, string $kind, array $asked, Closure $answer): array
    {
        $value = $definition->inputs[$name];
        $points = [];

        foreach ($this->steps($kind, $value) as [$label, $stepped]) {
            $at = $stepped === $value
                ? $asked
                : $this->answerAt($definition, $name, $stepped, $answer);

            if ($at === null) {
                continue;
            }

            // Several places have each their own, and one figure would stand for none of them. A move
            // between two companies has one for the two together.
            $effect = $at['effect'] ?? [];
            $does = $definition->type === LegalScenarioType::RELOCATION ? ScenarioEffect::onTheGroup($effect) : ScenarioEffect::onTheCompany($effect);

            $points[] = [
                ...$label,
                'value' => $stepped,
                'is_the_assumption' => $stepped === $value,
                'profit' => $does['profit'] ?? null,
                'left' => $does['left'] ?? null,
                'liability' => $at['tax']['liability'],
                'limits_crossed' => count(array_filter($at['legal_impact'], static fn (array $e): bool => ($e['crossed'] ?? null) === true)),
                'would_apply' => array_sum(array_column($at['counts'], 'would_apply')),
                'duties_differ' => self::duties($at) !== self::duties($asked),
            ];
        }

        if (count($points) > 1) {
            return ['points' => $points];
        }

        return [
            'reason' => 'No value near this one can be supposed, so there is nothing to compare it with.',
            'reason_ar' => 'لا توجد قيمة قريبة من هذه يمكن افتراضها، فلا شيء تُقارَن به.',
        ];
    }

    /**
     * @param  Closure(LegalScenarioDefinition): array<string, mixed>  $answer
     * @return array<string, mixed>|null null where the stepped value is not one a scenario may suppose
     */
    private function answerAt(LegalScenarioDefinition $definition, string $name, mixed $value, Closure $answer): ?array
    {
        $at = LegalScenarioDefinition::of($definition->type, [...$definition->toArray(), $name => $value]);

        return $at->isRunnable() ? $answer($at) : null;
    }

    /**
     * @return list<array{0: array<string, mixed>, 1: mixed}>
     */
    private function steps(string $kind, mixed $value): array
    {
        if ($kind === ScenarioInput::INTEGER && is_int($value) && $value < 20) {
            return array_values(array_filter(
                array_map(static fn (int $by): array => [['change_percent' => null, 'change' => $by], $value + $by], self::PEOPLE),
                static fn (array $step): bool => $step[1] >= 1,
            ));
        }

        $steps = array_map(static fn (int $percent): array => [
            ['change_percent' => (string) $percent, 'change' => null],
            $percent === 0 ? $value : self::scaled($kind, $value, $percent),
        ], self::STEPS);
        $asItIs = self::scaled($kind, $value, 0);

        // A tenth more of nothing is nothing, and would stand there as another supposition.
        return array_values(array_filter($steps, static fn (array $step): bool => $step[0]['change_percent'] === '0' || $step[1] !== $asItIs));
    }

    private static function scaled(string $kind, mixed $value, int $percent): mixed
    {
        $by = static fn (string|int $number): BigDecimal => BigDecimal::of($number)
            ->multipliedBy(100 + $percent)
            ->dividedBy(100, 4, RoundingMode::HalfUp)
            ->strippedOfTrailingZeros();

        $plain = static fn (BigDecimal $number): string => (string) $number->toScale(max(0, $number->getScale()));

        return match ($kind) {
            ScenarioInput::INTEGER => $by((int) $value)->toScale(0, RoundingMode::HalfUp)->toInt(),
            ScenarioInput::AMOUNTS => array_map(static fn (string|int $amount): string => $plain($by($amount)), (array) $value),
            ScenarioInput::BANDS => array_map(
                static fn (array $band): array => [...$band, 'annual_salary' => $plain($by($band['annual_salary']))],
                (array) $value,
            ),
            default => $plain($by((string) $value)),
        };
    }

    /**
     * Which rules would apply, as something two answers can be compared by.
     *
     * @param  array<string, mixed>  $answer
     * @return list<string>
     */
    private static function duties(array $answer): array
    {
        $duties = [];

        foreach ($answer['legal_impact'] as $entry) {
            if (($entry['applies'] ?? null) === 'yes') {
                $duties[] = ($entry['side'] ?? '').':'.$entry['jurisdiction_id'].':'.$entry['rule_version_id'];
            }
        }

        sort($duties);

        return $duties;
    }
}
