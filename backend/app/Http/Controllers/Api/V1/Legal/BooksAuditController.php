<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\BooksReading;
use App\Domain\Intelligence\Audit\BooksSweep;
use App\Domain\Intelligence\Audit\FindingRegister;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Legal\Audit\AuditProblems;
use App\Domain\Legal\Audit\RemediationRequests;
use App\Domain\Legal\EntityBooks;
use App\Domain\Reporting\AuditFindingsView;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Http\Controllers\Controller;
use App\Http\Resources\RemediationRequestResource;
use App\Jobs\RunBooksAudit;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditSweep;
use App\Models\Company;
use App\Models\LegalAuditRemediationRequest;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * The checks on the books of the companies a legal entity answers for: what is open, what could not
 * be looked at and why, one finding and what is done about it, and how far back anybody has looked.
 *
 * One company at a time. Two companies keep their books apart and nothing here adds them up. Which
 * companies there are to choose from is the entity's verified links and the reader's own access, both.
 *
 * Reading costs `legal.view` and then what each check costs by itself: one the reader may not open is
 * named and nothing more is said of it. Writing costs `legal.manage_obligations`, and writes here and
 * never in the accounting source.
 */
final class BooksAuditController extends Controller
{
    private const PER_PAGE = 25;

    private const MOST_PER_PAGE = 100;

    /** Records one check names when somebody asks it about a period of their own. */
    private const LIVE_EVIDENCE = 50;

    /** The longest period one question may be about. A longer one is a run. */
    private const LIVE_MONTHS = 36;

    /** Runs listed. The older ones are in the audit log. */
    private const RUNS = 12;

    public function __construct(
        private readonly BooksAudit $audit,
        private readonly BooksSweep $sweeps,
        private readonly FindingRegister $register,
        private readonly CompanyContext $companies,
        private readonly AuditLogger $log,
    ) {}

    /** What stands open in one company's books, and what the last run could not look at. */
    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        $companies = $this->companiesOf($entity);
        $company = $this->chosen($request, $companies);
        $reading = $this->reading($request);

        $data = [
            'companies' => $companies->map(self::companyPayload(...))->values()->all(),
            // Said, because the page is about the entity and a reader would take it for all of it.
            'companies_not_open' => count(EntityBooks::verifiedCompanies($entity)) - $companies->count(),
            'company' => $company === null ? null : self::companyPayload($company),
            'last_run' => null, 'history_run' => null, 'running' => [],
            'open' => 0, 'urgent' => 0, 'new' => 0, 'explained' => 0,
            'checks' => [], 'withheld' => $reading->withheld(),
        ];

        if ($company === null) {
            return response()->json(['data' => $data, 'meta' => $this->meta($request)]);
        }

        $last = $this->sweeps->latest((int) $company->id, BooksAuditSweep::RECENT);
        $history = $this->sweeps->latest((int) $company->id, BooksAuditSweep::HISTORY);
        $standing = $reading->standing((int) $company->id, $last);
        $said = $last === null ? [] : array_column($reading->outcomes($last)[0]['checks'] ?? [], null, 'check');
        $checks = [];

        foreach ($this->audit->checks() as $check) {
            if (isset($standing[$check->key()])) {
                $checks[] = [
                    'check' => $check->key(),
                    'title' => $check->title()['en'],
                    'title_ar' => $check->title()['ar'],
                    'severity' => $check->severity(),
                    'confidence' => $check->confidence(),
                    // Added since the last run, so nobody has asked it yet.
                    'state' => 'not_attempted',
                    ...($said[$check->key()] ?? []),
                    ...$standing[$check->key()],
                ];
            }
        }

