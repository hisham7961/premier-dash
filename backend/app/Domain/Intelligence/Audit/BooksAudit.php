<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Domain\Access\CompanyContext;
use App\Domain\Intelligence\Audit\Checks\EntriesBalance;
use App\Domain\Intelligence\Audit\Checks\ExchangeRatesPresent;
use App\Domain\Intelligence\Audit\Checks\InvoiceTaxAgreement;
use App\Domain\Intelligence\Audit\Checks\PostingDates;
use App\Domain\Intelligence\Audit\Checks\ReconciliationConsistency;
use App\Domain\Intelligence\Audit\Checks\TaxSettingsAgreement;
use App\Domain\Intelligence\Audit\Checks\UnpostedDocuments;
use App\Models\User;

/**
 * The financial audit, as arithmetic.
 *
 * *"A second LLM agreeing with an answer is not financial verification."* This class is the
 * form that sentence takes in code. Seven checks, each a query with a stated rule, run over a
 * period and a company scope the caller resolved. The result is the same every time for the
 * same data, in the same order, and no part of it was decided by a model.
 *
 * What a model may do with the result is write it as sentences. What it may not do is add a
 * finding, remove one, or change a number — there is no path from a model into this list, and
 * the figures it returns are measurements, so a figure the model repeats verifies and a figure
 * it invents does not.
 *
 * Three design decisions are worth stating because they are easy to get wrong:
 *
 * - **A check that could not run is not a clean check.** `CheckResult::NOT_CHECKED` is
 *   reported separately and never counted towards the verdict. An audit whose silence could
 *   mean either "nothing is wrong" or "nothing was looked at" is worse than no audit.
 * - **Permission is checked per check, not for the audit.** A reader without `finance.view`
 *   gets the checks they may have and is told, by name, which ones were withheld. A partial
 *   audit that says so is honest; one that silently shrinks is not.
 * - **Nothing here is cached.** An audit is read as a statement about the books right now, and
 *   a cached verdict would be a statement about the books at some unnamed earlier moment.
 */
final class BooksAudit
{
    /** @var list<LedgerCheck> */
    private readonly array $checks;

    public function __construct(
        EntriesBalance $balance,
        ReconciliationConsistency $reconciliation,
        InvoiceTaxAgreement $invoiceTax,
        TaxSettingsAgreement $taxSettings,
        ExchangeRatesPresent $rates,
        PostingDates $dates,
        UnpostedDocuments $drafts,
    ) {
        // Ordered as an auditor would read them: does the ledger hold together, is it settled
        // the way it says, does the tax agree with itself, with the owner's statement of it,
        // can it be converted — and finally, what is not in the figures at all.
        $this->checks = [$balance, $reconciliation, $invoiceTax, $taxSettings, $rates, $dates, $drafts];
    }

    /** @return list<LedgerCheck> */
    public function checks(): array
    {
        return $this->checks;
    }

    /**
     * Run every check this reader is permitted, over this scope.
     *
     * @return array{
     *     clean: bool,
     *     checks_run: int,
     *     findings: list<array<string, mixed>>,
     *     not_checked: list<array<string, mixed>>,
     *     withheld: list<string>,
     *     companies: list<int>,
     *     period: array<string, mixed>
     * }
     */
    public function run(AuditScope $scope, User $reader): array
    {
        // The ambient company scope is made to equal the audit's, for this reader, before a
        // single check runs. Several checks read engines that are themselves company-scoped —
        // the tax engine is one — and a scope passed in one hand while another hand reads a
        // different one is how a figure from a company the reader has no access to ends up in
        // their audit. Resolving against `$scope->companyIds` intersects server-side, so this
        // can only ever narrow. It is given back afterwards, because the object is shared by
        // everything else the request still has to answer.
        $companies = app(CompanyContext::class);

        return $companies->preserving(function () use ($companies, $scope, $reader): array {
            $companies->resolve($reader, $scope->companyIds);

            return $this->examine(
                $scope,
                static fn (?string $permission): bool => $permission === null || $reader->hasPermission($permission),
            );
        });
    }

    /**
     * Run every check over this scope, for no reader in particular.
     *
     * A signature binds to the state of the books, which is one thing, and not to what the person
     * asking happened to be allowed to see of it, which is as many things as there are readers.
     * The caller has authorised the companies already and withholds what the reader may not read
     * from the answer it shows them; nothing is withheld here.
     *
     * @return array{
     *     clean: bool,
     *     checks_run: int,
     *     findings: list<array<string, mixed>>,
     *     not_checked: list<array<string, mixed>>,
     *     withheld: list<string>,
     *     companies: list<int>,
     *     period: array<string, mixed>
     * }
     */
    public function runForTheBooks(AuditScope $scope): array
    {
        return app(CompanyContext::class)->runOver(
            $scope->companyIds,
            fn (): array => $this->examine($scope, static fn (?string $permission): bool => true),
        );
    }

    /**
     * @param  callable(?string): bool  $permits
     * @return array<string, mixed>
     */
    private function examine(AuditScope $scope, callable $permits): array
    {
        $findings = [];
        $notChecked = [];
        $withheld = [];
        $ran = 0;

        foreach ($this->checks as $check) {
            if (! $permits($check->permission())) {
                $withheld[] = $check->key();

                continue;
            }

            // An empty scope is not a clean audit either: there is nothing this reader may
            // look at, and saying "the books balance" about no books would be a lie of the
            // exact kind this class exists to prevent.
            $result = $scope->isEmpty()
                ? CheckResult::notChecked([
                    'en' => 'No company is in scope for this reader, so nothing was examined.',
                    'ar' => 'لا توجد شركة ضمن نطاق هذا القارئ، فلم يُفحَص شيء.',
                ])
                : $check->examine($scope);

            if (! $result->ran()) {
                $notChecked[] = [
                    'check' => $check->key(),
                    'title' => $check->title()['en'],
                    'title_ar' => $check->title()['ar'],
                    'reason' => $result->said['en'] ?? '',
                    'reason_ar' => $result->said['ar'] ?? '',
                    'nothing_to_check' => $result->nothingToCheck,
                ];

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
                'evidence' => $result->evidence,
                'evidence_capped' => $result->evidenceCapped,
                'figures' => $result->figures,
            ];
        }

        $found = array_filter(
            $findings,
            static fn (array $finding): bool => $finding['status'] === CheckResult::FOUND,
        );

        return [
            // Clean means every check that ran found nothing — and `checks_run` beside it says
            // how many that was, so a verdict of "clean" over one check cannot be read as a
            // verdict over seven.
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
        ];
    }
}
