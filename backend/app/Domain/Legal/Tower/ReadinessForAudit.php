<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\LedgerReview;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\RecordPage;
use App\Models\ClosingBlocker;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\LegalAdviceRequest;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * How far these companies are from being ready for somebody to audit them.
 *
 * Four things, read from what already decides them: whether the last period that ended was approved,
 * whether its working papers are done, whether its ledger agrees with itself, and whether the duties
 * that fell due in the year have proof on file. Each item that is not in order is listed with the
 * page it is put right on. An item nobody could look at is listed apart, and counts neither way.
 */
final readonly class ReadinessForAudit
{
    public const CLOSING = 'closing_status';

    public const PAPERS = 'working_papers';

    public const LEDGER = 'ledger_agrees';

    public const PROOF = 'proof_on_file';

    /** Four things that each hold an audit up by themselves, so none of them weighs more. */
    public const WEIGHTS = [self::CLOSING => 1, self::PAPERS => 1, self::LEDGER => 1, self::PROOF => 1];

    /** How far back a duty's proof is asked for: the year an auditor looks at. */
    public const PROOF_MONTHS = 12;

    public function __construct(private ClosingReadiness $readiness, private CompanyContext $companies) {}

    /**
     * @param  array<int, array{inputs: list<array{id: string, weight: int, met: int, of: int, unknown: int}>, blocking: list<array<string, mixed>>, unknown: list<array<string, mixed>>}>  $read  each company's own, {@see ofOne()}
     * @return array{figure: Metric, companies: array<int, Metric>}
     */
    public function of(TowerScope $scope, array $read): array
    {
        $listed = static fn (string $which): array => array_merge(...array_values(array_column($read, $which)) ?: [[]]);

        return [
            'figure' => self::scored(Scorecard::added(array_column($read, 'inputs')), $listed('blocking'), $listed('unknown'), [
                'references' => self::references($scope),
            ]),
            'companies' => array_map(static fn (array $one): Metric => Scorecard::of($one['inputs'], 'readiness', [
                'blocking_count' => count($one['blocking']),
                'unknown_count' => count($one['unknown']),
            ], worded: false), $read),
        ];
    }

    /**
     * @param  list<array{id: string, weight: int, met: int, of: int, unknown: int}>  $inputs
     * @param  list<array<string, mixed>>  $blocking
     * @param  list<array<string, mixed>>  $unknown
     * @param  array<string, mixed>  $meta
     */
    private static function scored(array $inputs, array $blocking, array $unknown, array $meta = []): Metric
    {
        return Scorecard::of($inputs, 'readiness', [
            ...$meta,
            'blocking' => array_slice($blocking, 0, References::CAP),
            'blocking_count' => count($blocking),
            'unknown' => array_slice($unknown, 0, References::CAP),
            'unknown_count' => count($unknown),
            'listed_up_to' => References::CAP,
        ]);
    }

    /** @return array{inputs: list<array{id: string, weight: int, met: int, of: int, unknown: int}>, blocking: list<array<string, mixed>>, unknown: list<array<string, mixed>>} */
    public function ofOne(LegalEntity $entity, TowerScope $scope): array
    {
        $tally = array_map(static fn (int $weight): array => ['weight' => $weight, 'met' => 0, 'of' => 0, 'unknown' => 0], self::WEIGHTS);
        $lists = ['blocking' => [], 'unknown' => []];

        /** In order, not in order, or null for what nobody could tell. */
        $mark = static function (string $check, ?bool $inOrder, ?array $item) use (&$tally, &$lists): void {
            $tally[$check][$inOrder === null ? 'unknown' : 'of']++;
            $tally[$check]['met'] += $inOrder === true ? 1 : 0;

            if ($inOrder !== true && $item !== null) {
                $lists[$inOrder === null ? 'unknown' : 'blocking'][] = $item;
            }
        };

        $verified = EntityBooks::verifiedCompanies($entity);
        $companies = $verified === [] ? new Collection : Company::query()->whereKey($verified)->orderBy('id')->get();

        if ($companies->isEmpty() && $entity->isPlanned()) {
            self::nothingToRead($entity, 'readiness.no_books', (string) RecordPage::about($entity), null, $mark);
        } elseif ($companies->isEmpty()) {
            // Not on Odoo: its own books are the ones that are closed.
            $this->book($entity, Book::ofEntity($entity), null, $scope, $mark);
        }

        foreach ($companies as $company) {
            $named = in_array((int) $company->id, $this->companies->nameableCompanyIds(), true) ? (string) $company->name : null;

            $this->book($entity, Book::ofCompany($company), $named, $scope, $mark);
        }

        $this->proof($entity, $scope, $mark);

        return [
            'inputs' => array_map(static fn (string $id, array $one): array => ['id' => $id, ...$one], array_keys($tally), $tally),
            ...$lists,
        ];
    }

    /** @param  \Closure(string, ?bool, ?array<string, mixed>): void  $mark */
    private function book(LegalEntity $entity, Book $book, ?string $named, TowerScope $scope, \Closure $mark): void
    {
        $period = $book->narrow(ClosingPeriod::query())
            ->whereDate('period_end', '<', $scope->dayOf($entity))
            ->orderByDesc('period_end')
            ->orderByDesc('period_start')
            ->first();

        if (! $period instanceof ClosingPeriod || $scope->reader === null) {
            self::nothingToRead($entity, 'readiness.no_close_opened', '/legal/closing', $named, $mark);

            return;
        }

        $read = $this->readiness->readFor($period, $scope->reader);
        $page = RecordPage::PAGES[ClosingPeriod::class].$period->id;
        $approved = $read['state'] === ClosingReadiness::APPROVAL_RECORDED;

        $mark(self::CLOSING, $approved, self::item(
            self::CLOSING, $entity,
            TowerWords::pair('readiness.period_not_approved', ['period' => (string) $period->label]), $page, $named,
        ));

        foreach ($read['checklist']['items'] as $step) {
            if ($step['blocking']) {
                $mark(self::PAPERS, (bool) $step['complete'], self::item(self::PAPERS, $entity, [(string) $step['label'], (string) $step['label_ar']], $page, $named));
            }
        }

        foreach ($read['missing_data'] as $asked) {
            // One that was taken back is asked of nobody any more.
            if ($asked['blocking'] && $asked['status'] !== ClosingBlocker::WITHDRAWN) {
                $mark(self::PAPERS, $asked['status'] === ClosingBlocker::ANSWERED, self::item(self::PAPERS, $entity, [(string) $asked['subject'], (string) $asked['subject_ar']], $page, $named));
            }
        }

        foreach ($read['adviser_requests'] as $asked) {
            if ($asked['state'] !== LegalAdviceRequest::WITHDRAWN) {
                $words = $asked['title'] === null
                    ? TowerWords::pair('readiness.asked_by_an_adviser', ['name' => (string) $asked['asked_by']])
                    : [(string) $asked['title'], (string) $asked['title']];

                $mark(self::PAPERS, $asked['state'] !== LegalAdviceRequest::OPEN, self::item(self::PAPERS, $entity, $words, $page, $named));
            }
        }

        $ledger = $read['reconciliation'];

        foreach ($ledger['findings'] as $finding) {
            $mark(
                self::LEDGER,
                // What the approval was given over was looked at by whoever gave it.
                $approved || $finding['status'] === LedgerReview::CLEAN || ($finding['explanation'] ?? null) !== null,
                self::item(self::LEDGER, $entity, [(string) $finding['label'], (string) $finding['label_ar']], $page, $named),
            );
        }

        foreach ($ledger['not_checked'] as $check) {
            // A check with nothing in the period to look at has not failed to look, and one that needs
            // what this business does not keep is no part of whether its ledger agrees with itself.
            if (($check['nothing_to_check'] ?? false) !== true && ($check['required'] ?? true) === true) {
                $mark(self::LEDGER, null, self::item(self::LEDGER, $entity, [(string) $check['label'], (string) $check['label_ar']], $page, $named));
            }
        }

        foreach ($ledger['withheld'] as $check) {
            $mark(self::LEDGER, null, self::item(self::LEDGER, $entity, TowerWords::pair('withheld'), $page, $named));
        }
    }

    /**
     * Without a close there is nothing to read three of the four from. All three are unknown, and it
     * is one thing to put right and not three.
     *
     * @param  \Closure(string, ?bool, ?array<string, mixed>): void  $mark
     */
    private static function nothingToRead(LegalEntity $entity, string $why, string $page, ?string $book, \Closure $mark): void
    {
        $mark(self::CLOSING, null, self::item(self::CLOSING, $entity, TowerWords::pair($why), $page, $book));
        $mark(self::PAPERS, null, null);
        $mark(self::LEDGER, null, null);
    }

    /** @param  \Closure(string, ?bool, ?array<string, mixed>): void  $mark */
    private function proof(LegalEntity $entity, TowerScope $scope, \Closure $mark): void
    {
        $duties = self::duties($scope)->where('legal_entity_id', $entity->id)->with('rule:id,key,title,title_ar')->orderBy('due_on')->orderBy('id')->get();

        foreach ($duties as $duty) {
            $title = $duty->called();

            $mark(
                self::PROOF,
                // Of a period that was over before anybody looked, nobody can say either way.
                $duty->applicability === 'yes' && ! $duty->isUntold() ? $duty->compliance_status === LegalObligation::COMPLIANT : null,
                self::item(
                    self::PROOF, $entity,
                    [$title['en'], $title['ar']],
                    (string) RecordPage::of(RecordPage::about($duty), (int) $entity->id),
                ),
            );
        }
    }

    /** @return array<string, array<string, mixed>> */
    private static function references(TowerScope $scope): array
    {
        $asked = self::duties($scope);
        $rows = $asked->clone()->orderByDesc('due_on')->orderBy('id')->toBase()->get(['id', 'jurisdiction_id', 'determined_rule_version_id']);

        return References::of([
            References::JURISDICTIONS => $rows->pluck('jurisdiction_id')->filter()->all(),
            References::OBLIGATIONS => $rows->pluck('id')->all(),
            References::EVIDENCE => (new EvidenceBehind($asked, $scope))->of($rows->pluck('id')),
            References::RULE_VERSIONS => $rows->pluck('determined_rule_version_id')->filter()->all(),
        ]);
    }

    /**
     * The duties whose day passed within the year, met or not, closed or not: an auditor asks about
     * all of them.
     *
     * @return Builder<LegalObligation>
     */
    private static function duties(TowerScope $scope): Builder
    {
        return $scope->narrow(LegalObligation::query())
            ->whereIn('legal_entity_id', $scope->ids())
            ->whereNotIn('applicability', ['no', 'exempt'])
            ->pastDueAt($scope->now, withUntold: true)
            ->whereDate('due_on', '>=', $scope->now->subMonths(self::PROOF_MONTHS)->toDateString());
    }

    /**
     * @param  array{0: string, 1: string}  $about
     * @return array<string, mixed>
     */
    private static function item(string $check, LegalEntity $entity, array $about, string $link, ?string $company = null): array
    {
        return [
            'check' => $check,
            'about' => $about[0],
            'about_ar' => $about[1],
            'company' => TowerScope::named($entity),
            'book' => $company,
            'link' => (string) RecordPage::of($link, (int) $entity->id),
        ];
    }
}
