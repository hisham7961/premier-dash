<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Calendar\Dates\ApprovalDates;
use App\Domain\Legal\Monitoring\SourceHealth;
use App\Domain\Legal\Outward\OutwardRequests;
use App\Domain\Legal\Products\ProductRequests;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\RequestedRecords;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Support\PeriodName;
use App\Models\Approval;
use App\Models\Company;
use App\Models\ConsolidationGroup;
use App\Models\LegalCorrespondence;
use App\Models\LegalEntity;
use App\Models\LegalSource;
use App\Models\Scopes\ApprovalScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * What waits for a person and has no day of its own: a decision somebody asked for, and an official
 * source that nobody is reading.
 *
 * A decision is told to whoever could give it now, which the gate says: not to somebody who asked for
 * it, prepared it or took another step of it where two people are needed, nor to anybody where only
 * the person it names can answer.
 */
final class WaitingNotices
{
    use BidiText;

    /**
     * What is decided on a page of the business, and what that page asks for beside the permission to
     * decide. Whoever opens it is told by a notice that leads there. The list of the centre holds these
     * requests too, and is where somebody goes who may decide and does not open the page.
     */
    public const ON_ITS_PAGE = [
        ApprovalOperation::PLANNED_CASH_APPROVE => [Permissions::FINANCE_VIEW, Permissions::DASHBOARD_VIEW],
        ApprovalOperation::REORDER_APPROVE => [Permissions::INVENTORY_VIEW, Permissions::DASHBOARD_VIEW],
        ApprovalOperation::EXPENSE_KIND_APPROVE => [Permissions::FINANCE_VIEW_EXPENSES],
        ApprovalOperation::TAX_SETTINGS_CHANGE => [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_REGISTRATIONS],
        ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE => [Permissions::FINANCE_VIEW_CONSOLIDATION],
        ApprovalOperation::CONSOLIDATION_POLICY_APPROVE => [Permissions::FINANCE_VIEW_CONSOLIDATION],
        ApprovalOperation::CONSOLIDATION_CHART_APPROVE => [Permissions::FINANCE_VIEW_CONSOLIDATION],
        ApprovalOperation::CONSOLIDATION_ADJUSTMENT_APPROVE => [Permissions::FINANCE_VIEW_CONSOLIDATION],
    ];

    /** @var EloquentCollection<int, User>|null everybody who signs in */
    private ?EloquentCollection $people = null;

    public function __construct(
        private readonly ApprovalGate $gate,
        private readonly ProductRequests $products,
        private readonly OutwardRequests $outside,
    ) {}

    /** @return list<Candidate> the requests about this entity, or about none and no company either */
    public function decisions(?LegalEntity $entity): array
    {
        $whose = $entity === null ? null : ['en' => $entity->displayName('en'), 'ar' => $entity->displayName('ar')];

        $requests = self::pending()
            ->when(
                $entity === null,
                static fn ($q) => $q->where('scope_kind', Approval::SCOPE_GLOBAL),
                static fn ($q) => $q->where('scope_kind', Approval::SCOPE_LEGAL_ENTITY)->where('legal_entity_id', $entity?->id),
            )
            ->orderBy('id')->get();
        // One about a product or a return is for whoever reaches the company it is of, and not for the whole entity.
        $companies = $this->products->companiesOf($requests) + $this->outside->companiesOf($requests);
        // And one about a letter, or about papers that would go out, for whoever reaches what came under several.
        $papers = $this->outside->cameUnder($requests);
        $aboutLetters = $requests->where('subject_type', LegalCorrespondence::class)->pluck('subject_id', 'id');
        $letters = LegalCorrespondence::query()->with('paperAsFiled')->findMany($aboutLetters->unique()->values()->all())->keyBy('id');

        return $requests
            ->map(fn (Approval $request): Candidate => $this->decision(
                NotificationTypes::LEGAL_APPROVAL_PENDING, $request, $whose, keptBy: $companies[(int) $request->id] ?? null,
                filedUnder: $letters->get((int) $aboutLetters->get($request->id))?->filedUnder() ?? $papers[(int) $request->id] ?? [],
            ))
            ->all();
    }

    /**
     * @param  list<int>  $companyIds
     * @return list<Candidate> the requests about a company and no legal entity
     */
    public function decisionsOf(array $companyIds): array
    {
        return $this->ofCompanies(NotificationTypes::LEGAL_APPROVAL_PENDING, $companyIds, self::pending());
    }

