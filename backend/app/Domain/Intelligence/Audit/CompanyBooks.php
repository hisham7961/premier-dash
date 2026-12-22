<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Freshness;
use App\Domain\Business\AccountRoles;
use App\Models\Company;
use App\Models\Currency;
use App\Models\OdooCapability;
use App\Models\SyncCheckpoint;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * One company's books over one period: what a check may read, and nothing wider.
 *
 * A company belongs to exactly one Odoo connection, so a query built here is bounded by both.
 * That is what lets a check join on an Odoo id at all: two databases both number an invoice
 * 4,318, and only the connection says which one is meant.
 */
final readonly class CompanyBooks
{
    /**
     * @param  list<int>  $sisterIds  the other companies that may be read and live in the same Odoo account
     */
    private function __construct(
        public int $companyId,
        public int $connectionId,
        public string $currency,
        public ?string $country,
        public DateRange $range,
        public int $evidenceLimit,
        public array $sisterIds,
        public bool $booksAlone,
    ) {}

    /** @return list<self> in the owner's order */
    public static function inScope(AuditScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $companies = Company::query()
            ->whereIn('id', array_unique([...$scope->companyIds, ...$scope->besideIds]))
            ->orderBy('sequence')
            ->orderBy('id')
            ->get(['id', 'odoo_connection_id', 'currency_code', 'country_code']);

        return $companies->whereIn('id', $scope->companyIds)->map(static fn (Company $company): self => new self(
            (int) $company->id,
            (int) $company->odoo_connection_id,
            strtoupper((string) $company->currency_code),
            $company->country_code === null ? null : strtoupper((string) $company->country_code),
            $scope->range,
            $scope->evidenceLimit,
            $companies
                ->where('odoo_connection_id', $company->odoo_connection_id)
                ->where('id', '!=', $company->id)
                ->pluck('id')->map(intval(...))->values()->all(),
            $scope->booksAlone,
        ))->values()->all();
    }

    public function from(): string
    {
        return $this->range->startDate();
    }

    public function to(): string
    {
        return $this->range->endDate();
    }

    public function today(): string
    {
        return BusinessTime::today()->toDateString();
    }

    /** @return list<string> every calendar month the period touches, as `2026-03` */
    public function months(): array
    {
        $months = [];
        $cursor = $this->range->start->startOfMonth();

        while ($cursor->toDateString() <= $this->to()) {
            $months[] = $cursor->format('Y-m');
            $cursor = $cursor->addMonthNoOverflow();
        }

        return $months;
    }

    /** This company's rows of a mirrored table, as Odoo still holds them. */
    public function table(string $table, string $as): Builder
    {
        return $this->everMirrored($table, $as)->whereNull($as.'.removed_at');
    }

    /** The same, with rows Odoo has since deleted. For the one check that asks what disappeared. */
    public function everMirrored(string $table, string $as): Builder
    {
        return DB::table($table.' as '.$as)
            ->where($as.'.company_id', $this->companyId)
            ->where($as.'.odoo_connection_id', $this->connectionId);
    }

    /** Narrow to rows whose calendar date falls in the period. */
    public function during(Builder $query, string|Expression $dateColumn): Builder
    {
        return $query->whereBetween($dateColumn, [$this->from(), $this->to()]);
    }

    /** The same for a column that holds a moment rather than a date. */
    public function duringMoment(Builder $query, string $momentColumn): Builder
    {
        return $query->whereRaw(BusinessTime::localDate($momentColumn).' between ? and ?', [$this->from(), $this->to()]);
    }

    /**
     * Has anybody said which account plays one of these parts in this company's books?
     *
     * Asked of the accounts the company posts to as well as the ones it owns, because a chart two
     * companies share is copied once and belongs to one of them.
     */
    public function hasAccountsFor(string ...$roles): bool
    {
        return DB::table('account_roles as r')
            ->whereIn('r.role', $roles)
            ->where(fn (Builder $query): Builder => $query
                ->where('r.company_id', $this->companyId)
                ->orWhereExists($this->table('accounting_entry_lines', 'l')
                    ->selectRaw('1')->whereColumn('l.accounting_account_id', 'r.accounting_account_id')))
            ->exists();
    }

    /** Posted ledger lines on accounts with one of these roles, as `l` with the role on `r`. */
    public function linesOn(string ...$roles): Builder
    {
        return AccountRoles::join($this->table('accounting_entry_lines', 'l'), 'l', 'r', ...$roles)
            ->where('l.move_state', 'posted');
    }

    /**
     * Has every one of these datasets been read from Odoo for this company?
     *
     * Asked one step at a time, because `hasEverSynced()` answers for a list when any one of them
     * has: a check that needs payments and reconciliations would otherwise run on half of it.
     */
    public function hasRead(string ...$steps): bool
    {
        foreach ($steps as $step) {
            if (! Freshness::hasEverSynced([$step], [$this->companyId])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Has the whole history of these datasets been read, so that a record which is not here is not
     * in Odoo either?
     *
     * A stricter question than `hasRead()`, and the one a check about something missing has to ask:
     * a number nobody holds is a gap in the books only once the reading has reached the end.
     *
     * Either mark will do. The first import sets one, and the nightly reading of everything the other,
     * which is the only one a dataset added after the first import ever gets.
     */
    public function holdsAll(string ...$steps): bool
    {
        return SyncCheckpoint::query()
            ->whereIn('step_key', $steps)
            ->where('odoo_connection_id', $this->connectionId)
            ->where(fn ($query) => $query->whereNull('company_id')->orWhere('company_id', $this->companyId))
            ->whereNotNull('last_success_at')
            ->where(fn ($query) => $query->where('backfill_complete', true)->orWhereNotNull('full_import_completed_at'))
            ->distinct()
            ->count('step_key') === count(array_unique($steps));
    }

    /**
     * Why Odoo does not offer this model to the company's account, as one of the words of
     * `OdooCapability`. Null where it does, and where nobody has asked it yet.
     */
    public function obstacleTo(string $model): ?string
    {
        return OdooCapability::query()
            ->where('odoo_connection_id', $this->connectionId)
            ->where('model', $model)
            ->first()
            ?->obstacle();
    }

    /** The day these datasets were last read from Odoo, by the one read longest ago. Nothing later is here. */
    public function readOn(string $step, string ...$steps): string
    {
        $last = SyncCheckpoint::query()
            ->whereIn('step_key', [$step, ...$steps])
            ->where('odoo_connection_id', $this->connectionId)
            ->where(fn ($query) => $query->whereNull('company_id')->orWhere('company_id', $this->companyId))
            ->min('last_success_at');

        return $last === null
            ? $this->today()
            : min($this->today(), BusinessTime::dayOf(CarbonImmutable::parse($last)));
    }

    /**
     * When this dataset was last read from beginning to end.
     *
     * What hangs on a document is passed over while the document itself is not here yet, and only
     * the next whole reading comes back for it. So of a document that came here after that moment
     * nobody can say that nothing hangs on it.
     */
    public function readWholeAt(string $step): ?CarbonImmutable
    {
        $marks = SyncCheckpoint::query()
            ->where('step_key', $step)
            ->where('odoo_connection_id', $this->connectionId)
            ->where(fn ($query) => $query->whereNull('company_id')->orWhere('company_id', $this->companyId))
            ->first(['full_import_completed_at', 'last_success_at']);
        $moment = $marks?->full_import_completed_at ?? $marks?->last_success_at;

        return $moment === null ? null : CarbonImmutable::parse($moment);
    }

    /** The smallest amount this company's currency can express, for a comparison between rounded figures. */
    public function smallestUnit(?string $currency = null): string
    {
        $places = Currency::query()->where('code', $currency ?? $this->currency)->value('decimal_places');

        return (string) BigDecimal::ofUnscaledValue(1, $places === null ? 3 : (int) $places);
    }
}
