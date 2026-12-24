<?php

declare(strict_types=1);

namespace App\Domain\Quality;

use App\Domain\Support\AccountVersion;
use App\Jobs\WorkOutQualityFindings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use Throwable;

/**
 * The findings of the checks that read whole tables, worked out once after a reading that changed something
 * and read by everybody who may see them.
 *
 * One row for an account and a set of its companies. A sentence that counts over three companies is not for
 * somebody who holds two of them, so whoever holds another set has another row, and nobody is ever given a
 * row and told to look at a part of it. What a reader may not be told at all, by a permission of the check,
 * is decided where the report is put together, before anything here is asked.
 *
 * What is kept says when it was worked out. It is given out while the next turn is on its way, and not longer:
 * where no turn came, because the queue stands still or nobody ever asked, the reader waits for the checks
 * themselves. Old findings are never handed on as if they were today's.
 */
final class KeptFindings
{
    /** Two turns of one account are at least so far apart, unless somebody asks for one. */
    public const REST_MINUTES = 5;

    /** For so long after a change was noticed the findings of before are given out. */
    private const LATE_MINUTES = 15;

    /** Some checks look at the last months, so a day that passes changes them although no record did. */
    private const RENEWED_AFTER_HOURS = 12;

    private const GIVEN_OUT_FOR_HOURS = 24;

    /** A set nobody asked for in so long is worked out no more. */
    private const FORGOTTEN_AFTER_DAYS = 30;

    /** How many sets of companies of one account are kept up. Those asked for last come first. */
    private const SETS = 12;

    /**
     * What the check found in each account of this scope: kept where it stands, worked out where it does not.
     *
     * @param  array<int, object>  $rows  what `open()` gave
     * @param  callable(QualityScope): list<Finding>  $run
     * @return list<Finding>
     */
    public function findings(QualityCheck&KeptForItsAccount $check, QualityScope $scope, array &$rows, callable $run): array
    {
        $found = [];

        foreach ($scope->companiesByConnection as $account => $companies) {
            $row = $rows[$account];
            $kept = $row->given[$check->key()] ?? null;

            if ($kept !== null && $kept['on'] === $check->restsOn()) {
                $found[$account] = array_map(Finding::fromCacheArray(...), $kept['found']);

                continue;
            }

            $on = $check->restsOn();
            $found[$account] = $run(QualityScope::of($scope->user, $companies, $account));

            if (! self::couldNotRun($found[$account])) {
                $rows[$account]->new[$check->key()] = ['on' => $on, 'found' => array_map(static fn (Finding $one): array => $one->toCacheArray(), $found[$account])];
            }
        }

        return self::together($found, $scope);
    }

    /**
     * What is kept for each account of this scope, as it stands now.
     *
     * The number of the account is read before any check runs. A record that comes while they run then makes
     * what they found old, which is one turn too many and never one too few.
     *
     * @return array<int, object> account => {given, new, version, began, worked_out_at, changed_since}
     */
    public function open(QualityScope $scope): array
    {
        $versions = AccountVersion::of(array_keys($scope->companiesByConnection));
        $open = [];

        foreach ($scope->companiesByConnection as $account => $companies) {
            $row = $this->row($account, $companies);
            $changed = $row !== null && (int) $row->figures_version !== ($versions[$account] ?? 0);
            $stands = $row !== null && $row->made_by === self::madeBy() && $this->mayBeGivenOut($row, $changed);

            $open[$account] = (object) [
                'given' => $stands ? (array) json_decode((string) $row->findings, true) : [],
                'new' => [],
                'version' => $versions[$account] ?? 0,
                'began' => hrtime(true),
                'worked_out_at' => $stands ? CarbonImmutable::parse($row->worked_out_at) : null,
                'changed_since' => $stands && $changed,
            ];

            if ($stands) {
                $this->asked($row, $account, $changed);
            }
        }

        return $open;
    }

    /**
     * Keep what had to be worked out for this reader, so that the next one finds it.
     *
     * @param  array<int, object>  $rows
     */
    public function close(QualityScope $scope, array $rows): void
    {
        foreach ($scope->companiesByConnection as $account => $companies) {
            $row = $rows[$account];

            if ($row->new === []) {
                continue;
            }

            // Beside findings that stand, a check that rests on something else now. They keep their time.
            $this->keep($account, $companies, [...$row->given, ...$row->new], $row->version, $row->began, $row->worked_out_at, $row->changed_since);
        }
    }

    /**
     * As of when the kept findings of this scope are, and whether something is newer than they are.
     *
     * @param  array<int, object>|null  $rows
     * @return array{at: string, changed_since: bool, being_worked_out: bool}
     */
    public function standing(QualityScope $scope, ?array $rows = null): array
    {
        $at = array_filter(array_map(static fn (object $row): ?CarbonImmutable => $row->worked_out_at, $rows ?? $this->open($scope)));

        return [
            // The oldest of them: nothing on the page is older than what it says.
            'at' => ($at === [] ? CarbonImmutable::now() : min($at))->toIso8601String(),
            'changed_since' => array_filter($rows ?? [], static fn (object $row): bool => $row->changed_since) !== [],
            'being_worked_out' => $this->underWay($scope),
        ];
    }

