<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Engagement;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\Roles;
use App\Models\AdvisorInvitation;
use App\Models\AdvisorStanding;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAdviceReview;
use App\Models\Role;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Support\Facades\DB;

/**
 * An engagement as either side of it reads it: whom, for which entity, for what, between which days
 * and what it opens.
 *
 * The adviser is given their own whatever has become of it. Their access page is the one place
 * where an engagement that has ended is still named, so that a door that no longer opens is not a
 * page that is simply missing.
 */
final class EngagementView
{
    /**
     * The engagements of one adviser, one for each entity: the one that stands, or the last there was.
     *
     * @return list<array<string, mixed>>
     */
    public static function ofAdviser(User $adviser): array
    {
        $engagements = app(EngagementInForce::class)->ever($adviser)
            ->groupBy('legal_entity_id')
            ->map(static fn ($rows) => $rows->first(static fn (UserLegalEntityAccess $one): bool => $one->stands()) ?? $rows->first())
            // What can be opened now stands first.
            ->sortBy(static fn (UserLegalEntityAccess $one): int => (int) array_search(Engagement::stateOf($one), [
                Engagement::STANDING, Engagement::NOT_BEGUN, Engagement::ENDED, Engagement::REVOKED,
            ], true))
            ->values();

        // By number and not through the scope, which hides an entity the moment its engagement ends.
        // The numbers are those of this person's own engagements.
        $names = DB::table('legal_entities')
            ->whereIn('id', $engagements->pluck('legal_entity_id')->all())
            ->get(['id', 'name', 'name_ar'])
            ->keyBy('id');

        return $engagements->map(static fn (UserLegalEntityAccess $one): array => self::terms($one) + [
            'entity' => [
                'id' => (int) $one->legal_entity_id,
                'name' => (string) ($names[$one->legal_entity_id]->name ?? ''),
                'name_ar' => $names[$one->legal_entity_id]->name_ar ?? null,
            ],
            // What the clients draw their pages from while this engagement is the one chosen.
            'permissions' => $one->stands() ? Engagement::keysOf($one) : [],
        ])->all();
    }

    /** @return array<string, mixed> */
    public static function terms(UserLegalEntityAccess $engagement): array
    {
        $zone = (string) config('premier.business_timezone', 'Asia/Kuwait');
        $state = Engagement::stateOf($engagement);

        return [
            'id' => (int) $engagement->id,
            'state' => $state,
            'state_label' => Words::name('legal_advisers.state.'.$state),
            'discipline' => $engagement->discipline,
            'discipline_label' => Words::name('legal_advisers.discipline.'.$engagement->discipline),
            'purpose' => $engagement->purpose,
            'from' => ($engagement->starts_at ?? $engagement->created_at)?->setTimezone($zone)->toDateString(),
            'until' => $engagement->expires_at?->setTimezone($zone)->toDateString(),
            'areas' => array_values(array_intersect(Engagement::AREAS, $engagement->areas ?? [])),
            'opens' => Engagement::opened($engagement),
            'copies' => (bool) $engagement->may_take_copies,
            'ended_at' => ($engagement->revoked_at ?? ($state === Engagement::ENDED ? $engagement->expires_at : null))?->toIso8601String(),
        ];
    }

    /** The same with who gave it, and how it ended, for whoever engages people here. */
    public static function whole(UserLegalEntityAccess $engagement): array
    {
        $open = static fn (string $model, array $states): int => $model::query()
            ->where('legal_entity_id', $engagement->legal_entity_id)
            ->where('engagement_id', $engagement->id)
            ->whereIn('state', $states)
            ->count();

        return self::terms($engagement) + [
            'entity' => [
                'id' => (int) $engagement->legal_entity_id,
                'name' => (string) $engagement->legalEntity?->name,
                'name_ar' => $engagement->legalEntity?->name_ar,
            ],
            'adviser' => self::person($engagement->user),
            'given_by' => $engagement->grantedBy?->name,
            'given_at' => $engagement->created_at?->toIso8601String(),
            'approval_id' => $engagement->approval_id === null ? null : (int) $engagement->approval_id,
            'ended_by' => $engagement->revokedBy?->name,
            'ended_because' => $engagement->revoked_reason,
            'waiting' => [
                'reviews' => $open(LegalAdviceReview::class, [LegalAdviceReview::OPEN]),
                'requests' => $open(LegalAdviceRequest::class, [LegalAdviceRequest::OPEN]),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function person(?User $adviser): array
    {
        return [
            'id' => (int) $adviser?->id,
            'name' => (string) $adviser?->name,
            'signs_in_as' => $adviser?->signInIdentifier(),
            'role' => self::roleOf($adviser?->role),
            'active' => (bool) $adviser?->is_active && $adviser?->trashed() === false,
        ];
    }

    /** @return array<string, mixed> */
    public static function invitation(AdvisorInvitation $invitation): array
    {
        $state = $invitation->state();

        return [
            'state' => $state,
            'state_label' => Words::name('legal_advisers.invitation_state.'.$state),
            'invited_by' => $invitation->invitedBy?->name,
            'invited_at' => $invitation->created_at?->toIso8601String(),
            'expires_at' => $invitation->expires_at?->toIso8601String(),
            'accepted_at' => $invitation->accepted_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function standing(AdvisorStanding $standing, string $today): array
    {
        $state = $standing->stateOn($today);

        return [
            'id' => (int) $standing->id,
            'state' => $state,
            'state_label' => Words::name('legal_advisers.standing_state.'.$state),
            'discipline' => $standing->discipline,
            'discipline_label' => Words::name('legal_advisers.discipline.'.$standing->discipline),
            'body' => $standing->body,
            'body_ar' => $standing->body_ar,
            'number' => $standing->number,
            'place' => ['id' => (int) $standing->jurisdiction_id, 'name' => $standing->jurisdiction?->name, 'name_ar' => $standing->jurisdiction?->name_ar],
            'valid_from' => $standing->valid_from?->toDateString(),
            'valid_until' => $standing->valid_until?->toDateString(),
            'attested_by' => $standing->attestedBy?->name,
            'attested_at' => $standing->attested_at?->toIso8601String(),
            'attested_on' => $standing->attested_on,
            'withdrawn_because' => $standing->withdrawn_reason,
        ];
    }

    /**
     * Everything a form asks with, in both languages, so that neither client keeps a list of its own.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function choices(): array
    {
        $named = static fn (string $group, array $keys): array => array_map(
            static fn (string $key): array => ['key' => $key] + Words::name("legal_advisers.{$group}.{$key}"),
            $keys,
        );

        return [
            'roles' => array_map(static fn (string $key): array => ['key' => $key] + Words::name('legal_advisers.role.'.$key), Roles::OUTSIDE),
            'disciplines' => array_map(
                static fn (string $key): array => ['key' => $key, 'usual_areas' => Engagement::USUAL_AREAS[$key]] + Words::name('legal_advisers.discipline.'.$key),
                Engagement::DISCIPLINES,
            ),
            'areas' => $named('area', Engagement::AREAS),
            'categories' => array_map(
                static fn (string $key): array => ['key' => $key] + Words::name('legal_advisers.category.'.$key) + [
                    'means' => __('legal_advisers.category_means.'.$key, locale: 'en'),
                    'means_ar' => __('legal_advisers.category_means.'.$key, locale: 'ar'),
                ],
                array_keys(Engagement::CATEGORIES),
            ),
        ];
    }

    /** @return array<string, mixed>|null */
    private static function roleOf(?Role $role): ?array
    {
        return $role === null ? null : ['key' => $role->key, 'name' => $role->name, 'name_ar' => $role->name_ar];
    }
}
