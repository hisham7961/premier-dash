<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\Checks\BankStatementAgreement;
use App\Domain\Intelligence\Audit\Checks\CreditNoteOrigins;
use App\Domain\Intelligence\Audit\Checks\CrossBorderTreatment;
use App\Domain\Intelligence\Audit\Checks\DeductionCandidates;
use App\Domain\Intelligence\Audit\Checks\DeferredRevenue;
use App\Domain\Intelligence\Audit\Checks\DeliveredNotInvoiced;
use App\Domain\Intelligence\Audit\Checks\DocumentNumbering;
use App\Domain\Intelligence\Audit\Checks\DocumentReferences;
use App\Domain\Intelligence\Audit\Checks\DocumentTotalsAgreement;
use App\Domain\Intelligence\Audit\Checks\EntriesBalance;
use App\Domain\Intelligence\Audit\Checks\EvidenceCoverage;
use App\Domain\Intelligence\Audit\Checks\ExchangeRatesPresent;
use App\Domain\Intelligence\Audit\Checks\ExpensesWithoutAKind;
use App\Domain\Intelligence\Audit\Checks\FixedAssets;
use App\Domain\Intelligence\Audit\Checks\ForeignExchange;
use App\Domain\Intelligence\Audit\Checks\IntercompanyMirrors;
use App\Domain\Intelligence\Audit\Checks\InvoicedBeyondOrdered;
use App\Domain\Intelligence\Audit\Checks\InvoicedNotDelivered;
use App\Domain\Intelligence\Audit\Checks\InvoiceTaxAgreement;
use App\Domain\Intelligence\Audit\Checks\LedgerRevenueAgreement;
use App\Domain\Intelligence\Audit\Checks\LoansAndDistributions;
use App\Domain\Intelligence\Audit\Checks\OwnerMovements;
use App\Domain\Intelligence\Audit\Checks\PaymentStatusAgreement;
use App\Domain\Intelligence\Audit\Checks\PeriodCutoff;
use App\Domain\Intelligence\Audit\Checks\PossibleDuplicates;
use App\Domain\Intelligence\Audit\Checks\PostingDates;
use App\Domain\Intelligence\Audit\Checks\PurchaseAgreement;
use App\Domain\Intelligence\Audit\Checks\ReceivedNotBilled;
use App\Domain\Intelligence\Audit\Checks\ReconciliationConsistency;
use App\Domain\Intelligence\Audit\Checks\RelatedPartyTransactions;
use App\Domain\Intelligence\Audit\Checks\SoldWithoutAProductFile;
use App\Domain\Intelligence\Audit\Checks\StockAgainstBooks;
use App\Domain\Intelligence\Audit\Checks\SubscriptionRevenue;
use App\Domain\Intelligence\Audit\Checks\TaxCollectedAndPaid;
use App\Domain\Intelligence\Audit\Checks\TaxSettingsAgreement;
use App\Domain\Intelligence\Audit\Checks\UnclassifiedExpenses;
use App\Domain\Intelligence\Audit\Checks\UnmatchedPayments;
use App\Domain\Intelligence\Audit\Checks\UnpostedDocuments;
use App\Domain\Intelligence\Audit\Checks\UnreconciledItems;
use App\Domain\Intelligence\Audit\Checks\UnusualAccountTotals;
use App\Domain\Intelligence\Audit\Checks\UnusualEntries;
use App\Models\User;
use Illuminate\Contracts\Container\Container;

