<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Access\AdviserInvitations;
use App\Domain\Access\Engagement;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\Roles;
use App\Domain\Access\Vouching;
use App\Domain\Navigation\PageRegistry;
use App\Models\AdvisorAccountEvent;
use App\Models\AdvisorInvitation;
use App\Models\AdvisorStanding;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAdviceReview;
use App\Models\Role;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Support\Collection;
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

        // Not through the scope, which hides an entity the moment its engagement ends. The numbers are
        // those of this person's own engagements.
        $names = self::entitiesOf($engagements);

        return $engagements->map(static fn (UserLegalEntityAccess $one): array => self::terms($one) + [
            'entity' => $names[(int) $one->legal_entity_id],
            // What the clients draw their pages from while this engagement is the one chosen.
            'permissions' => $one->stands() ? Engagement::keysOf($one) : [],
            // The pages about the whole entity that were given by name. The others hold what was given one by one.
            'pages' => $one->stands() ? app(AdviserAssignments::class)->registers($adviser, $one) : [],
            'pages_to_take' => $one->stands() ? app(AdviserAssignments::class)->registers($adviser, $one, toTake: true) : [],
            // The single records it opens now, by kind and number.
            'open_records' => (object) app(AdviserAssignments::class)->records($adviser, $one),
            // The pages of the centre it opens now, by area, and those of its areas that stay closed under it.
            ...self::pagesUnder($adviser, $one),
        ])->all();
    }

    /** @return array{open_pages: object, closed_pages: list<string>} */
    private static function pagesUnder(User $adviser, UserLegalEntityAccess $one): array
    {
        $pages = PageRegistry::engagedFor(self::terms($one)['areas'], $one->stands() ? app(AdviserAssignments::class)->registers($adviser, $one) : null);

        return ['open_pages' => (object) $pages['open_pages'], 'closed_pages' => $pages['closed_pages']];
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

    /**
     * The same with who gave each and how it ended, for whoever engages people here.
     *
     * An adviser is one person whichever entity engaged them, so one of these can be for an entity
     * whose companies are not the ones being looked at. It is named and counted all the same: read
     * through the scope it would have no name, and nothing would wait for it. The caller answers for
     * the reader reaching every entity among them.
     *
     * @param  Collection<int, UserLegalEntityAccess>  $engagements
     * @return array<int, array<string, mixed>> by the number of the engagement
     */
    public static function each(Collection $engagements): array
    {
        $names = self::entitiesOf($engagements);
        $open = static fn (string $table): array => DB::table($table)
            ->whereIn('legal_entity_id', array_keys($names))
            ->whereIn('engagement_id', $engagements->pluck('id')->all())
            ->where('state', LegalAdviceReview::OPEN)
            ->groupBy('engagement_id')
            ->selectRaw('engagement_id, count(*) as waiting')
            ->pluck('waiting', 'engagement_id')
            ->all();
        [$reviews, $requests] = [$open((new LegalAdviceReview)->getTable()), $open((new LegalAdviceRequest)->getTable())];

        return $engagements->mapWithKeys(static fn (UserLegalEntityAccess $one): array => [(int) $one->id => self::terms($one) + [
            'entity' => $names[(int) $one->legal_entity_id],
            'adviser' => self::person($one->user),
            'given_by' => $one->grantedBy?->name,
            'given_at' => $one->created_at?->toIso8601String(),
            'approval_id' => $one->approval_id === null ? null : (int) $one->approval_id,
            'ended_by' => $one->revokedBy?->name,
            'ended_because' => $one->revoked_reason,
            'waiting' => [
                'reviews' => (int) ($reviews[$one->id] ?? 0),
                'requests' => (int) ($requests[$one->id] ?? 0),
            ],
        ]])->all();
    }

    /**
     * One of them.
     *
     * @return array<string, mixed>
     */
    public static function whole(UserLegalEntityAccess $engagement): array
    {
        return self::each(collect([$engagement]))[(int) $engagement->id];
    }

    /**
     * What each of these entities is called, by its number.
     *
     * @param  Collection<int, UserLegalEntityAccess>  $engagements
     * @return array<int, array{id: int, name: string, name_ar: string|null}>
     */
    private static function entitiesOf(Collection $engagements): array
    {
        return DB::table('legal_entities')
            ->whereIn('id', $engagements->pluck('legal_entity_id')->unique()->values()->all())
            ->get(['id', 'name', 'name_ar'])
            ->mapWithKeys(static fn (object $entity): array => [(int) $entity->id => [
                'id' => (int) $entity->id, 'name' => (string) $entity->name, 'name_ar' => $entity->name_ar,
            ]])
            ->all();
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
        // One whose maker may no longer have it opens nothing, although its days are not over.
        $state = $invitation->state() === 'open' && ! app(AdviserInvitations::class)->opens($invitation) ? 'ended' : $invitation->state();

        return [
            'state' => $state,
            'state_label' => Words::name('legal_advisers.invitation_state.'.$state),
            'invited_by' => $invitation->invitedBy?->name,
            'invited_at' => $invitation->created_at?->toIso8601String(),
            'expires_at' => $invitation->expires_at?->toIso8601String(),
            'accepted_at' => $invitation->accepted_at?->toIso8601String(),
        ];
    }

    /**
     * Who says that the account is the adviser's own, what ended the last word where none stands, and
     * where else it opens from.
     *
     * @return array<string, mixed>
     */
    public static function vouching(User $adviser): array
    {
        $vouching = app(Vouching::class);
        $given = $vouching->standing($adviser);
        $ended = $given->isEmpty() ? $vouching->endedBy($adviser) : null;

        return [
            'given' => $given->map(static fn (AdvisorAccountEvent $said): array => [
                'id' => (int) $said->id, 'by' => $said->doneBy?->name, 'at' => $said->done_at->toIso8601String(), 'how' => $said->said,
            ])->all(),
            'ended' => $ended === null ? null : Words::text('legal_advisers.vouching_ended.'.$ended->kind) + [
                'by' => $ended->doneBy?->name, 'at' => $ended->done_at->toIso8601String(), 'why' => $ended->said,
            ],
            'linked' => array_map(static fn (string $provider): array => Words::text('legal_advisers.opens_through.'.$provider), $vouching->linkedAt($adviser)),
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
