<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Governance\WaysOut;
use App\Domain\Workforce\Skills\OfficeNeeds;
use App\Domain\Workforce\Skills\SkillStandings;
use App\Domain\Workforce\Skills\Told;
use App\Domain\Workforce\Staff\DepartmentDesk;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\User;
use App\Models\WorkforceOffice;

/**
 * How the roles of the catalogue stand in one office for one reader: whether they are for what the company does, which
 * of what they need is there, and which of their skills are ready. A role that lacks something can still be written
 * down; it says what it lacks. Looked up once with {@see in()} and asked for as many roles as are shown.
 */
final readonly class RolesHere
{
    /**
     * @param  list<string>  $activities  what the companies of the office said they do; none where nobody said
     * @param  array<string, bool|null>  $needs
     * @param  array<string, array<string, mixed>>  $standings
     */
    private function __construct(public array $activities, private array $needs, private array $standings, private SkillCatalogue $skills, private OfficeNeeds $has, private WorkforceOffice $office) {}

    public static function in(WorkforceOffice $office, User $reader): self
    {
        return new self(app(DepartmentDesk::class)->activities($office), app(RoleNeeds::class)->in($office, $reader), app(SkillStandings::class)->in($office, $reader), app(SkillCatalogue::class), app(OfficeNeeds::class), $office);
    }

    /**
     * @param  list<string>|null  $skills  of terms that were written over the role; without them those it brings to this office
     * @return array{fits: bool|null, there: bool, needs: list<array<string, mixed>>, skills: array{ready: int, of: int, not_ready: list<array<string, mixed>>}}
     */
    public function of(?string $role, ?array $skills = null): array
    {
        $template = TemplateCatalogue::get($role);
        $skills ??= array_values(array_filter($template->skills ?? [], fn (string $one): bool => $this->has->couldBeHad($this->skills->get($one)?->definition(), $this->office)));
        $needs = array_map(fn (string $need): array => ['key' => $need, 'name' => (string) __('workforce_staff.needs.'.$need, [], 'en'), 'name_ar' => (string) __('workforce_staff.needs.'.$need, [], 'ar'), 'there' => $this->needs[$need] ?? null], $template?->needs ?? []);
        $waiting = array_values(array_filter($skills, fn (string $one): bool => ! $this->isReady($one)));
        $ready = count($skills) - count($waiting);

        return [
            'fits' => $template?->fitsA($this->activities),
            // It has nothing to work with where none of what it needs is there, or no skill of it is ready.
            'there' => $ready > 0 && ($needs === [] || array_any($needs, static fn (array $one): bool => $one['there'] !== false)),
            'needs' => $needs,
            'skills' => ['ready' => $ready, 'of' => count($skills), 'not_ready' => array_map($this->notReady(...), $waiting, array_map(fn (string $one): array => $this->standings[$one] ?? ['why' => 'skill_not_known'], $waiting))],
        ];
    }

    /** In the office, that is, whatever this reader may use: whoever writes an employee down need not hold its rights. */
    public function isReady(string $skill): bool
    {
        $stands = $this->standings[$skill] ?? null;

        return $stands !== null && ($stands['ready'] || $stands['why'] === 'not_permitted');
    }

    /**
     * @param  array<string, mixed>  $stands
     * @return array<string, mixed>
     */
    private function notReady(string $key, array $stands): array
    {
        $names = $this->skills->get($key)?->definition()->names;
        $why = (string) ($stands['why'] ?? 'skill_not_known');
        $said = Told::because($why, $stands['missing'] ?? []);

        return ['key' => $key, 'name' => $names['en'] ?? null, 'name_ar' => $names['ar'] ?? null, 'why' => $why, 'said' => $said['en'] ?? null, 'said_ar' => $said['ar'] ?? null, 'missing' => array_map(Told::missing(...), $stands['missing'] ?? []), 'ways' => array_map(WaysOut::need(...), $stands['missing'] ?? [])];
    }
}
