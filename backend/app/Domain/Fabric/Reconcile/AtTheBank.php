<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Fabric\Contracts\Reference;
use App\Models\FabricCase;
use App\Models\FabricTie;
use Brick\Math\BigDecimal;

/** Whether money arrived, and how much of it: what the bank booked and did not take back. One coin of a payout is not the payout. */
final class AtTheBank
{
    /** The movement a tie leads to was booked, by a source or in the statements of the books, and still stands. */
    public static function hasArrived(string $tie): string
    {
        return "case when {$tie}.to_source_id is null then exists (select 1 from bank_statement_lines l where 'odoo:' || l.odoo_connection_id = {$tie}.to_origin and l.odoo_id::text = {$tie}.to_key and l.removed_at is null)
            else exists (select 1 from fabric_movements m where m.legal_entity_id = {$tie}.legal_entity_id and m.connect_source_id = {$tie}.to_source_id and m.key = {$tie}.to_key and m.state = 'booked' and m.gone_at is null
                and not exists (select 1 from fabric_movements back where back.connect_source_id = m.connect_source_id and back.reverses_key = m.key and back.state = 'booked' and back.gone_at is null)) end";
    }

    /** The movement is the line another source of the company told of as well, and that one is tied. */
    public static function isToldAgain(string $movement): string
    {
        return "exists (select 1 from fabric_ties twin where twin.legal_entity_id = {$movement}.legal_entity_id and twin.to_kind = 'movement' and twin.to_day = {$movement}.on_day and twin.state = 'tied' and twin.valid_to is null
            and twin.evidence @> jsonb_build_array(jsonb_build_object('code', 'also_told_by', 'said', {$movement}.key, 'source', {$movement}.connect_source_id)))";
    }

    /** Whether all of a payout is there: its parts add up to it, or what is missing was explained by a fee or let stand. */
    public static function hasAllOf(int $company, Reference $payout): bool
    {
        $it = Sides::one($company, $payout);

        if ($it?->amount === null) {
            return false;
        }

        $ties = FabricTie::query()->from('fabric_ties')->where('legal_entity_id', $company)->where('from_kind', 'payout')->where('from_origin', $payout->origin)->where('from_key', $payout->key)->where('to_kind', 'movement')
            ->where('state', FabricTie::TIED)->whereNull('valid_to')->whereRaw(self::hasArrived('fabric_ties'))->pluck('amount');

        if ($ties->isEmpty() || $ties->contains(null)) {
            return false;
        }

        [$due, $came] = [BigDecimal::of($it->amount), $ties->reduce(static fn (BigDecimal $sum, string $one): BigDecimal => $sum->plus($one), BigDecimal::zero())];

        return $due->minus($came)->abs()->isLessThanOrEqualTo((new Tolerances($company))->of(FabricCase::PAYOUT_BANK, (string) $it->currency, $due)[0])
            || FabricCase::query()->where('legal_entity_id', $company)->where('kind', FabricCase::PAYOUT_BANK)->where('about_origin', $payout->origin)->where('about_key', $payout->key)->where('observed', (string) $came)
                ->where(static fn ($closed) => $closed->where('state', FabricCase::ACCEPTED)->orWhere(static fn ($fee) => $fee->where('state', FabricCase::EXPLAINED)->where('reason', 'fee')))->exists();
    }
}
