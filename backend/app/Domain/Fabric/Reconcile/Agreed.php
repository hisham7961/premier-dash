<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Datasets\Read;
use App\Models\ConnectSource;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * How much of the money of some days hangs together with what it should lead to: an order with its payment or invoice, a
 * payment with its payout, a payout with the bank, cash at a door with what the carrier handed over. For whoever says how
 * far the data can be trusted. Only the companies in scope.
 */
final class Agreed
{
    /** Each dataset with its kind, its amount and currency, which facts of it are asked about, and what it should be tied to: `from` leads on, `to` is what leads there. */
    private const LEADS = [
        'orders' => ['order', 'f.total', 'f.currency', "f.state not in ('cancelled', 'failed')", 'from', ['charge', 'invoice', 'payout']],
        'charges' => ['charge', 'f.captured', 'f.currency', "f.state in ('captured', 'partly_captured')", 'from', ['payout']],
        'refunds' => ['refund', 'f.amount', 'f.currency', "f.state = 'done'", 'to', ['charge', 'order']],
        'disputes' => ['dispute', 'f.amount', 'f.currency', 'true', 'to', ['charge', 'order']],
        'payouts' => ['payout', 'f.amount', 'f.currency', "f.state not in ('failed', 'cancelled', 'planned')", 'from', ['movement']],
        'movements' => ['movement', 'f.amount', 'f.currency', "f.state = 'booked' and f.kind = 'payout'", 'to', ['payout']],
        'parcels' => ['parcel', 'f.cod_amount', 'f.cod_currency', "f.cod_amount > 0 and f.cod_currency is not null and (f.cod_collected_at is not null or f.state = 'delivered')", 'from', ['payout']],
        'returns' => ['return', 'f.amount', 'f.currency', 'f.amount > 0', 'to', ['order']],
    ];

    /** @return list<Agreement> one for each currency, empty where nothing of these days is asked about */
    public static function of(int $company, string $dataset, Span $days): array
    {
        [$kind, $amount, $currency, $asks, $side, $others] = self::LEADS[$dataset] ?? throw new InvalidArgumentException("Nothing follows from '{$dataset}'.");
        [$cannot, $why] = self::cannot($company, $dataset);
        $tie = static fn (string $state): string => "exists (select 1 from fabric_ties t where t.legal_entity_id = f.legal_entity_id and t.{$side}_kind = '{$kind}' and t.{$side}_origin = 'source:' || f.connect_source_id and t.{$side}_key = f.key
            and t.".($side === 'from' ? 'to' : 'from')."_kind in ('".implode("', '", $others)."') and t.state = '{$state}' and t.valid_to is null)";
        $of = static fn (string $sql): string => (string) preg_replace('/\bf\./', "fabric_{$dataset}.", $sql);
        $facts = Read::of($dataset, [$company], $days)->toBase()->select([])->reorder()->whereRaw($of("({$asks})"));
        // Of a payout only what arrived hangs together with the bank, it does as a whole once nothing of it is missed, and a line that two sources tell of is one.
        $part = $dataset !== 'payouts' ? "case when {$tie('tied')} then coalesce({$amount}, 0) end" : "(select case when count(t.amount) > 0 then sign({$amount}) * least(abs(sum(t.amount)), abs({$amount})) end from fabric_ties t where t.legal_entity_id = f.legal_entity_id and t.from_kind = 'payout'
            and t.from_origin = 'source:' || f.connect_source_id and t.from_key = f.key and t.to_kind = 'movement' and t.state = 'tied' and t.valid_to is null and ".AtTheBank::hasArrived('t').')';
        $isOpen = $dataset !== 'payouts' ? 'false' : "exists (select 1 from fabric_cases x where x.legal_entity_id = f.legal_entity_id and x.kind = 'payout_bank' and x.about_origin = 'source:' || f.connect_source_id and x.about_kind = 'payout' and x.about_key = f.key and x.closed_at is null and x.state <> 'explained')";
        $dataset !== 'movements' || $facts->whereRaw($of('not '.AtTheBank::isToldAgain('f')));
        $facts->selectRaw($of("coalesce({$currency}, '???') as currency, coalesce({$amount}, 0) as amount, ({$part}) as part, ({$isOpen}) as is_open, ({$tie('proposed')}) as is_asked, ({$cannot}) as cannot"));

        return DB::query()->fromSub(DB::query()->fromSub($facts, 'told')->selectRaw('told.*, part is not null and not is_open as is_tied'), 'one')->groupBy('currency')->orderBy('currency')
            ->selectRaw('currency, count(*) as counted, sum(amount) as amount, count(*) filter (where is_tied) as tied, coalesce(sum(part), 0) as tied_amount, count(*) filter (where cannot and not is_tied) as cannot, coalesce(sum(amount) filter (where cannot and not is_tied), 0) as cannot_amount, count(*) filter (where is_asked and not is_tied) as asked')
            ->get()->map(static fn (object $one): Agreement => new Agreement($dataset, $one->currency, (int) $one->counted, $one->amount, (int) $one->tied, $one->tied_amount, (int) $one->cannot, $one->cannot_amount, (int) $one->asked, (int) $one->cannot > 0 ? $why : null))->all();
    }

    /** @return list<string> the datasets this can be asked about */
    public static function datasets(): array
    {
        return array_keys(self::LEADS);
    }

    /** @return array{0: string, 1: ?string} which facts have nothing they could be tied to, as a condition, and why */
    private static function cannot(int $company, string $dataset): array
    {
        $tells = static fn (string $other): string => "not exists (select 1 from fabric_{$other} o where o.legal_entity_id = f.legal_entity_id and o.connect_source_id = f.connect_source_id)";

        return match ($dataset) {
            'orders' => ["f.pay_way in ('cash', 'other') or not exists (select 1 from fabric_charges o where o.legal_entity_id = f.legal_entity_id) and not exists (select 1 from fabric_ties t where t.legal_entity_id = f.legal_entity_id and t.from_kind = 'order')", 'no_payments_are_told'],
            'charges', 'parcels' => [$tells('payouts'), 'source_tells_no_payouts'],
            'refunds', 'disputes' => ['f.charge_key is null and f.order_key is null', 'names_nothing'],
            'payouts' => [ConnectSource::query()->where('legal_entity_id', $company)->where('kind', 'bank_account')->where('state', ConnectSource::GIVEN)->exists() ? 'false' : 'true', 'no_bank_is_connected'],
            'movements' => ['not exists (select 1 from fabric_payouts o where o.legal_entity_id = f.legal_entity_id)', 'no_payouts_are_told'],
            default => ['false', null],
        };
    }
}
