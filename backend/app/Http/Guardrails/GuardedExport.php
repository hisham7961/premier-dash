<?php

declare(strict_types=1);

namespace App\Http\Guardrails;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Connect\Life\DiagnosisFile;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Views\Asked\Question;
use App\Domain\Enterprise\Views\Files\ViewFile;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailAttempt;
use App\Domain\Reporting\CustomReport;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\Definition\ReportSubjects;
use App\Domain\Strategy\Office\BriefFile;
use App\Domain\Workforce\Costs\CostFile;
use App\Domain\Workforce\Work\ResultFile;
use App\Http\Support\Consolidation\RunFile;
use App\Http\Support\NamedEntities;
use App\Http\Support\OwnBooksDoor;
use App\Models\ClosingPeriod;
use App\Models\ConnectAccount;
use App\Models\ConsolidationRun;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalFormLayout;
use App\Models\LegalTaxonomy;
use App\Models\SavedAnalysis;
use App\Models\StrategyPaperVersion;
use App\Models\TransferPricingWorkpaper;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Providers\Legal\AdvisorPacks;
use App\Providers\Legal\ClosingPackages;
use App\Providers\Legal\FilingDocuments;
use App\Providers\Legal\TaxWorkingRecords;
use App\Providers\Legal\TaxWorkpapers;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * The file somebody is asking for, read off the request before the controller sees it.
 *
 * Which companies and which legal person it is about, what it is called and the days it covers.
 * Null for anything the controller would refuse or would not find, so that a policy is never the
 * first thing somebody hears about a file they may not have.
 */
final class GuardedExport
{
    public const COMPLIANCE_REPORT = 'compliance_report';

    public const AUDIT_FINDINGS = 'audit_findings';

    /** A brief of the strategic center. */
    public const STRATEGY_BRIEF = BriefFile::VIEW;

    /** A page of the connectivity center. */
    public const ENTERPRISE_VIEW = ViewFile::VIEW;

    public const ENTERPRISE_DIAGNOSIS = DiagnosisFile::VIEW;

    public const WORKFORCE_RESULT = ResultFile::VIEW;

    public const WORKFORCE_COSTS = CostFile::VIEW;

    public const WORKPAPER = 'transfer_pricing_workpaper';

    /** What the strategic center found in public sources and what changed there. */
    public const STRATEGY_RESEARCH = 'strategy_research';

    public const CUSTOM_REPORT = 'custom_report';

    public const CLOSING_PACKAGE = 'closing_package';

    public const FILING_DOCUMENT = ReportPackages::FILING;

    public const TAX_WORKPAPER = ReportPackages::TAX_WORKPAPER;

    public const EVIDENCE_PACKAGE = ReportPackages::EVIDENCE;

    public const ADVISOR_PACK = ReportPackages::ADVISOR;

    public const CONSOLIDATION = RunFile::VIEW;

    public const OWN_BOOKS = 'own_books';

