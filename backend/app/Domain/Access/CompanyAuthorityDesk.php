<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\Permission;
use App\Models\User;
use App\Models\UserCompanyPermission;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gives one permission to one person for named companies, and takes it back.
 *
 * Nobody hands on more than they have for that company, for longer than they have it, or to
 * themselves, and a permission that decides is handed out by an owner alone. The company itself is
 * given where companies are given: this adds to what its holder may do there and lets nobody in.
 *
 * To hold somebody to one company of the three their role answers for, the permission is switched off
 * for the person first and given for the one.
 */
final class CompanyAuthorityDesk
{
    /** What a grant is read with, so that naming what it is and who gave it asks nothing more. */
    public const SHOWN_WITH = ['user:id,name', 'permission', 'company', 'grantedBy:id,name', 'revokedBy:id,name'];

    private const LEAST_PURPOSE = 10;

    /**
     * Give a permission for each of these companies, or for none of them.
     *
     * Where a grant stands there already this one takes its place: a longer end is a new decision,
     * by whoever made it, and the old one is kept beside it.
     *
     * @param  list<int>  $companyIds
     * @param  CarbonImmutable|null  $from  null for now
     * @return array{0: list<UserCompanyPermission>, 1: list<string>}
     */
    public function give(User $by, User $to, string $permission, array $companyIds, string $purpose, ?CarbonImmutable $from, ?CarbonImmutable $until): array
    {
        $companyIds = array_values(array_unique($companyIds));
        // One moment for the end of the old and the beginning of the new, which may not overlap.
        $now = CarbonImmutable::now();
        $begins = $from !== null && $from->greaterThan($now) ? $from : $now;
        $problems = [
            ...$this->problemsWithTheGrant($permission, $companyIds, $purpose, $from, $until),
            ...$this->problemsWithTheReceiver($by, $to, $permission, $companyIds),
        ];
        $problems = $problems === [] ? $this->problemsWithTheGiver($by, $permission, $companyIds, $until) : $problems;

        if ($problems !== []) {
            return [[], array_values(array_unique($problems))];
        }

        return DB::transaction(function () use ($by, $to, $permission, $companyIds, $purpose, $now, $begins, $until): array {
            // Two people giving the same thing at once meet here and not at the constraint.
            $held = User::query()->whereKey($to->id)->lockForUpdate()->first();

            // What an account opens is weighed when it is recovered, so it stays as it is until that is over.
            if ($held?->recovering_since !== null) {
                return [[], ['is_being_let_back_in']];
            }

            $permissionId = (int) Permission::query()->where('key', $permission)->valueOrFail('id');
            $before = $this->overlapping($to, $permissionId, $companyIds, $begins, $until);

            // One that begins later would end today what still counts until then.
            if ($begins->greaterThan($now) && $before->isNotEmpty()) {
                return [[], ['given_for_that_time_already']];
            }

            foreach ($before as $row) {
                $row->update(['revoked_at' => $now, 'revoked_by' => $by->id, 'revoked_reason' => trim($purpose)]);
            }

            return [array_map(static fn (int $companyId): UserCompanyPermission => UserCompanyPermission::query()->create([
                'user_id' => $to->id,
                'permission_id' => $permissionId,
                'company_id' => $companyId,
                'granted_by' => $by->id,
                'purpose' => trim($purpose),
                'starts_at' => $begins,
                'expires_at' => $until,
                'replaces_id' => $before->last(static fn (UserCompanyPermission $row): bool => (int) $row->company_id === $companyId)?->id,
            ]), $companyIds), []];
        });
    }

    /**
     * End a grant now, one that has not begun as well. Closing a door is never the dangerous half, so
     * whoever may give permissions out may do it to any of them, for the companies they hold.
     *
     * @return array{0: UserCompanyPermission|null, 1: list<string>}
     */
    public function takeBack(User $by, UserCompanyPermission $grant, string $reason): array
    {
        return DB::transaction(function () use ($by, $grant, $reason): array {
            /** @var UserCompanyPermission $row */
            $row = UserCompanyPermission::query()->whereKey($grant->id)->lockForUpdate()->firstOrFail();

            if (trim($reason) === '') {
                return [null, ['reason_missing']];
            }

            if (! $row->isOpen()) {
                return [null, ['already_ended']];
            }

            $row->update(['revoked_at' => now(), 'revoked_by' => $by->id, 'revoked_reason' => trim($reason)]);

            return [$row, []];
        });
    }

    /**
     * End what somebody was given for companies that are taken from them, so that giving a company
     * back one day does not bring back with it what they were allowed there before.
     *
     * @param  list<int>  $companyIds
     * @return Collection<int, UserCompanyPermission> what ended by it
     */
    public function endWithTheCompanies(User $by, User $of, array $companyIds): Collection
    {
        $open = $companyIds === [] ? new Collection : $this->open(UserCompanyPermission::query())
            ->with('permission')
            ->where('user_id', $of->id)
            ->whereIn('company_id', $companyIds)
            ->get();

        foreach ($open as $grant) {
            $grant->update(['revoked_at' => now(), 'revoked_by' => $by->id, 'revoked_reason' => UserCompanyPermission::COMPANY_TAKEN_AWAY]);
        }

        return $open;
    }

