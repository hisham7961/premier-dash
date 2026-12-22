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
use Illuminate\Database\Query\Builder;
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
    /** Everything but what lists the months it stands in, each of which has to be looked at again. */
    private const ABOUT_ONE_DAY = "f.evidence->>'month_by_month' is null";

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

            // A second look at earlier months answers for what this run has not found, and for nothing else.
            if ($unit->isBefore($sweep) && ! $this->hasNotFound($sweep, $held)) {
                continue;
            }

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
     * Only where the check answered for the last month the finding is about, and for every month of
     * one that is about several. A check that stopped, could not look, or found more than it could
     * name leaves the earlier findings as they were.
     */
    public function closeWhatIsGone(BooksAuditSweep $sweep): int
    {
        $now = CarbonImmutable::now();

        return $this->notFoundBy($sweep)
            ->where(fn (Builder $about) => $about
                ->whereRaw(self::ABOUT_ONE_DAY)
                ->orWhereNotExists(fn (Builder $months) => $months->selectRaw('1')
                    ->fromRaw('jsonb_array_elements_text(f.affected_periods) as about(month)')
                    ->whereNotExists(fn (Builder $looked) => self::answered($looked, $sweep)
                        ->whereRaw("about.month between to_char(u.starts_on, 'YYYY-MM') and to_char(u.ends_on, 'YYYY-MM')"))))
            ->update(['gone_at' => $now, 'updated_at' => $now]);
    }

    /**
     * Where a run has still to look before it may say that something is gone: for each check, the
     * first month before the run's own that such a finding is also about.
     *
     * @return array<string, string> `2025-06` by check
     */
    public function monthsNotLookedAt(BooksAuditSweep $sweep): array
    {
        return $this->notFoundBy($sweep)
            ->whereRaw('not ('.self::ABOUT_ONE_DAY.')')
            ->whereRaw('f.affected_periods->>0 < ?', [$sweep->covers_from->format('Y-m')])
            // Once is enough. A second look that stopped leaves the finding as it was.
            ->whereNotExists(static fn (Builder $already) => $already->selectRaw('1')
                ->from('books_audit_units as u')
                ->where('u.books_audit_sweep_id', $sweep->id)
                ->whereColumn('u.check_key', 'f.check_key')
                ->where('u.ends_on', '<', $sweep->covers_from->toDateString()))
            ->groupBy('f.check_key')
            ->selectRaw('f.check_key, min(f.affected_periods->>0) as since')
            ->pluck('since', 'check_key')->all();
    }

    /** What this run has looked for in the last month it is about, and has not found. */
    private function notFoundBy(BooksAuditSweep $sweep): Builder
    {
        return DB::table('books_audit_findings as f')
            ->where('f.company_id', $sweep->company_id)
            ->whereNull('f.gone_at')
            // Not "seen by another run": the run over the years may have seen it since this one began.
            ->where('f.last_seen_at', '<', $sweep->opened_at)
            // What lies between two companies is answered for only by a run that set them side by side.
            ->where(static fn (Builder $between) => $between
                ->whereNull('f.other_company_id')
                ->orWhereIn('f.other_company_id', $sweep->besideCompanyIds()))
            ->whereExists(static fn (Builder $looked) => self::answered($looked, $sweep)
                ->whereRaw("u.starts_on <= greatest(f.starts_on, date_trunc('month', f.ends_on)::date)")
                ->whereColumn('u.ends_on', '>=', 'f.ends_on'));
    }

    private function hasNotFound(BooksAuditSweep $sweep, ?BooksAuditFinding $finding): bool
    {
        return $finding instanceof BooksAuditFinding
            && $finding->gone_at === null
            && $finding->last_seen_at->lessThan($sweep->opened_at);
    }

    /** A stretch of this run over which the finding's check ran and named everything it found. */
    private static function answered(Builder $looked, BooksAuditSweep $sweep): Builder
    {
        return $looked->selectRaw('1')
            ->from('books_audit_units as u')
            ->where('u.books_audit_sweep_id', $sweep->id)
            ->whereColumn('u.check_key', 'f.check_key')
            ->where('u.evidence_capped', false)
            ->where(static fn (Builder $ran) => $ran
                ->whereIn('u.state', [BooksAuditUnit::CLEAN, BooksAuditUnit::FOUND])
                // It looked, and the period holds no record of the kind any more.
                ->orWhere('u.code', CheckResult::NOTHING_TO_EXAMINE));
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

        // The run has already looked at the later months, and it is not in those any more.
        if (! $wasGone && ! $unit->isBefore($sweep) && self::hasNoDateOfItsOwn($facts)) {
            $facts = self::joined($held, $facts, $unit, $sweep);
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
     * An account, a series of numbers, a setting. Every stretch it is still so in finds it again.
     *
     * A record has one date, and the one it has now is the only one that counts.
     *
     * @param  array<string, mixed>  $facts
     */
    private static function hasNoDateOfItsOwn(array $facts): bool
    {
        return $facts['kind'] === 'account' || ($facts['evidence']['odoo_id'] ?? null) === null;
    }

    /**
     * One finding out of what several stretches say of the same thing.
     *
     * Its months are all of those it was found in. Its amount and what stands behind it come from
     * one stretch, whose days they name: the daily run's, which is how things stand now, and
     * otherwise the latest. A look back over the years goes from the latest to the first, so without
     * this the amount left standing would be that of the oldest year.
     *
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    private static function joined(BooksAuditFinding $held, array $facts, BooksAuditUnit $unit, BooksAuditSweep $sweep): array
    {
        [$from, $to] = [$unit->starts_on->format('Y-m'), $unit->ends_on->format('Y-m')];
        $elsewhere = array_filter(
            $held->affected_periods ?? [],
            static fn (string $month): bool => $month < $from || $month > $to,
        );
        $months = array_values(array_unique([...$facts['affected_periods'], ...$elsewhere]));
        sort($months);

        $lookedAtAllOfIt = $held->starts_on >= $unit->starts_on && $held->ends_on <= $unit->ends_on;
        $heldStands = $sweep->span === BooksAuditSweep::HISTORY
            && ! $lookedAtAllOfIt
            && $held->ends_on->toDateString() >= $facts['ends_on'];

        return [...($heldStands ? [] : $facts), 'affected_periods' => $months];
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
