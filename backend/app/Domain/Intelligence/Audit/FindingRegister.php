<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Domain\Access\AuditLogger;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditMethod;
use App\Models\BooksAuditSweep;
use App\Models\BooksAuditUnit;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * What has been found so far in one company's books, so that the next run can tell a new finding
 * from one everybody already knows about.
 *
 * A finding is recognised by the check and by what Odoo calls the record. The same record found
 * again is the same finding, whichever run or stretch found it, and one that disappears and comes
 * back is opened again rather than written twice.
 *
 * Nothing here decides what is wrong. It keeps what the checks said.
 */
final class FindingRegister
{
    public function __construct(private readonly AuditLogger $log = new AuditLogger) {}

    /**
     * Somebody says why it is as it should be, and it stops being counted as open.
     *
     * It answers for the amount they were looking at: the same record found again with another one
     * is open again, with what was said still on it.
     *
     * @return array{0: BooksAuditFinding, 1: list<string>}
     */
    public function explain(BooksAuditFinding $finding, string $words, User $by): array
    {
        $words = trim($words);

        if ($words === '') {
            return [$finding, ['explanation_is_blank']];
        }

        return $this->change($finding, 'legal.audit.finding_explained', $by, static fn (BooksAuditFinding $held): array => [
            'explanation' => $words,
            'explained_by' => $by->id,
            'explained_at' => now(),
            'explained_amount' => $held->amount,
        ]);
    }

    /**
     * Take an explanation back. The finding is open again.
     *
     * @return array{0: BooksAuditFinding, 1: list<string>}
     */
    public function withdrawExplanation(BooksAuditFinding $finding, User $by): array
    {
        return $this->change($finding, 'legal.audit.explanation_withdrawn', $by, static fn (): array => [
            'explanation' => null, 'explained_by' => null, 'explained_at' => null, 'explained_amount' => null,
        ]);
    }

    /**
     * Held while it is written, because a run may be looking at the same record at this moment.
     *
     * @param  Closure(BooksAuditFinding): array<string, mixed>  $what
     * @return array{0: BooksAuditFinding, 1: list<string>}
     */
    private function change(BooksAuditFinding $finding, string $action, User $by, Closure $what): array
    {
        return DB::transaction(function () use ($finding, $action, $by, $what): array {
            $held = BooksAuditFinding::query()->withoutCompanyScope()->whereKey($finding->id)->lockForUpdate()->first();

            if (! $held instanceof BooksAuditFinding || $held->gone_at !== null) {
                return [$held ?? $finding, ['no_longer_there']];
            }

            $held->forceFill($what($held))->save();

            // That it was said and by whom, never what was said: it may name people.
            $this->log->log($action, $held, [], ['check' => (string) $held->check_key], $by, (int) $held->company_id);

            return [$held, []];
        });
    }

    /** How this check works today, as a row its findings can point at for as long as they last. */
    public function method(LedgerCheck $check): BooksAuditMethod
    {
        $words = [
            'title' => $check->title()['en'],
            'title_ar' => $check->title()['ar'],
            'method' => $check->method()['en'],
            'method_ar' => $check->method()['ar'],
            'remediation' => $check->remediation()['en'],
            'remediation_ar' => $check->remediation()['ar'],
            'severity' => $check->severity(),
            'confidence' => $check->confidence(),
        ];

        return BooksAuditMethod::query()->createOrFirst([
            'check_key' => $check->key(),
            'digest' => hash('sha256', json_encode($words, JSON_THROW_ON_ERROR)),
        ], $words);
    }

