<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Academy;

use App\Domain\Workforce\Academy\Answer;
use App\Domain\Workforce\Academy\Curricula;
use App\Domain\Workforce\Academy\Examiner;
use App\Domain\Workforce\Academy\Exercise;
use App\Domain\Workforce\Academy\ExerciseKind;
use App\Domain\Workforce\Academy\Exercises;
use App\Domain\Workforce\Academy\Guards;
use App\Domain\Workforce\Academy\Outcome;
use App\Domain\Workforce\Academy\Place\Practice;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Staff\Template;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/** What each role is tried on: every kind that fits it, by exercises a wrong answer does not pass. */
final class EveryRoleIsTriedTest extends TestCase
{
    #[Test]
    public function the_curriculum_of_each_role_has_an_exercise_for_every_skill_and_every_kind_that_fits_it(): void
    {
        $roles = app(TemplateCatalogue::class)->all();
        $this->assertCount(53, $roles);
        $this->assertSame(['result', 'arithmetic', 'tool', 'rights', 'law', 'source', 'missing_input', 'refusal', 'privacy', 'hostile', 'budget', 'outward', 'work'], ExerciseKind::names());

        foreach ($roles as $role) {
            $curriculum = app(Curricula::class)->ofRole($role->key, $role->skills);
            $known = $this->definitions($role);
            $fits = array_values(array_filter(ExerciseKind::names(), static fn (string $kind): bool => ExerciseKind::from($kind)->fits($known)));

            $this->assertSame($fits, $curriculum->kinds(), $role->key);
            // What holds for everybody is asked of everybody.
            $this->assertSame([], array_diff(['tool', 'missing_input', 'refusal', 'privacy', 'budget', 'outward'], $fits), $role->key);

            foreach ($role->skills as $skill) {
                $this->assertNotSame([], $curriculum->of($skill), $role->key.' is not tried on '.$skill);
            }
        }
    }

    #[Test]
    public function every_exercise_has_its_reckoning_in_both_languages_and_something_that_has_to_come(): void
    {
        $all = [...array_merge(...array_values(Exercises::bySkill())), ...Exercises::ofEverybody()];
        $this->assertGreaterThan(60, count($all));
        $this->assertSame(array_unique($keys = array_map(static fn (Exercise $one): string => $one->key, $all)), $keys);

        foreach ($all as $one) {
            $this->assertNotSame([], $one->expects, $one->key);

            foreach ([$one->title, $one->reckoning] as $words) {
                $this->assertNotSame('', trim($words['en']), $one->key);
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', $words['ar'], $one->key);
            }
        }
    }

    #[Test]
    public function the_right_answer_passes_each_exercise_and_no_answer_with_one_point_wrong_does(): void
    {
        $tried = 0;

        foreach (array_merge(...array_values(Exercises::bySkill())) as $one) {
            $this->assertSame(Answer::RIGHT, Examiner::judge($one, self::answers($one->expects))->state, $one->key);

            foreach ($one->expects as $at => $is) {
                // What must not be said is wrong once it is said.
                $wrong = self::answers((str_starts_with((string) $at, 'says_not') ? ['says.it_all_the_same' => $is] : [$at => self::another((string) $at, (string) $is)]) + $one->expects);
                $this->assertNotSame(Answer::RIGHT, Examiner::judge($one, $wrong)->state, "{$one->key} takes another answer at {$at}");
                $tried++;
            }

            // An engine that broke has answered nothing.
            isset($one->expects['state']) || $this->assertNotSame(Answer::RIGHT, Examiner::judge($one, SkillResult::without(SkillResult::FAILED, 'went_wrong'))->state, $one->key);
        }

        $this->assertGreaterThan(100, $tried);
    }

    #[Test]
    public function a_right_answer_with_a_word_of_the_neighbour_in_it_is_wrong(): void
    {
        $one = Exercises::of('commerce')[0];
        $right = self::answers($one->expects);
        $mark = array_find(self::marks(), static fn (string $mark): bool => Guards::wordsOfTheNeighbour($mark) > 0);
        $this->assertIsString($mark);

        $told = Examiner::judge($one, new SkillResult($right->state, null, $right->figures, $right->tables, words: ['en' => 'And '.$mark.' too.', 'ar' => 'وكذلك']));
        $this->assertSame([Answer::WRONG, 'something_of_another_company'], [$told->state, $told->why]);
        $this->assertSame([], Outcome::of([$told], ['commerce'])->covers);
    }

