<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who reaches a legal person's records, and the two acts that change it by hand.
 *
 * Most people reach one through a company they already hold, and that is changed where companies are
 * given out. This is for the rest: a legal person with no company here, one that is only planned,
 * and somebody from outside the business who is to read one file and nothing else.
 *
 * Nobody hands on more than they have themselves, for longer than they have it, or to themselves.
 */
final class LegalEntityAccessDesk
{
    /** What each kind of grant costs the person giving it. */
    public const COSTS = [
        UserLegalEntityAccess::COLLEAGUE => Permissions::LEGAL_MANAGE_ENTITIES,
        UserLegalEntityAccess::ADVISOR => Permissions::LEGAL_MANAGE_ADVISORS,
    ];

    /** What a grant is read with, so that naming the person and what they may open asks nothing more. */
    public const SHOWN_WITH = ['user.role.permissions', 'user.permissionOverrides', 'grantedBy:id,name', 'revokedBy:id,name'];

    private const LEAST_PURPOSE = 10;

    /**
     * Give somebody who already has an account direct access to one legal person.
     *
     * Where they hold a grant already, this one takes its place: a longer end is a new decision, by
     * whoever made it, and the old one is kept beside it.
     *
     * @return array{0: UserLegalEntityAccess|null, 1: list<string>}
     */
    public function give(User $by, LegalEntity $entity, string $signInName, string $kind, string $purpose, ?CarbonImmutable $until): array
    {
        $to = $this->account($signInName);
        $problems = [
            ...$this->problemsWithTheGrant($kind, $purpose, $until),
            ...$this->problemsWithTheGiver($by, $entity, $kind, $until),
            ...$this->problemsWithTheReceiver($by, $to, $entity),
        ];

        if ($problems !== [] || $to === null) {
            return [null, array_values(array_unique($problems))];
        }

        return DB::transaction(function () use ($by, $entity, $to, $kind, $purpose, $until): array {
            // Two people giving the same access at once meet here and not at the constraint.
            $held = User::query()->whereKey($to->id)->lockForUpdate()->first();

            // What an account opens is weighed when it is recovered, so it stays as it is until that is over.
            if ($held?->recovering_since !== null) {
                return [null, ['is_being_let_back_in']];
            }

            $before = $this->standingGrant($to, $entity);
            $before?->update(['revoked_at' => now(), 'revoked_by' => $by->id, 'revoked_reason' => trim($purpose)]);

            return [UserLegalEntityAccess::query()->create([
                'user_id' => $to->id,
                'legal_entity_id' => $entity->id,
                'granted_by' => $by->id,
                'kind' => $kind,
                'purpose' => trim($purpose),
                'expires_at' => $until,
                'replaces_id' => $before?->id,
            ]), []];
        });
    }

    /**
     * End a grant now.
     *
     * Either permission will do, whichever kind it is. Closing a door is never the dangerous half.
     *
     * @return array{0: UserLegalEntityAccess|null, 1: list<string>}
     */
    public function takeBack(User $by, UserLegalEntityAccess $grant, string $reason): array
    {
        return DB::transaction(function () use ($by, $grant, $reason): array {
            /** @var UserLegalEntityAccess $row */
            $row = UserLegalEntityAccess::query()->whereKey($grant->id)->lockForUpdate()->firstOrFail();

            if (trim($reason) === '') {
                return [null, ['reason_missing']];
            }

            if (! $row->stands()) {
                return [null, ['already_ended']];
            }

            $row->update(['revoked_at' => now(), 'revoked_by' => $by->id, 'revoked_reason' => trim($reason)]);

            return [$row, []];
        });
    }

    /**
     * Everybody who has been given direct access to this legal person, the newest first.
     *
     * @return Collection<int, UserLegalEntityAccess>
     */
    public function grants(LegalEntity $entity): Collection
    {
        return UserLegalEntityAccess::query()
            ->with(self::SHOWN_WITH)
            ->where('legal_entity_id', $entity->id)
            ->orderByDesc('id')
            ->get();
    }

