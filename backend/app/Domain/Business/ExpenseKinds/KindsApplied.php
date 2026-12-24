<?php

declare(strict_types=1);

namespace App\Domain\Business\ExpenseKinds;

use App\Domain\Access\AuditLogger;
use App\Models\ExpenseKindClassification;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;

/**
 * Puts what was approved onto the postings it is about, in a column of its own beside what Odoo says.
 *
 * What Odoo says of a posting is never written over, and where it says something nothing said here counts.
 */
final readonly class KindsApplied
{
    public const SOURCE_SAYS = 'finance.expense_kind.source_says_it';

    public function __construct(private AuditLogger $audit) {}

    /**
     * Bring the postings of a company in line with what stands for it.
     *
     * @return int the postings that read otherwise than before
     */
    public function to(int $companyId, ?int $accountId = null): int
    {
        $changed = DB::update(<<<'SQL'
            update accounting_entry_lines as l
               set classified_kind = said.kind
              from (
                    select one.id, nullif(k.kind, 'not_known') as kind
                      from accounting_entry_lines as one
                      left join expense_kind_classifications as k
                        on one.account_type is null
                       and k.company_id = one.company_id
                       and k.accounting_account_id = one.accounting_account_id
                       and k.state = 'approved'
                       and one.date >= k.valid_from
                       and (k.valid_to is null or one.date <= k.valid_to)
                     where one.company_id = ?
                       and one.internal_group = 'expense'
                       and (one.account_type is null or one.classified_kind is not null)
                       and (?::bigint is null or one.accounting_account_id = ?::bigint)
                   ) as said
             where said.id = l.id
               and l.classified_kind is distinct from said.kind
            SQL, [$companyId, $accountId, $accountId]);

        ExpenseKindClassification::query()->withoutGlobalScopes()->where('company_id', $companyId)
            ->where('state', ExpenseKindClassification::APPROVED)->whereNull('applied_at')
            ->when($accountId !== null, static fn ($one) => $one->where('accounting_account_id', $accountId))
            ->update(['applied_at' => now()]);

        return $changed;
    }

    /**
     * After a synchronisation, once the postings carry what Odoo says of their account by now: that
     * stands, and new postings get what was approved.
     *
     * @return array{given_way: int, applied: int}
     */
    public function afterSync(OdooConnection $connection): array
    {
        $companies = [];
        $givenWay = 0;

        foreach (ExpenseKindClassification::query()->withoutGlobalScopes()
            ->where('state', ExpenseKindClassification::APPROVED)
            ->whereHas('company', static fn ($one) => $one->where('odoo_connection_id', $connection->id))
            ->with('account')->orderBy('id')->get() as $said) {
            $companies[(int) $said->company_id] = true;

            if ($said->account?->account_type === null) {
                continue;
            }

            $said->forceFill([
                'state' => ExpenseKindClassification::REPLACED,
                'replaced_because' => ExpenseKindClassification::BY_THE_SOURCE,
                'replaced_at' => now(),
            ])->save();
            $this->audit->log(self::SOURCE_SAYS, $said, ['kind' => ['from' => $said->kind, 'to' => $said->account->account_type]],
                ['account_id' => (int) $said->accounting_account_id], companyId: (int) $said->company_id);
            $givenWay++;
        }

        return [
            'given_way' => $givenWay,
            'applied' => array_sum(array_map(fn (int $company): int => $this->to($company), array_keys($companies))),
        ];
    }
}
