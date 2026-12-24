<?php

declare(strict_types=1);

namespace App\Domain\Business\ExpenseKinds;

use App\Models\AccountingAccount;
use App\Models\AccountingEntryLine;
use App\Models\ExpenseKindClassification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What was said here of accounts whose kind Odoo does not say. It is kept, and nothing in it is rewritten. */
final class KindsSaid
{
    /**
     * An expense account this company has postings on, or owns.
     *
     * One chart may serve several companies of one Odoo database, so an account is not looked for by the
     * company it is written under alone.
     */
    public static function account(int $companyId, int $accountId): ?AccountingAccount
    {
        return AccountingAccount::query()->withoutGlobalScopes()->whereKey($accountId)->where('internal_group', 'expense')
            ->where(static fn ($one) => $one->where('company_id', $companyId)->orWhereExists(static fn ($line) => $line->selectRaw('1')
                ->from('accounting_entry_lines as l')->whereColumn('l.accounting_account_id', 'accounting_accounts.id')->where('l.company_id', $companyId)))
            ->first();
    }

    /** The number and the name of an account, for whoever may have it. */
    public static function named(int $accountId): ?string
    {
        $account = AccountingAccount::query()->withoutGlobalScopes()->find($accountId, ['id', 'code', 'name']);

        return $account === null ? null : trim($account->code.' '.$account->name);
    }

    public static function ofCompany(int $companyId, int $id): ?ExpenseKindClassification
    {
        return ExpenseKindClassification::query()->withoutGlobalScopes()->where('company_id', $companyId)->find($id);
    }

    /** Whether somebody's answer is awaited on this account. */
    public static function isWaiting(int $companyId, int $accountId): bool
    {
        return ExpenseKindClassification::query()->withoutGlobalScopes()->where('company_id', $companyId)
            ->where('accounting_account_id', $accountId)->where('state', ExpenseKindClassification::PROPOSED)->exists();
    }

    public function propose(int $companyId, int $accountId, string $kind, string $from, ?string $to, string $reason, ?string $evidence, User $by): ExpenseKindClassification
    {
        return ExpenseKindClassification::query()->create([
            'company_id' => $companyId, 'accounting_account_id' => $accountId, 'kind' => $kind,
            'valid_from' => $from, 'valid_to' => $to, 'reason' => $reason, 'evidence' => $evidence,
            'state' => ExpenseKindClassification::PROPOSED, 'proposed_by' => $by->id,
        ]);
    }

    /** Not approved: refused, or taken back by whoever asked. */
    public function close(int $id, string $state, ?User $by): void
    {
        ExpenseKindClassification::query()->withoutGlobalScopes()->whereKey($id)->where('state', ExpenseKindClassification::PROPOSED)
            ->update(['state' => $state, 'decided_by' => $by?->id, 'decided_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now()]);
    }

    /** It stands from now on. What stood on its days gives way, and keeps the days it does not take. */
    public function stands(ExpenseKindClassification $new, User $by): void
    {
        DB::transaction(static function () use ($new, $by): void {
            $now = CarbonImmutable::now();
            $from = $new->valid_from->toImmutable();
            $to = $new->valid_to?->toImmutable();

            $earlier = ExpenseKindClassification::query()->withoutGlobalScopes()
                ->where('company_id', $new->company_id)->where('accounting_account_id', $new->accounting_account_id)
                ->where('state', ExpenseKindClassification::APPROVED)
                ->whereRaw("daterange(valid_from, valid_to, '[]') && daterange(?::date, ?::date, '[]')", [$from->toDateString(), $to?->toDateString()])
                ->orderBy('valid_from')->lockForUpdate()->get();

            foreach ($earlier as $one) {
                $one->forceFill([
                    'state' => ExpenseKindClassification::REPLACED, 'replaced_because' => ExpenseKindClassification::BY_ANOTHER,
                    'replaced_by_id' => $new->id, 'replaced_at' => $now,
                ])->save();
            }

            $new->forceFill(['state' => ExpenseKindClassification::APPROVED, 'decided_by' => $by->id, 'decided_at' => $now])->save();

            foreach ($earlier as $one) {
                if ($one->valid_from->lessThan($from)) {
                    self::carry($one, $one->valid_from->toDateString(), $from->subDay()->toDateString());
                }

                if ($to !== null && ($one->valid_to === null || $one->valid_to->greaterThan($to))) {
                    self::carry($one, $to->addDay()->toDateString(), $one->valid_to?->toDateString());
                }
            }
        });
    }

    /** Whether an approved kind stands on any of these days, which saying "not known" would take back. */
    public static function standsOn(int $companyId, int $accountId, string $from, ?string $to): bool
    {
        return ExpenseKindClassification::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)->where('accounting_account_id', $accountId)
            ->where('state', ExpenseKindClassification::APPROVED)->where('kind', '<>', ExpenseKind::NOT_KNOWN)
            ->whereRaw("daterange(valid_from, valid_to, '[]') && daterange(?::date, ?::date, '[]')", [$from, $to])->exists();
    }

    /** Whether Odoo says the kind of this account by now. */
    public static function odooSaysIt(int $accountId): bool
    {
        return AccountingAccount::query()->withoutGlobalScopes()->whereKey($accountId)->whereNotNull('account_type')->exists();
    }

    /** The first day this company posted an expense of unknown kind to the account. */
    public static function firstDay(int $companyId, int $accountId): ?string
    {
        $day = AccountingEntryLine::query()->withoutGlobalScopes()->where('company_id', $companyId)
            ->where('accounting_account_id', $accountId)->ofUnknownKind()->min('date');

        return $day === null ? null : substr((string) $day, 0, 10);
    }

    private static function carry(ExpenseKindClassification $from, string $first, ?string $last): void
    {
        $rest = $from->replicate(['state', 'replaced_because', 'replaced_by_id', 'replaced_at']);
        $rest->forceFill([
            'state' => ExpenseKindClassification::APPROVED, 'valid_from' => $first, 'valid_to' => $last, 'carried_from_id' => $from->id,
        ])->save();
    }
}
