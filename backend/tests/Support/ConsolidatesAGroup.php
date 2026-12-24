<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Consolidation\GroupDesk;
use App\Domain\Consolidation\Matching\MatchDesk;
use App\Domain\Consolidation\Matching\MatchFinder;
use App\Domain\Consolidation\Papers\ChartDesk;
use App\Domain\Consolidation\Papers\PaperDesk;
use App\Domain\Consolidation\Papers\ReversalDesk;
use App\Domain\Consolidation\Reason;
use App\Domain\Consolidation\RunDesk;
use App\Domain\Support\Figures;
use App\Http\Support\Consolidation\MatchView;
use App\Jobs\RunConsolidation;
use App\Models\Company;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationChart;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationMatch;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationRunLine;
use App\Models\ConsolidationRunPart;
use App\Models\ConsolidationStructure;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\RelatedParty;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A group of three companies in two Odoo accounts, each with books in a currency of its own.
 *
 * The first is at the head and keeps its books in dinars, in one account. The other two are in the
 * second account, one in dollars and one in riyals. Every figure in these books is invented and small
 * enough to be worked out by hand.
 */
trait ConsolidatesAGroup
{
    /** What it costs to read a report of a group, which states the whole of a balance sheet. */
    protected const READS = [
        Permissions::FINANCE_VIEW_CONSOLIDATION, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
        Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_BANK_BALANCES,
        ...self::JOURNALS,
    ];

    /** What the accounts of cost of sales, tax, stock and the owners cost, and the two that some of these rest on. */
    protected const JOURNALS = [
        Permissions::FINANCE_VIEW_TAX, Permissions::INVENTORY_VIEW_VALUATION, Permissions::FINANCE_VIEW_COST_OF_SALES, Permissions::FINANCE_VIEW_TAX_JOURNALS,
        Permissions::FINANCE_VIEW_STOCK_JOURNALS, Permissions::FINANCE_VIEW_SENSITIVE_ACCOUNTS,
    ];

    protected Company $head;

    protected Company $dollars;

    protected Company $riyals;

    protected MirroredBooks $headBooks;

    protected MirroredBooks $dollarBooks;

    protected MirroredBooks $riyalBooks;

    protected User $preparer;

    protected User $approver;

    protected ConsolidationGroup $group;

    protected function openAGroup(): void
    {
        CarbonImmutable::setTestNow('2026-04-10 09:00:00');
        $this->seedPermissions();
        [, $this->head, , , $this->riyals, $this->dollars] = $this->seedTwoConnections();
        $this->headBooks = (new MirroredBooks($this->head))->readEverything();
        $this->dollarBooks = (new MirroredBooks($this->dollars))->readEverything();
        $this->riyalBooks = (new MirroredBooks($this->riyals, 5000))->readEverything();

        $all = [$this->head->id, $this->dollars->id, $this->riyals->id];
        $this->preparer = $this->userWith([...self::READS, Permissions::FINANCE_VIEW_JOURNAL_DETAILS, Permissions::FINANCE_PREPARE_CONSOLIDATION], $all);
        $this->approver = $this->userWith([...self::READS, Permissions::FINANCE_APPROVE_CONSOLIDATION], $all);

        $this->contextFor($this->preparer);
        [$group, $problems] = app(GroupDesk::class)->open($this->preparer, 'Fixture group', 'مجموعة تجريبية', (int) $this->head->id, [(int) $this->dollars->id, (int) $this->riyals->id]);
        self::assertSame([], $problems);
        $this->group = $group;
    }

