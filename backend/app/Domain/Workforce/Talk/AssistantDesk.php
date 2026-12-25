<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Staff\EmployeeDraft;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Support\Facades\DB;

/**
 * The assistant of one person in an office. They ask for one, it is tested and approved like any employee, and what it
 * may read of theirs they say themselves, right by right, and take back at any moment. It never holds what its person
 * does not, and nothing is allowed until they allowed it.
 */
final readonly class AssistantDesk
{
    public function __construct(private StaffDesk $staff, private OrderBoard $board, private OfficeTrail $trail) {}

    public static function of(User $person, WorkforceOffice $office): ?WorkforceDeployment
    {
        return WorkforceDeployment::query()->with(['employee', 'department', 'version', 'versions'])->where('office_id', $office->id)->where('state', '<>', WorkforceDeployment::RETIRED)
            ->whereHas('employee', static fn ($its) => $its->where('kind', WorkforceEmployee::PERSONAL)->where('for_user_id', $person->id))->orderByDesc('id')->first();
    }

    /** @return array{0: WorkforceDeployment|null, 1: list<string>, 2: bool} the last says whether it is new */
    public function ask(User $person, WorkforceOffice $office): array
    {
        if (($there = self::of($person, $office)) !== null) {
            return [$there, [], false];
        }

        $role = array_find(TemplateCatalogue::all(), static fn ($one): bool => $one->forOnePerson);

        if ($role === null) {
            return [null, ['no_assistant_role'], false];
        }

        // Each has a name of its own in an office. The next assistant with the name of the role gets a number to it.
        for ($number = 1; $number <= 100; $number++) {
            $words = $number === 1 ? [] : ['name_en' => $role->name['en'].' '.$number, 'name_ar' => $role->name['ar'].' '.$number];
            [$deployment, $problems] = $this->staff->draft($office, new EmployeeDraft(template: $role->key, kind: WorkforceEmployee::PERSONAL, words: $words, forUser: (int) $person->id), $person);

            if ($problems !== ['name_is_taken']) {
                break;
            }
        }

        return [$deployment === null ? null : self::of($person, $office), $problems, true];
    }

    /** @return list<array{permission: string, allowed: bool}> what its role could read, of what the person holds themselves */
    public static function offered(WorkforceDeployment $assistant, User $person): array
    {
        $terms = ($assistant->version ?? $assistant->versions->sortByDesc('number')->first())?->terms['permissions'] ?? [];
        $held = OfficesInReach::heldAt($person, (int) $assistant->office_id);

        return array_map(static fn (string $one): array => ['permission' => $one, 'allowed' => in_array($one, $assistant->person_allows ?? [], true)],
            array_values(array_filter(array_diff($terms, WorkforceDeployment::TO_BE_SPOKEN_WITH), static fn (string $one): bool => $person->actsAsOwner() || in_array($one, $held, true))));
    }

    /**
     * What each tick means: what it lets somebody read, which skills of the role stand on it, and how many pieces of
     * open work are cancelled when it is taken away.
     *
     * @return list<array{permission: string, allowed: bool, name: string, name_ar: string, says: string, says_ar: string, opens: list<array{en: string, ar: string}>, open_work: int}>
     */
    public static function ticks(WorkforceDeployment $assistant, User $person): array
    {
        $catalogue = Permissions::catalogue();
        $skills = array_filter(array_map(static fn (array $its): ?SkillDefinition => app(SkillCatalogue::class)->get($its['key'])?->definition(), ($assistant->version ?? $assistant->versions->sortByDesc('number')->first())->terms['skills'] ?? []));
        $open = WorkforceOrder::query()->whateverItNeeds()->where(['office_id' => $assistant->office_id, 'deployment_id' => $assistant->id])->whereNotIn('stage', Stage::settled())->pluck('needs');

        return array_map(static fn (array $one): array => $one + [
            'name' => $catalogue[$one['permission']][1], 'name_ar' => $catalogue[$one['permission']][2], 'says' => $catalogue[$one['permission']][4], 'says_ar' => $catalogue[$one['permission']][5],
            'opens' => array_values(array_map(static fn (SkillDefinition $its): array => $its->names, array_filter($skills, static fn (SkillDefinition $its): bool => in_array($one['permission'], $its->permissions, true)))),
            'open_work' => $open->filter(static fn (?array $needs): bool => in_array($one['permission'], $needs ?? [], true))->count(),
        ], self::offered($assistant, $person));
    }

    /**
     * What the person allows from now on, as the whole list. Work that stands on what they take back is cancelled.
     *
     * @param  list<string>  $rights
     * @return list<string>
     */
    public function allow(WorkforceDeployment $assistant, WorkforceOffice $office, User $person, array $rights): array
    {
        $rights = array_values(array_unique($rights));

        if (array_diff($rights, array_column(self::offered($assistant, $person), 'permission')) !== []) {
            return ['not_yours_to_allow'];
        }

        return DB::transaction(function () use ($assistant, $office, $person, $rights): array {
            $row = WorkforceDeployment::query()->lockForUpdate()->findOrFail($assistant->id);
            $gone = array_values(array_diff($row->person_allows ?? [], $rights));
            $row->update(['person_allows' => $rights, 'person_allowed_at' => now()]);

            foreach ($gone === [] ? [] : WorkforceOrder::query()->whateverItNeeds()->where(['office_id' => $office->id, 'deployment_id' => $row->id])->whereNotIn('stage', Stage::settled())->get() as $order) {
                if (array_intersect($order->needs, $gone) !== []) {
                    $this->board->cancel($order, ActingFor::person($person, $office), (string) __('workforce_talk.taken_back', locale: $person->locale === 'en' ? 'en' : 'ar'), seen: $order->lock_version);
                }
            }

            $this->trail->write('workforce.assistant.allowed', $office, $row, $person, ['permissions' => ['before' => $assistant->person_allows, 'after' => $rights]]);

            return [];
        });
    }

    public static function mayHaveOne(User $person, WorkforceOffice $office): bool
    {
        return OfficesInReach::holdsFor($person, Permissions::WORKFORCE_USE_AI, $office);
    }
}
