<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Money\Money;
use App\Models\EnterpriseTerm;
use App\Models\EnterpriseTermCredit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What the other side really credited for a term, as a person says it with its paper. What was worked out and what was
 * credited are two things here, and the one never becomes the other by itself.
 */
final readonly class Credits
{
    public function __construct(private EntityClock $clock, private AuditLogger $trail) {}

    /**
     * Credit notes of the supplier in the books that nobody wrote down for a term yet.
     *
     * @return list<array{origin: string, key: string, number: string, on: string, amount: string, currency: string, link: string}>
     */
    public static function open(EnterpriseTerm $term, User $reader): array
    {
        if (Bought::supplierOf($term) === null || ! $reader->hasPermission(Permissions::FINANCE_VIEW_PAYABLES)) {
            return [];
        }

        $known = EnterpriseTermCredit::query()->where('legal_entity_id', $term->legal_entity_id)->whereNull('taken_back_at')->whereNotNull('origin')->get(['origin', 'origin_key'])->map(static fn (EnterpriseTermCredit $one): string => $one->origin.'|'.$one->origin_key)->all();

        return array_values(array_filter(array_map(static fn (object $one): array => [
            'origin' => 'odoo:'.$one->account, 'key' => (string) $one->odoo_id, 'number' => (string) $one->number, 'on' => $one->on_day, 'amount' => Money::fromDatabase($one->total, trim((string) $one->currency))->rounded()->toDecimalString(), 'currency' => trim((string) $one->currency), 'link' => '/invoices/'.$one->id,
        ], Bought::bills((int) $term->legal_entity_id, (string) Bought::supplierOf($term), $term->holds_from->toDateString(), '9999-12-31', 'in_refund')), static fn (array $one): bool => ! in_array($one['origin'].'|'.$one['key'], $known, true)));
    }

    /**
     * @param  array{on: string, for: string, amount: string, currency: string, number: ?string, origin: ?string, key: ?string}  $said  with an origin the books say the amount, the day and the number
     */
    public function say(EnterpriseTerm $term, array $said, User $by): EnterpriseTermCredit
    {
        in_array($term->state, EnterpriseTerm::SPEAK, true) || throw new NotAgreed(['not_in_force']);
        $note = $said['origin'] === null ? null : array_find(self::open($term, $by), static fn (array $one): bool => $one['origin'] === $said['origin'] && $one['key'] === $said['key']) ?? throw new NotAgreed(['no_such_credit_note']);
        $its = $note === null ? $said : [...$said, ...$note];
        $its['number'] ?? throw new NotAgreed(['no_number']);
        $its['on'] <= $this->clock->today($term->legalEntity)->toDateString() || throw new NotAgreed(['not_yet']);
        // It may be written down after the term ended, and it is for days the term spoke for.
        $said['for'] >= $term->holds_from->toDateString() && $said['for'] <= (Terms::lastDay($term) ?? $said['for']) || throw new NotAgreed(['not_of_its_days']);
        ($term->body['currency'] ?? $its['currency']) === $its['currency'] || throw new NotAgreed(['credit_in_another_currency']);

        return DB::transaction(function () use ($term, $said, $its, $note, $by): EnterpriseTermCredit {
            DB::statement('select pg_advisory_xact_lock(hashtext(?), ?)', ['enterprise_term_credits', $term->legal_entity_id]);
            EnterpriseTermCredit::query()->where('legal_entity_id', $term->legal_entity_id)->whereNull('taken_back_at')
                ->where(static fn (object $any): object => $any->where(static fn (object $one): object => $one->where('enterprise_term_id', $term->id)->whereRaw('lower(number) = ?', [mb_strtolower($its['number'])]))->when($note !== null, static fn (object $one): object => $one->orWhere(static fn (object $of): object => $of->where('origin', $note['origin'])->where('origin_key', $note['key']))))
                ->doesntExist() || throw new NotAgreed(['credited_already']);
            $credit = EnterpriseTermCredit::query()->create([
                'legal_entity_id' => $term->legal_entity_id, 'enterprise_term_id' => $term->id, 'on_day' => $its['on'], 'for_day' => $said['for'], 'amount' => (string) Money::of($its['amount'], $its['currency'])->rounded()->amount, 'currency' => $its['currency'],
                'origin' => $note['origin'] ?? null, 'origin_key' => $note['key'] ?? null, 'number' => $its['number'], 'said_by' => $by->id,
            ])->refresh();
            $this->trail->log('enterprise.term.credited', $term, [], ['legal_entity_id' => (int) $term->legal_entity_id, 'credit' => (int) $credit->id], $by);

            return $credit;
        });
    }

    public function takeBack(EnterpriseTerm $term, EnterpriseTermCredit $credit, User $by): void
    {
        DB::transaction(function () use ($term, $credit, $by): void {
            $held = EnterpriseTermCredit::query()->where('enterprise_term_id', $term->id)->lockForUpdate()->findOrFail($credit->id);
            $held->taken_back_at === null || throw new NotAgreed(['taken_back_already']);
            $held->update(['taken_back_at' => now(), 'taken_back_by' => $by->id]);
            $this->trail->log('enterprise.term.credit_taken_back', $term, [], ['legal_entity_id' => (int) $term->legal_entity_id, 'credit' => (int) $held->id], $by);
        });
    }
}