    /**
     * A quarter of trading in each company, on capital that was put in the December before.
     *
     * The rates are such that a month's average comes out exact: a dollar is 0.310 for sixteen days of
     * January and 0.3131 for the other fifteen, which is 0.3115 over the month.
     */
    protected function tradeForAQuarter(): void
    {
        foreach (['2025-12-15' => '0.300', '2026-01-01' => '0.310', '2026-01-17' => '0.3131', '2026-02-01' => '0.320', '2026-03-01' => '0.305'] as $day => $rate) {
            $this->dollarBooks->rate('KWD', $day, $rate);
        }

        foreach (['2025-12-15' => '0.0800', '2026-01-01' => '0.0810', '2026-02-01' => '0.0815', '2026-03-01' => '0.0820'] as $day => $rate) {
            $this->riyalBooks->rate('KWD', $day, $rate);
        }

        $this->booked($this->headBooks, '2025-12-01', ['asset_cash', 'Bank'], ['equity', 'Capital'], '5000');
        $this->booked($this->headBooks, '2025-12-15', ['asset_non_current', 'Shares in companies'], ['asset_cash', 'Bank'], '320');
        $this->booked($this->headBooks, '2026-01-20', ['asset_cash', 'Bank'], ['income', 'Sales'], '700');
        $this->booked($this->headBooks, '2026-02-15', ['expense', 'Rent'], ['asset_cash', 'Bank'], '200');

        $this->booked($this->dollarBooks, '2025-12-15', ['asset_cash', 'Bank'], ['equity', 'Capital'], '1000');
        $this->booked($this->dollarBooks, '2026-01-10', ['asset_cash', 'Bank'], ['income', 'Sales'], '400');
        $this->booked($this->dollarBooks, '2026-02-10', ['expense', 'Rent'], ['asset_cash', 'Bank'], '100');

        $this->booked($this->riyalBooks, '2025-12-15', ['asset_cash', 'Bank'], ['equity', 'Capital'], '2000');
        $this->booked($this->riyalBooks, '2026-03-05', ['asset_cash', 'Bank'], ['income', 'Sales'], '600');
    }

    /**
     * @param  array{0: string, 1: string}  $debit  the type of the account and its name
     * @param  array{0: string, 1: string}  $credit
     */
    protected function booked(MirroredBooks $books, string $day, array $debit, array $credit, string $amount): void
    {
        $books->entry('MISC/'.$books->odooId(), $day, [
            [$books->account(...$debit), $amount, '0'],
            [$books->account(...$credit), '0', $amount],
        ]);
    }

    /** The structure, the policy and the accounts, each put up by one person and approved by another. */
    protected function approveTheBasis(array $policy = [], array $members = []): void
    {
        $this->approved(ConsolidationStructure::class, $this->structure($members));
        $this->approved(ConsolidationPolicy::class, $this->policy($policy));
        $this->approveAccounts();
    }

    /**
     * @param  array<int, array<string, mixed>>  $members  what differs, by the number of the company
     * @return array<string, mixed>
     */
    protected function structure(array $members = []): array
    {
        $usual = [
            $this->head->id => ['ownership' => '100', 'control' => ConsolidationMember::HEAD, 'method' => ConsolidationMember::FULL],
            $this->dollars->id => ['ownership' => '80', 'control' => ConsolidationMember::CONTROLLED, 'method' => ConsolidationMember::FULL, 'investment' => ConsolidationMember::CARRIED],
            $this->riyals->id => ['ownership' => '50', 'control' => ConsolidationMember::JOINT, 'method' => ConsolidationMember::PROPORTIONATE, 'investment' => ConsolidationMember::CARRIED],
        ];

        return ['effective_from' => '2025-01-01', 'members' => array_map(
            static fn (int $company): array => ['company_id' => $company, ...$members[$company] ?? [], ...array_diff_key($usual[$company], $members[$company] ?? [])],
            array_keys($usual),
        )];
    }

    /** @return array<string, mixed> */
    protected function policy(array $differs = []): array
    {
        return [
            'effective_from' => '2025-01-01', 'currency_code' => 'KWD', 'flows_rate' => ConsolidationPolicy::MONTHLY_AVERAGE,
            'equity_rate' => ConsolidationPolicy::TRANSACTION_DATE, 'rate_source' => ConsolidationPolicy::OWN_RATES,
            'period_alignment' => ConsolidationPolicy::SAME_DATES, 'minority_method' => ConsolidationPolicy::SHARE_OF_NET_ASSETS, ...$differs,
        ];
    }

    /** One account of the group for each type the companies use, each placed on its own. */
    protected function approveAccounts(): ConsolidationChart
    {
        $this->contextFor($this->preparer);
        [$chart, $problems] = app(ChartDesk::class)->draft($this->group, ['effective_from' => '2025-01-01'], $this->preparer, ChartDesk::TYPES, null);
        self::assertSame([], $problems);

        /** @var ConsolidationChart */
        return $this->putUpAndApproved($chart);
    }

