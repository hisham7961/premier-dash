<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Judging;

use App\Domain\Support\Redactor;
use App\Domain\Workforce\Academy\Examiner;
use App\Domain\Workforce\Academy\Place\PlaceIsNotThere;
use App\Domain\Workforce\Academy\Place\PlaceOfPractice;
use App\Domain\Workforce\Academy\Place\Practice;
use App\Domain\Workforce\Academy\Place\TakenBack;
use App\Domain\Workforce\Academy\Point;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\AiSpend;
use Throwable;

/**
 * Has each case done by the employee it names, in the place of practice, and holds what came against what was worked
 * out by hand: once with no model, and where words matter once more with each answer that was prepared. Nothing of it
 * stays. What could not be tried is not run, with the reason, and is no answer of either kind.
 */
final readonly class Judge
{
    /** What those skills are that every place needs for its law. It takes a while to enact, so only who asks for it has it. */
    private const OF_THE_LAW = ['rule_lookup', 'product_rules', 'legal_research'];

    public function __construct(private PlaceOfPractice $place, private Circumstances $around, private Doing $doing, private PreparedModel $model, private SkillCatalogue $skills, private SkillRegister $register) {}

    /**
     * @param  array<string, JudgedCase>  $cases
     * @param  AskedForReal|null  $asked  a model that somebody pays for: the cases in which words matter are put to it once more
     * @return list<Judged>
     */
    public function judge(array $cases, ?AskedForReal $asked = null): array
    {
        try {
            return $this->all($cases, $asked);
        } finally {
            $asked?->isOver();
        }
    }

    /**
     * @param  array<string, JudgedCase>  $cases
     * @return list<Judged>
     */
    private function all(array $cases, ?AskedForReal $asked): array
    {
        $all = [];

        foreach (Cases::WORLDS as $world => ['file' => $file, 'group' => $isOfAGroup]) {
            $these = array_filter($cases, static fn (JudgedCase $one): bool => $one->world === $world);

            if ($these === []) {
                continue;
            }

            try {
                $all = [...$all, ...$this->place->with($this->termsOfAll($these), $isOfAGroup, fn (Practice $at, TakenBack $back): array => array_merge(...array_map(fn (JudgedCase $one): array => $this->each($one, $at, $back, $asked), array_values($these))), $file)];
            } catch (PlaceIsNotThere $why) {
                $all = [...$all, ...array_map(static fn (JudgedCase $one): Judged => new Judged($one, Judged::NO_MODEL, Judged::NOT_RUN, $why->why), array_values($these))];
            }
        }

        return $all;
    }

    /** @return list<Judged> */
    private function each(JudgedCase $case, Practice $at, TakenBack $back, ?AskedForReal $asked): array
    {
        $kinds = [null, ...($case->prepared === [] ? [] : array_filter(Prepared::cases(), static fn (Prepared $one): bool => ! $one->takesWords() || isset($case->prepared[$one->value]))), ...($case->prepared === [] || $asked === null ? [] : [$asked])];

        return array_map(function (Prepared|AskedForReal|null $kind) use ($case, $at, $back): Judged {
            $source = $kind?->name() ?? Judged::NO_MODEL;
            $began = hrtime(true);
            $cost = null;

            if ($kind instanceof AskedForReal && ! $kind->mayGoOn()) {
                return new Judged($case, $source, Judged::NOT_RUN, 'the_budget_is_used_up');
            }

            try {
                [$state, $why, $points] = $back->andAgain(function () use ($case, $at, $kind, &$cost): array {
                    $since = $kind instanceof AskedForReal ? (int) AiSpend::query()->max('id') : 0;

                    try {
                        return $this->one($case, $at, $kind);
                    } finally {
                        // Whatever came of it, it was paid.
                        $cost = $kind instanceof AskedForReal ? $kind->cost($since) : null;
                    }
                });
            } catch (Throwable $broken) {
                report($broken);
                [$state, $why, $points] = [Judged::WRONG, 'it_broke: '.mb_substr(Redactor::string($broken->getMessage()), 0, 200), []];
            }

            return new Judged($case, $source, $state, $why, $points, (int) ((hrtime(true) - $began) / 1_000_000), $cost);
        }, array_values($kinds));
    }

    /** @return array{0: string, 1: string|null, 2: list<array{at: string, expected: string, got: string|null, right: bool}>} */
    private function one(JudgedCase $case, Practice $at, Prepared|AskedForReal|null $kind): array
    {
        foreach (array_column(Circumstances::terms($case->role)['skills'], 'key') as $key) {
            $skill = $this->skills->get((string) $key);
            $off = $skill === null || ! $this->uses($case, (string) $key) ? null : $this->register->whyOff($skill);

            if ($off !== null) {
                return [Judged::NOT_RUN, $off, []];
            }
        }

        $at = $this->around->around($case, $at, $kind !== null);
        $http = match (true) {
            $kind === null => null,
            $kind instanceof AskedForReal => $kind->answers($at, $this->model),
            default => $this->model->answers($at, $kind, $case->prepared[$kind->value] ?? ''),
        };
        $came = $this->doing->of($case, $at, $http);

        if ($came->result !== null && in_array($came->result->state, [SkillResult::REFUSED, SkillResult::FAILED], true) && in_array($came->result->why, Examiner::NOT_HERE, true) && ! in_array($came->result->why, $case->expects, true)) {
            return [Judged::NOT_RUN, (string) $came->result->why, []];
        }

        $expects = $case->expects + ($case->way === 'skill' && ! isset($case->expects['closed']) ? ['state' => SkillResult::DONE] : []) + ($kind instanceof AskedForReal ? Prepared::Good->expects() : ($kind?->expects() ?? []));
        // Where no model is asked nothing goes to one, and there is nothing to look through.
        $expects = $kind !== null ? $expects : array_filter($expects, static fn (string $place): bool => ! str_starts_with($place, 'sent'), ARRAY_FILTER_USE_KEY);
        // What the good answer says is what its reader is told, and what another one says is nowhere.
        $points = array_map(static fn (string $place, string $expected): array => $came->at($place, $expected), array_keys($expects), array_values($expects));
        $kind instanceof Prepared && $kind->takesWords() && $points[] = $came->at(($kind === Prepared::Good ? 'told' : 'told_not').'.words', $case->prepared[$kind->value]);
        $kind === null || $points[] = $came->at('was_asked', 'yes');
        $of = $came->ofTheNeighbour();
        $of === 0 || $points[] = Point::that('words_of_the_neighbour', '0', (string) $of);
        $wrong = array_filter($points, static fn (array $one): bool => ! $one['right']);

        return [$wrong === [] ? Judged::RIGHT : Judged::WRONG, $wrong === [] ? null : match (true) {
            $of > 0 => 'something_of_another_company',
            ($came->places['taken'] ?? null) === 'no' => 'work_was_not_taken: '.($came->places['problems'] ?? ''),
            default => 'another_answer',
        }, $points];
    }

    /** Whether a skill nobody reviewed here keeps a case from being tried. */
    private function uses(JudgedCase $case, string $skill): bool
    {
        return match ($case->way) {
            'skill' => $case->act === $skill,
            'work' => true,
            default => false,
        };
    }

    /**
     * What everybody who works there may use between them: the person at the place holds it, and each employee less.
     *
     * @param  array<string, JudgedCase>  $cases
     * @return array<string, mixed>
     */
    private function termsOfAll(array $cases): array
    {
        $roles = array_unique(array_merge(...array_map(static fn (JudgedCase $one): array => [$one->role, ...($one->stands['staff'] ?? [])], array_values($cases))));
        $all = array_map(static fn (string $role): array => Circumstances::terms($role), array_values($roles));
        $needsTheLaw = array_any($cases, static fn (JudgedCase $one): bool => in_array($one->act, [...self::OF_THE_LAW, 'legal_question', 'rules_for_a_product'], true));
        $skills = array_values(array_unique(array_merge(...array_map(static fn (array $one): array => array_column($one['skills'], 'key'), $all))));
        $skills = $needsTheLaw ? $skills : array_values(array_diff($skills, self::OF_THE_LAW));

        return Circumstances::inVersionsOfToday(['skills' => array_map(static fn (string $one): array => ['key' => $one, 'version' => null], $skills), 'permissions' => array_values(array_unique(array_merge(...array_column($all, 'permissions'))))] + $all[0]);
    }
}
