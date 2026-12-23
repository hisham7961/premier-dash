<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;

final class PaymentMapper extends BaseMapper
{
    /** @var array<int, string> */
    private array $companyCurrency = [];

    /** @var array<int, string> */
    private array $journalTypes = [];

    public function model(): string
    {
        return 'account.payment';
    }

    public function table(): string
    {
        return 'payments';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));
        $resolver->preload('partners', $this->idsOf($records, 'partner_id'));

        $journalIds = $this->idsOf($records, 'journal_id');

        if ($journalIds !== []) {
            foreach (DB::table('journals')
                ->where('odoo_connection_id', $resolver->connectionId())
                ->whereIn('odoo_id', $journalIds)
                ->get(['odoo_id', 'type']) as $row) {
                $this->journalTypes[(int) $row->odoo_id] = (string) $row->type;
            }
        }
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));
        $currency = OdooValue::currencyCode($record['currency_id'] ?? null);
        $date = OdooValue::date($record['date'] ?? null);

        if ($companyId === null || $currency === null || $date === null) {
            return null;
        }

        $journalOdooId = OdooValue::id($record['journal_id'] ?? null);

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'name' => OdooValue::string($record['name'] ?? null),
            'payment_type' => OdooValue::string($record['payment_type'] ?? null, 'inbound'),
            'partner_type' => OdooValue::string($record['partner_type'] ?? null),
            'partner_id' => $resolver->resolve('partners', OdooValue::id($record['partner_id'] ?? null)),
            'partner_odoo_id' => OdooValue::id($record['partner_id'] ?? null),
            'partner_name' => OdooValue::label($record['partner_id'] ?? null),
            // From 18.0 on Odoo writes `canceled` for what it called `cancel`. One thing, one word here.
            'state' => ($record['state'] ?? null) === 'canceled' ? 'cancel' : OdooValue::string($record['state'] ?? null, 'draft'),
            'date' => $date,
            'amount' => OdooValue::decimal($record['amount'] ?? null),
            'currency_code' => $currency,
            'company_currency_code' => $this->currencyFor($companyId),
            'journal_odoo_id' => $journalOdooId,
            'journal_type' => $journalOdooId !== null ? ($this->journalTypes[$journalOdooId] ?? null) : null,
            'move_odoo_id' => OdooValue::id($record['move_id'] ?? null),
            'is_internal_transfer' => self::internalTransfer($record),
            'is_reconciled' => OdooValue::bool($record['is_reconciled'] ?? false),
            'memo' => OdooValue::string($record['memo'] ?? $record['ref'] ?? null),
        ];
    }

    /**
     * Is this payment the company moving its own money between its own accounts?
     *
     * Counting a cash sweep as a collection or an expense is the classic double count, so
     * the answer matters — and so does admitting when there is no answer. Odoo moved the
     * ground under this question. `is_internal_transfer` was a stored boolean up to 17.0,
     * computed from "the partner is the company's own partner and a destination journal is
     * set", and 18.0 removed it along with `destination_journal_id`. What survives into
     * 18.0 and 19.0 is the cross reference between the two halves of a transfer,
     * `paired_internal_transfer_payment_id`, which 17.0 wrote on both halves as the
     * transfer was posted and which both later versions still declare, store and index.
     * (`destination_account_id` also survives, and answers a different question: 19.0
     * computes it from partner_type and its domain admits only receivable and payable
     * accounts, so it never distinguishes a transfer.)
     *
     * Both field names stay in the registry and are capability-detected, so whichever one
     * the connected database exposes is the one that arrives here.
     *
     * The keys are tested with array_key_exists rather than `??`, because Odoo answers
     * `false` both for a boolean that is off and for a many2one that is unset: a value of
     * false is an answer, an absent key is not. Where neither field is readable the
     * question is simply open, and null is how the mirror says so. Every collections query
     * matches `is_internal_transfer = false`, which in Postgres excludes null, so an
     * unknown payment is counted nowhere until Odoo says what it is — the one direction in
     * which being wrong does not inflate a figure the owner acts on.
     *
     * @param  array<string, mixed>  $record
     */
    private static function internalTransfer(array $record): ?bool
    {
        if (array_key_exists('is_internal_transfer', $record)) {
            return OdooValue::bool($record['is_internal_transfer']);
        }

        if (array_key_exists('paired_internal_transfer_payment_id', $record)) {
            // An empty pairing is read as "not a transfer" rather than as unknown, and that
            // is a decision, not an oversight. Two things narrow it: 17.0 only wrote the
            // pairing as the transfer was posted, so an unposted one would read false — and
            // a payment only reaches collections in one of Payment::SETTLED_STATES, by
            // which point the pairing exists. And nothing in the public `account` module of
            // 19.0 writes this field at all; it is declared there and written by whatever
            // provides the transfer flow, which on this estate is Enterprise and cannot be
            // read from here. Where no module writes it there are no transfers to find, and
            // false is the truth; where one does, this is the field it uses. Treating an
            // empty pairing as unknown instead would make every payment on the estate
            // unknown and take collections to nothing, which is a worse lie than either.
            return OdooValue::id($record['paired_internal_transfer_payment_id']) !== null;
        }

        return null;
    }

    private function currencyFor(int $companyId): string
    {
        return $this->companyCurrency[$companyId] ??= (string) (
            Company::query()->whereKey($companyId)->value('currency_code')
            ?: config('premier.default_reporting_currency', 'KWD')
        );
    }
}