/**
 * The financial audit, as arithmetic.
 *
 * *"A second LLM agreeing with an answer is not financial verification."* This class is the
 * form that sentence takes in code. Every check is a query with a stated rule, run over a
 * period and a company scope the caller resolved. The result is the same every time for the
 * same data, in the same order, and no part of it was decided by a model.
 *
 * What a model may do with the result is write it as sentences. What it may not do is add a
 * finding, remove one, or change a number — there is no path from a model into this list, and
 * the figures it returns are measurements, so a figure the model repeats verifies and a figure
 * it invents does not.
 *
 * Four design decisions are worth stating because they are easy to get wrong:
 *
 * - **A check that could not run is not a clean check.** `CheckResult::NOT_CHECKED` is
 *   reported separately and never counted towards the verdict. An audit whose silence could
 *   mean either "nothing is wrong" or "nothing was looked at" is worse than no audit.
 * - **A period the copy does not reach is not examined.** `coverage` says how far back each
 *   company's records go, and a month before that is reported as uncovered by every check.
 * - **Permission is checked per check, not for the audit.** A reader without `finance.view`
 *   gets the checks they may have and is told, by name, which ones were withheld. A partial
 *   audit that says so is honest; one that silently shrinks is not.
 * - **Nothing here is cached.** An audit is read as a statement about the books right now, and
 *   a cached verdict would be a statement about the books at some unnamed earlier moment.
 */
final class BooksAudit
{
    /**
     * The checks, ordered as an auditor would read them.
     *
     * Does the ledger hold together, is it settled the way it says, does the tax agree with itself
     * and with the owner's statement of it, can it be converted, and what is not in the figures at
     * all. A new check is added to this list and nowhere else.
     *
     * @var list<class-string<LedgerCheck>>
     */
    public const CHECKS = [
        EntriesBalance::class,
        ReconciliationConsistency::class,
        InvoiceTaxAgreement::class,
        TaxSettingsAgreement::class,
        ExchangeRatesPresent::class,
        PostingDates::class,
        UnpostedDocuments::class,

        // The documents themselves.
        DocumentTotalsAgreement::class,
        PaymentStatusAgreement::class,
        CreditNoteOrigins::class,
        DocumentReferences::class,
        DocumentNumbering::class,
        PossibleDuplicates::class,

        // Payments and the bank.
        UnmatchedPayments::class,
        UnreconciledItems::class,
        BankStatementAgreement::class,

        // Orders against what was delivered, received and invoiced.
        InvoicedBeyondOrdered::class,
        DeliveredNotInvoiced::class,
        InvoicedNotDelivered::class,
        PurchaseAgreement::class,
        ReceivedNotBilled::class,
        UnclassifiedExpenses::class,
        ExpensesWithoutAKind::class,

        // The ledger against the documents, and against its own habits.
        LedgerRevenueAgreement::class,
        PeriodCutoff::class,
        UnusualEntries::class,
        UnusualAccountTotals::class,

        // Accounts whose purpose the company has said: owners, lenders, later income, assets, stock.
        OwnerMovements::class,
        LoansAndDistributions::class,
        DeferredRevenue::class,
        FixedAssets::class,
        StockAgainstBooks::class,

        // Tax, borders and currencies.
        TaxCollectedAndPaid::class,
        DeductionCandidates::class,
        CrossBorderTreatment::class,
        ForeignExchange::class,

        // Two parties the business knows, and the income that repeats.
        RelatedPartyTransactions::class,
        IntercompanyMirrors::class,
        SubscriptionRevenue::class,

        // The paper behind all of it, and behind what is sold.
        EvidenceCoverage::class,
        SoldWithoutAProductFile::class,
    ];

    /**
     * Whether the books agree with themselves: what a period is held against before it is closed.
     *
     * @var list<class-string<LedgerCheck>>
     */
    public const FOR_A_CLOSE = [
        EntriesBalance::class,
        ReconciliationConsistency::class,
        InvoiceTaxAgreement::class,
        TaxSettingsAgreement::class,
        ExchangeRatesPresent::class,
        PostingDates::class,
        UnpostedDocuments::class,
    ];

    /**
     * Asked before a close as well, wherever the business keeps what the books are held against here.
     *
     * What one of these finds holds a close like any other finding. Where it cannot be made that is
     * said, and it holds nothing: a period held open until somebody enters bank statements in Odoo
     * would never close.
     *
     * @var list<class-string<LedgerCheck>>
     */
    public const FOR_A_CLOSE_WHERE_KEPT = [BankStatementAgreement::class];

