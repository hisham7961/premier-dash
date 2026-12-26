<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\EntityBooks;
use App\Models\AiAttachment;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\CalculationArtifact;
use App\Models\ClosingBlocker;
use App\Models\ClosingChecklistItem;
use App\Models\ClosingDocument;
use App\Models\ClosingException;
use App\Models\ClosingExplanation;
use App\Models\ClosingPeriod;
use App\Models\ClosingVersion;
use App\Models\CompanyTaxSetting;
use App\Models\ConsolidationGroupCompany;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\CrossBorderDetermination;
use App\Models\CrossBorderFact;
use App\Models\CrossBorderPresence;
use App\Models\IntercompanyArrangement;
use App\Models\IntercompanyArrangementEntry;
use App\Models\IntercompanyArrangementEvidence;
use App\Models\Jurisdiction;
use App\Models\LegalAccountingImport;
use App\Models\LegalAdviceRequest;
use App\Models\LegalBookAttestation;
use App\Models\LegalBookBalance;
use App\Models\LegalBookExpectation;
use App\Models\LegalBookGap;
use App\Models\LegalBookRule;
use App\Models\LegalBookSensitiveAccount;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityModuleSwitch;
use App\Models\LegalEntityRegistration;
use App\Models\LegalEntitySuccession;
use App\Models\LegalExchangeRate;
use App\Models\LegalExchangeRateList;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFilingSubmission;
use App\Models\LegalModuleSwitch;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;
use App\Models\LegalTaxAdjustment;
use App\Models\LegalTaxBookEntry;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxPeriodResult;
use App\Models\LegalTaxPlaceFigure;
use App\Models\LegalTaxProvision;
use App\Models\LegalTaxRefundClaim;
use App\Models\LegalTaxRefundStep;
use App\Models\RelatedParty;
use App\Models\RelatedPartyFact;
use App\Models\SupplyClassification;
use App\Models\Task;
use App\Models\TaxCategoryAssignment;
use App\Models\TaxTreaty;
use App\Models\TaxTreatyRate;
use App\Models\TaxTreatyVersion;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Closure;
use Illuminate\Database\Eloquent\Builder as Records;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Everything a company's tax and its readiness for an audit rest on, as one text for each company.
 *
 * What is kept between requests is found under this text, so a figure is worked out again as soon as
 * anything it was made of is another one: a record of the company, the law, the books read from Odoo, the
 * day where the company is, or what its reader may see.
 *
 * Records are not told apart by their time of change, which a job, an import or a statement over many rows
 * can leave as it was, and which two changes within a second share. The database gives every version of a
 * row a place and the number of the transaction that wrote it. Those move with every change, whoever made
 * it and whether or not anybody wrote it down.
 */