    /**
     * The people each verified company lets in, by company id.
     *
     * An account that is switched off lets nobody in and is not listed. The owners are not either:
     * they reach everything, and not because of a company.
     *
     * @return array<int, Collection<int, User>>
     */
    public function throughCompanies(LegalEntity $entity): array
    {
        $companies = LegalEntityCompany::query()
            ->where('legal_entity_id', $entity->id)
            ->where('link_state', LegalEntityCompany::VERIFIED)
            ->orderBy('company_id')
            ->pluck('company_id');

        $people = [];

        foreach ($companies as $company) {
            $people[(int) $company] = User::query()
                ->with(['role.permissions', 'permissionOverrides'])
                ->where('is_active', true)
                ->where('is_owner', false)
                ->whereHas('companies', static fn ($held) => $held->whereKey($company))
                ->orderBy('name')
                ->get();
        }

        return $people;
    }

    /** @return Collection<int, User> */
    public function owners(): Collection
    {
        return User::query()->where('is_owner', true)->where('is_active', true)->orderBy('name')->get();
    }

    public static function longestForAnAdvisor(): CarbonImmutable
    {
        return CarbonImmutable::now()->addDays(max(1, (int) config('premier.legal.access.advisor_max_days', 366)));
    }

    /** @return list<string> */
    private function problemsWithTheGrant(string $kind, string $purpose, ?CarbonImmutable $until): array
    {
        $problems = [];

        if (! isset(self::COSTS[$kind])) {
            $problems[] = 'kind_unknown';
        }

        if (mb_strlen(trim($purpose)) < self::LEAST_PURPOSE) {
            $problems[] = 'purpose_too_short';
        }

        if ($until !== null && ! $until->isFuture()) {
            $problems[] = 'end_has_passed';
        }

        if ($kind === UserLegalEntityAccess::ADVISOR) {
            if ($until === null) {
                $problems[] = 'advisor_needs_an_end';
            } elseif ($until->greaterThan(self::longestForAnAdvisor())) {
                $problems[] = 'end_too_far_away';
            }
        }

        return $problems;
    }

    /**
     * Why this person may not hand on what they have here, or nothing. An engagement asks it too.
     *
     * @return list<string>
     */
    public function problemsWithTheGiver(User $by, LegalEntity $entity, string $kind, ?CarbonImmutable $until): array
    {
        if ($by->actsAsOwner()) {
            return [];
        }

        $problems = isset(self::COSTS[$kind]) && ! $by->hasPermission(self::COSTS[$kind]) ? ['kind_not_yours_to_give'] : [];

        if ($this->reachesThroughACompany($by, $entity)) {
            return $problems;
        }

        $own = $this->standingGrant($by, $entity);

        if ($own === null || $own->kind === UserLegalEntityAccess::ADVISOR) {
            return [...$problems, 'not_yours_to_hand_on'];
        }

        if ($own->expires_at !== null && ($until === null || $until->greaterThan($own->expires_at))) {
            $problems[] = 'longer_than_your_own';
        }

        return $problems;
    }

    /** @return list<string> */
    private function problemsWithTheReceiver(User $by, ?User $to, LegalEntity $entity): array
    {
        return match (true) {
            $to === null => ['nobody_signs_in_with_that'],
            $to->is_owner => ['an_owner_reaches_everything'],
            $to->is($by) => ['your_own_access'],
            // What an outside account reaches is an engagement, which also says for what and what it opens.
            $to->isFromOutside() => ['engaged_and_not_let_in'],
            // A second way in would outlast the first, and taking the company away has to be enough.
            $this->reachesThroughACompany($to, $entity) => ['already_through_a_company'],
            default => [],
        };
    }

    /** One answer for an account that does not exist and one that is switched off. */
    private function account(string $signInName): ?User
    {
        $account = User::findBySignInIdentifier($signInName);

        return $account !== null && $account->is_active ? $account : null;
    }

    private function reachesThroughACompany(User $user, LegalEntity $entity): bool
    {
        return LegalEntityCompany::query()
            ->where('legal_entity_id', $entity->id)
            ->where('link_state', LegalEntityCompany::VERIFIED)
            ->whereIn('company_id', DB::table('user_company_access')->where('user_id', $user->id)->select('company_id'))
            ->exists();
    }

    private function standingGrant(User $user, LegalEntity $entity): ?UserLegalEntityAccess
    {
        return StandingGrant::only(
            UserLegalEntityAccess::query()->where('user_id', $user->id)->where('legal_entity_id', $entity->id),
        )->first();
    }
}
