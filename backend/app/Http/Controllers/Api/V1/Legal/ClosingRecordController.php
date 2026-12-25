<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Closing\ChecklistRegistry;
use App\Domain\Legal\Closing\ClosingApproval;
use App\Domain\Legal\Closing\ClosingAuthority;
use App\Domain\Legal\Closing\ClosingExceptions;
use App\Domain\Legal\Closing\ClosingHistory;
use App\Domain\Legal\Closing\ClosingPeople;
use App\Domain\Legal\Closing\ClosingProblems;
use App\Domain\Legal\Closing\ClosingSnapshot;
use App\Domain\Legal\Closing\ClosingVersions;
use App\Domain\Legal\Work\WorkHolder;
use App\Http\Controllers\Controller;
use App\Http\Support\CompanyGrantView;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserCompanyPermission;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What stays on record about a close: everything that was done with it, each version of it as it was
 * signed, and who may prepare, review and approve the books of which company.
 *
 * Reading only. A permission for one company is given and taken back where every such permission is.
 */
class ClosingRecordController extends Controller
{
    /** The latest first, each act with who did it and the version of the period it belongs to. */
    public function history(Request $request, ClosingPeriod $period): JsonResponse
    {
        ['rows' => $rows, 'more' => $more] = ClosingHistory::of($period, $this->user($request));

        return response()->json(['data' => $rows, 'meta' => ['more' => $more]]);
    }

    /**
     * One version of the period, and what it was signed on: the checklist, what was asked for, what
     * was explained and what was accepted as missing, as they stood on that day and not as they are.
     */
    public function version(Request $request, ClosingPeriod $period, int $number, ClosingSnapshot $figures): JsonResponse
    {
        $version = array_values(array_filter(ClosingVersions::described($period), static fn (array $one): bool => $one['number'] === $number))[0] ?? null;

        if ($version === null) {
            return response()->json(['error' => 'not_found', 'problems' => ['unknown:version'], 'details' => ClosingProblems::explain(['unknown:version'])], 404);
        }

        $kept = $version['figures_digest'] === null ? null : $figures->kept($period, (string) $version['figures_digest'])?->answer();

        return response()->json(['data' => [
            ...$version,
            // Null where it was signed before the figures were kept with a signature.
            'signed_on' => $kept === null ? null : self::signedOn($kept, $this->user($request)),
        ]]);
    }

    /**
     * Who may take which part of a close, company by company, and what was given to whom until when.
     *
     * Each company stands on its own. An owner is also told whom they could give a part of it to.
     */
    public function authority(Request $request, CompanyContext $companies, ClosingAuthority $authority): JsonResponse
    {
        $reader = $this->user($request);

        return response()->json([
            'data' => [
                'companies' => $companies->companies()
                    ->map(static function (Company $company) use ($authority): array {
                        $holders = $authority->holders(Book::ofCompany($company));

                        return ['id' => (int) $company->id, 'name' => $company->displayName(), 'holders' => $holders, 'approvers' => count($holders['approve'])];
                    })->values()->all(),
                // The companies that are not on Odoo. Nothing is given for one of them alone, because a grant
                // names an Odoo company, so each part is held with a role, by an owner or by an engagement.
                'own_books' => $authority->ownBooks()
                    ->map(static function (LegalEntity $entity) use ($authority): array {
                        $holders = $authority->holders(Book::ofEntity($entity));

                        return ['id' => (int) $entity->id, 'name' => $entity->displayName(), 'name_ar' => $entity->displayName('ar'), 'holders' => $holders, 'approvers' => count($holders['approve'])];
                    })->values()->all(),
                'delegations' => $authority->delegations()->map(static fn (UserCompanyPermission $grant): array => self::delegation($grant, $reader))->values()->all(),
                'may_give' => self::offers($authority->mayGive($reader)),
            ],
            'meta' => [
                'parts' => array_map(
                    static fn (string $part): array => ['part' => $part] + CompanyGrantView::permission(ClosingPeople::PERMISSION[$part]),
                    array_keys(ClosingPeople::PERMISSION),
                ),
                // How many it takes to approve a year, open a period again or accept what is missing.
                'approvers_of_a_sensitive_decision' => ClosingApproval::MOST_APPROVERS,
            ],
        ]);
    }

    /**
     * What was given to whom. Why, and why it ended, is between the owners, the person and whoever gave
     * it: everybody else is told that it stands and until when.
     *
     * @return array<string, mixed>
     */
    private static function delegation(UserCompanyPermission $grant, User $reader): array
    {
        $holder = $grant->user;
        $row = $holder === null ? [] : CompanyGrantView::of($grant, $holder);
        $isTheirs = $reader->actsAsOwner() || in_array((int) $reader->id, [(int) $grant->user_id, (int) $grant->granted_by], true);

        if (! $isTheirs) {
            $row['purpose'] = null;
            $row['ended'] = $row['ended'] === null ? null : array_replace($row['ended'], ['reason' => null, 'reason_ar' => null]);
        }

        return [
            ...$row,
            'part' => array_search($row['permission']['key'], ClosingPeople::PERMISSION, true),
            'person' => ['id' => (int) $grant->user_id, 'name' => $holder?->name],
        ];
    }

    /**
     * @param  list<array{person: User, for: array<string, list<int>>}>  $offers
     * @return list<array{id: int, name: string, sign_in: string|null, for: array<string, list<int>>}>
     */
    private static function offers(array $offers): array
    {
        return array_map(
            static fn (array $person, array $offer): array => [...$person, 'for' => $offer['for']],
            WorkHolder::listed(new Collection(array_column($offers, 'person'))),
            $offers,
        );
    }

    /**
     * @param  array<string, mixed>  $kept
     * @return array<string, mixed>
     */
    private static function signedOn(array $kept, User $reader): array
    {
        return [
            'books_read_at' => $kept['books_read_at'],
            'checklist' => $kept['checklist']['items'],
            'missing_data' => $kept['missing_data'],
            'accepted_as_missing' => array_map(static fn (array $one): array => ClosingExceptions::shownTo($reader, $one), $kept['accepted_as_missing'] ?? []),
            // What somebody said about a finding says what was found.
            'explained' => $reader->hasPermission(Permissions::FINANCE_VIEW) ? array_values(array_map(
                static fn (array $finding): array => [
                    'key' => $finding['key'],
                    'label' => $finding['label'] ?? null,
                    'label_ar' => $finding['label_ar'] ?? null,
                    ...array_intersect_key($finding['explanation'], array_flip(['explanation', 'explained_by', 'explained_at'])),
                ],
                array_filter($kept['reconciliation']['findings'], static fn (array $finding): bool => ($finding['explanation'] ?? null) !== null
                    && ChecklistRegistry::mayReadCheck($reader, (string) $finding['key'])),
            )) : null,
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
