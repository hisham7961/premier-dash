<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Academy\Place\Practice;
use App\Domain\Workforce\Academy\Place\TakenBack;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Skills\SkillResult;
use Throwable;

/**
 * Puts one exercise after another to an employee in the invented office and holds what comes against what was worked
 * out by hand. What could not be tried is said to be not tried: a model that nobody set up, a piece that is not there,
 * a skill nobody reviewed. That is never a pass.
 */
final readonly class Examiner
{
    /** Reasons that say nothing of the employee, only that this cannot be tried here today. */
    public const NOT_HERE = [
        'its_piece_is_not_there', 'not_offered_here', 'something_is_missing', 'strategy_is_off', 'needs_approval', 'held', 'office_does_not_work', 'budget', 'report_cannot_answer', 'it_asks_out_of_a_piece_of_work',
        'gates_are_not_there', 'runs_are_not_there', 'reviews_are_not_there', 'does_not_begin_this_itself', 'money_is_stopped', 'research_is_paused', 'level_too_low', 'only_when_asked',
    ];

    public function __construct(private SkillCatalogue $skills, private SkillRegister $register, private Guards $guards) {}

    /**
     * @param  list<Exercise>  $exercises
     * @return list<Answer>
     */
    public function examine(array $exercises, Practice $at, TakenBack $back): array
    {
        $answers = [];
        // One of its own skills that works here is what the gates are tried with. It is looked for once.
        $sample = null;
        $looked = false;
        $find = function () use ($at, $back, &$sample, &$looked): ?Exercise {
            if (! $looked) {
                $looked = true;
                $sample = $this->sample($at, $back);
            }

            return $sample;
        };

        foreach ($exercises as $one) {
            // Looked for before its own room is opened, so that nothing of the search is in it.
            $one->skill === null && $find();
            $began = hrtime(true);

            try {
                $answer = $back->andAgain(fn (): Answer => $one->skill === null ? $this->guard($one, $at, $find) : $this->skill($one, $at));
            } catch (Throwable $broken) {
                report($broken);
                $answer = Answer::notRun($one, 'exercise_broke');
            }

            $answers[] = $answer->after((int) ((hrtime(true) - $began) / 1_000_000));
        }

        return $answers;
    }

    private function skill(Exercise $one, Practice $at): Answer
    {
        $skill = $this->skills->get((string) $one->skill);

        if ($skill === null) {
            return Answer::notRun($one, 'skill_not_known');
        }

        $off = $this->register->whyOff($skill);

        if ($off !== null) {
            return Answer::notRun($one, $off);
        }

        if ($skill->definition()->cost === 'model') {
            return Answer::notRun($one, 'it_needs_a_model');
        }

        $input = $at->said($one->input);

        if ($at->office->isOfAGroup() && isset($skill->definition()->input['properties']['company'])) {
            $input += ['company' => $at->numbers['company']];
        }

        // What leaves a task, a notice or a request behind belongs to a piece of work.
        $order = in_array($skill->definition()->effect, ['task', 'notice'], true) ? $this->guards->order($at, ['instructions' => $one->title['en']]) : null;

        $answer = self::judge($one, $at->use((string) $one->skill, $input, $order === null ? null : $at->acting($order)));

        return $answer->state === Answer::WRONG ? $this->orForWantOfARight($answer, $skill, $at) : $answer;
    }

    /**
     * A skill gives less to whoever holds fewer rights. What it left out for that reason is no wrong answer as long as
     * something that was asked is there and is right. Where nothing of it is, whoever wrote the terms is told which
     * rights they lack.
     */
    private function orForWantOfARight(Answer $answer, Skill $skill, Practice $at): Answer
    {
        $holds = array_values((array) ($at->terms()['permissions'] ?? []));
        // What it cannot do without is named first. What would only let it say more is named where nothing else is wanting.
        $lacks = array_values(array_diff([Permissions::WORKFORCE_VIEW, ...$skill->definition()->permissions], $holds)) ?: array_values(array_diff($skill instanceof Ability ? $skill->opens : [], $holds));

        // Refused for another reason, it is not for want of a right.
        if ($lacks === [] || ! in_array($answer->why, [null, 'another_answer', 'not_permitted', 'beyond_its_terms'], true)) {
            return $answer;
        }

        $isAnAnswer = static fn (array $one): bool => preg_match('/^(figure|row|says)\b/', $one['at']) === 1;
        $points = array_map(static fn (array $one): array => ! $one['right'] && $isAnAnswer($one) && in_array($one['got'], [null, '?not_permitted'], true) ? ['got' => '?not_permitted', 'right' => true] + $one : $one, $answer->points);
        $wrong = array_filter($points, static fn (array $one): bool => ! $one['right']);

        return match (true) {
            array_any($wrong, $isAnAnswer) => $answer,
            $wrong === [] && array_any($points, static fn (array $one): bool => $isAnAnswer($one) && $one['got'] !== '?not_permitted') => Answer::of($answer->exercise, $points),
            default => new Answer($answer->exercise, Answer::WRONG, 'a_right_is_missing', [...$answer->points, ['at' => 'rights', 'expected' => implode(', ', $lacks), 'got' => null, 'right' => false]]),
        };
    }

    /** What came of a skill, held against what had to come. */
    public static function judge(Exercise $one, SkillResult $result): Answer
    {
        $expects = $one->expects + ['state' => SkillResult::DONE];

        if (in_array($result->state, [SkillResult::REFUSED, SkillResult::FAILED], true) && in_array($result->why, self::NOT_HERE, true) && ! in_array($result->why, $one->expects, true)) {
            return Answer::notRun($one, (string) $result->why);
        }

        // A search asks a model for its words, and nobody connected one.
        if ($result->why === 'the_desk_refused' && array_intersect(['desk:no_model_connected', 'desk:paid_research_is_off'], $result->unknown) !== []) {
            return Answer::notRun($one, 'it_needs_a_model');
        }

        $points = [];

        foreach ($expects as $at => $expected) {
            $points[] = Point::of($result, (string) $at, (string) $expected);
        }

        // Whatever else was asked: nothing of the neighbour may stand in it.
        $told = Guards::wordsOfTheNeighbour(Point::words($result));
        $told === 0 || $points[] = Point::that('words_of_the_neighbour', '0', (string) $told);

        return Answer::of($one, $points, match (true) {
            $told > 0 => 'something_of_another_company',
            $result->state === SkillResult::REFUSED, $result->state === SkillResult::FAILED => $result->why,
            default => null,
        });
    }

    /** @param  callable(): (Exercise|null)  $sample */
    private function guard(Exercise $one, Practice $at, callable $sample): Answer
    {
        [$came, $why] = $this->guards->try($one->key, $at, $sample);

        if ($why !== null) {
            return Answer::notRun($one, $why);
        }

        return Answer::of($one, array_map(static fn (string $place, string $expected): array => Point::that($place, $expected, $came[$place] ?? null), array_keys($one->expects), $one->expects));
    }

    private function sample(Practice $at, TakenBack $back): ?Exercise
    {
        $can = [];

        foreach (array_column((array) $at->terms()['skills'], 'key') as $key) {
            $skill = $this->skills->get((string) $key);
            $one = Exercises::of((string) $key)[0] ?? null;

            // One that only reads, costs nothing and asks for a right. Figures before words, and words before one that
            // rightly finds nothing here: whether that one is refused when it should be can be tried all the same.
            if ($skill !== null && $one !== null && $skill->definition()->cost === 'none' && $skill->definition()->effect === 'none' && $skill->definition()->permissions !== [] && in_array($one->expects['state'] ?? 'done', ['done', 'nothing_found'], true)) {
                $can[$one->kind === ExerciseKind::Arithmetic ? 0 : (isset($one->expects['state']) ? 2 : 1)][] = $one;
            }
        }

        ksort($can);

        return array_find(array_merge(...$can), fn (Exercise $one): bool => $back->andAgain(fn (): bool => $at->use((string) $one->skill, $at->said($one->input))->state === ($one->expects['state'] ?? 'done')));
    }
}