    /**
     * The checks that read a second company's books to answer about the first.
     *
     * What one of these says is shown only to somebody who may open both. Every other check gives
     * the same answer whatever companies are kept beside the one it is asked about.
     *
     * @var list<class-string<LedgerCheck>>
     */
    public const BETWEEN_COMPANIES = [IntercompanyMirrors::class];

    /** @var list<LedgerCheck> */
    private readonly array $checks;

    private readonly LinkedCompanies $companies;

    public function __construct(Container $container)
    {
        $this->checks = array_map(
            static fn (string $class): LedgerCheck => $container->make($class),
            self::CHECKS,
        );
        $this->companies = $container->make(LinkedCompanies::class);
    }

    /** @return list<LedgerCheck> */
    public function checks(): array
    {
        return $this->checks;
    }

    /** One check by its key, or null where no check answers to it. */
    public function check(string $key): ?LedgerCheck
    {
        foreach ($this->checks as $check) {
            if ($check->key() === $key) {
                return $check;
            }
        }

        return null;
    }

    /**
     * The keys of the checks somebody may read, whoever ran them.
     *
     * @return list<string>
     */
    public function readableBy(User $reader): array
    {
        return array_values(array_map(
            static fn (LedgerCheck $check): string => $check->key(),
            array_filter(
                $this->checks,
                static fn (LedgerCheck $check): bool => self::opens($check, $reader->mayReadFiguresOf(...)),
            ),
        ));
    }

    /**
     * Every permission a reader needs for what a check says: its own, and the legal centre's for one that
     * holds the books against a record kept there, and that for owners' and loan accounts for one that lists
     * their entries.
     *
     * @return list<string>
     */
    public static function needs(LedgerCheck $check): array
    {
        return array_values(array_filter([
            $check->permission(),
            $check instanceof RestsOnLegalRecords ? Permissions::LEGAL_VIEW : null,
            $check instanceof NamesSensitiveEntries ? Permissions::FINANCE_VIEW_SENSITIVE_ACCOUNTS : null,
        ]));
    }

    /** @param  callable(string): bool  $permits */
    private static function opens(LedgerCheck $check, callable $permits): bool
    {
        return array_filter(self::needs($check), static fn (string $permission): bool => ! $permits($permission)) === [];
    }

    /** @return list<string> the keys of the checks that read a second company's books */
    public function betweenCompanies(): array
    {
        return $this->keysOf(self::BETWEEN_COMPANIES);
    }

    /**
     * @param  list<class-string<LedgerCheck>>  $classes
     * @return list<string>
     */
    private function keysOf(array $classes): array
    {
        return array_values(array_map(
            static fn (LedgerCheck $check): string => $check->key(),
            array_filter($this->checks, static fn (LedgerCheck $check): bool => in_array($check::class, $classes, true)),
        ));
    }

    /**
     * Those of these companies whose books may be set beside this one's as things stand now.
     *
     * What was found between two companies is shown only while they are among these, and only to
     * somebody who may open both.
     *
     * @param  list<int>  $others
     * @return list<int>
     */
    public function joinedTo(int $companyId, array $others): array
    {
        return $others === [] ? [] : $this->companies->joinedTo($companyId, $others);
    }

