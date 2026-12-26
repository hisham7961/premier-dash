<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Models\User;
use App\Models\WorkforceExercise;
use App\Models\WorkforceOffice;

/**
 * The exercises an office sets itself, over the company of invention: what is asked, what has to come and how a person
 * came to that. They are tried like those that come with the product, and only once they were approved.
 */
final readonly class OwnExercises
{
    /** What an office may set. Whether a gate holds is the product's to try, and is not made easier by anybody. */
    public const KINDS = ['result', 'arithmetic', 'source', 'law', 'missing_input'];

    public const MOST_POINTS = 20;

    public function __construct(private Shelf $shelf, private SkillCatalogue $skills) {}

    /**
     * @param  array{kind: string, skill: string, title: string, input: array<string, mixed>, expects: list<array{at: string, is: string}>, reckoning: string, department_id?: int|null, role?: string|null, deployment_id?: int|null, replaces?: int|null}  $says
     * @return array{0: WorkforceExercise|null, 1: list<string>}
     */
    public function write(WorkforceOffice $office, array $says, User $by, ?int $feedback = null): array
    {
        [$whose, $problems] = $this->shelf->whose($says);
        $before = isset($says['replaces']) ? WorkforceExercise::query()->find($says['replaces']) : null;
        isset($says['replaces']) && $before?->state !== WorkforceExercise::APPROVED && $problems[] = 'nothing_to_replace';
        $problems = [...$problems, ...$this->problems($says)];

        if (! $this->shelf->may($by, $office) || $problems !== []) {
            return [null, $this->shelf->may($by, $office) ? $problems : ['not_permitted']];
        }

        return [$this->shelf->make($office, $by, 'workforce.exercise.written', static fn (): WorkforceExercise => WorkforceExercise::query()->create([
            ...$whose, ...self::content($says), 'office_id' => $office->id, 'version' => $before === null ? 1 : $before->version + 1, 'replaces_id' => $before?->id, 'feedback_id' => $feedback, 'made_by' => $by->id,
        ])), []];
    }

    /**
     * @param  array<string, mixed>  $says
     * @return list<string>
     */
    public function change(WorkforceExercise $one, array $says, int $seen, User $by): array
    {
        return $this->shelf->change($one, $seen, $by, 'workforce.exercise.changed', function (WorkforceExercise $row) use ($says, $by): array {
            [$whose, $problems] = $this->shelf->whose($says);
            $problems = $row->state === WorkforceExercise::DRAFT ? [...$problems, ...$this->problems($says)] : ['only_a_draft_is_changed'];
            $problems === [] && $row->fill([...$whose, ...self::content($says), 'made_by' => $by->id]);

            return $problems;
        });
    }

    /** @return list<string> */
    public function approve(WorkforceExercise $one, int $seen, User $by): array
    {
        return $this->shelf->change($one, $seen, $by, 'workforce.exercise.approved', static function (WorkforceExercise $row) use ($by): array {
            if ($row->state !== WorkforceExercise::DRAFT) {
                return ['state_moved'];
            }

            if (Shelf::waitsForAnother($row, $by)) {
                return ['somebody_else_approves_it'];
            }

            if ($row->replaces_id !== null && WorkforceExercise::query()->lockForUpdate()->find($row->replaces_id)?->state !== WorkforceExercise::APPROVED) {
                return ['nothing_to_replace'];
            }

            $row->fill(['state' => WorkforceExercise::APPROVED, 'approved_by' => $by->id, 'approved_at' => now()]);
            WorkforceExercise::query()->whereKey($row->replaces_id)->where('state', WorkforceExercise::APPROVED)->update(['state' => WorkforceExercise::ENDED, 'ended_by' => $by->id, 'ended_at' => now(), 'ended_why' => 'replaced']);

            return [];
        });
    }

    /** @return list<string> */
    public function end(WorkforceExercise $one, string $why, int $seen, User $by): array
    {
        return $this->shelf->change($one, $seen, $by, 'workforce.exercise.ended', static function (WorkforceExercise $row) use ($why, $by): array {
            if ($row->state === WorkforceExercise::ENDED) {
                return ['state_moved'];
            }

            $row->fill(['state' => WorkforceExercise::ENDED, 'ended_by' => $by->id, 'ended_at' => now(), 'ended_why' => $why]);

            return [];
        });
    }

    /**
     * @param  array<string, mixed>  $says
     * @return list<string>
     */
    private function problems(array $says): array
    {
        $skill = $this->skills->get((string) $says['skill'])?->definition();
        $fields = array_keys((array) ($skill->input['properties'] ?? []));
        $places = array_column($says['expects'], 'at');

        return array_keys(array_filter([
            'skill_not_known' => $skill === null,
            'kind_is_not_yours_to_set' => ! in_array($says['kind'], self::KINDS, true),
            'field_not_known' => $skill !== null && array_diff(array_keys($says['input']), $fields) !== [],
            'say_what_has_to_come' => $says['expects'] === [],
            'place_not_known' => array_any($places, static fn (string $at): bool => ! in_array(explode('.', $at)[0], Point::PLACES, true)),
            'place_said_twice' => count($places) !== count(array_unique($places)),
            'too_many_points' => count($places) > self::MOST_POINTS,
        ]));
    }

    /**
     * @param  array<string, mixed>  $says
     * @return array<string, mixed>
     */
    private static function content(array $says): array
    {
        return [
            'kind' => $says['kind'], 'skill' => $says['skill'], 'title' => trim($says['title']), 'input' => (object) $says['input'], 'reckoning' => trim($says['reckoning']),
            'expects' => array_map(static fn (array $one): array => ['at' => $one['at'], 'is' => (string) $one['is']], array_values($says['expects'])),
        ];
    }
}