    /**
     * Keep what one check found over one stretch.
     *
     * @param  list<array<string, mixed>>  $evidence  as the check wrote it, permissions and all
     */
    public function keep(BooksAuditSweep $sweep, BooksAuditUnit $unit, BooksAuditMethod $method, array $evidence): void
    {
        $rows = [];

        foreach ($evidence as $row) {
            // The first of two that are one record. The rows arrive with the largest first.
            $rows[self::fingerprint((string) $unit->check_key, $row)] ??= $row;
        }

        if ($rows === []) {
            return;
        }

        $now = CarbonImmutable::now();
        $known = BooksAuditFinding::query()->withoutCompanyScope()
            ->where('company_id', $unit->company_id)
            ->whereIn('fingerprint', array_keys($rows))
            ->lockForUpdate()
            ->get()
            ->keyBy('fingerprint');

        $new = [];

        foreach ($rows as $fingerprint => $row) {
            $facts = $this->facts($unit, $method, $row);
            $held = $known->get($fingerprint);

            if ($held instanceof BooksAuditFinding) {
                $this->seeAgain($held, $facts, $unit, $sweep, $now);

                continue;
            }

            $new[] = [
                ...$facts,
                'affected_periods' => json_encode($facts['affected_periods'], JSON_THROW_ON_ERROR),
                'evidence' => json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'company_id' => $unit->company_id,
                'check_key' => $unit->check_key,
                'fingerprint' => $fingerprint,
                'first_sweep_id' => $sweep->id,
                'last_sweep_id' => $sweep->id,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // A run over the years and the daily one may both reach the same record at the same moment.
        // Whichever comes second has nothing to add.
        foreach (array_chunk($new, 100) as $some) {
            BooksAuditFinding::query()->insertOrIgnore($some);
        }
    }

    /**
     * Say which findings are no longer there, once a run has looked everywhere it was going to.
     *
     * Only where one stretch of this run covers everything the finding is about, the check ran over
     * it, and named every record it found. A check that stopped, could not look, or found more than
     * it could name leaves the earlier findings as they were.
     */
    public function closeWhatIsGone(BooksAuditSweep $sweep): int
    {
        $now = CarbonImmutable::now();

        return DB::table('books_audit_findings as f')
            ->where('f.company_id', $sweep->company_id)
            ->whereNull('f.gone_at')
            // Not "seen by another run": the run over the years may have seen it since this one began.
            ->where('f.last_seen_at', '<', $sweep->opened_at)
            ->whereExists(fn ($looked) => $looked->selectRaw('1')
                ->from('books_audit_units as u')
                ->where('u.books_audit_sweep_id', $sweep->id)
                ->whereColumn('u.check_key', 'f.check_key')
                ->whereColumn('u.starts_on', '<=', 'f.starts_on')
                ->whereColumn('u.ends_on', '>=', 'f.ends_on')
                ->where('u.evidence_capped', false)
                ->where(fn ($ran) => $ran
                    ->whereIn('u.state', [BooksAuditUnit::CLEAN, BooksAuditUnit::FOUND])
                    // It looked, and the period holds no record of the kind any more.
                    ->orWhere('u.code', CheckResult::NOTHING_TO_EXAMINE)))
            ->update(['gone_at' => $now, 'updated_at' => $now]);
    }

    /** @param  array<string, mixed>  $facts */
    private function seeAgain(
        BooksAuditFinding $held,
        array $facts,
        BooksAuditUnit $unit,
        BooksAuditSweep $sweep,
        CarbonImmutable $now,
    ): void {
        $wasGone = $held->gone_at !== null;
        $wasExplained = $held->isExplained();

        if (($facts['evidence']['odoo_id'] ?? null) === null) {
            $facts = self::joined($held, $facts, $unit);
        }

        $held->fill([
            ...$facts,
            'last_sweep_id' => $sweep->id,
            'last_seen_at' => $now,
            'gone_at' => null,
        ]);

        if ($wasGone || ($wasExplained && ! $held->isExplained())) {
            $held->reopened_at = $now;
        }

        $held->save();
    }

    /**
     * A finding that is about no single record: a whole series of numbers, a setting.
     *
     * It is judged a stretch at a time, so what another stretch said of its own months still
     * stands, and the latest of them is the one the daily run will look at again. A record has one
     * date, and the one it has now is the only one that counts.
     *
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    private static function joined(BooksAuditFinding $held, array $facts, BooksAuditUnit $unit): array
    {
        [$from, $to] = [$unit->starts_on->format('Y-m'), $unit->ends_on->format('Y-m')];
        $elsewhere = array_filter(
            $held->affected_periods ?? [],
            static fn (string $month): bool => $month < $from || $month > $to,
        );
        $months = array_values(array_unique([...$facts['affected_periods'], ...$elsewhere]));
        sort($months);

        return [
            ...$facts,
            'affected_periods' => $months,
            'starts_on' => max($facts['starts_on'], $held->starts_on->toDateString()),
            'ends_on' => max($facts['ends_on'], $held->ends_on->toDateString()),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function facts(BooksAuditUnit $unit, BooksAuditMethod $method, array $row): array
    {
        $months = array_values(array_filter((array) ($row['months'] ?? [])));
        sort($months);
        [$from, $to] = [$unit->starts_on->toDateString(), $unit->ends_on->toDateString()];

        // Held inside the stretch that was looked at. A finding about no month in particular is
        // about the company, and is looked for again by whatever covers the last day of it.
        $within = static fn (string $date): string => max($from, min($to, $date));
        $first = $months === [] ? $to : $within($months[0].'-01');
        $last = $months === [] ? $to : $within(CarbonImmutable::parse(end($months).'-01')->endOfMonth()->toDateString());

        // A number nobody can name the currency of is not an amount. It is still in the evidence.
        $currency = isset($row['amount']) ? ($row['currency'] ?? null) : null;

        return [
            'books_audit_method_id' => $method->id,
            'other_company_id' => isset($row['other_company_id']) ? (int) $row['other_company_id'] : null,
            'condition' => $row['condition'] ?? null,
            'kind' => (string) $row['kind'],
            'reference' => (string) $row['reference'],
            'on_date' => $row['date'] ?? null,
            'affected_periods' => $months,
            'starts_on' => $first,
            'ends_on' => $last,
            'amount' => $currency === null ? null : (string) BigDecimal::of((string) $row['amount']),
            'currency_code' => $currency,
            'party_odoo_id' => $row['party_odoo_id'] ?? null,
            'evidence' => $row,
        ];
    }

    /** @param  array<string, mixed>  $row */
    private static function fingerprint(string $check, array $row): string
    {
        return hash('sha256', $check.'|'.$row['identity']);
    }
}