    /** The code of the group's account that stands for one of Odoo's types. */
    protected function groupAccount(string $type): string
    {
        return (string) ConsolidationChart::query()->where('status', ConsolidationChart::APPROVED)->latest('id')->firstOrFail()
            ->accounts()->where('name', ChartDesk::typeNamed($type, 'en'))->value('code');
    }

    /** What was paid for a company, taken out against the capital it had. */
    protected function takeOutTheInvestment(Company $company, string $amount): ConsolidationAdjustment
    {
        /** @var ConsolidationAdjustment */
        return $this->approved(ConsolidationAdjustment::class, $this->entry('equity', 'asset_non_current', $amount, $company, ConsolidationAdjustment::INVESTMENT));
    }

    /** @return array<string, mixed> */
    protected function entry(string $debit, string $credit, string $amount, ?Company $company = null, string $kind = 'other', string $on = '2025-12-31'): array
    {
        return [
            'kind' => $kind, 'effective_on' => $on, 'reason' => 'A fixture entry.', 'evidence' => 'A fixture paper.',
            'lines' => [
                ['account_code' => $this->groupAccount($debit), 'company_id' => $company?->id, 'debit' => $amount, 'credit' => '0'],
                ['account_code' => $this->groupAccount($credit), 'company_id' => $company?->id, 'debit' => '0', 'credit' => $amount],
            ],
        ];
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $given
     */
    protected function approved(string $model, array $given): Model
    {
        $this->contextFor($this->preparer);
        [$paper, $problems] = app(PaperDesk::class)->draft($model, $this->group, $given, $this->preparer);
        self::assertSame([], $problems);

        return $this->putUpAndApproved($paper);
    }

    protected function putUpAndApproved(Model $paper): Model
    {
        $this->contextFor($this->preparer);
        [$paper, $problems] = app(PaperDesk::class)->putUp($paper, $this->preparer, null);
        self::assertSame([], $problems);

        $this->contextFor($this->approver);
        [, $problems] = app(ApprovalGate::class)->approve((int) $paper->approval_id, $this->approver, (string) $paper->digest);
        self::assertSame([], $problems);

        return $paper->fresh();
    }

    /** The entry that takes another one back, approved like any other. */
    protected function reversed(ConsolidationAdjustment $entry, string $on): ConsolidationAdjustment
    {
        $this->contextFor($this->preparer);
        [$turned, $problems] = app(ReversalDesk::class)->draft($entry, $on, 'Entered twice.', 'A fixture paper.', $this->preparer);
        self::assertSame([], $problems);

        /** @var ConsolidationAdjustment */
        return $this->putUpAndApproved($turned);
    }

    /** A report as somebody who may read all of it finds it once it has been worked out. */
    protected function report(string $kind = ConsolidationRun::FORMAL, string $from = '2026-01-01', string $to = '2026-03-31', string $reach = ConsolidationRun::WHOLE_GROUP, array $ids = []): ConsolidationRun
    {
        $this->contextFor($this->preparer);
        [$run, $problems, $isNew] = app(RunDesk::class)->ask($this->group, $this->preparer, $kind, $reach, $ids, $from, $to);
        self::assertSame([], $problems);

        if ($isNew) {
            app()->call([new RunConsolidation((int) $run->id), 'handle']);
        }

        $this->contextFor($this->preparer);

        return $run->fresh(['lines.madeOf', 'companies', 'rates']);
    }

    protected function stated(ConsolidationRun $run, string $what, string $side = 'all'): ?string
    {
        return $run->totals[$what][$side]['amount'];
    }

    protected function lineOf(ConsolidationRun $run, string $key): ?ConsolidationRunLine
    {
        return $run->lines->firstWhere('line_key', $key);
    }

    /** @return list<string> why a report has no figures */
    protected function withheld(ConsolidationRun $run): array
    {
        return array_column($run->withheld, 'code');
    }

    /** @return list<string> what a report says of one company */
    protected function lacking(ConsolidationRun $run, Company $company): array
    {
        return array_column($run->companies->firstWhere('company_id', $company->id)->coverage['reasons'], 'code');
    }

    /** What was paid for each of the two others, taken out against the capital it had. */
    protected function basisWithInvestments(array $policy = [], array $members = []): void
    {
        $this->approveTheBasis($policy, $members);
        $this->takeOutTheInvestment($this->dollars, '240');
        $this->takeOutTheInvestment($this->riyals, '80');
    }

    /** @return array{0: object, 1: object} the invoice of one and the bill of the other */
    protected function oneInvoicesTheOther(): array
    {
        return [
            $this->headBooks->invoice('INV/2026/0001', '2026-02-10', ['untaxed' => '62', 'partner' => $this->headBooks->partner('Beta Second Company')]),
            $this->dollarBooks->bill('BILL/2026/0001', '2026-02-12', ['untaxed' => '200', 'partner' => $this->dollarBooks->partner('First Company'), 'ref' => 'INV/2026/0001']),
        ];
    }

    protected function proposed(): ConsolidationMatch
    {
        $this->contextFor($this->preparer);
        self::assertSame(1, app(MatchFinder::class)->find($this->group, '2026-01-01', '2026-03-31', $this->preparer)['proposed']);

        return ConsolidationMatch::query()->sole();
    }

    /** By somebody who has the pair in front of them as it is now. */
    protected function decided(ConsolidationMatch $match, string $state, ?string $note = null): void
    {
        $this->contextFor($this->preparer);
        self::assertSame([], app(MatchDesk::class)->decide($match, $this->preparer, $state, $note, $this->shownOf($match))[1]);
    }

    /** The digest the page gives of a pair. */
    protected function shownOf(ConsolidationMatch $match): ?string
    {
        return app(MatchView::class)->all(collect([$match]))[0]['digest'];
    }

    /** @return list<string> what each company brings to the line of one of Odoo's types, lowest company number first */
    protected function partsOf(ConsolidationRun $run, string $type): array
    {
        return $this->lineOf($run, 'account:'.$this->groupAccount($type))->madeOf->where('side', ConsolidationRunPart::COMPANIES)->sortBy('company_id')->pluck('amount')->values()->all();
    }

    /** @return list<string> */
    protected function plainParts(ConsolidationRun $run, string $key): array
    {
        return array_map($this->plain(...), $this->lineOf($run, $key)->madeOf->sortBy('company_id')->pluck('amount')->values()->all());
    }

    /** @param  array<string, string>  $expected */
    protected function assertTotals(array $expected, ConsolidationRun $run): void
    {
        self::assertSame($expected, array_map(fn (string $what): string => $this->plain($this->stated($run, $what)), array_combine(array_keys($expected), array_keys($expected))));
    }

    /**
     * @param  list<string>  $expected
     * @param  list<string>  $amounts
     */
    protected function assertAmounts(array $expected, array $amounts): void
    {
        self::assertSame($expected, array_map($this->plain(...), array_values($amounts)));
    }

    protected function plain(?string $amount): string
    {
        return $amount === null ? 'none' : (string) BigDecimal::of($amount)->strippedOfTrailingZeros()->toBigDecimal();
    }

    /** @return list<string> what a report says of one company, as it reads in English */
    protected function said(ConsolidationRun $run, Company $company): array
    {
        return array_map(Figures::plain(...), array_column(Reason::said($run->companies->firstWhere('company_id', $company->id)->coverage['reasons']), 'en'));
    }

    /** @return list<string> what a report says beside its figures, as it reads in English */
    protected function noted(ConsolidationRun $run): array
    {
        return array_map(Figures::plain(...), array_column(Reason::said($run->coverage['notes']), 'en'));
    }

    /** The legal person behind a company, by a verified link. */
    protected function entityOf(Company $company): LegalEntity
    {
        $linked = LegalEntityCompany::query()->withoutLegalEntityScope()->where('company_id', $company->id)->first();

        if ($linked !== null) {
            return LegalEntity::query()->withoutLegalEntityScope()->findOrFail($linked->legal_entity_id);
        }

        $entity = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Entity '.$company->id, 'country_code' => 'XA']);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->approver->id, 'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        return $entity;
    }

    /** The legal register of one company says that another company of the group is related to it, by a contact of its books or by none. */
    protected function relatedOnTheRegister(Company $company, Company $other, ?int $contact = null): void
    {
        RelatedParty::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entityOf($company)->id, 'name' => 'Entity '.$other->id, 'partner_id' => $contact, 'counterparty_legal_entity_id' => $this->entityOf($other)->id,
            'basis' => 'group_membership', 'provenance' => 'asserted', 'effective_from' => '2025-01-01', 'recorded_at' => now(),
        ]);
    }
}