    /**
     * Run every check this reader is permitted, over this scope.
     *
     * @param  ?list<string>  $only  the keys of the checks to run, or null for all of them
     * @return array{
     *     clean: bool,
     *     checks_run: int,
     *     findings: list<array<string, mixed>>,
     *     not_checked: list<array<string, mixed>>,
     *     withheld: list<string>,
     *     companies: list<int>,
     *     period: array<string, mixed>,
     *     coverage: list<array<string, mixed>>
     * }
     */
    public function run(AuditScope $scope, User $reader, ?array $only = null): array
    {
        // The ambient company scope is made to equal the audit's, for this reader, before a
        // single check runs. Several checks read engines that are themselves company-scoped —
        // the tax engine is one — and a scope passed in one hand while another hand reads a
        // different one is how a figure from a company the reader has no access to ends up in
        // their audit. Resolving against `$scope->companyIds` intersects server-side, so this
        // can only ever narrow. It is put back afterwards: an audit of one company must not decide
        // the scope of everything else the request still has to answer.
        $companies = app(CompanyContext::class);

        return $companies->preserving(function () use ($companies, $scope, $reader, $only): array {
            $companies->resolve($reader, $scope->companyIds);

            // The checks are handed that intersection, not what the caller asked for.
            return $this->report(
                $scope->within($companies->ids()),
                $only === null ? $this->checks : array_values(array_filter(
                    $this->checks,
                    static fn (LedgerCheck $check): bool => in_array($check->key(), $only, true),
                )),
                $reader->mayReadFiguresOf(...),
                static fn (array $evidence): array => Evidence::allShownTo($reader, $evidence),
            );
        });
    }

    /**
     * The checks a close is held against, run for no reader in particular.
     *
     * A signature binds to the state of the books, which is one thing, and not to what the person
     * asking happened to be allowed to see of it. The caller has authorised the companies already
     * and withholds from its own answer what a reader may not read.
     *
     * The checks that ask whether the books agree with themselves, and those that hold them against
     * something the business may not keep: `required` on a check that was not made says which of the
     * two it was. The rest look for things worth asking about, and several of them say "not checked"
     * for as long as a company has not named its accounts.
     *
     * @return array{clean: bool, checks_run: int, findings: list<array<string, mixed>>, not_checked: list<array<string, mixed>>, withheld: list<string>, companies: list<int>, period: array<string, mixed>, coverage: list<array<string, mixed>>}
     */
    public function runForTheBooks(AuditScope $scope): array
    {
        $required = $this->keysOf(self::FOR_A_CLOSE);
        $asked = [...$required, ...$this->keysOf(self::FOR_A_CLOSE_WHERE_KEPT)];

        $report = app(CompanyContext::class)->runOver($scope->companyIds, fn (): array => $this->report(
            $scope,
            array_values(array_filter($this->checks, static fn (LedgerCheck $check): bool => in_array($check->key(), $asked, true))),
            static fn (): bool => true,
            Evidence::allShownToNobody(...),
        ));

        return array_replace($report, ['not_checked' => array_map(
            static fn (array $row): array => [...$row, 'required' => in_array($row['check'], $required, true)],
            $report['not_checked'],
        )]);
    }

    /**
     * @param  list<LedgerCheck>  $checks
     * @param  callable(string): bool  $permits
     * @param  callable(list<array<string, mixed>>): list<array<string, mixed>>  $shown
     * @return array<string, mixed>
     */
    private function report(AuditScope $scope, array $checks, callable $permits, callable $shown): array
    {
        $coverage = AuditCoverage::of($scope);
        $findings = [];
        $notChecked = [];
        $withheld = [];
        $ran = 0;

        foreach ($checks as $check) {
            if (! self::opens($check, $permits)) {
                $withheld[] = $check->key();

                continue;
            }

            $result = $this->examine($check, $scope, $coverage);

            foreach (self::unread($check, $result) as $row) {
                $notChecked[] = $row;
            }

            if (! $result->ran()) {
                continue;
            }

            $ran++;

            $findings[] = [
                'check' => $check->key(),
                'title' => $check->title()['en'],
                'title_ar' => $check->title()['ar'],
                'method' => $check->method()['en'],
                'method_ar' => $check->method()['ar'],
                'severity' => $result->isClean() ? null : $check->severity(),
                'status' => $result->status,
                'examined' => $result->examined,
                'affected' => $result->affected,
                'amount' => $result->amount,
                'currency' => $result->currency,
                'evidence' => $shown($result->evidence),
                'evidence_capped' => $result->evidenceCapped,
                'figures' => $result->figures,
                'finding_type' => $check->key(),
                'scope' => [
                    'companies' => $scope->companyIds,
                    'from' => $scope->range->startDate(),
                    'to' => $scope->range->endDate(),
                ],
                'confidence' => $result->isClean() ? null : $check->confidence(),
                'affected_periods' => $result->affectedPeriods,
                'remediation' => $check->remediation()['en'],
                'remediation_ar' => $check->remediation()['ar'],
                'unjudged' => $result->unjudged,
            ];
        }

        $found = array_filter(
            $findings,
            static fn (array $finding): bool => $finding['status'] === CheckResult::FOUND,
        );

        return [
            // Clean means every check that ran found nothing — and `checks_run` beside it says
            // how many that was, so a verdict of "clean" over one check cannot be read as a
            // verdict over all of them.
            'clean' => $ran > 0 && $found === [],
            'checks_run' => $ran,
            'findings' => $findings,
            'not_checked' => $notChecked,
            'withheld' => $withheld,
            'companies' => $scope->companyIds,
            'period' => [
                'from' => $scope->range->startDate(),
                'to' => $scope->range->endDate(),
                'preset' => $scope->range->preset,
            ],
            'coverage' => $coverage,
        ];
    }

