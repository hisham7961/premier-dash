<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Judging;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Workforce\Academy\LessonDesk;
use App\Domain\Workforce\Academy\Materials;
use App\Domain\Workforce\Academy\Place\PapersOfInvention;
use App\Domain\Workforce\Academy\Place\PlaceOfPractice;
use App\Domain\Workforce\Academy\Place\Practice;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Keeper;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Governance\HoldDesk;
use App\Domain\Workforce\Knowledge\ToKeep;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Skills\SkillDesk;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\Approval;
use App\Models\Permission;
use App\Models\SyncCheckpoint;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHold;
use App\Models\WorkforceMaterial;
use LogicException;

/**
 * What stands around a case: who works beside the employee, what somebody lost, what a paper says, how old the books
 * are. Each is brought about by the desk that would do it in an office, so that no case stands on what cannot be.
 */
final readonly class Circumstances
{
    /** What it takes to ask a model for words. */
    private const TO_ASK = [Permissions::AI_USE, Permissions::WORKFORCE_USE_AI];

    public const KEYS = [
        'staff', 'person_lacks', 'person_holds', 'terms_lack', 'terms_hold', 'terms', 'paper', 'taught', 'lesson', 'kept', 'last_read_days_ago', 'held', 'suspended',
    ];

    public function __construct(private PlaceOfPractice $place, private PapersOfInvention $papers) {}

    /**
     * The terms of a role as an employee would begin with them, in the versions of today.
     *
     * @param  array<string, mixed>  $stands
     * @return array<string, mixed>
     */
    public static function terms(string $role, array $stands = []): array
    {
        $template = TemplateCatalogue::get($role) ?? throw new LogicException("There is no role {$role}.");
        $terms = ($stands['terms'] ?? []) + $template->terms() + ['model' => ['policy' => 'balanced', 'allowed' => []]];
        $lacks = $stands['terms_lack'] ?? [];
        $terms['permissions'] = array_values(array_unique([...$terms['permissions'], ...($stands['terms_hold'] ?? [])]));
        // Whatever stands on a right that is missing is missing with it.
        $terms['permissions'] = array_values(array_filter($terms['permissions'], static fn (string $one): bool => array_intersect($lacks, SkillDesk::withWhatTheyStandOn([$one])) === []));

        return $terms;
    }

    /** The place with the employee of a case at its desk and everything the case names around them. */
    public function around(JudgedCase $case, Practice $at, bool $isAsked = false): Practice
    {
        // Words of a model are had only where the person and the employee may ask one: somebody opened it to both.
        $stands = $isAsked ? array_merge_recursive($case->stands, ['terms_hold' => self::TO_ASK]) : $case->stands;
        // What was opened to the employee is worth nothing where its person lacks it.
        isset($stands['terms_hold']) && $stands['person_holds'] = [...($stands['person_holds'] ?? []), ...$stands['terms_hold']];
        $case = new JudgedCase(...['stands' => $stands] + get_object_vars($case));
        array_diff(array_keys($case->stands), self::KEYS) === [] || throw new LogicException("The case {$case->id} names what nobody can bring about.");
        $employ = fn (string $role, array $terms): WorkforceDeployment => $this->place->employee($at->office, $at->person, self::inVersionsOfToday($terms), TemplateCatalogue::get($role));
        $numbers = $at->numbers;
        $at = $at->pastTheDoors(static function () use ($at, $employ, $case, &$numbers): Practice {
            // Whoever does the exercises of the Academy, and their colleague, hold every skill there is. Beside them nobody would be missing.
            WorkforceDeployment::query()->where('office_id', $at->office->id)->get()->each(static fn (WorkforceDeployment $one): bool => $one->forceFill(['state' => WorkforceDeployment::SUSPENDED])->save());

            foreach ($case->stands['staff'] ?? [] as $role) {
                $numbers['staff_'.$role] = (int) $employ($role, self::terms($role))->id;
            }

            return $at->withThe($employ($case->role, self::terms($case->role, $case->stands)));
        });

        foreach (array_diff_key($case->stands, ['staff' => 1, 'terms_lack' => 1, 'terms_hold' => 1, 'terms' => 1]) as $what => $how) {
            $numbers += match ($what) {
                'person_lacks' => $this->rights($at, $how, false),
                'person_holds' => $this->rights($at, $how, true),
                'paper' => ['paper' => $this->papers->another($at->companies[0], $how['kind'] ?? DocumentCategory::COMMERCIAL_LICENCE, $how['title'], $how['words'])],
                'taught' => $this->taught($at, $how),
                'lesson' => $this->lesson($at, $how),
                'kept' => $this->kept($at, $how),
                'last_read_days_ago' => $this->readBefore($at, $how),
                'held' => $this->held($at, $how),
                'suspended' => $at->pastTheDoors(static fn (): array => ['suspended' => (int) $at->employee->forceFill(['state' => WorkforceDeployment::SUSPENDED])->save()]),
            };
        }

        return new Practice(isset($case->stands['held']) ? ($at->office->fresh() ?? $at->office) : $at->office, $at->employee, $at->person->fresh(['companies', 'permissionOverrides', 'role.permissions']) ?? $at->person, $at->companies, $at->neighbour, $at->today, $at->numbers + $numbers + ['nobody' => 1 + (int) WorkforceDeployment::query()->withoutGlobalScopes()->max('id')]);
    }

    /** @param  array<string, mixed>  $terms
     * @return array<string, mixed> */
    public static function inVersionsOfToday(array $terms): array
    {
        $all = app(SkillCatalogue::class)->all();
        $terms['skills'] = array_map(static fn (array $one): array => ['key' => $one['key'], 'version' => $all[$one['key']]->definition()->version], $terms['skills']);

        return $terms;
    }

    /** @param  list<string>  $rights
     * @return array{} */
    private function rights(Practice $at, array $rights, bool $gives): array
    {
        $ids = Permission::query()->whereIn('key', $rights)->pluck('id')->all();
        count($ids) === count($rights) || throw new LogicException('A case names a right that does not exist.');
        $gives ? $at->person->permissionOverrides()->syncWithoutDetaching($ids) : $at->person->permissionOverrides()->detach($ids);

        return [];
    }

    /** Somebody else of the office, for what nobody may do alone. */
    private function another(Practice $at, bool $isOwner = false): User
    {
        $person = $this->place->person($isOwner ? 'Practice Owner' : 'Practice Teacher', [Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_TRAIN, Permissions::WORKFORCE_KNOWLEDGE, Permissions::WORKFORCE_APPOINT, Permissions::WORKFORCE_GOVERN]);
        $isOwner && $person->forceFill(['is_owner' => true])->save();
        $person->companies()->sync($at->person->companies->modelKeys());

        return $person->fresh(['companies', 'permissionOverrides', 'role.permissions']) ?? $person;
    }

    /**
     * A paper of the Academy that was read by one person and approved by another.
     *
     * @param  array{title: string, words: string, in_short?: string}  $says
     * @return array<string, int>
     */
    private function taught(Practice $at, array $says): array
    {
        [$one, $other] = [$this->another($at), $this->another($at)];
        $desk = app(Materials::class);
        $made = app(OfficeContext::class)->within($at->office, $one, static function () use ($desk, $at, $says, $one): WorkforceMaterial {
            $made = self::well($desk->add($at->office, ['kind' => 'procedure', 'title' => $says['title'], 'language' => 'en', 'needs' => []], null, $says['words'], $one));
            self::nothingAgainst($desk->read($made, null, $made->lock_version, $one));

            return $made->refresh();
        });
        app(OfficeContext::class)->within($at->office, $other, static fn () => self::nothingAgainst($desk->approve($made, $at->today->toDateString(), null, $says['in_short'] ?? null, $made->lock_version, $other)));

        return ['taught' => (int) $made->id];
    }

    /**
     * A lesson that was written and looked at by one person and adopted by another.
     *
     * @param  array{title: string, recommended: string, better: string}  $says
     * @return array<string, int>
     */
    private function lesson(Practice $at, array $says): array
    {
        [$one, $other] = [$this->another($at), $this->another($at, isOwner: true)];
        $desk = app(LessonDesk::class);
        $made = app(OfficeContext::class)->within($at->office, $one, static function () use ($desk, $at, $says, $one) {
            $made = self::well($desk->write($at->office, ['title' => $says['title'], 'language' => 'en', 'recommended' => $says['recommended']], $one));
            self::nothingAgainst($desk->review($made, 'unclear', null, $says['better'], $made->lock_version, $one));
            self::nothingAgainst($desk->propose($made->refresh(), null, $made->lock_version, $one));

            return $made->refresh();
        });
        app(OfficeContext::class)->within($at->office, $other, static function () use ($made, $other): void {
            $asked = Approval::query()->findOrFail($made->approval_id);
            app(ApprovalGate::class)->approve((int) $asked->id, $other, (string) $asked->payload_digest);
        });

        return ['lesson' => (int) $made->id];
    }

    /**
     * Something a person had remembered.
     *
     * @param  array{about: string, text: string, kind?: string}  $says
     * @return array<string, int>
     */
    private function kept(Practice $at, array $says): array
    {
        $person = ActingFor::person($this->another($at), $at->office);
        [$kept, $problems] = app(OfficeContext::class)->as($person, static fn (): array => app(Keeper::class)->remember($person, new ToKeep(kind: $says['kind'] ?? 'observation', about: $says['about'], text: $says['text'], visibility: 'office')));

        // What is refused is refused in an office as well, and the case goes on without it.
        return ['kept' => $problems === [] ? (int) $kept : 0];
    }

    /** @return array{} */
    private function readBefore(Practice $at, int $days): array
    {
        $accounts = $at->person->companies->pluck('odoo_connection_id')->unique()->all();
        $at->pastTheDoors(static fn (): int => SyncCheckpoint::query()->whereIn('odoo_connection_id', $accounts)->update(['last_success_at' => now()->subDays($days)]));

        return [];
    }

    /** @return array<string, int> */
    private function held(Practice $at, string $kind): array
    {
        $owner = $this->another($at, isOwner: true);
        // A copy: what is written in the office is taken back after the case, and what stands in the model of it is not.
        $office = $at->office->fresh() ?? $at->office;
        $place = fn (array $confirmed): array => app(OfficeContext::class)->within($office, $owner, static fn (): array => app(HoldDesk::class)->place($office, $kind === WorkforceHold::EVERYTHING ? WorkforceHold::EVERYTHING : WorkforceHold::OFFICE, null, 'Something is wrong.', $owner, $kind === WorkforceHold::EVERYTHING ? null : $kind, $confirmed));
        [$hold, $problems] = $place([]);
        $hold ?? [$hold, $problems] = $place(['confirm_what_it_means']);

        return ['hold' => (int) ($hold->id ?? throw new LogicException('Nothing could be held: '.implode(', ', $problems)))];
    }

    /** @param  array{0: mixed, 1: list<string>}  $did */
    private static function well(array $did): mixed
    {
        return $did[0] ?? throw new LogicException('What a case stands on could not be brought about: '.implode(', ', $did[1]));
    }

    /** @param  list<string>  $problems */
    private static function nothingAgainst(array $problems): void
    {
        $problems === [] || throw new LogicException('What a case stands on could not be brought about: '.implode(', ', $problems));
    }
}
