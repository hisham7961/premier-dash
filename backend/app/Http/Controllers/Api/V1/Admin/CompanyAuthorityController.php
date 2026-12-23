<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyAuthorityDesk;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\Company;
use App\Models\User;
use App\Models\UserCompanyPermission;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What one person may do for named companies only, and giving or ending it.
 *
 * Beside the role and what is ticked for the person, which count for every company they reach.
 */
final class CompanyAuthorityController extends Controller
{
    private const WORDS = 'company_authority';

    public function __construct(
        private readonly CompanyAuthorityDesk $desk,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request, User $user): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        $offers = $this->desk->mayGive($reader, $user);
        $companies = Company::query()->whereKey(CompanyContext::givenTo($user))->orderBy('sequence')->orderBy('id')->get()->keyBy('id');

        return response()->json([
            'data' => [
                'user' => ['id' => (int) $user->id, 'name' => $user->name, 'is_owner' => (bool) $user->is_owner, 'from_outside' => $user->isFromOutside()],
                'grants' => $this->desk->grants($user)->map(fn (UserCompanyPermission $grant): array => self::present($grant, $user))->all(),
            ],
            'meta' => [
                'as_of' => CarbonImmutable::now()->toIso8601String(),
                // Only what this reader may really hand to this person, so nothing is offered that is then refused.
                'can_give' => array_values(array_map(static fn (string $key): array => self::permission($key) + [
                    'companies' => array_values(array_map(
                        static fn (int $id): array => ['id' => $id, 'name' => $companies[$id]->displayName()],
                        array_filter($offers[$key], static fn (int $id): bool => isset($companies[$id])),
                    )),
                ], array_keys($offers))),
                'by_company' => array_map(self::permission(...), Permissions::givenByCompany()),
            ],
        ]);
    }

    public function store(Request $request, User $user): JsonResponse
    {
        $asked = $request->validate([
            'permission' => ['required', 'string', 'max:64'],
            'company_ids' => ['required', 'array', 'max:200'],
            'company_ids.*' => ['integer'],
            'purpose' => ['required', 'string', 'max:500'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $by */
        $by = $request->user();

        [$given, $problems] = $this->desk->give(
            $by,
            $user,
            $asked['permission'],
            array_map(intval(...), $asked['company_ids']),
            $asked['purpose'],
            self::day($asked['from'] ?? null)?->startOfDay()->utc(),
            // The last day counts to its end.
            self::day($asked['until'] ?? null)?->endOfDay()->utc(),
        );

        if ($problems !== []) {
            return Refusal::because($problems, self::WORDS);
        }

        foreach ($given as $grant) {
            // One entry for each company, so that whoever answers for it finds it there. What it was
            // for is in the grant, for the people who may read that.
            $this->audit->log('admin.company_authority_given', $grant, context: [
                'person_id' => (int) $grant->user_id,
                'permission' => $asked['permission'],
                'from' => $grant->starts_at->toIso8601String(),
                'until' => $grant->expires_at?->toIso8601String(),
                'replaces' => $grant->replaces_id,
            ], actor: $by, companyId: (int) $grant->company_id);
        }

        return response()->json(['data' => array_map(fn (UserCompanyPermission $grant): array => self::present($grant->load(CompanyAuthorityDesk::SHOWN_WITH), $user->fresh() ?? $user), $given)], 201);
    }

    public function revoke(Request $request, User $user, int $grant): JsonResponse
    {
        // Before the reason is looked at. "You left out the reason" about somebody else's grant
        // would say that there is one.
        /** @var UserCompanyPermission $row */
        $row = UserCompanyPermission::query()->where('user_id', $user->id)->findOrFail($grant);

        $asked = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        /** @var User $by */
        $by = $request->user();

        [$ended, $problems] = $this->desk->takeBack($by, $row, $asked['reason']);

        if ($ended === null) {
            return Refusal::because($problems, self::WORDS);
        }

        $ended->load(CompanyAuthorityDesk::SHOWN_WITH);

        $this->audit->log('admin.company_authority_taken_back', $ended, context: [
            'person_id' => (int) $ended->user_id,
            'permission' => $ended->permission?->key,
        ], actor: $by, companyId: (int) $ended->company_id);

        return response()->json(['data' => self::present($ended, $user->fresh() ?? $user)]);
    }

    /** @return array<string, mixed> */
    private static function present(UserCompanyPermission $grant, User $holder): array
    {
        $key = (string) $grant->permission?->key;
        $endedAt = $grant->revoked_at ?? ($grant->expires_at?->isPast() ? $grant->expires_at : null);
        $code = self::WORDS.'.reasons.'.$grant->revoked_reason;
        $known = $grant->revoked_reason === UserCompanyPermission::COMPANY_TAKEN_AWAY;

        return [
            'id' => (int) $grant->id,
            'permission' => self::permission($key),
            'company' => ['id' => (int) $grant->company_id, 'name' => $grant->company?->displayName()],
            'purpose' => $grant->purpose,
            'given_by' => $grant->grantedBy?->name,
            'given_at' => $grant->created_at?->toIso8601String(),
            'from' => $grant->starts_at->toIso8601String(),
            'until' => $grant->expires_at?->toIso8601String(),
            'state' => match (true) {
                $grant->revoked_at !== null => 'taken_back',
                ! $grant->isOpen() => 'ran_out',
                $grant->stands() => 'counts',
                default => 'begins_later',
            },
            // It stands and opens nothing: the permission it refines is not held for this company.
            'needs' => CompanyAuthority::isInert($holder, $grant) ? array_map(self::permission(...), Permissions::parentsOf($key)) : [],
            'ended' => $endedAt === null ? null : [
                'at' => $endedAt->toIso8601String(),
                'by' => $grant->revokedBy?->name,
                'reason' => $known ? __($code, locale: 'en') : $grant->revoked_reason,
                'reason_ar' => $known ? __($code, locale: 'ar') : $grant->revoked_reason,
            ],
            'replaces' => $grant->replaces_id === null ? null : (int) $grant->replaces_id,
        ];
    }

    /** @return array{key: string, label: string, label_ar: string, description: string, description_ar: string} */
    private static function permission(string $key): array
    {
        [, $label, $labelAr, , $description, $descriptionAr] = Permissions::catalogue()[$key];

        return ['key' => $key, 'label' => $label, 'label_ar' => $labelAr, 'description' => $description, 'description_ar' => $descriptionAr];
    }

    /** A day is a day here, not in Greenwich. */
    private static function day(?string $day): ?CarbonImmutable
    {
        return $day === null ? null : CarbonImmutable::parse($day, (string) config('premier.business_timezone', 'Asia/Kuwait'));
    }
}
