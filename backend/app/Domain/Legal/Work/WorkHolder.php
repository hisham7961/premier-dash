<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Models\LegalCorrespondence;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Who may be handed a piece of work: somebody who can open it.
 *
 * Asked about the person being named and never about the one naming them. Work given to somebody who
 * cannot read it is work nobody is doing, and telling them about it would be the first they heard of
 * an entity they were never granted.
 *
 * The one definition of it. What a form offers and what the board then accepts are both read from
 * here, so nobody is offered who would be refused.
 */
final class WorkHolder
{
    public const NO_ACCOUNT = 'the_person_has_no_active_account';

    public const NO_LEGAL_ACCESS = 'the_person_may_not_read_legal_work';

    public const NOT_THIS_ENTITY = 'the_person_does_not_reach_this_entity';

    public const NOT_THIS_COMPANY = 'the_person_does_not_reach_this_company';

    /** The business's own duties stay with its own people. An adviser is asked for a verdict and nothing else. */
    public const FROM_OUTSIDE = 'the_person_is_from_outside';

    /** Whoever reads what changed in an official text decides what becomes of it. */
    public const MAY_NOT_DECIDE = 'the_person_may_not_decide_a_change';

    /** Whoever compares a text with its original writes down how it came out. */
    public const MAY_NOT_COMPARE = 'the_person_may_not_compare_a_text';

    /**
     * @param  ?string  $kind  the kind of work, where it takes more of its holder than the rest does, or less
     * @param  ?Model  $about  what it is about. A letter is for whoever holds every company it came under, and
     *                         reaching its entity is not enough. Everything else is asked of {@see WorkIsAbout}
     * @return list<string>
     */
    public static function problems(User $person, ?int $legalEntityId, ?int $companyId = null, ?string $kind = null, ?Model $about = null): array
    {
        if (! $person->is_active) {
            return [self::NO_ACCOUNT];
        }

        if ($person->isFromOutside() && $kind !== Task::ADVISER_REVIEW) {
            return [self::FROM_OUTSIDE];
        }

        $registered = app(TaskSubjects::class)->kind($kind);

        if ($registered !== null) {
            return self::whyNotOfAnotherModule($person, $registered, $legalEntityId, $companyId, $about);
        }

        if (! $person->hasPermission(Permissions::LEGAL_VIEW)) {
            return [self::NO_LEGAL_ACCESS];
        }

        if ($kind === Task::SOURCE_REVIEW && ! $person->hasPermission(Permissions::LEGAL_APPROVE_RULES)) {
            return [self::MAY_NOT_DECIDE];
        }

        if ($kind === Task::RULE_REVIEW && ! $person->hasPermission(Permissions::LEGAL_MANAGE_JURISDICTIONS)) {
            return [self::MAY_NOT_COMPARE];
        }

        if ($legalEntityId !== null && ! in_array($legalEntityId, LegalEntityContext::grantedTo($person), true)) {
            return [self::NOT_THIS_ENTITY];
        }

        $isKept = ($companyId !== null && ! $person->canAccessCompany($companyId))
            || ($about instanceof LegalCorrespondence && LegalEntityContext::keptFrom($person, (int) $about->legal_entity_id, $about->filedUnder()) !== []);

        return $isKept ? [self::NOT_THIS_COMPANY] : WorkIsAbout::to($person)->problems($about);
    }

    /**
     * Work another module gives out is for whoever reaches the company and holds what that kind takes there.
     * The legal centre is not asked about: whoever plans a market has no business in it. A record that says
     * itself what its reader has to hold is asked, as it is when it is opened.
     *
     * @return list<string>
     */
    private static function whyNotOfAnotherModule(User $person, TaskKind $kind, ?int $legalEntityId, ?int $companyId, ?Model $about): array
    {
        $reachesEntity = $legalEntityId === null || in_array($legalEntityId, LegalEntityContext::grantedTo($person), true);

        return match (true) {
            ! $reachesEntity => [self::NOT_THIS_ENTITY],
            $companyId !== null && ! $person->canAccessCompany($companyId),
            $legalEntityId !== null && CompanyAuthority::isAboutTheWhole($kind->permission) && ! CompanyAuthority::holdsTheWhole($person, $legalEntityId) => [self::NOT_THIS_COMPANY],
            in_array($kind->permission, $person->grantedPermissionKeys(), true), $person->actsAsOwner(),
            $companyId !== null && CompanyAuthority::holds($person, $kind->permission, $companyId),
            $companyId === null && $legalEntityId !== null && CompanyAuthority::coversEntity($person, $kind->permission, $legalEntityId) => WorkIsAbout::to($person)->problems($about),
            default => [WorkIsAbout::NOT_THIS_AREA],
        };
    }