    /** What the kept rows of this scope are, for the key of a report that was put together from them. */
    public function stamp(QualityScope $scope): string
    {
        $parts = [];

        foreach ($scope->companiesByConnection as $account => $companies) {
            $row = $this->row($account, $companies);
            $parts[] = $row === null ? '-' : $row->worked_out_at.($row->stale_since === null ? '' : '!');
        }

        $parts[] = $this->underWay($scope) ? 'under way' : '';

        return substr(hash('sha256', implode('|', $parts)), 0, 12);
    }

    /** A reading of this account has ended: where it changed something, its findings are worked out anew. */
    public function afterReading(int $account): void
    {
        $version = AccountVersion::of([$account])[$account] ?? 0;
        $rows = DB::table('quality_findings_kept')->where('odoo_connection_id', $account);

        if ($version === 0 || ((clone $rows)->exists() && ! (clone $rows)->where('figures_version', '<>', $version)->exists())) {
            return;
        }

        (clone $rows)->where('figures_version', '<>', $version)->whereNull('stale_since')->update(['stale_since' => CarbonImmutable::now()]);
        $this->renew($account);
    }

    /** Have the findings of these accounts worked out now, unless that is being done. */
    public function again(QualityScope $scope): void
    {
        foreach (array_keys($scope->companiesByConnection) as $account) {
            if (! $this->isUnderWay($account)) {
                DB::table('quality_findings_kept')->where('odoo_connection_id', $account)->update(['asked_again_at' => CarbonImmutable::now()]);
                WorkOutQualityFindings::dispatch($account, true);
            }
        }
    }

    public function underWay(QualityScope $scope): bool
    {
        return array_filter(array_keys($scope->companiesByConnection), $this->isUnderWay(...)) !== [];
    }

    /**
     * The sets of companies one turn over an account is for: every one somebody asked for, or all of them
     * together where nobody did yet.
     *
     * @return list<list<int>>
     */
    public function sets(int $account): array
    {
        $rows = DB::table('quality_findings_kept')->where('odoo_connection_id', $account);
        (clone $rows)->where('asked_at', '<', CarbonImmutable::now()->subDays(self::FORGOTTEN_AFTER_DAYS))->delete();

        $kept = (clone $rows)->orderByDesc('asked_at')->limit(self::SETS)->pluck('company_ids');
        $held = DB::table('companies')->where('odoo_connection_id', $account)->where('is_active', true)->orderBy('id')->pluck('id')->map(intval(...))->all();

        return $kept->isEmpty()
            ? array_values(array_filter([$held]))
            : $kept->map(static fn (string $companies): array => array_map(intval(...), (array) json_decode($companies, true)))->values()->all();
    }

    /** The turn over this account has ended, however it ended. */
    public function ended(int $account): void
    {
        DB::table('quality_findings_kept')->where('odoo_connection_id', $account)->update(['asked_again_at' => null]);
    }

    /**
     * What the checks find in these companies of one account, worked out and kept, where what is kept is not
     * what they would find now.
     *
     * @param  list<int>  $companies
     */
    public function workOut(int $account, array $companies, bool $everything = false): void
    {
        $scope = QualityScope::onNobodysBehalf($companies, $account);

        // A company that went to another account, or is gone, leaves a set nobody can hold any more.
        if (count($scope->companyIds) !== count($companies)) {
            DB::table('quality_findings_kept')->where('odoo_connection_id', $account)->where('companies_key', self::keyOf($companies))->delete();

            return;
        }

        $version = AccountVersion::of([$account])[$account] ?? 0;
        $row = $this->row($account, $companies);

        if (! $everything && $row !== null && (int) $row->figures_version === $version && $row->made_by === self::madeBy() && ! self::isOlderThan($row, self::RENEWED_AFTER_HOURS)) {
            return;
        }

        $began = hrtime(true);
        $found = [];

        foreach (QualityRegistry::checks() as $check) {
            if (! $check instanceof KeptForItsAccount) {
                continue;
            }

            try {
                $found[$check->key()] = ['on' => $check->restsOn(), 'found' => array_map(static fn (Finding $one): array => $one->toCacheArray(), $check->run($scope))];
            } catch (Throwable $e) {
                // Not kept, so that whoever looks next runs it and is told that it could not be done.
                report($e);
            }
        }

        $this->keep($account, $companies, $found, $version, $began, null, false);
    }