    public const FEASIBILITY_PAPER = ReportPackages::FEASIBILITY;

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly ReportSubjects $subjects,
    ) {}

    /** @param  string  $subject  what the route itself is about; `report` where the request names it */
    public function attempt(Request $request, User $user, string $subject): ?GuardrailAttempt
    {
        return match ($subject) {
            self::COMPLIANCE_REPORT => $request->route('entity') === null ? $this->aboutEntities($request, $user) : $this->aboutAnEntity($request, $user, $subject),
            self::AUDIT_FINDINGS, self::WORKPAPER, self::STRATEGY_BRIEF, self::STRATEGY_RESEARCH => $this->aboutAnEntity($request, $user, $subject),
            self::WORKFORCE_RESULT, self::WORKFORCE_COSTS => $this->ofAnOffice($request, $user, $subject),
            self::ENTERPRISE_VIEW => self::ofAView($request, $user),
            self::ENTERPRISE_DIAGNOSIS => self::ofADiagnosis($request, $user),
            self::CUSTOM_REPORT => $this->custom($request, $user),
            self::CLOSING_PACKAGE => $this->package($request, $user),
            self::FILING_DOCUMENT => $this->ofAFiling($request, $user),
            self::TAX_WORKPAPER => $this->ofATaxWorking($request, $user),
            self::EVIDENCE_PACKAGE => $this->ofTheRegisters($request, $user),
            self::FEASIBILITY_PAPER => $this->ofAPaper($request, $user),
            self::ADVISOR_PACK => $this->forAnAdvisor($request, $user),
            self::CONSOLIDATION => self::ofAGroup($request, $user),
            self::OWN_BOOKS => self::ofOwnBooks($request, $user),
            default => $this->ofTheSelection($request, $user, $subject),
        };
    }

    /** The result of a piece of work, with the books of every company its office is of. */
    private function ofAnOffice(Request $request, User $user, string $subject): ?GuardrailAttempt
    {
        [$office, $format] = [$request->route('office'), (string) $request->string('format')];

        return ! $office instanceof WorkforceOffice || ! in_array($format, ReportDefinition::TABLE_FORMATS, true)
            ? null : self::file($user, $subject, $format, [null, null], $this->companies->ids(), $office->companyIds(), self::asked($request));
    }

    private function ofTheSelection(Request $request, User $user, string $subject): ?GuardrailAttempt
    {
        $report = $subject === 'report' ? (string) $request->string('report') : $subject;
        $format = (string) $request->string('format', 'csv');

        if (! $this->subjects->isAboutAnybody($report)) {
            return null;
        }

        if ($subject === 'report') {
            $definition = in_array($report, ReportCatalogue::ids(), true) ? ReportCatalogue::get($report) : null;

            if ($definition === null || ! $definition->permitsFile($user) || ! in_array($format, $definition->formats, true)) {
                return null;
            }
        } elseif (! in_array($format, ReportDefinition::TABLE_FORMATS, true)) {
            return null;
        }

        return self::file($user, $report, $format, self::days($request), $this->companies->ids(), $this->subjects->entities($report), self::asked($request));
    }

    /** A file about one legal person. The one that is about its books names the company they are of. */
    /** A page of the center is about the companies its door let in, and what it cannot make is refused by the page itself. */
    private static function ofADiagnosis(Request $request, User $user): ?GuardrailAttempt
    {
        $account = $request->route('account');

        if (! $account instanceof ConnectAccount || (string) $request->string('format') !== DiagnosisFile::FORMAT) {
            return null;
        }

        $company = (int) $account->legal_entity_id;

        // The account as it stands: moved since then, it is another diagnosis.
        return self::file($user, self::ENTERPRISE_DIAGNOSIS, DiagnosisFile::FORMAT, [null, null], CompanyAuthority::companiesBehind($company), [$company], ['account' => (int) $account->id, 'version' => (int) $account->lock_version]);
    }

    private static function ofAView(Request $request, User $user): ?GuardrailAttempt
    {
        $format = (string) $request->string('format');
        $companies = app(EnterpriseScope::class)->ids();
        // A page calls its days `start` and `end`, and has usual ones where nobody chose any.
        $asked = new Request(array_filter(['range' => $request->input('range') ?? ($request->hasAny(['start', 'end']) ? null : Question::USUAL_RANGE), 'from' => $request->input('start'), 'to' => $request->input('end')]));

        return $companies === [] || ! in_array($format, ViewFile::FORMATS, true) ? null : self::file(
            $user, self::ENTERPRISE_VIEW, $format, self::days($asked), array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $companies)))), $companies,
            [...self::asked($request), 'view' => (string) $request->route('view')],
        );
    }

    private function aboutAnEntity(Request $request, User $user, string $subject): ?GuardrailAttempt
    {
        $entity = $request->route('entity');
        $paper = $request->route('workpaper');
        $company = $request->filled('company_id') ? $request->integer('company_id') : null;
        $format = (string) $request->string('format');

        if (! $entity instanceof LegalEntity
            || ! in_array($format, ReportDefinition::TABLE_FORMATS, true)
            || ($company === null && $subject === self::AUDIT_FINDINGS)
            || ($company !== null && ! $this->reaches($entity, $company))) {
            return null;
        }

        if ($subject !== self::WORKPAPER) {
            return self::file($user, $subject, $format, [null, null], $company === null ? [] : [$company], [(int) $entity->id], self::asked($request));
        }

        if (! $paper instanceof TransferPricingWorkpaper || (int) $paper->legal_entity_id !== (int) $entity->id) {
            return null;
        }

        // The version as well: what was released is the paper as it stood.
        return self::file($user, $subject, $format, self::between($paper->period_from, $paper->period_to), [], [(int) $entity->id], [
            ...self::asked($request), 'workpaper' => (int) $paper->id, 'version' => (int) $paper->version,
        ]);
    }

    /** One compliance report about several legal persons. A policy of any of them can hold it. */
    private function aboutEntities(Request $request, User $user): ?GuardrailAttempt
    {
        $ids = NamedEntities::ids($request);
        $format = (string) $request->string('format');

        if (! in_array($format, ReportDefinition::TABLE_FORMATS, true)
            || (count($ids) > 1 && ! $user->hasPermission(Permissions::REPORTS_VIEW_COMBINED))
            || NamedEntities::find($ids) === []) {
            return null;
        }

        return self::file($user, self::COMPLIANCE_REPORT, $format, [null, null], [], $ids, self::asked($request));
    }

    /** A report somebody put together and kept. The request says nothing about it but its number. */
    private function custom(Request $request, User $user): ?GuardrailAttempt
    {
        $kept = $request->route('report');

        if ($this->companies->isEmpty() || ! $kept instanceof SavedAnalysis || $kept->kind !== SavedAnalysis::KIND_CUSTOM || ! $kept->isVisibleTo($user)) {
            return null;
        }

        $report = CustomReport::fromStored($kept);

        if ($report->problemsFor($user) !== []) {
            return null;
        }

        $range = $report->dateRange();

        // What it asks can be changed after it was released, and is then another question.
        return self::file($user, self::CUSTOM_REPORT, $report->format, self::between($range->start, $range->end), $this->companies->ids(), [], [
            'report' => (int) $kept->id, 'question' => $report->toArray(),
        ]);
    }

    /** Everything behind a close, in one file. */
    private function package(Request $request, User $user): ?GuardrailAttempt
    {
        $period = $request->route('period');
        $kind = (string) $request->string('kind');

        if (! $period instanceof ClosingPeriod || ClosingPackages::problemsMaking($period, $kind, $user) !== []) {
            return null;
        }

        return self::file($user, $kind, ReportDefinition::PACKAGE_FORMAT, self::between($period->period_start, $period->period_end), $period->book()->companyIds(), $period->book()->entityIds(), [
            'period' => (int) $period->id, 'language' => app()->getLocale(),
            // Named only where one was asked for: what is released for the period as it is, is that.
            ...($request->filled('version') ? ['version' => $request->integer('version')] : []),
        ]);
    }

    /** The document that is reviewed, approved and handed to an authority. */
    private function ofAFiling(Request $request, User $user): ?GuardrailAttempt
    {
        $filing = $request->route('filing');
        [$writtenIn, $format, $problems] = FilingDocuments::asked(
            $request->filled('format') ? (string) $request->string('format') : null,
            $request->filled('taxonomy_id') ? $request->integer('taxonomy_id') : null,
            $request->filled('layout_id') ? $request->integer('layout_id') : null,
        );

        if (! $filing instanceof LegalFiling || $problems !== []
            || app(FilingDocuments::class)->problemsMaking($filing, $format, $writtenIn, $user) !== []) {
            return null;
        }

        return self::file($user, self::FILING_DOCUMENT, $format, self::between($filing->period_from, $filing->period_to), $filing->book()->companyIds(), [(int) $filing->legal_entity_id], [
            'filing' => (int) $filing->id, 'taxonomy' => $writtenIn instanceof LegalTaxonomy ? (int) $writtenIn->id : null, 'language' => app()->getLocale(),
            // Named only where one was asked for, so what was released before there were any is still that.
            ...($writtenIn instanceof LegalFormLayout ? ['layout' => (int) $writtenIn->id] : []),
        ]);
    }

    /** A tax working somebody kept. What was kept does not change, so its number says what is in the file. */
    private function ofATaxWorking(Request $request, User $user): ?GuardrailAttempt
    {
        $found = app(TaxWorkingRecords::class)->open((int) $request->route('working'));

        if ($found === null || TaxWorkpapers::whatIsMissing((string) $found['artifact']->inputs['kind'], $user) !== null) {
            return null;
        }

        $asked = $found['artifact']->inputs;

        return self::file($user, self::TAX_WORKPAPER, ReportDefinition::PACKAGE_FORMAT, [$asked['from'], $asked['to']], $found['artifact']->book()->companyIds(), [(int) $found['entity']->id], [
            'working' => (int) $found['artifact']->id, 'language' => app()->getLocale(),
        ]);
    }

    /** A pack over a period, and what it is wanted for is part of what was released. */
    private function forAnAdvisor(Request $request, User $user): ?GuardrailAttempt
    {
        $entity = $request->route('entity');
        [$from, $to] = self::days($request);
        $purpose = (string) $request->string('purpose');

        if (! $entity instanceof LegalEntity || $from === null || $to === null
            || ! isset(AdvisorPacks::PURPOSES[$purpose]) || ! ReportPackages::permits(ReportPackages::ADVISOR, $user)) {
            return null;
        }

        return self::file($user, self::ADVISOR_PACK, ReportDefinition::PACKAGE_FORMAT, [$from, $to], app(ReadableBooks::class)->of($entity), [(int) $entity->id], [
            'purpose' => $purpose, 'language' => app()->getLocale(),
        ]);
    }

    /** A report of a group, as it was worked out. A policy of any company in it can hold it. */
    private static function ofAGroup(Request $request, User $user): ?GuardrailAttempt
    {
        $run = $request->route('run');
        $format = (string) $request->string('format');

        if (! $run instanceof ConsolidationRun || $run->totals === null || ! in_array($format, ReportDefinition::TABLE_FORMATS, true)) {
            return null;
        }

        return self::file($user, self::CONSOLIDATION, $format, self::between($run->period_from, $run->period_to), $run->companies()->pluck('company_id')->map(intval(...))->all(), [], [
            'report' => (int) $run->id, 'digest' => $run->digest,
        ]);
    }

    /** A statement out of the books a legal entity keeps here. No company stands behind those. */
    private static function ofOwnBooks(Request $request, User $user): ?GuardrailAttempt
    {
        $entity = LegalEntity::query()->find((int) $request->route('entity'));
        $format = (string) $request->string('format');

        if ($entity === null || ! in_array($format, ReportDefinition::TABLE_FORMATS, true) || ! OwnBooksDoor::may($user, Permissions::BOOKS_EXPORT, (int) $entity->id)) {
            return null;
        }

        return self::file($user, self::OWN_BOOKS, $format, self::days($request), [], [(int) $entity->id], [...self::asked($request), 'statement' => (string) $request->route('statement')]);
    }

    /** What the compliance registers of one legal person rest on, as it is that day. */
    private function ofAPaper(Request $request, User $user): ?GuardrailAttempt
    {
        $entity = $request->route('entity');
        [$paper, $version] = array_map(static fn (string $of): int => (int) (($its = $request->route($of)) instanceof Model ? $its->getKey() : $its), ['paper', 'version']);
        $company = $entity instanceof LegalEntity ? (int) $entity->id : (int) $entity;
        $kept = StrategyPaperVersion::query()->where('legal_entity_id', $company)->where('strategy_paper_id', $paper)->where('version', $version)->first();

        if ($kept === null || ! ReportPackages::permits(self::FEASIBILITY_PAPER, $user)) {
            return null;
        }

        return self::file($user, self::FEASIBILITY_PAPER, (string) $request->input('format', 'pdf'), [null, null], [], [$company], ['paper' => $paper, 'version' => $version, 'digest' => $kept->digest, 'language' => app()->getLocale()]);
    }

    private function ofTheRegisters(Request $request, User $user): ?GuardrailAttempt
    {
        $entity = $request->route('entity');

        if (! $entity instanceof LegalEntity || ! ReportPackages::permits(ReportPackages::EVIDENCE, $user)) {
            return null;
        }

        return self::file($user, self::EVIDENCE_PACKAGE, ReportDefinition::PACKAGE_FORMAT, [null, null], [], [(int) $entity->id], ['language' => app()->getLocale()]);
    }

    private function reaches(LegalEntity $entity, int $company): bool
    {
        return $this->companies->isGranted($company) && in_array($company, EntityBooks::verifiedCompanies($entity), true);
    }

    /**
     * @param  array{0: string|null, 1: string|null}  $days
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     * @param  array<array-key, mixed>  $asked
     */
    private static function file(User $user, string $report, string $format, array $days, array $companyIds, array $legalEntityIds, array $asked): GuardrailAttempt
    {
        [$from, $to] = $days;

        return new GuardrailAttempt(
            operation: GuardedOperation::EXPORT,
            actor: $user,
            companyIds: $companyIds,
            legalEntityIds: $legalEntityIds,
            subjectKey: 'report:'.$report,
            // The days as well as the name of the period. "This month" released on the last day of
            // one is not the next one.
            request: ['asked' => $asked, 'from' => $from, 'to' => $to],
            summary: ['report' => $report, 'format' => $format, 'from' => $from, 'to' => $to],
        );
    }

    /**
     * What was asked, without how it was asked for.
     *
     * @return array<array-key, mixed>
     */
    private static function asked(Request $request): array
    {
        return $request->except(['mode', 'locale', 'companies', 'entities']);
    }

    /** @return array{0: string|null, 1: string|null} */
    private static function between(?CarbonInterface $from, ?CarbonInterface $to): array
    {
        return [$from?->toDateString(), $to?->toDateString()];
    }

    /**
     * The first and last day a request covers, where it says so in a way anybody can read.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private static function days(Request $request): array
    {
        $preset = (string) $request->string('range');

        if (in_array($preset, DateRange::presets(), true)) {
            $range = DateRange::preset($preset);

            return self::between($range->start, $range->end);
        }

        $day = static function (string $key) use ($request): ?string {
            $given = $request->input($key);

            // Read before anything is validated, and shown to whoever releases it: a date or nothing.
            return is_string($given) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $given) === 1 ? $given : null;
        };

        return [$day('from'), $day('to')];
    }
}