    /**
     * Of these pieces of work, the ones whose holder can no longer do them: the account was closed, or they lost
     * the company or the right since it was given to them. It stands in their name, and nobody is doing it.
     *
     * @param  iterable<Task>  $tasks
     * @return array<int, true> by the number of the piece
     */
    public static function leftBehind(iterable $tasks): array
    {
        $left = $asked = [];

        foreach ($tasks as $task) {
            if ($task->assigned_to === null || $task->isSettled()) {
                continue;
            }

            $about = array_key_exists((string) $task->subject_type, app(TaskSubjects::class)->withNeeds()) ? (int) $task->subject_id : null;
            $key = implode('|', [$task->assigned_to, $task->kind, $task->legal_entity_id, $task->company_id, $about]);
            $asked[$key] ??= $task->assignee === null || $task->assignee->trashed() || TaskBoard::keepsFrom($task, $task->assignee) !== [];

            if ($asked[$key]) {
                $left[(int) $task->id] = true;
            }
        }

        return $left;
    }

    /**
     * What is wrong with an account a form named by its number. Naming nobody is nothing wrong.
     *
     * @return list<string>
     */
    public static function problemsWith(mixed $userId, int $legalEntityId): array
    {
        if ($userId === null) {
            return [];
        }

        $person = User::query()->find((int) $userId);

        return $person instanceof User ? self::problems($person, $legalEntityId) : [self::NO_ACCOUNT];
    }

    /** The same question about an account a form named by its number. */
    public static function mayBe(int $userId, int $legalEntityId): bool
    {
        $person = User::query()->find($userId);

        return $person instanceof User && self::problems($person, $legalEntityId) === [];
    }

    /**
     * Everybody it could be given to, by name.
     *
     * @return Collection<int, User>
     */
    public static function people(?int $legalEntityId, ?int $companyId = null, ?string $kind = null, ?Model $about = null): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->with(['role.permissions', 'permissionOverrides'])
            ->orderBy('name')
            ->get()
            ->filter(static fn (User $person): bool => self::problems($person, $legalEntityId, $companyId, $kind, $about) === [])
            ->values();
    }

    /**
     * People as a form lists them. Two of one name are told apart by what each signs in with, or the
     * work goes to the wrong one of them.
     *
     * @param  Collection<int, User>  $people
     * @return list<array{id: int, name: string, sign_in: ?string}>
     */
    public static function listed(Collection $people): array
    {
        $names = $people->countBy('name');

        return array_values($people->map(static fn (User $person): array => [
            'id' => (int) $person->id,
            'name' => (string) $person->name,
            'sign_in' => $names[$person->name] > 1 ? $person->signInLabel() : null,
        ])->all());
    }

    /** What handing work of this kind out costs, and so what the list of who could have it costs. */
    public static function givenWith(string $kind): string
    {
        return app(TaskSubjects::class)->kind($kind)->givenWith ?? match ($kind) {
            Task::LIFECYCLE_STAGE => Permissions::LEGAL_MANAGE_ENTITIES,
            Task::SOURCE_REVIEW => Permissions::LEGAL_MANAGE_JURISDICTIONS,
            default => Permissions::LEGAL_MANAGE_OBLIGATIONS,
        };
    }

    /**
     * Whether this reader may give work of this kind to somebody else. The act costs one permission
     * and the list of who could have it may cost another. What one adviser was asked stays theirs.
     */
    public static function mayHandOn(User $reader, string $kind): bool
    {
        return $kind !== Task::ADVISER_REVIEW
            && (app(TaskSubjects::class)->kind($kind) !== null || $reader->hasPermission(Permissions::LEGAL_MANAGE_OBLIGATIONS))
            && $reader->hasPermission(self::givenWith($kind));
    }

    /**
     * Whether whoever keeps the list of legal work may change this one. The legal ones they may, by the
     * permission the list itself costs. One of another module takes what that module asks for.
     */
    public static function mayChange(?User $person, Task $task): bool
    {
        $registered = app(TaskSubjects::class)->kind((string) $task->kind);

        return $registered === null || $person?->hasPermission($registered->givenWith) === true;
    }

    /**
     * What giving this piece of work to somebody else takes: whose it is, so that a page can ask who could
     * have it, and who has it now. Null once it is settled and for a reader who may not, and the page then
     * offers nothing.
     *
     * @return array{id: int, kind: string, holder: ?int, is_held?: true, entity: ?int, company: ?int}|null
     */
    public static function handOn(Task $task, User $reader): ?array
    {
        $number = static fn (mixed $id): ?int => $id === null ? null : (int) $id;

        return $task->isSettled() || ! self::mayHandOn($reader, (string) $task->kind) ? null : [
            'id' => (int) $task->id,
            'kind' => (string) $task->kind,
            'holder' => $number($task->assigned_to),
            // An employee has it without a number among the people.
            ...$task->assigned_deployment_id === null ? [] : ['is_held' => true],
            'entity' => $number($task->legal_entity_id),
            'company' => $number($task->company_id),
        ];
    }
}
