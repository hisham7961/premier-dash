<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityAccessDesk;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Advisers\EngagementDesk;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Who reaches a legal person's records, and giving or ending that by hand.
 *
 * Nobody is offered as a choice: the answer lists who already reaches this legal person, and a new
 * reader is named by the name they sign in with. A list to choose from would show the staff of
 * companies the person asking has never been given.
 */
final class LegalEntityAccessController extends Controller
{
    public function __construct(
        private readonly LegalEntityAccessDesk $desk,
        private readonly CompanyContext $companies,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        $people = $this->desk->throughCompanies($entity);
        $named = array_values(array_intersect(array_keys($people), $this->companies->nameableCompanyIds()));
        $names = Company::query()->whereKey($named)->get()->keyBy('id');

        return response()->json([
            'data' => [
                'entity' => ['id' => (int) $entity->id, 'name' => $entity->name, 'name_ar' => $entity->name_ar],
                'owners' => $this->desk->owners()->map(fn (User $owner): array => $this->person($owner, $reader))->all(),
                'companies' => array_map(fn (int $id): array => [
                    'company' => ['id' => $id, 'name' => (string) $names[$id]?->displayName()],
                    'people' => $people[$id]->map(fn (User $person): array => $this->person($person, $reader))->all(),
                ], $named),
                // Said and not named: whoever holds only one of a legal person's companies should
                // know that others reach these records, and not who they are.
                'companies_not_named' => count($people) - count($named),
                'grants' => $this->desk->grants($entity)->map(fn (UserLegalEntityAccess $grant): array => $this->grant($grant, $reader))->all(),
            ],
            'meta' => [
                'as_of' => CarbonImmutable::now()->toIso8601String(),
                // What this reader may give, and a name for the other kind too: a list shows both.
                'kinds' => array_map(static fn (string $kind): array => ['key' => $kind] + self::words('kind', $kind), $this->mayGive($reader)),
                'words' => array_combine(UserLegalEntityAccess::KINDS, array_map(static fn (string $kind): array => self::words('kind', $kind), UserLegalEntityAccess::KINDS)),
                'latest_end_for_an_advisor' => LegalEntityAccessDesk::longestForAnAdvisor()->setTimezone($this->zone())->toDateString(),
            ],
        ]);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'sign_in_name' => ['required', 'string', 'max:190'],
            'kind' => ['required', Rule::in(UserLegalEntityAccess::KINDS)],
            'purpose' => ['required', 'string', 'max:500'],
            'until' => ['nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $by */
        $by = $request->user();

        // The last day is a day here, not in Greenwich, and it counts to its end.
        $until = isset($asked['until'])
            ? CarbonImmutable::parse($asked['until'], $this->zone())->endOfDay()->utc()
            : null;

        [$grant, $problems] = $this->desk->give($by, $entity, $asked['sign_in_name'], $asked['kind'], $asked['purpose'], $until);

        if ($grant === null) {
            return $this->refused($problems);
        }

        // What it was for is left out. It is in the grant, for the people who may read that.
        $this->audit->log('legal.entity.access_granted', $grant, [], [
            'person_id' => (int) $grant->user_id,
            'kind' => $grant->kind,
            'until' => $grant->expires_at?->toIso8601String(),
            'replaces' => $grant->replaces_id,
        ], $by);

        return response()->json(['data' => $this->grant($grant->load(LegalEntityAccessDesk::SHOWN_WITH), $by)], 201);
    }

    public function revoke(Request $request, LegalEntity $entity, int $grant, EngagementDesk $engagements): JsonResponse
    {
        // Before the reason is looked at. "You left out the reason" about somebody else's grant
        // would say that there is one.
        /** @var UserLegalEntityAccess $row */
        $row = UserLegalEntityAccess::query()->where('legal_entity_id', $entity->id)->findOrFail($grant);

        $asked = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        /** @var User $by */
        $by = $request->user();

        // An engagement ends with everything asked under it, whichever page it is ended on.
        [$ended, $problems] = $row->isAnEngagement()
            ? $engagements->end($by, $row, $asked['reason'])
            : $this->desk->takeBack($by, $row, $asked['reason']);

        if ($ended === null) {
            return $this->refused($problems);
        }

        $this->audit->log('legal.entity.access_revoked', $ended, [], [
            'person_id' => (int) $ended->user_id,
            'kind' => $ended->kind,
        ], $by);

        return response()->json(['data' => $this->grant($ended->load(LegalEntityAccessDesk::SHOWN_WITH), $by)]);
    }

    /** @return array<string, mixed> */
    private function grant(UserLegalEntityAccess $grant, User $reader): array
    {
        $endedAt = $grant->revoked_at ?? ($grant->expires_at?->isPast() ? $grant->expires_at : null);

        return [
            'id' => (int) $grant->id,
            // A grant goes with the account it was given to, so there always is one.
            'person' => $this->person($grant->user, $reader),
            'kind' => $grant->kind,
            'purpose' => $grant->purpose,
            'given_by' => $grant->grantedBy?->name,
            'given_at' => $grant->created_at?->toIso8601String(),
            'expires_at' => $grant->expires_at?->toIso8601String(),
            'stands' => $grant->stands(),
            'ended' => $endedAt === null ? null : [
                'at' => $endedAt->toIso8601String(),
                // Run out by itself, or ended by somebody. A replaced one names the grant after it.
                'by' => $grant->revokedBy?->name,
                'reason' => $grant->revoked_reason,
                'ran_out' => $grant->revoked_at === null,
            ],
            'replaces' => $grant->replaces_id === null ? null : (int) $grant->replaces_id,
        ];
    }

    /** @return array{id: int, name: string, you: bool, opens_the_centre: bool} */
    private function person(User $person, User $reader): array
    {
        return [
            'id' => (int) $person->id,
            'name' => (string) $person->name,
            'you' => $person->is($reader),
            // Reaching a legal person is half of it. Without the permission to open the legal
            // centre there is no page on which these records would be shown.
            'opens_the_centre' => $person->is_active && $person->hasPermission(Permissions::LEGAL_VIEW),
        ];
    }

    /** @return list<string> */
    private function mayGive(User $reader): array
    {
        return array_keys(array_filter(
            LegalEntityAccessDesk::COSTS,
            static fn (string $permission): bool => $reader->hasPermission($permission),
        ));
    }

    private function zone(): string
    {
        return (string) config('premier.business_timezone', 'Asia/Kuwait');
    }

    /** @return array{en: string, ar: string} */
    private static function words(string $group, string $key): array
    {
        return ['en' => (string) trans("legal_access.{$group}.{$key}", [], 'en'), 'ar' => (string) trans("legal_access.{$group}.{$key}", [], 'ar')];
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return response()->json([
            'error' => 'unprocessable',
            'message' => implode(' ', array_map(static fn (string $problem): string => (string) __("legal_access.problem.{$problem}"), $problems)),
            'problems' => $problems,
            'details' => array_map(static fn (string $problem): array => ['key' => $problem] + self::words('problem', $problem), $problems),
        ], 422);
    }
}