    /**
     * @param  list<int>  $companies
     * @param  array<string, array{on: string, found: list<array<string, mixed>>}>  $found
     */
    private function keep(int $account, array $companies, array $found, int $version, int $began, ?CarbonImmutable $workedOutAt, bool $changedSince): void
    {
        $now = CarbonImmutable::now();

        if ($workedOutAt !== null) {
            DB::table('quality_findings_kept')->where('odoo_connection_id', $account)->where('companies_key', self::keyOf($companies))
                ->where('worked_out_at', self::moment($workedOutAt))
                ->update(['findings' => json_encode((object) $found, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE), 'updated_at' => $now]);

            return;
        }

        sort($companies);
        DB::table('quality_findings_kept')->upsert([[
            'odoo_connection_id' => $account, 'companies_key' => self::keyOf($companies), 'company_ids' => json_encode($companies, JSON_THROW_ON_ERROR),
            'findings' => json_encode((object) $found, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE), 'made_by' => self::madeBy(),
            'figures_version' => $version, 'worked_out_at' => self::moment($now), 'stale_since' => null, 'asked_at' => $now,
            'took_ms' => (int) ((hrtime(true) - $began) / 1_000_000), 'created_at' => $now, 'updated_at' => $now,
        ]], ['odoo_connection_id', 'companies_key'], ['findings', 'made_by', 'figures_version', 'worked_out_at', 'stale_since', 'took_ms', 'updated_at']);
    }

    /** Somebody was given this row: it is kept up for them, and renewed where it has grown old. */
    private function asked(object $row, int $account, bool $changed): void
    {
        $now = CarbonImmutable::now();

        if (CarbonImmutable::parse($row->asked_at)->lt($now->subDay())) {
            DB::table('quality_findings_kept')->where('id', $row->id)->update(['asked_at' => $now]);
        }

        if ($row->stale_since === null && ($changed || self::isOlderThan($row, self::RENEWED_AFTER_HOURS))) {
            DB::table('quality_findings_kept')->where('id', $row->id)->update(['stale_since' => $now]);
            $this->renew($account);
        }
    }

    private function renew(int $account): void
    {
        $last = DB::table('quality_findings_kept')->where('odoo_connection_id', $account)->max('worked_out_at');
        $from = $last === null ? CarbonImmutable::now() : CarbonImmutable::parse($last)->addMinutes(self::REST_MINUTES);

        WorkOutQualityFindings::dispatch($account)->delay($from->isFuture() ? $from : null);
    }

    private function mayBeGivenOut(object $row, bool $changed): bool
    {
        return ! self::isOlderThan($row, self::GIVEN_OUT_FOR_HOURS)
            && (! $changed || $row->stale_since === null || CarbonImmutable::parse($row->stale_since)->gt(CarbonImmutable::now()->subMinutes(self::LATE_MINUTES)));
    }

    private function isUnderWay(int $account): bool
    {
        return DB::table('quality_findings_kept')->where('odoo_connection_id', $account)
            ->where('asked_again_at', '>', CarbonImmutable::now()->subMinutes(self::LATE_MINUTES))->exists();
    }

    /**
     * What the accounts said, side by side. Nothing is added up over them.
     *
     * A condition that is clean everywhere is said once where it says the same, and for each account by its
     * name where it does not. One that is clean in one account says nothing beside what another found.
     *
     * @param  array<int, list<Finding>>  $found
     * @return list<Finding>
     */
    private static function together(array $found, QualityScope $scope): array
    {
        $all = array_merge(...array_values($found));
        $wrong = array_values(array_filter($all, static fn (Finding $one): bool => $one->state !== Finding::HEALTHY));

        if (count($found) < 2 || $wrong !== [] || $all === []) {
            return $wrong !== [] && count($found) > 1 ? $wrong : $all;
        }

        $said = array_unique(array_map(static fn (Finding $one): string => (string) json_encode([$one->title, $one->detail, $one->evidence]), $all));

        if (count($said) === 1) {
            usort($all, static fn (Finding $a, Finding $b): int => strcmp((string) $a->lastVerifiedAt, (string) $b->lastVerifiedAt));

            return [$all[0]];
        }

        $named = [];

        foreach ($found as $account => $findings) {
            foreach ($findings as $one) {
                $named[] = Finding::fromCacheArray([...$one->toCacheArray(), 'connectionId' => $account, 'connection' => $scope->connectionName($account)]);
            }
        }

        return $named;
    }

    /** @param  list<Finding>  $found */
    private static function couldNotRun(array $found): bool
    {
        return array_filter($found, static fn (Finding $one): bool => $one->state === Finding::UNKNOWN && array_keys($one->evidence) === ['error']) !== [];
    }

    /** @param  list<int>  $companies */
    private function row(int $account, array $companies): ?object
    {
        return DB::table('quality_findings_kept')->where('odoo_connection_id', $account)->where('companies_key', self::keyOf($companies))->first();
    }

    private static function isOlderThan(object $row, int $hours): bool
    {
        return CarbonImmutable::parse($row->worked_out_at)->lt(CarbonImmutable::now()->subHours($hours));
    }

    /** @param  list<int>  $companies */
    private static function keyOf(array $companies): string
    {
        sort($companies);

        return hash('sha256', implode(',', $companies));
    }

    private static function moment(CarbonImmutable $at): string
    {
        return $at->format('Y-m-d H:i:s.uP');
    }

    /** The checks as they are written now: a release that words or counts one differently works all of them out anew. */
    private static function madeBy(): string
    {
        static $by = null;

        return $by ??= md5(implode('', array_map(
            static fn (string $class): string => (string) md5_file((string) (new ReflectionClass($class))->getFileName()),
            [Finding::class, MirrorCheck::class, self::class, ...array_values(QualityRegistry::all())],
        )));
    }
}
