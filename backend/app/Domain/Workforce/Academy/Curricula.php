<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Models\WorkforceCurriculum;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceExercise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Finds what a version has to be tried on. It follows from its skills and its role, so that nobody can leave out what
 * a role has to be able to do; an office only adds. Called inside the office.
 */
final readonly class Curricula
{
    public const HOLDS_DAYS = 365;

    public function __construct(private SkillCatalogue $skills) {}

    /** What comes with the product for a role, before any office added to it. @param list<string> $skills */
    public function ofRole(string $role, array $skills): Curriculum
    {
        return new Curriculum($role, $this->standard($skills), [], self::HOLDS_DAYS);
    }

    public function of(WorkforceDeploymentVersion $version): Curriculum
    {
        $deployment = $version->deployment()->firstOrFail();
        $terms = $version->terms;
        $role = $terms['training']['curriculum'] ?? null;
        $skills = array_map(strval(...), array_column((array) ($terms['skills'] ?? []), 'key'));
        $added = $this->added($deployment, is_string($role) ? $role : null);
        $named = array_merge([], ...$added->map(static fn (WorkforceCurriculum $one): array => $one->exercises)->all());
        $own = self::for(WorkforceExercise::query(), $deployment, is_string($role) ? $role : null)->where('state', WorkforceExercise::APPROVED)
            // One that is named by a curriculum counts there, wherever else it was meant for.
            ->orWhere(static fn (Builder $these): Builder => $these->where('state', WorkforceExercise::APPROVED)->whereIn('id', $named))
            ->orderBy('id')->get()
            ->filter(static fn (WorkforceExercise $one): bool => in_array($one->skill, $skills, true));

        return new Curriculum(
            is_string($role) ? $role : 'own',
            [...$this->standard($skills), ...array_values($own->map(self::exercise(...))->all())],
            array_values($added->map(static fn (WorkforceCurriculum $one): array => [
                'id' => (int) $one->id, 'title' => ['en' => $one->title_en ?? (string) $one->title_ar, 'ar' => $one->title_ar ?? (string) $one->title_en], 'version' => $one->version,
                'knows' => $one->knows, 'materials' => array_map(intval(...), $one->materials), 'exercises' => array_map(intval(...), $one->exercises), 'comes_first' => array_map(intval(...), $one->comes_first),
            ])->all()),
            min([self::HOLDS_DAYS, ...array_filter($added->pluck('holds_days')->all())]),
        );
    }

    public static function exercise(WorkforceExercise $one): Exercise
    {
        return new Exercise('office.'.$one->id, ExerciseKind::from($one->kind), $one->skill, ['en' => $one->title, 'ar' => $one->title], ['en' => $one->reckoning, 'ar' => $one->reckoning], $one->input,
            array_column($one->expects, 'is', 'at'), $one->version, (int) $one->id);
    }

    /**
     * What is meant for one employee: for itself, its role, its department, or everybody here.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $these
     * @return Builder<T>
     */
    public static function for(Builder $these, WorkforceDeployment $deployment, ?string $role): Builder
    {
        return $these->where(static fn (Builder $one): Builder => $one
            ->where(static fn (Builder $q): Builder => $q->whereNull('deployment_id')->orWhere('deployment_id', $deployment->id))
            ->where(static fn (Builder $q): Builder => $q->whereNull('role')->orWhere('role', $role ?? ''))
            ->where(static fn (Builder $q): Builder => $q->whereNull('department_id')->orWhere('department_id', $deployment->department_id ?? 0)));
    }

    /** @return Collection<int, WorkforceCurriculum> */
    private function added(WorkforceDeployment $deployment, ?string $role): Collection
    {
        return self::for(WorkforceCurriculum::query(), $deployment, $role)->where('state', WorkforceCurriculum::APPROVED)->orderBy('id')->get()->toBase();
    }

    /**
     * @param  list<string>  $skills
     * @return list<Exercise>
     */
    private function standard(array $skills): array
    {
        $known = array_values(array_filter(array_map(fn (string $key): ?SkillDefinition => $this->skills->get($key)?->definition(), $skills)));

        return array_values(array_filter(
            [...array_merge([], ...array_map(static fn (SkillDefinition $one): array => Exercises::of($one->key), $known)), ...Exercises::ofEverybody()],
            static fn (Exercise $one): bool => $one->skill !== null || $one->kind->fits($known),
        ));
    }
}