    /**
     * @param  list<int>  $companyIds
     * @return list<Candidate> those of them that are decided on a page of the business, leading there
     */
    public function onTheirPages(array $companyIds): array
    {
        return $this->ofCompanies(
            NotificationTypes::DECISION_WAITING,
            $companyIds,
            self::pending()->whereIn('operation', array_keys(self::ON_ITS_PAGE)),
        );
    }

    /**
     * What a group of companies is added up by and somebody has put up for approval.
     *
     * It says something of every company of the group, so it is told to whoever holds all of them. A
     * group that was put away is only read, and nothing of it waits.
     *
     * The scope of these requests asks for a permission of the reader. There is no reader here, and each
     * person is asked for it before they are told.
     *
     * @return list<Candidate>
     */
    public function ofGroups(): array
    {
        $groups = ConsolidationGroup::query()->whereNull('archived_at')->get()->keyBy('id');
        $requests = self::pending()->withoutGlobalScope(ApprovalScope::class)
            ->where('scope_kind', Approval::SCOPE_CONSOLIDATION)->whereIn('consolidation_group_id', $groups->keys())
            ->orderBy('id')->get();
        $pages = array_filter(RequestedRecords::pagesOf($requests));

        return $requests->whereIn('id', array_keys($pages))
            ->map(function (Approval $request) use ($groups, $pages): Candidate {
                $group = $groups->get($request->consolidation_group_id);

                return $this->decision(
                    NotificationTypes::DECISION_WAITING,
                    $request,
                    ['en' => $group->name('en'), 'ar' => $group->name('ar')],
                    $pages[(int) $request->id],
                    $group->companyIds(),
                );
            })
            ->values()->all();
    }

    /**
     * @param  list<int>  $companyIds
     * @param  Builder<Approval>  $asked
     * @return list<Candidate>
     */
    private function ofCompanies(string $type, array $companyIds, Builder $asked): array
    {
        $names = Company::query()->whereKey($companyIds)->get()->keyBy('id');
        $requests = $asked->where('scope_kind', Approval::SCOPE_COMPANY)->whereIn('company_id', $companyIds)->orderBy('id')->get();
        $pages = array_filter(RequestedRecords::pagesOf($requests->whereIn('operation', array_keys(self::ON_ITS_PAGE))));

        return $requests
            ->when($type === NotificationTypes::DECISION_WAITING, static fn (Collection $all): Collection => $all->whereIn('id', array_keys($pages)))
            ->map(function (Approval $request) use ($type, $names, $pages): Candidate {
                $name = $names->get($request->company_id)?->displayName();

                return $this->decision($type, $request, $name === null ? null : ['en' => $name, 'ar' => $name], $pages[(int) $request->id] ?? null);
            })
            ->values()->all();
    }

    /**
     * Not the ones for an operation a guardrail holds: the guardrail says that itself, and says it
     * again when nobody has answered. What an office of the workforce asks is told by that office.
     *
     * @return Builder<Approval>
     */
    private static function pending(): Builder
    {
        return Approval::query()->pending()->where('operation', '!=', ApprovalOperation::GUARDRAIL_RELEASE)->whereNotIn('operation', ApprovalOperation::OF_THE_WORKFORCE);
    }

    /** @return list<Candidate> */
    public function sources(): array
    {
        return LegalSource::query()->where('review_state', LegalSource::ACCEPTED)->orderBy('id')->get()
            ->filter(static fn (LegalSource $source): bool => SourceHealth::isStale($source))
            ->map(static function (LegalSource $source): Candidate {
                $health = SourceHealth::of($source);
                $last = $source->last_succeeded_at?->toDateString();
                $body = static fn (string $locale): string => (string) __(
                    'monitoring.notice_source.'.($last === null ? 'never' : 'since'),
                    ['source' => self::isolated($locale === 'ar' ? ($source->name_ar ?? $source->name) : $source->name), 'on' => $last === null ? '' : PeriodName::day($last, $locale)],
                    $locale,
                );

                return new Candidate(
                    type: NotificationTypes::LEGAL_SOURCE_UNREACHABLE,
                    companyId: null,
                    // Read again and lost again is a second event. Unread for a month is still one.
                    dedupeKey: 'legal_source:'.$source->id.':'.$health.':'.($last ?? 'never'),
                    severity: 'warning',
                    title: (string) __('monitoring.notice_source.'.$health, [], 'en'),
                    titleAr: (string) __('monitoring.notice_source.'.$health, [], 'ar'),
                    body: $body('en'),
                    bodyAr: $body('ar'),
                    data: ['legal_source_id' => (int) $source->id, 'health' => $health, 'last_read_on' => $last],
                    deepLink: RecordPage::about($source),
                    ageExempt: true,
                    announceOnFirstRun: true,
                );
            })
            ->values()->all();
    }

