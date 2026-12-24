<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\EntityBooks;
use App\Models\AiAttachment;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\AppSetting;
use App\Models\AuditLog;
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
use App\Models\LegalModuleSwitch;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;
use App\Models\LegalTaxAdjustment;
use App\Models\LegalTaxBookEntry;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxPeriodResult;
use App\Models\LegalTaxPlaceFigure;
use App\Models\LegalTaxProvision;
use App\Models\LegalTaxRefundClaim;
use App\Models\RelatedParty;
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
        CrossBorderDetermination::class, CrossBorderFact::class, CrossBorderPresence::class, RelatedParty::class,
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
     * @param  non-empty-list<int>  $ids
     * @return array<int, string>
     */
    private function read(TowerScope $scope, array $ids): array
    {
        $theirs = $scope->entities->map(static fn (LegalEntity $entity): array => EntityBooks::verifiedCompanies($entity))->all();
        $companyIds = array_values(array_unique(array_merge(...array_values($theirs))));
        $everybody = implode('/', [self::SHAPE, config('app.version'), app()->getLocale(), $this->reader($scope), json_encode(self::everybodys(), JSON_THROW_ON_ERROR)]);
        $records = self::moved(self::OF_A_COMPANY, 'legal_entity_id', $ids);
        $itself = LegalEntity::query()->whereKey($ids)->toBase()
            ->selectRaw('id as whose, '.sprintf(self::STATE, 'legal_entities'))->groupBy('id')->pluck('state', 'whose');
        $said = AuditLog::query()->whereIn('legal_entity_id', $ids)->groupBy('legal_entity_id')->toBase()
            ->selectRaw('legal_entity_id as whose, max(id) as last')->pluck('last', 'whose');
        // Its lines come and go and are never changed, and a year of them is many.
        $lines = LegalAccountingImport::query()->whereIn('legal_accounting_imports.legal_entity_id', $ids)->toBase()
            ->join('legal_accounting_entries as line', 'line.legal_accounting_import_id', '=', 'legal_accounting_imports.id')
            ->groupBy('legal_accounting_imports.legal_entity_id')
            ->selectRaw("legal_accounting_imports.legal_entity_id as whose, count(*) || ' ' || max(line.id) as state")->pluck('state', 'whose');
        $books = $companyIds === [] ? [] : $this->books->of($companyIds);
        $aboutBooks = $companyIds === [] ? [] : self::moved(self::OF_ITS_BOOKS, 'company_id', $companyIds, static fn (Records $about): Records => in_array(
            $about->getModel()::class, self::OF_A_COMPANY, true,
        ) ? $about->whereNull($about->qualifyColumn('legal_entity_id')) : $about);
        $rests = [];

        foreach ($scope->entities as $id => $entity) {
            $rests[(int) $id] = hash('sha256', json_encode([
                $everybody, (int) $id, $scope->dayOf($entity), $itself[$id] ?? '', $said[$id] ?? 0, $lines[$id] ?? '', $records[$id] ?? [],
                array_map(static fn (int $company): array => [$company, $books[$company] ?? '', $aboutBooks[$company] ?? []], $theirs[$id]),
            ], JSON_THROW_ON_ERROR));
        }

        return $rests;
    }

    /** Who asks, about which day and place, with what in view, and everything on record that decides what they may see. */
    private function reader(TowerScope $scope): string
    {
        $may = $scope->reader?->authorityOnRecord() ?? [];
        sort($may);
        $tax = $scope->tax();

        return hash('sha256', json_encode([
            $scope->reader?->id, $may, $scope->reader?->isFromOutside(), $this->authority->isForAFile(),
            $scope->seesExposure, $tax->recorded, $tax->modelled, $scope->placeId, $scope->now->toDateString(),
            $this->entities->user()?->id, $this->entities->ids(), $this->entities->grantedIds(), $this->entities->givenWhole(),
            $this->companies->user()?->id, $this->companies->ids(), $this->companies->isUnscoped(), $this->companies->nameableCompanyIds(), $this->companies->grantedIds(),
        ], JSON_THROW_ON_ERROR));
    }

    /** @return array<string, string> by table */
    private static function everybodys(): array
    {
        // How far the notices have got is written every few minutes and says nothing about a company.
        $moved = self::together(array_map(static fn (string $class): Builder => self::state(
            $class::query()->when($class === AppSetting::class, static fn (Records $all): Records => $all->where('group', '!=', 'notifications')),
        ), self::OF_EVERYBODY))->pluck('state', 'held_in')->all();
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
            $records = $class::query();
            $column = $records->qualifyColumn($by);
            $asked[] = self::state(($narrowed ?? static fn (Records $all): Records => $all)($records->whereIn($column, $ids))->groupBy($column), $column);
        }

        $moved = [];

        foreach (self::together($asked)->get() as $row) {
            $moved[(int) $row->whose][(string) $row->held_in] = (string) $row->state;
        }

        return array_map(static function (array $tables): array {
            ksort($tables);

            return $tables;
        }, $moved);
    }

    /** @param  Records<covariant Model>  $records */
    private static function state(Records $records, ?string $whose = null): Builder
    {
        $table = $records->getModel()->getTable();

        return $records->toBase()->selectRaw("'{$table}' as held_in, ".($whose === null ? '' : $whose.' as whose, ').sprintf(self::STATE, $table));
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