    /** @return Collection<int, UserCompanyPermission> everything this person was ever given, the newest first */
    public function grants(User $of): Collection
    {
        return UserCompanyPermission::query()->with(self::SHOWN_WITH)->where('user_id', $of->id)->orderByDesc('id')->get();
    }

    /**
     * What one person may hand to another, and for which of the companies the other one has.
     *
     * @return array<string, list<int>> company ids by permission
     */
    public function mayGive(User $by, User $to): array
    {
        if ($to->is_owner || $to->is($by) || $to->isFromOutside() || ! $to->is_active) {
            return [];
        }

        $theirs = CompanyContext::givenTo($to);
        $offers = [];

        foreach (Permissions::givenByCompany() as $permission) {
            if (in_array($permission, $to->grantedPermissionKeys(), true)) {
                continue;
            }

            $companies = array_values(array_filter($theirs, fn (int $company): bool => $this->problemsWithWhoGives($by, $permission, [$company]) === []));

            if ($companies !== []) {
                $offers[$permission] = $companies;
            }
        }

        return $offers;
    }

    /**
     * @param  list<int>  $companyIds
     * @return list<string>
     */
    private function problemsWithTheGrant(string $permission, array $companyIds, string $purpose, ?CarbonImmutable $from, ?CarbonImmutable $until): array
    {
        return array_keys(array_filter([
            'permission_not_given_by_company' => ! in_array($permission, Permissions::givenByCompany(), true),
            'no_company_named' => $companyIds === [],
            'purpose_too_short' => mb_strlen(trim($purpose)) < self::LEAST_PURPOSE,
            'beginning_has_passed' => $from !== null && $from->isBefore(CarbonImmutable::now()->subDay()),
            'end_has_passed' => $until !== null && ! $until->isFuture(),
            'ends_before_it_begins' => $from !== null && $until !== null && $until->isFuture() && ! $until->greaterThan($from),
        ]));
    }

    /**
     * @param  list<int>  $companyIds
     * @return list<string>
     */
    private function problemsWithTheReceiver(User $by, User $to, string $permission, array $companyIds): array
    {
        return match (true) {
            (bool) $to->is_owner => ['an_owner_holds_everything'],
            $to->is($by) => ['your_own_authority'],
            ! $to->is_active => ['account_is_switched_off'],
            // What an outside account may do is said by its engagement, which also says for what.
            $to->isFromOutside() => ['engaged_and_not_given_authority'],
            in_array($permission, $to->grantedPermissionKeys(), true) => ['held_for_every_company_already'],
            // Before the next one, which would tell whoever gives where somebody has access that they have not.
            CompanyContext::heldBy($by, $companyIds) !== $companyIds => $this->problemsWithWhoGives($by, $permission, $companyIds) ?: ['not_yours_to_give'],
            array_diff($companyIds, CompanyContext::givenTo($to)) !== [] => ['company_not_theirs'],
            default => [],
        };
    }

    /**
     * Whether this person may hand the permission on for these companies at all.
     *
     * @param  list<int>  $companyIds
     * @return list<string>
     */
    private function problemsWithWhoGives(User $by, string $permission, array $companyIds): array
    {
        return match (true) {
            $by->actsAsOwner() => [],
            in_array($permission, Permissions::givenByAnOwnerOnly(), true) => ['only_an_owner_gives_this'],
            Escalation::beyondFor($by, $permission, $companyIds) !== null => ['not_yours_to_give'],
            default => [],
        };
    }

    /**
     * And until the day asked for.
     *
     * @param  list<int>  $companyIds
     * @return list<string>
     */
    private function problemsWithTheGiver(User $by, string $permission, array $companyIds, ?CarbonImmutable $until): array
    {
        $problems = $this->problemsWithWhoGives($by, $permission, $companyIds);

        if ($problems !== [] || $by->actsAsOwner() || in_array($permission, $by->grantedPermissionKeys(), true)) {
            return $problems;
        }

        $own = $this->open(UserCompanyPermission::query())
            ->where('user_id', $by->id)
            ->whereIn('company_id', $companyIds)
            ->whereRelation('permission', 'key', $permission)
            ->min('expires_at');

        return $own !== null && ($until === null || $until->greaterThan(CarbonImmutable::parse($own))) ? ['longer_than_your_own'] : [];
    }

    /**
     * What this person was given already that would count in the same time.
     *
     * @param  list<int>  $companyIds
     * @return Collection<int, UserCompanyPermission>
     */
    private function overlapping(User $of, int $permissionId, array $companyIds, CarbonImmutable $from, ?CarbonImmutable $until): Collection
    {
        return $this->open(UserCompanyPermission::query())
            ->where('user_id', $of->id)
            ->where('permission_id', $permissionId)
            ->whereIn('company_id', $companyIds)
            ->where(static fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $from))
            ->when($until !== null, static fn (Builder $q) => $q->where('starts_at', '<', $until))
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * Those that could still open something, now or on a day to come.
     *
     * @param  Builder<UserCompanyPermission>  $query
     * @return Builder<UserCompanyPermission>
     */
    private function open(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')->where(static fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