    /**
     * @param  array{en: string, ar: string}|null  $whose
     * @param  ?string  $page  where it is decided, if that is a page of the business
     * @param  list<int>  $needsCompanies
     * @param  ?int  $keptBy  the company that keeps what it is about, where the request itself names only the entity
     * @param  list<int>  $filedUnder  what the letter or the papers it is about came under
     */
    private function decision(string $type, Approval $request, ?array $whose, ?string $page = null, array $needsCompanies = [], ?int $keptBy = null, array $filedUnder = []): Candidate
    {
        $operation = (string) $request->operation;
        $company = $keptBy ?? ($request->company_id === null ? null : (int) $request->company_id);
        $onItsPage = $type === NotificationTypes::DECISION_WAITING;
        $called = ApprovalDates::called($operation);
        $said = static fn (string $locale): string => (string) __(
            'monitoring.notice_decision.'.($whose === null ? 'law' : 'whose'),
            [
                'what' => $called[$locale], 'whose' => self::isolated($whose[$locale] ?? null),
                'on' => PeriodName::day((string) $request->requested_at?->toDateString(), $locale),
            ],
            $locale,
        );
        $theirs = $this->people()->filter(fn (User $person): bool => $this->gate->mayAnswer($person, $request)
            && ($page === null || self::opensItsPage($person, $request) === $onItsPage)
            && LegalEntityContext::keptFrom($person, (int) $request->legal_entity_id, $filedUnder) === []);

        return new Candidate(
            type: $type,
            companyId: $company,
            // One key for both kinds, so that nobody is told twice of one request.
            dedupeKey: 'legal_approval:'.$request->id,
            severity: 'info',
            title: (string) __('monitoring.notice_decision.title', [], 'en'),
            titleAr: (string) __('monitoring.notice_decision.title', [], 'ar'),
            body: $said('en'),
            bodyAr: $said('ar'),
            data: ['approval_id' => (int) $request->id, 'operation' => $operation],
            deepLink: $onItsPage ? $page : '/legal/approvals?request='.$request->id,
            ageExempt: true,
            announceOnFirstRun: true,
            legalEntityId: $request->legal_entity_id === null ? null : (int) $request->legal_entity_id,
            alsoRequires: self::asksFor($operation, $onItsPage),
            companyDecides: $company !== null,
            notForUserIds: $this->people()->except($theirs->modelKeys())->modelKeys(),
            needsCompanies: $needsCompanies,
        );
    }

    /**
     * What it costs to decide, and to open its page, for as long as the notice is kept.
     *
     * A notice that names the permission to see the tax part of finance asks for the amounts of tax as
     * well. The page of the settings shows none, so that one is asked for only when somebody is told.
     *
     * @return list<string>
     */
    private static function asksFor(string $operation, bool $onItsPage): array
    {
        return array_values(array_diff(array_unique(array_filter([
            ApprovalOperation::permissionFor($operation),
            ...ApprovalOperation::alsoCosts($operation),
            ...($onItsPage ? self::ON_ITS_PAGE[$operation] : []),
        ])), [Permissions::FINANCE_VIEW_TAX]));
    }

    /** Whether it is decided on a page of the business, and this person opens that one. */
    public static function opensItsPage(User $person, Approval $request): bool
    {
        return isset(self::ON_ITS_PAGE[(string) $request->operation]) && collect(self::ON_ITS_PAGE[(string) $request->operation])->every(static fn (string $one): bool => $request->company_id === null
            ? $person->hasPermission($one)
            : CompanyAuthority::holds($person, $one, (int) $request->company_id));
    }

    /** @return EloquentCollection<int, User> */
    private function people(): EloquentCollection
    {
        return $this->people ??= User::query()->where('is_active', true)
            ->with(['role.permissions', 'permissionOverrides', 'companyAccess'])
            ->get();
    }
}