    /**
     * One check over one scope, for a caller that has already decided who may read it.
     *
     * An empty scope is not a clean audit: there is nothing to look at, and saying "the books
     * balance" about no books would be a lie of the exact kind this class exists to prevent.
     *
     * @param  ?list<array<string, mixed>>  $coverage  `AuditCoverage::of($scope)`, when it is in hand
     */
    public function examine(LedgerCheck $check, AuditScope $scope, ?array $coverage = null): CheckResult
    {
        $coverage ??= AuditCoverage::of($scope);
        $results = [];

        foreach ($coverage as $row) {
            if ($row['state'] === AuditCoverage::NOT_COVERED) {
                $results[(int) $row['company_id']] = CheckResult::notChecked(
                    ['en' => (string) $row['note'], 'ar' => (string) $row['note_ar']],
                    CheckResult::OUTSIDE_COVERAGE,
                );
            }
        }

        $reachable = $scope->within(array_values(array_diff($scope->companyIds, array_keys($results))));

        if ($results === [] || $reachable->isEmpty()) {
            return $results === [] ? $check->examine($scope) : CheckResult::together($results, $scope->evidenceLimit);
        }

        return $check->examine($reachable)->withSkipped($results);
    }

    /**
     * What a check could not look at, one row per distinct reason.
     *
     * A check that ran for one company and not for another appears both here and among the
     * findings. That is the point: neither half stands for the other.
     *
     * @return list<array<string, mixed>>
     */
    private static function unread(LedgerCheck $check, CheckResult $result): array
    {
        $rows = [];

        if (! $result->ran() && $result->skipped === []) {
            $rows[] = ['code' => $result->code, 'said' => $result->said, 'companies' => []];
        }

        foreach ($result->skipped as $skip) {
            $place = $skip['code'].'|'.$skip['said']['en'];
            $rows[$place] ??= ['code' => $skip['code'], 'said' => $skip['said'], 'companies' => []];
            $rows[$place]['companies'][] = $skip['company_id'];
        }

        return array_map(static fn (array $row): array => [
            'check' => $check->key(),
            'title' => $check->title()['en'],
            'title_ar' => $check->title()['ar'],
            'reason' => $row['said']['en'] ?? '',
            'reason_ar' => $row['said']['ar'] ?? '',
            'code' => $row['code'],
            // It looked and the period holds nothing of the kind. Not a clean result either, and
            // not the same as a check that could not look.
            'nothing_to_check' => $row['code'] === CheckResult::NOTHING_TO_EXAMINE,
            'companies' => $row['companies'],
            'figures' => $result->ran() ? [] : $result->figures,
        ], array_values($rows));
    }
}
