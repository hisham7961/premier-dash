<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Models\User;
use App\Models\WorkforceCurriculum;
use App\Models\WorkforceExercise;
use App\Models\WorkforceMaterial;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Builder;

/** What an office asks to be known beside what a role asks for: what it is about, from which papers, tried by which exercises, and for how long. */
final readonly class OwnCurricula
{
    public function __construct(private Shelf $shelf) {}

    /**
     * @param  array{title_en?: string|null, title_ar?: string|null, knows: list<array{en?: string|null, ar?: string|null}>, materials: list<int>, exercises: list<int>, comes_first: list<int>, holds_days?: int|null, department_id?: int|null, role?: string|null, deployment_id?: int|null, replaces?: int|null}  $says
     * @return array{0: WorkforceCurriculum|null, 1: list<string>}
     */
    public function write(WorkforceOffice $office, array $says, User $by): array
    {
        [$whose, $problems] = $this->shelf->whose($says);
        $before = isset($says['replaces']) ? WorkforceCurriculum::query()->find($says['replaces']) : null;
        isset($says['replaces']) && $before?->state !== WorkforceCurriculum::APPROVED && $problems[] = 'nothing_to_replace';
        $problems = $this->shelf->may($by, $office) ? [...$problems, ...self::problems($says)] : ['not_permitted'];

        return $problems !== [] ? [null, $problems] : [$this->shelf->make($office, $by, 'workforce.curriculum.written', static fn (): WorkforceCurriculum => WorkforceCurriculum::query()->create([
            ...$whose, ...self::content($says, $before), 'office_id' => $office->id, 'version' => $before === null ? 1 : $before->version + 1, 'replaces_id' => $before?->id, 'made_by' => $by->id,
        ])), []];
    }

    /**
     * @param  array<string, mixed>  $says
     * @return list<string>
     */
    public function change(WorkforceCurriculum $one, array $says, int $seen, User $by): array
    {
        return $this->shelf->change($one, $seen, $by, 'workforce.curriculum.changed', function (WorkforceCurriculum $row) use ($says, $by): array {
            [$whose, $problems] = $this->shelf->whose($says);
            $problems = $row->state === WorkforceCurriculum::DRAFT ? [...$problems, ...self::problems($says, (int) $row->id)] : ['only_a_draft_is_changed'];
            $problems === [] && $row->fill([...$whose, ...self::content($says, $row), 'made_by' => $by->id]);

            return $problems;
        });
    }

    /** @return list<string> */
    public function approve(WorkforceCurriculum $one, int $seen, User $by): array
    {
        return $this->shelf->change($one, $seen, $by, 'workforce.curriculum.approved', static function (WorkforceCurriculum $row) use ($by): array {
            $problems = array_keys(array_filter([
                'state_moved' => $row->state !== WorkforceCurriculum::DRAFT,
                'somebody_else_approves_it' => Shelf::waitsForAnother($row, $by),
                'nothing_to_replace' => $row->replaces_id !== null && WorkforceCurriculum::query()->lockForUpdate()->find($row->replaces_id)?->state !== WorkforceCurriculum::APPROVED,
                // What it is tried by and taught from has to stand before it does.
                'an_exercise_is_not_approved' => WorkforceExercise::query()->whereKey($row->exercises)->where('state', WorkforceExercise::APPROVED)->count() !== count($row->exercises),
                'a_material_is_not_approved' => WorkforceMaterial::query()->whateverItNeeds()->whereKey($row->materials)->where('state', WorkforceMaterial::APPROVED)->count() !== count($row->materials),
            ]));

            if ($problems === []) {
                $row->fill(['state' => WorkforceCurriculum::APPROVED, 'approved_by' => $by->id, 'approved_at' => now()]);
                WorkforceCurriculum::query()->whereKey($row->replaces_id)->where('state', WorkforceCurriculum::APPROVED)->update(['state' => WorkforceCurriculum::ENDED, 'ended_by' => $by->id, 'ended_at' => now(), 'ended_why' => 'replaced']);
            }

            return $problems;
        });
    }

    /** @return list<string> */
    public function end(WorkforceCurriculum $one, string $why, int $seen, User $by): array
    {
        return $this->shelf->change($one, $seen, $by, 'workforce.curriculum.ended', static function (WorkforceCurriculum $row) use ($why, $by): array {
            if ($row->state === WorkforceCurriculum::ENDED) {
                return ['state_moved'];
            }

            $row->fill(['state' => WorkforceCurriculum::ENDED, 'ended_by' => $by->id, 'ended_at' => now(), 'ended_why' => $why]);

            return [];
        });
    }

    /**
     * @param  array<string, mixed>  $says
     * @return list<string>
     */
    private static function problems(array $says, ?int $itself = null): array
    {
        return array_keys(array_filter([
            'give_it_a_name' => trim((string) ($says['title_en'] ?? '')) === '' && trim((string) ($says['title_ar'] ?? '')) === '',
            'exercise_not_here' => WorkforceExercise::query()->whereKey($says['exercises'])->count() !== count(array_unique($says['exercises'])),
            'material_not_here' => WorkforceMaterial::query()->whereKey($says['materials'])->count() !== count(array_unique($says['materials'])),
            'curriculum_not_here' => in_array($itself, $says['comes_first'], true) || WorkforceCurriculum::query()->whereKey($says['comes_first'])->count() !== count(array_unique($says['comes_first'])),
        ]));
    }

    /**
     * The papers of it that are closed to whoever asks, by their number: to count them, or to leave them where they are.
     *
     * @return list<int>
     */
    public static function closedPapers(WorkforceCurriculum $one): array
    {
        $there = static fn (Builder $papers): array => $papers->whereKey($one->materials)->orderBy('id')->pluck('id')->map(intval(...))->all();

        return $one->materials === [] ? [] : array_values(array_diff($there(WorkforceMaterial::query()->whateverItNeeds()), $there(WorkforceMaterial::query())));
    }

    /**
     * What is written, over what stood in `$before`. Whoever writes says nothing of a paper that is closed to them, so it stays.
     *
     * @param  array<string, mixed>  $says
     * @return array<string, mixed>
     */
    private static function content(array $says, ?WorkforceCurriculum $before): array
    {
        $says['materials'] = [...$says['materials'], ...($before === null ? [] : self::closedPapers($before))];
        $ids = static fn (string $of): array => array_values(array_unique(array_map(intval(...), $says[$of])));

        return [
            'title_en' => $says['title_en'] ?? null, 'title_ar' => $says['title_ar'] ?? null, 'holds_days' => $says['holds_days'] ?? null, 'materials' => $ids('materials'), 'exercises' => $ids('exercises'), 'comes_first' => $ids('comes_first'),
            'knows' => array_values(array_map(static fn (array $one): array => ['en' => $one['en'] ?? $one['ar'] ?? '', 'ar' => $one['ar'] ?? $one['en'] ?? ''], $says['knows'])),
        ];
    }
}