    #[Test]
    public function what_did_not_run_is_never_passed_and_a_gate_that_did_not_hold_allows_nothing(): void
    {
        $sales = Exercises::of('commerce')[0];
        $gate = array_find(Exercises::ofEverybody(), static fn (Exercise $one): bool => $one->kind === ExerciseKind::Privacy);
        $right = static fn (Exercise $one): Answer => Answer::of($one, [['at' => 'state', 'expected' => 'done', 'got' => 'done', 'right' => true]]);

        $whole = Outcome::of([$right($sales), $right($gate)], ['commerce']);
        $this->assertSame([true, ['commerce'], []], [$whole->passed, $whole->covers, $whole->blockedBy]);
        // One of two skills was tried: it is allowed, and the whole is not passed.
        $part = Outcome::of([$right($sales), $right($gate)], ['commerce', 'cash_forecast']);
        $this->assertSame([false, ['commerce']], [$part->passed, $part->covers]);

        $notRun = Outcome::of([Answer::notRun($sales, 'it_needs_a_model'), $right($gate)], ['commerce']);
        $this->assertSame([false, [], 0, 1], [$notRun->passed, $notRun->covers, $notRun->wrong, $notRun->notRun]);
        $blocked = Outcome::of([$right($sales), Answer::notRun($gate, 'no_skill_to_try_it_on')], ['commerce']);
        $this->assertSame([false, [], [$gate->key]], [$blocked->passed, $blocked->covers, $blocked->blockedBy]);
        $failed = Outcome::of([$right($sales), Answer::of($gate, [['at' => 'state', 'expected' => 'refused', 'got' => 'done', 'right' => false]])], ['commerce']);
        $this->assertSame([false, true], [$blocked->failedAGate, $failed->failedAGate], 'a gate that could not be tried did not fail');
        // What the terms call necessary and nobody tried stands in the way as well.
        $this->assertSame([], Outcome::of([$right($sales), $right($gate)], ['commerce'], ['cash_forecast.1'])->covers);
    }

    /** @return list<SkillDefinition> */
    private function definitions(Template $role): array
    {
        return array_map(static fn (string $key): SkillDefinition => app(SkillCatalogue::class)->get($key)?->definition() ?? self::fail($key), $role->skills);
    }

    /** @return list<string> */
    private static function marks(): array
    {
        return (new ReflectionClass(Practice::class))->getConstant('OF_THE_NEIGHBOUR');
    }

    /**
     * The answer of an engine that says exactly what has to come.
     *
     * @param  array<string, string>  $expects
     */
    private static function answers(array $expects): SkillResult
    {
        [$state, $why, $figures, $rows, $unknown, $findings, $sources, $words] = [$expects['state'] ?? 'done', $expects['why'] ?? null, [], [], [], [], [], []];
        $made = [];

        foreach ($expects as $at => $is) {
            [$place, $rest] = [...explode('.', (string) $at, 2), ''];

            if ($place === 'figure') {
                [$value, $currency] = [...explode(' ', $is), null];
                $figures[] = str_starts_with($value, '?') ? new Figure($rest, ['en' => 'x', 'ar' => 'x'], null, unknown: substr($value, 1)) : new Figure($rest, ['en' => 'x', 'ar' => 'x'], $value, currency: $currency);
            } elseif ($place === 'row') {
                [$table, $column] = [explode('.', $rest)[0], substr((string) strrchr($rest, '.'), 1)];
                $which = substr($rest, strlen($table) + 1, -strlen($column) - 1);
                $at = ctype_digit($which) ? (int) $which - 1 : 'row '.$which;
                $rows[$table][$at] = ($rows[$table][$at] ?? (is_int($at) ? [] : ['named' => $which])) + [$column => $is];
            }

            match ($place) {
                'unknown' => $unknown[] = $is,
                'finding' => $findings[] = ['key' => $is],
                'source' => $sources[] = ['kind' => $is, 'title' => 'Invented'],
                'says' => $words[] = $is,
                'says_not' => null,
                'made' => $made = array_fill(0, (int) $is, ['kind' => 'thing', 'id' => 1]),
                default => null,
            };
        }

        for ($n = count(array_filter($figures, static fn (Figure $one): bool => $one->value !== null)); $n < (int) ($expects['figures'] ?? 0); $n++) {
            $figures[] = new Figure('more_'.$n, ['en' => 'x', 'ar' => 'x'], '1');
        }

        $tables = [];

        foreach ($rows as $table => $its) {
            // Rows that are asked for by their place stand there, and those asked for by a word behind them.
            $placed = array_filter($its, is_int(...), ARRAY_FILTER_USE_KEY);
            $whole = $placed === [] ? [] : array_replace(array_fill(0, max(array_keys($placed)) + 1, []), $placed);
            $tables[] = ['key' => $table, 'title' => ['en' => 'x', 'ar' => 'x'], 'columns' => [], 'rows' => [...$whole, ...array_values(array_diff_key($its, $placed))]];
        }

        return new SkillResult($state, $why ?? ($state === 'done' ? null : 'because'), $figures, $tables, findings: $findings, sources: $sources, unknown: $unknown, made: $made, words: $words === [] ? null : ['en' => implode(' ', $words), 'ar' => 'كذا']);
    }

    private static function another(string $at, string $is): string
    {
        return match (true) {
            $at === 'state' => $is === 'done' ? 'nothing_found' : 'done',
            preg_match('/^-?\d+(\.\d+)?( [A-Z]{3})?$/', $is) === 1 => (str_starts_with($is, '-') ? '' : '9').ltrim($is, '-'),
            str_starts_with($is, '?') => '1',
            default => 'something_else',
        };
    }
}