        return response()->json([
            'data' => [
                ...$data,
                'last_run' => $last === null ? null : BooksReading::describe($last),
                'history_run' => $history === null ? null : BooksReading::describe($history),
                'running' => $reading->runs((int) $company->id, self::RUNS)
                    ->filter(static fn (BooksAuditSweep $run): bool => $run->isOpen())
                    ->map(BooksReading::describe(...))->values()->all(),
                'open' => array_sum(array_column($checks, 'open')),
                'urgent' => array_sum(array_column(array_filter($checks, static fn (array $row): bool => $row['severity'] === Insight::URGENT), 'open')),
                'new' => array_sum(array_column($checks, 'new')),
                'explained' => array_sum(array_column($checks, 'explained')),
                'checks' => $checks,
            ],
            'meta' => $this->meta($request),
        ]);
    }

    /** One list of findings: open, explained, or no longer there. */
    public function findings(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'state' => ['nullable', Rule::in(BooksReading::STATES)],
            'check' => ['nullable', 'string', 'max:64'],
            'new' => ['nullable', 'boolean'],
            // What concerns these days, on whichever of them it was recorded.
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MOST_PER_PAGE],
        ]);
        $company = $this->chosen($request, $this->companiesOf($entity));
        $reading = $this->reading($request);
        $check = isset($asked['check']) ? $this->readable($request, $asked['check']) : null;

        if ($company === null) {
            return response()->json(['data' => [], 'meta' => [...$this->meta($request), 'total' => 0, 'page' => 1, 'per_page' => self::PER_PAGE, 'last_page' => 1]]);
        }

        $last = $this->sweeps->latest((int) $company->id, BooksAuditSweep::RECENT);
        $narrowed = isset($asked['from']) || isset($asked['to']);
        $page = $reading->findings((int) $company->id)
            ->with('how')
            ->when($check, static fn ($query, LedgerCheck $one) => $query->where('check_key', $one->key()))
            ->when($narrowed, static fn ($query) => $query->concerning($asked['from'] ?? null, $asked['to'] ?? null))
            ->when($request->boolean('new') && $last !== null, static fn ($query) => $query->newIn($last))
            ->tap(static fn ($query) => match ($asked['state'] ?? BooksReading::OPEN) {
                BooksReading::GONE => $query->whereNotNull('gone_at'),
                BooksReading::EXPLAINED => $query->explained(),
                default => $query->stillOpen(),
            })
            ->worstFirst()
            ->paginate((int) ($asked['per_page'] ?? self::PER_PAGE));

        return response()->json([
            'data' => $reading->lines($page->getCollection(), $last),
            'meta' => [
                ...$this->meta($request),
                'company' => self::companyPayload($company),
                'check' => $check === null ? null : BooksReading::about($check),
                // The daily run does not look at a year long past. The run over the years does.
                'looked_at' => $check === null ? null : $reading->saidOf(
                    $check,
                    $narrowed ? $this->sweeps->latest((int) $company->id, BooksAuditSweep::HISTORY) : $last,
                    $asked['from'] ?? null,
                    $asked['to'] ?? null,
                ),
                'total' => $page->total(),
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /** One finding: what it is about, how it was found, how to put it right, and what has been done. */
    public function finding(Request $request, LegalEntity $entity, int $finding): JsonResponse
    {
        [$company, $row] = $this->held($request, $entity, $finding);

        return $this->answer($request, $entity, $company, $row);
    }

    /** Ask for it to be put right in the source system. That is work for somebody, so it is a task. */
    public function requestRemediation(Request $request, LegalEntity $entity, int $finding, RemediationRequests $requests): JsonResponse
    {
        [, $row] = $this->held($request, $entity, $finding);
        $asked = $request->validate([
            'note' => ['required', 'string', 'min:3', 'max:4000'],
            // Where it stands is said on the task it opens, by whoever does it.
            'state' => ['prohibited'],
            'assign_to' => ['nullable', 'integer'],
            'target_on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $assignee = null;

        if (($asked['assign_to'] ?? null) !== null) {
            $assignee = $this->whoMayOpen($row)->firstWhere('id', (int) $asked['assign_to']);

            if ($assignee === null) {
                return $this->refused(['the_assignee_may_not_open_this_finding']);
            }
        }

        [$recorded, $problems] = $requests->open($entity, $row, $asked['note'], $request->user(), $assignee, $asked['target_on'] ?? null);

        if (! $recorded instanceof LegalAuditRemediationRequest) {
            return $this->refused($problems);
        }

        return response()->json([
            'data' => RemediationRequestResource::one($recorded, $request->user()),
            'meta' => [
                ...$this->meta($request),
                'nothing_was_sent_to_the_source' => __('legal.audit_remediation_is_a_request_only', [], 'en'),
                'nothing_was_sent_to_the_source_ar' => __('legal.audit_remediation_is_a_request_only', [], 'ar'),
            ],
        ], 201);
    }

    /** Say why it is as it should be. It stops being counted as open for as long as its amount stands. */
    public function explain(Request $request, LegalEntity $entity, int $finding): JsonResponse
    {
        [$company, $row] = $this->held($request, $entity, $finding);
        $asked = $request->validate(['explanation' => ['required', 'string', 'min:3', 'max:4000']]);

        [, $problems] = $this->register->explain($row, $asked['explanation'], $request->user());

        return $problems === [] ? $this->answer($request, $entity, $company, $row->refresh()) : $this->refused($problems);
    }

    /** Take an explanation back. The finding is open again. */
    public function withdrawExplanation(Request $request, LegalEntity $entity, int $finding): JsonResponse
    {
        [$company, $row] = $this->held($request, $entity, $finding);
        [, $problems] = $this->register->withdrawExplanation($row, $request->user());

        return $problems === [] ? $this->answer($request, $entity, $company, $row->refresh()) : $this->refused($problems);
    }

    /**
     * One check asked now, about a period the reader chooses.
     *
     * What the runs keep is counts and records. The figures behind some checks are a table by month,
     * and that is worked out when somebody opens it.
     */
    public function check(Request $request, LegalEntity $entity, string $check): JsonResponse
    {
        $company = $this->chosen($request, $this->companiesOf($entity));
        abort_if($company === null, 404);
        $one = $this->readable($request, $check);

        $asked = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $today = BusinessTime::today();
        $to = isset($asked['to']) ? CarbonImmutable::parse($asked['to'], BusinessTime::zone()) : $today;
        $from = isset($asked['from'])
            ? CarbonImmutable::parse($asked['from'], BusinessTime::zone())
            : $to->startOfMonth()->subMonthsNoOverflow(BooksSweep::RECENT_MONTHS);

        if ($from->lessThan($to->subMonthsNoOverflow(self::LIVE_MONTHS))) {
            return $this->refused(['period_is_longer_than_months:'.self::LIVE_MONTHS]);
        }

        $granted = $this->companies->grantedIds();
        $beside = Company::query()
            ->where('odoo_connection_id', $company->odoo_connection_id)
            ->whereKeyNot($company->id)->whereKey($granted)
            ->pluck('id')->map(intval(...))->all();

        $report = $this->audit->run(
            new AuditScope([(int) $company->id], DateRange::of($from, $to), self::LIVE_EVIDENCE, besideIds: $beside),
            $request->user(),
            [$one->key()],
        );
        $reading = $this->reading($request);
        $ran = $report['findings'][0] ?? null;

        return response()->json([
            'data' => [
                'company' => self::companyPayload($company),
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'result' => $ran === null ? null : [
                    ...$ran,
                    'evidence' => $reading->shown($ran['evidence'], (int) $company->id),
                    'figures' => $reading->figures($ran['figures'] ?? [], (int) $company->id),
                ],
                'not_checked' => $report['not_checked'],
                'coverage' => $report['coverage'][0] ?? null,
            ],
            'meta' => $this->meta($request),
        ]);
    }

    /** The runs over one company's books, the latest first: all of them, or those of one kind. */
    public function sweeps(Request $request, LegalEntity $entity): JsonResponse
    {
        // Asked for by kind because there is a run a day, and a look back over the years would soon
        // be behind all of them.
        $asked = $request->validate(['span' => ['nullable', Rule::in(BooksAuditSweep::SPANS)]]);
        $company = $this->chosen($request, $this->companiesOf($entity));

        return response()->json([
            'data' => $company === null ? [] : $this->reading($request)
                ->runs((int) $company->id, self::RUNS, $asked['span'] ?? null)
                ->map(BooksReading::describe(...))->values()->all(),
            'meta' => [
                ...$this->meta($request),
                'company_id' => $company?->id,
                // Where a run over the years would begin if nobody names a day.
                'formed_on' => $entity->formation_date?->toDateString(),
                'max_years' => BooksSweep::MAX_YEARS,
            ],
        ]);
    }

    /** Look again now, or as far back as the business goes. */
    public function openSweep(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'company_id' => ['required', 'integer'],
            'span' => ['required', Rule::in(BooksAuditSweep::SPANS)],
            'from' => ['nullable', 'date_format:Y-m-d', Rule::prohibitedIf($request->input('span') !== BooksAuditSweep::HISTORY)],
        ]);
        $company = $this->chosen($request, $this->companiesOf($entity));
        abort_if($company === null, 404);

        [$sweep, $problems] = $asked['span'] === BooksAuditSweep::RECENT
            ? [$this->sweeps->openRecent((int) $company->id, $request->user()), []]
            : $this->sweeps->openHistory((int) $company->id, $asked['from'] ?? null, $entity->formation_date?->toDateString(), $request->user());

        if (! $sweep instanceof BooksAuditSweep) {
            return $this->refused($problems);
        }

        if ($sweep->wasRecentlyCreated) {
            $this->log->log('legal.audit.books_run_opened', $sweep, [], [
                'span' => (string) $sweep->span,
                'covers_from' => $sweep->covers_from->toDateString(),
                'covers_to' => $sweep->covers_to->toDateString(),
            ], $request->user(), (int) $company->id);
        }

        RunBooksAudit::dispatch((int) $sweep->id);

        return response()->json([
            'data' => BooksReading::describe($sweep->refresh()),
            'meta' => $this->meta($request),
        ], 201);
    }

    /** One run: how far it has got, and what each check said about each stretch of it. */
    public function sweep(Request $request, LegalEntity $entity, int $sweep): JsonResponse
    {
        $reading = $this->reading($request);
        $row = $this->sweepOf($request, $entity, $sweep);

        return response()->json([
            'data' => [
                ...BooksReading::describe($row),
                'company' => self::companyPayload($row->company),
                'stretches' => $reading->outcomes($row),
                'withheld' => $reading->withheld(),
            ],
            'meta' => $this->meta($request),
        ]);
    }

    /** Stop a run. What it had settled stays, and the rest stays not attempted. */
    public function stopSweep(Request $request, LegalEntity $entity, int $sweep): JsonResponse
    {
        $row = $this->sweepOf($request, $entity, $sweep);

        if (! $row->isOpen()) {
            return $this->refused(['the_run_has_ended']);
        }

        $row = $this->sweeps->abandon($row);
        $this->log->log('legal.audit.books_run_stopped', $row, [], [], $request->user(), (int) $row->company_id);

        return response()->json(['data' => BooksReading::describe($row), 'meta' => $this->meta($request)]);
    }

    /**
     * One company's findings as a file, through the audit trail every other export uses.
     *
     * What needs the right to see parties is not in it, whoever asks: a file is read by people who
     * never asked anybody for that right.
     */
    public function export(Request $request, LegalEntity $entity, AuditFindingsView $view, ReportRunner $runner): JsonResponse
    {
        $asked = $request->validate([
            'company_id' => ['required', 'integer'],
            'format' => ['required', Rule::in(ReportDefinition::TABLE_FORMATS)],
            'state' => ['nullable', Rule::in(BooksReading::STATES)],
        ]);
        $company = $this->chosen($request, $this->companiesOf($entity));
        abort_if($company === null, 404);

        if ($asked['format'] === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([
                'error' => 'pdf_unavailable',
                // @redaction-exempt — a fixed sentence about this server's own missing capability.
                'message' => (new MissingPdfBrowser)->getMessage(),
                'formats' => ['csv', 'xlsx'],
            ], 503);
        }

        $state = $asked['state'] ?? BooksReading::OPEN;
        $reading = $this->reading($request);
        $last = $this->sweeps->latest((int) $company->id, BooksAuditSweep::RECENT);

        $file = $runner->runView(
            $request->user(),
            $asked['format'],
            [
                'view' => 'audit_findings',
                'companies' => [(int) $company->id],
                'legal_entity_id' => (int) $entity->id,
                'state' => $state,
                // Asked again when the file is downloaded.
                'relies_on' => $view->reliesOn($request->user()),
            ],
            [
                'locale' => app()->getLocale(),
                'period' => $last === null ? '' : $last->covers_from->toDateString().' / '.$last->covers_to->toDateString(),
                'companies' => $company->displayName(),
                'generated' => CarbonImmutable::now(BusinessTime::zone())->format('Y-m-d H:i'),
                'synced' => $last?->finished_at?->setTimezone(BusinessTime::zone())->format('Y-m-d H:i'),
            ],
            static fn (string $locale): array => $view->build($request->user(), $reading, $company, $state, $last, $locale, onPaper: $asked['format'] === 'pdf'),
        );

        return response()->json([
            'data' => [
                'id' => $file->id,
                'format' => $file->format,
                'status' => $file->status,
                'row_count' => $file->row_count,
                'file_size' => $file->file_size,
                'expires_at' => $file->expires_at?->toIso8601String(),
                'download_url' => $file->status === 'completed' ? url('/api/v1/exports/download/'.$file->download_token) : null,
            ],
            'meta' => [...$this->meta($request), 'retention_hours' => (int) config('premier.exports.retention_hours', 48)],
        ], 201);
    }

    // ---------------------------------------------------------------- who and what

    /** @return Collection<int, Company> the entity's own companies that this reader may open */
    private function companiesOf(LegalEntity $entity): Collection
    {
        return Company::query()
            ->whereKey(array_values(array_intersect(EntityBooks::verifiedCompanies($entity), $this->companies->grantedIds())))
            ->orderBy('sequence')->orderBy('id')
            ->get();
    }

    /** @param  Collection<int, Company>  $companies */
    private function chosen(Request $request, Collection $companies): ?Company
    {
        if (! $request->filled('company_id')) {
            return $companies->first();
        }

        $company = $companies->firstWhere('id', $request->integer('company_id'));
        abort_if($company === null, 404);

        return $company;
    }

    /** One nobody has written is not found, and one that is another role's is refused. */
    private function readable(Request $request, string $check): LedgerCheck
    {
        $found = $this->audit->check($check) ?? abort(404);
        abort_unless(in_array($check, $this->audit->readableBy($request->user()), true), 403);

        return $found;
    }

    private function reading(Request $request): BooksReading
    {
        return new BooksReading($this->audit, $request->user(), $this->companies->grantedIds());
    }

    /** @return array{0: Company, 1: BooksAuditFinding} */
    private function held(Request $request, LegalEntity $entity, int $finding): array
    {
        $reading = $this->reading($request);

        foreach ($this->companiesOf($entity) as $company) {
            $row = $reading->findings((int) $company->id)->with(['how', 'company'])->find($finding);

            if ($row instanceof BooksAuditFinding) {
                return [$company, $row];
            }
        }

        abort(404);
    }

    private function sweepOf(Request $request, LegalEntity $entity, int $sweep): BooksAuditSweep
    {
        return $this->reading($request)->run($sweep, $this->companiesOf($entity)->modelKeys()) ?? abort(404);
    }

    /**
     * Everybody who may open this finding, and so may be asked to deal with it.
     *
     * @return Collection<int, User>
     */
    private function whoMayOpen(BooksAuditFinding $finding): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->with(['role.permissions', 'permissionOverrides', 'companyAccess'])
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user): bool => $user->hasPermission(Permissions::LEGAL_VIEW)
                && in_array((string) $finding->check_key, $this->audit->readableBy($user), true)
                && $user->canAccessCompany((int) $finding->company_id)
                && ($finding->other_company_id === null || $user->canAccessCompany((int) $finding->other_company_id)))
            ->values();
    }

    // ---------------------------------------------------------------- what is answered

    private function answer(Request $request, LegalEntity $entity, Company $company, BooksAuditFinding $finding): JsonResponse
    {
        $reading = $this->reading($request);
        $finding->loadMissing(['how', 'company', 'explainer']);
        $mayAct = $request->user()->hasPermission(Permissions::LEGAL_MANAGE_OBLIGATIONS);
        $other = $finding->other_company_id === null ? null : Company::query()->find($finding->other_company_id);
        $readable = RemediationRequestResource::mayReadWordsOf($finding->explained_by, $request->user());

        return response()->json([
            'data' => [
                ...$reading->whole($finding, $this->sweeps->latest((int) $company->id, BooksAuditSweep::RECENT)),
                'company' => self::companyPayload($company),
                'other_company' => $other === null ? null : self::companyPayload($other),
                'explanation' => $finding->explained_at === null ? null : [
                    'words' => $readable ? $finding->explanation : null,
                    'withheld' => ! $readable,
                    'by' => $finding->explainer?->name,
                    'at' => $finding->explained_at->toIso8601String(),
                    'amount' => $finding->explained_amount,
                    // False once the amount is another one: it was said about the earlier.
                    'stands' => $finding->isExplained(),
                ],
                'requests' => $finding->requests()->with(['requester', 'task.assignee'])->orderByDesc('id')->get()
                    ->map(static fn (LegalAuditRemediationRequest $row): array => RemediationRequestResource::one($row, $request->user()))->all(),
                'may_be_asked' => $mayAct
                    ? $this->whoMayOpen($finding)->map(static fn (User $user): array => ['id' => (int) $user->id, 'name' => (string) $user->name])->all()
                    : [],
            ],
            'meta' => $this->meta($request),
        ]);
    }

    /** @return array{id: int, name: string, currency_code: ?string} */
    private static function companyPayload(Company $company): array
    {
        return ['id' => (int) $company->id, 'name' => $company->displayName(), 'currency_code' => $company->currency_code];
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return response()->json([
            'message' => __('legal.audit_step_refused'),
            'problems' => $problems,
            'details' => AuditProblems::explain($problems),
        ], 422);
    }

    /**
     * What every answer says about itself, in both languages, and what this reader may do with it.
     *
     * @return array<string, mixed>
     */
    private function meta(Request $request): array
    {
        $user = $request->user();
        $mayAct = $user->hasPermission(Permissions::LEGAL_MANAGE_OBLIGATIONS);

        return [
            'not_an_audit_opinion' => __('legal.audit_is_not_an_audit_opinion', [], 'en'),
            'not_an_audit_opinion_ar' => __('legal.audit_is_not_an_audit_opinion', [], 'ar'),
            'source_is_read_only' => __('legal.audit_reads_the_source_and_never_writes', [], 'en'),
            'source_is_read_only_ar' => __('legal.audit_reads_the_source_and_never_writes', [], 'ar'),
            'may' => [
                'run' => $mayAct,
                'act' => $mayAct,
                'export' => $user->hasPermission(Permissions::REPORTS_EXPORT),
                // Where a company says which accounts are its owners', lenders' and so on. The page
                // it is done on asks for both.
                'classify' => $user->hasPermission(Permissions::ADMIN_VIEW) && $user->hasPermission(Permissions::ADMIN_MANAGE_SETTINGS),
            ],
        ];
    }
}
