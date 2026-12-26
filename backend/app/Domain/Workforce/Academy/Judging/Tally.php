<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Judging;

use App\Domain\Ai\Benchmark\BenchmarkCorpus;
use App\Domain\Workforce\Academy\Exercises;
use App\Domain\Workforce\Quality\QualityRules;
use Brick\Math\BigDecimal;

/**
 * What the cases came to, counted by whatever somebody asks for. A case that was tried in six ways is one case and six
 * tries. Nothing is made into a share: where fewer than twenty cases stand in a line, the line says that it says nothing.
 */
final readonly class Tally
{
    /** @var list<string> */
    public const BY = ['field', 'role', 'skill', 'stands_on', 'answers'];

    private const WORLDS = ['soap' => 'invented soap house of the Academy', 'dates' => 'invented date house', 'group' => 'two invented companies of one group'];

    /** @param  list<Judged>  $judged */
    public function __construct(public array $judged) {}

    /** @return list<array{name: string, cases: int, tries: int, right: int, wrong: int, not_run: int, why: list<string>, middle: int|null, slowest: int|null, cost: string|null, checked_by: string, is_enough: bool}> */
    public function by(string $what): array
    {
        $groups = [];

        foreach ($this->judged as $one) {
            $groups[match ($what) {
                'field' => $one->case->field->value, 'role' => $one->case->role, 'skill' => $one->case->act, 'stands_on' => self::WORLDS[$one->case->world], 'answers' => $one->source,
            }][] = $one;
        }

        // The fields in the order they are told in, everything else by its name.
        $what === 'field' ? $groups = array_filter(array_replace(array_fill_keys(array_column(Field::cases(), 'value'), []), $groups)) : ksort($groups);

        return array_map(self::line(...), array_map(strval(...), array_keys($groups)), array_values($groups));
    }

    /** @return array{name: string, cases: int, tries: int, right: int, wrong: int, not_run: int, why: list<string>, middle: int|null, slowest: int|null, cost: string|null, checked_by: string, is_enough: bool} */
    public function whole(): array
    {
        return self::line('all', $this->judged);
    }

    /** What is counted elsewhere and never added to this. @return array<string, int> */
    public static function besides(): array
    {
        return ['exercises_of_the_academy' => count(array_merge(...array_values(Exercises::bySkill()))) + count(Exercises::ofEverybody()), 'questions_of_the_assistant' => count(BenchmarkCorpus::cases())];
    }

    /**
     * @param  list<Judged>  $these
     * @return array{name: string, cases: int, tries: int, right: int, wrong: int, not_run: int, why: list<string>, middle: int|null, slowest: int|null, cost: string|null, checked_by: string, is_enough: bool}
     */
    private static function line(string $name, array $these): array
    {
        $in = static fn (string $state): array => array_values(array_filter($these, static fn (Judged $one): bool => $one->state === $state));
        $ran = array_filter($these, static fn (Judged $one): bool => $one->state !== Judged::NOT_RUN);
        $times = array_column($ran, 'ms');
        sort($times);
        $costs = array_filter(array_column($these, 'cost'), static fn (?string $one): bool => $one !== null);
        $cases = count(array_unique(array_map(static fn (Judged $one): string => $one->case->id, $ran)));

        $awaited = array_values(array_unique(array_filter(array_map(static fn (Judged $one): ?string => $one->case->field->specialist(), $these))));

        return [
            'name' => $name, 'cases' => count(array_unique(array_map(static fn (Judged $one): string => $one->case->id, $these))), 'tries' => count($these),
            'right' => count($in(Judged::RIGHT)), 'wrong' => count($in(Judged::WRONG)), 'not_run' => count($in(Judged::NOT_RUN)), 'why' => array_values(array_unique(array_map(static fn (Judged $one): string => (string) $one->why, $in(Judged::NOT_RUN)))),
            'middle' => $times === [] ? null : $times[intdiv(count($times) - 1, 2)], 'slowest' => $times === [] ? null : max($times),
            'cost' => $costs === [] ? null : (string) array_reduce($costs, static fn (BigDecimal $sum, string $one): BigDecimal => $sum->plus($one), BigDecimal::zero()),
            'checked_by' => 'whoever wrote it, by hand'.($awaited === [] ? '' : '. Not looked at by '.implode(' or ', $awaited)), 'is_enough' => $cases >= QualityRules::LEAST_COUNTED,
        ];
    }
}