final readonly class RestsOn
{
    /** Another one as soon as a release makes these parts of something else, or keeps them in another shape. */
    private const SHAPE = 1;

    /** @var list<class-string<Model>> what is recorded about one company */
    public const OF_A_COMPANY = [
        LegalEntityCompany::class, LegalEntityEstablishment::class, LegalEntityRegistration::class, LegalEntityFact::class,
        LegalEntitySuccession::class, LegalEntityModuleSwitch::class, UserLegalEntityAccess::class,
        LegalObligation::class, LegalObligationEvidence::class, LegalDocument::class, LegalCorrespondence::class, AiAttachment::class,
        LegalAdviceRequest::class, Task::class, Approval::class,
        ClosingPeriod::class, ClosingVersion::class, ClosingBlocker::class, ClosingChecklistItem::class, ClosingDocument::class,
        ClosingException::class, ClosingExplanation::class,
        LegalAccountingImport::class, LegalBookAttestation::class, LegalBookBalance::class, LegalBookExpectation::class,
        LegalBookGap::class, LegalBookRule::class, LegalBookSensitiveAccount::class,
        LegalTaxAdjustment::class, LegalTaxBookEntry::class, LegalTaxCredit::class, LegalTaxPayment::class, LegalTaxPeriodResult::class,
        LegalTaxPlaceFigure::class, LegalTaxProvision::class, LegalTaxRefundClaim::class, SupplyClassification::class,
        LegalTaxRefundStep::class, LegalTaxLiabilityEvent::class, LegalFiling::class, LegalFilingArtifact::class, LegalFilingSubmission::class, CalculationArtifact::class,
        CrossBorderDetermination::class, CrossBorderFact::class, CrossBorderPresence::class, RelatedParty::class, RelatedPartyFact::class,
        IntercompanyArrangement::class, IntercompanyArrangementEntry::class, IntercompanyArrangementEvidence::class,
    ];

    /** @var list<class-string<Model>> what is recorded about its books in Odoo, and names those and not the company */
    public const OF_ITS_BOOKS = [
        Approval::class, Task::class, ClosingPeriod::class, ClosingVersion::class, ClosingBlocker::class, ClosingChecklistItem::class,
        ClosingDocument::class, ClosingException::class, ClosingExplanation::class, TaxCategoryAssignment::class, CompanyTaxSetting::class,
    ];

    /** @var list<class-string<Model>> the law, the rates authorities published and what is decided for everybody */
    public const OF_EVERYBODY = [
        LegalRule::class, LegalRuleVersion::class, LegalSourceVersion::class, CountryPack::class, CountryPackVersion::class, Jurisdiction::class,
        LegalExchangeRateList::class, LegalExchangeRate::class, TaxTreaty::class, TaxTreatyVersion::class, TaxTreatyRate::class,
        LegalModuleSwitch::class, AppSetting::class, User::class, ApprovalEvent::class, ConsolidationGroupCompany::class,
    ];

    /** What signing in writes on the row of a person, which says nothing about a company. */
    private const OF_SIGNING_IN = ['last_login_at', 'last_login_ip', 'failed_login_count', 'locked_until', 'remember_token', 'updated_at'];

    /**
     * What these begin with is the work of an AI office, which changes many times a minute while employees work. No kept
     * answer tells of it: the board of tasks and the requests are read anew each time.
     */
    private const OF_AN_OFFICE = 'workforce.%';

    /** @var list<string> what joins two records of these, and has no record of its own */
    public const LINKS = ['tax_treaty_parties'];

    /** Every version of every row, whoever wrote it. */
    private const STATE = "count(*) || ' ' || coalesce(sum(hashtextextended(%1\$s.ctid::text || ' ' || %1\$s.xmin::text, 0)), 0) as state";

    public function __construct(
        private BooksMoved $books,
        private CompanyContext $companies,
        private LegalEntityContext $entities,
        private AuthorityInView $authority,
    ) {}

    /** @return array<int, string> by company */
    public function of(TowerScope $scope): array
    {
        $ids = $scope->ids();

        return $ids === [] ? [] : $this->entities->once(
            implode(' ', ['what the kept parts rest on', $scope->reader?->id, $scope->placeId, (int) $scope->seesExposure, $scope->now->toIso8601String(), implode(',', $ids)]),
            fn (): array => $this->read($scope, $ids),
        );
    }

    /**
     * The same as one text for a finished answer about the books of these companies: everything above of every
     * company at law behind them, whoever reads it and whether or not they hold all of them.
     *
     * A company at law that keeps no books in Odoo is named beside them. What the answer rests on besides is named by how it says whose it is: by the company at law, by the
     * company in Odoo, or not at all.
     *
     * @param  list<int>  $companyIds
     * @param  array{of_a_company?: list<class-string<Model>>, of_its_books?: list<class-string<Model>>, of_everybody?: list<class-string<Model>>}  $besides
     * @param  list<int>  $entityIds
     */
    public function behind(array $companyIds, ?User $reader, array $besides = [], array $entityIds = []): string
    {
        sort($companyIds);
        sort($entityIds);

        return $this->entities->once(
            implode(' ', ['what a kept answer rests on', $reader?->id, (int) $this->authority->isForAFile(), implode(',', $companyIds), implode(',', $entityIds), hash('sha256', json_encode($besides, JSON_THROW_ON_ERROR))]),
            function () use ($companyIds, $entityIds, $reader, $besides): string {
                $view = $this->view($reader);

                // A company at law stands behind the figures whether or not their reader may open it. Nothing
                // leaves here but how its rows are told apart from what they were.
                $moved = $this->entities->runUnscoped(function () use ($companyIds, $entityIds, $besides): array {
                    $linked = LegalEntityCompany::query()->where('link_state', 'verified');
                    $ids = array_values(array_unique([...$entityIds, ...(clone $linked)->whereIn('company_id', $companyIds)->distinct()->pluck('legal_entity_id')->map(intval(...))->all()]));
                    sort($ids);
                    $theirs = $ids === [] ? [] : $linked->whereIn('legal_entity_id', $ids)->distinct()->pluck('company_id')->map(intval(...))->all();
                    $books = array_values(array_unique([...$companyIds, ...$theirs]));
                    sort($books);
                    $entities = LegalEntity::query()->with('jurisdiction')->whereKey($ids)->orderBy('id')->get();
                    $read = $books === [] ? [] : $this->books->of($books);
                    ksort($read);

                    return [
                        self::everybodys($besides['of_everybody'] ?? []),
                        $entities->map(static fn (LegalEntity $entity): array => [$entity->id, (new EntityClock)->today($entity)->toDateString()])->all(),
                        $ids === [] ? [] : [
                            self::itself($ids), self::lines($ids),
                            self::moved([...self::OF_A_COMPANY, ...($besides['of_a_company'] ?? [])], 'legal_entity_id', $ids),
                        ],
                        $read, $books === [] ? [] : self::aboutBooks($books, $besides['of_its_books'] ?? []),
                    ];
                });

                return hash('sha256', json_encode([self::SHAPE, config('app.version'), app()->getLocale(), $view, $companyIds, $entityIds, $moved], JSON_THROW_ON_ERROR));
            },
        );
    }

    /**
     * @param  non-empty-list<int>  $ids
     * @return array<int, string>
     */
    private function read(TowerScope $scope, array $ids): array
    {
        $theirs = $scope->entities->map(static fn (LegalEntity $entity): array => EntityBooks::verifiedCompanies($entity))->all();
        $companyIds = array_values(array_unique(array_merge(...array_values($theirs))));
        $everybody = implode('/', [self::SHAPE, config('app.version'), app()->getLocale(), $this->reader($scope), json_encode(self::everybodys(), JSON_THROW_ON_ERROR)]);
        $records = self::moved(self::OF_A_COMPANY, 'legal_entity_id', $ids);
        $itself = self::itself($ids);
        $said = AuditLog::query()->whereIn('legal_entity_id', $ids)->groupBy('legal_entity_id')->toBase()
            ->selectRaw('legal_entity_id as whose, max(id) as last')->pluck('last', 'whose');
        $lines = self::lines($ids);
        $books = $companyIds === [] ? [] : $this->books->of($companyIds);
        $aboutBooks = $companyIds === [] ? [] : self::aboutBooks($companyIds);
        $rests = [];

        foreach ($scope->entities as $id => $entity) {
            $rests[(int) $id] = hash('sha256', json_encode([
                $everybody, (int) $id, $scope->dayOf($entity), $itself[$id] ?? '', $said[$id] ?? 0, $lines[$id] ?? '', $records[$id] ?? [],
                array_map(static fn (int $company): array => [$company, $books[$company] ?? '', $aboutBooks[$company] ?? []], $theirs[$id]),
            ], JSON_THROW_ON_ERROR));
        }

        return $rests;
    }

    /**
     * @param  non-empty-list<int>  $ids
     * @return array<int, string> the row of each company
     */
    private static function itself(array $ids): array
    {
        return LegalEntity::query()->whereKey($ids)->toBase()->orderBy('id')
            ->selectRaw('id as whose, '.sprintf(self::STATE, 'legal_entities'))->groupBy('id')->pluck('state', 'whose')->all();
    }

    /**
     * The lines of the books brought in by hand. They come and go and are never changed, and a year of them is many.
     *
     * @param  non-empty-list<int>  $ids
     * @return array<int, string> by company
     */
    private static function lines(array $ids): array
    {
        return LegalAccountingImport::query()->whereIn('legal_accounting_imports.legal_entity_id', $ids)->toBase()
            ->join('legal_accounting_entries as line', 'line.legal_accounting_import_id', '=', 'legal_accounting_imports.id')
            ->groupBy('legal_accounting_imports.legal_entity_id')->orderBy('legal_accounting_imports.legal_entity_id')
            ->selectRaw("legal_accounting_imports.legal_entity_id as whose, count(*) || ' ' || max(line.id) as state")->pluck('state', 'whose')->all();
    }

    /**
     * @param  non-empty-list<int>  $companyIds
     * @param  list<class-string<Model>>  $besides
     * @return array<int, array<string, string>> by company in Odoo, and by table within it
     */
    private static function aboutBooks(array $companyIds, array $besides = []): array
    {
        return self::moved([...self::OF_ITS_BOOKS, ...$besides], 'company_id', $companyIds, static fn (Records $about): Records => in_array(
            $about->getModel()::class, self::OF_A_COMPANY, true,
        ) ? $about->whereNull($about->qualifyColumn('legal_entity_id')) : $about);
    }

    /** Who asks, about which day and place, with what in view, and everything on record that decides what they may see. */
    private function reader(TowerScope $scope): string
    {
        $tax = $scope->tax();

        return hash('sha256', json_encode([
            $this->view($scope->reader), $scope->seesExposure, $tax->recorded, $tax->modelled, $scope->placeId, $scope->now->toDateString(),
        ], JSON_THROW_ON_ERROR));
    }

    /** Whoever reads, with what in view, and everything on record that decides what they may see. */
    private function view(?User $reader): string
    {
        $may = $reader?->authorityOnRecord() ?? [];
        sort($may);

        return hash('sha256', json_encode([
            $reader?->id, $may, $reader?->isFromOutside(), $this->authority->isForAFile(),
            $this->entities->user()?->id, $this->entities->ids(), $this->entities->grantedIds(), $this->entities->givenWhole(),
            $this->companies->user()?->id, $this->companies->ids(), $this->companies->isUnscoped(), $this->companies->nameableCompanyIds(), $this->companies->grantedIds(),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  list<class-string<Model>>  $besides
     * @return array<string, string> by table
     */
    private static function everybodys(array $besides = []): array
    {
        // How far the notices have got is written every few minutes and says nothing about a company.
        $moved = self::together(array_map(static fn (string $class): Builder => is_subclass_of($class, Model::class) ? self::state(
            self::ours($class::query())->when($class === AppSetting::class, static fn (Records $all): Records => $all->where('group', '!=', 'notifications')),
        ) : self::inWords(DB::table($class), $class), [...array_diff(self::OF_EVERYBODY, [User::class]), ...self::LINKS, ...$besides]))->pluck('state', 'held_in')->all();
        // Who recorded something is told by name.
        $moved['users'] = (string) User::query()->withTrashed()->toBase()->selectRaw(
            "count(*) || ' ' || coalesce(sum(hashtextextended((to_jsonb(users) - ?::text[])::text, 0)), 0) as state", ['{'.implode(',', self::OF_SIGNING_IN).'}'],
        )->value('state');
        ksort($moved);

        return $moved;
    }

    /**
     * @param  list<class-string<Model>>  $classes
     * @param  list<int>  $ids
     * @param  (Closure(Records): Records)|null  $narrowed
     * @return array<int, array<string, string>> by company, and by table within it
     */
    private static function moved(array $classes, string $by, array $ids, ?Closure $narrowed = null): array
    {
        $asked = [];

        foreach ($classes as $class) {
            $records = self::ours($class::query());
            $column = $records->qualifyColumn($by);
            $asked[] = self::state(($narrowed ?? static fn (Records $all): Records => $all)($records->whereIn($column, $ids))->groupBy($column), $column);
        }

        $moved = [];

        foreach (self::together($asked)->get() as $row) {
            $moved[(int) $row->whose][(string) $row->held_in] = (string) $row->state;
        }

        ksort($moved);

        return array_map(static function (array $tables): array {
            ksort($tables);

            return $tables;
        }, $moved);
    }

    /**
     * @param  Records<covariant Model>  $records
     * @return Records<covariant Model> without the work of an AI office
     */
    private static function ours(Records $records): Records
    {
        return match ($records->getModel()::class) {
            Task::class => $records->whereNotLike('kind', self::OF_AN_OFFICE),
            Approval::class => $records->whereNotLike('operation', self::OF_AN_OFFICE),
            ApprovalEvent::class => $records->whereNotIn('approval_id', Approval::query()->withoutGlobalScopes()->whereLike('operation', self::OF_AN_OFFICE)->select('id')),
            default => $records,
        };
    }

    /** @param  Records<covariant Model>  $records */
    private static function state(Records $records, ?string $whose = null): Builder
    {
        return self::inWords($records->toBase(), $records->getModel()->getTable(), $whose);
    }

    private static function inWords(Builder $records, string $table, ?string $whose = null): Builder
    {
        return $records->selectRaw("'{$table}' as held_in, ".($whose === null ? '' : $whose.' as whose, ').sprintf(self::STATE, $table));
    }

    /** @param  non-empty-list<Builder>  $asked  one statement for all of them, so that looking costs a page next to nothing */
    private static function together(array $asked): Builder
    {
        $all = array_shift($asked);

        foreach ($asked as $one) {
            $all->unionAll($one);
        }

        return $all;
    }
}
