<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Matching;

use App\Domain\Support\CanonicalJson;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Invoices and bills between companies of a group, as the mirror holds each side. */
final class Documents
{
    public const SOLD = ['out_invoice', 'out_refund'];

    public const BOUGHT = ['in_invoice', 'in_refund'];

    private const POSTED = 'posted';

    private const REVERSING = ['out_refund', 'in_refund'];

    private const COLUMNS = [
        'id', 'company_id', 'odoo_id', 'name', 'ref', 'move_type', 'state', 'date', 'invoice_date', 'partner_name', 'partner_odoo_id',
        'commercial_partner_odoo_id', 'currency_code', 'amount_untaxed', 'amount_tax', 'amount_total', 'company_currency_code', 'removed_at',
    ];

    /**
     * What one company holds with partners that are companies of the group, over a span of days.
     *
     * @param  array<int, int>  $partners  the number Odoo gives a partner => the company it is
     * @param  list<string>  $types
     * @return list<array<string, mixed>>
     */
    public function inside(int $company, array $partners, array $types, string $from, string $to): array
    {
        if ($partners === []) {
            return [];
        }

        $numbers = array_keys($partners);

        return $this->in([$company])
            ->whereIn('move_type', $types)
            ->whereNull('removed_at')
            ->whereBetween('date', [$from, $to])
            ->where(static function (Builder $document) use ($numbers): void {
                $document->whereIn('partner_odoo_id', $numbers)->orWhereIn('commercial_partner_odoo_id', $numbers);
            })
            ->orderBy('date')->orderBy('id')
            ->get(self::COLUMNS)
            ->map(static fn (object $one): array => self::described($one) + [
                'with' => $partners[(int) $one->partner_odoo_id] ?? $partners[(int) $one->commercial_partner_odoo_id],
            ])
            ->values()->all();
    }

    /**
     * @param  list<int>  $ids
     * @param  list<int>  $companyIds  the companies they have to be of
     * @return array<int, array<string, mixed>>
     */
    public function byId(array $ids, array $companyIds): array
    {
        return $this->in($companyIds)->whereIn('id', $ids)->get(self::COLUMNS)
            ->mapWithKeys(static fn (object $one): array => [(int) $one->id => self::described($one)])
            ->all();
    }

    /**
     * Of both sides as they stand. One of them changing in Odoo makes another of it, and what was
     * verified about the two no longer holds.
     *
     * @param  array<string, mixed>  $sold
     * @param  array<string, mixed>  $bought
     */
    public static function digestOf(array $sold, array $bought): string
    {
        $kept = static fn (array $one): array => array_intersect_key($one, array_flip(['id', 'company', 'type', 'state', 'on', 'currency', 'untaxed', 'tax', 'total', 'gone']));

        return CanonicalJson::digest(['sold' => $kept($sold), 'bought' => $kept($bought)]);
    }

    public static function isPosted(array $one): bool
    {
        return $one['state'] === self::POSTED && ! $one['gone'];
    }

    /** @param  list<int>  $companyIds */
    private function in(array $companyIds): Builder
    {
        return DB::table('invoices')->whereIn('company_id', $companyIds);
    }

    /** @return array<string, mixed> */
    private static function described(object $one): array
    {
        return [
            'id' => (int) $one->id,
            'company' => (int) $one->company_id,
            'move' => (int) $one->odoo_id,
            'name' => (string) $one->name,
            'reference' => $one->ref,
            'partner' => $one->partner_name,
            'type' => (string) $one->move_type,
            'state' => (string) $one->state,
            'on' => substr((string) ($one->date ?? $one->invoice_date), 0, 10),
            'reverses' => in_array($one->move_type, self::REVERSING, true),
            'currency' => strtoupper((string) $one->currency_code),
            'untaxed' => (string) $one->amount_untaxed,
            'tax' => (string) $one->amount_tax,
            'total' => (string) $one->amount_total,
            'gone' => $one->removed_at !== null,
        ];
    }
}
