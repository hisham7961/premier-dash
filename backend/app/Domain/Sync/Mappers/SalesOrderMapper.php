<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;

final class SalesOrderMapper extends BaseMapper
{
    /** @var array<int, string> */
    private array $companyCurrency = [];

    /** @var array<int, int> ordering contact odoo_id => commercial partner odoo_id */
    private array $commercialPartner = [];

    public function model(): string
    {
        return 'sale.order';
    }

    public function table(): string
    {
        return 'sales_orders';
    }

    public function preload(array $records, ReferenceResolver $resolver): void
    {
        $resolver->preload('companies', $this->idsOf($records, 'company_id'));

        $partnerIds = $this->idsOf($records, 'partner_id');
        $resolver->preload('partners', $partnerIds);

        // Only ever non-empty on a database with Odoo's subscription module: on every other one
        // neither field was requested, so there are no ids to look up and this is a no-op.
        $resolver->preload('subscription_plans', array_values(array_unique([
            ...$this->idsOf($records, 'plan_id'),
            ...$this->idsOf($records, 'recurrence_id'),
        ])));

        $this->preloadCommercialPartners($partnerIds, $resolver);
    }

    /**
     * Which commercial entity each ordering contact belongs to.
     *
     * `sale.order` carries no commercial partner of its own — the field exists on
     * `account.move` and on `res.partner`, but not on the order, in either 18.0 or 19.0 —
     * so the parent is read out of the partner mirror that `res.partner` has already
     * filled. Partners sync before orders, so on a normal run it is already there.
     *
     * The lookup goes through the resolver's local ids rather than straight to odoo_id,
     * because the resolver scopes by connection and a bare odoo_id does not: two Odoo
     * databases number their partners from 1 alike.
     *
     * Every id ends up in the map, a contact that is not mirrored yet included — pointing
     * at itself, which is the fallback anyway. Remembering the answer, rather than only the
     * ones that were found, is what keeps the run to one lookup per contact instead of one
     * per page it appears on.
     *
     * @param  list<int>  $partnerIds
     */
    private function preloadCommercialPartners(array $partnerIds, ReferenceResolver $resolver): void
    {
        $localIds = [];

        foreach ($partnerIds as $odooId) {
            if (array_key_exists($odooId, $this->commercialPartner)) {
                continue;
            }

            $localId = $resolver->resolve('partners', $odooId);
            $this->commercialPartner[$odooId] = $odooId;

            if ($localId !== null) {
                $localIds[] = $localId;
            }
        }

        foreach (array_chunk($localIds, 1000) as $chunk) {
            $rows = DB::table('partners')
                ->whereIn('id', $chunk)
                ->whereNotNull('commercial_partner_odoo_id')
                ->pluck('commercial_partner_odoo_id', 'odoo_id');

            foreach ($rows as $odooId => $commercialOdooId) {
                $this->commercialPartner[(int) $odooId] = (int) $commercialOdooId;
            }
        }
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $companyId = $resolver->resolve('companies', OdooValue::id($record['company_id'] ?? null));
        $dateOrder = OdooValue::dateTime($record['date_order'] ?? null);
        $currency = OdooValue::currencyCode($record['currency_id'] ?? null);

        // A transaction without a company, a date or a currency cannot be placed on any
        // report. Skipping it is reported as a mapping error, not hidden.
        if ($companyId === null || $dateOrder === null || $currency === null) {
            return null;
        }

        return [
            ...$this->envelope($record, $connection),
            'company_id' => $companyId,
            'name' => OdooValue::string($record['name'] ?? null, 'SO-'.$record['id']),
            'partner_id' => $resolver->resolve('partners', OdooValue::id($record['partner_id'] ?? null)),
            'partner_odoo_id' => OdooValue::id($record['partner_id'] ?? null),
            // Who the revenue belongs to, as against who typed the order in. A large
            // customer orders through a department or a site contact, and InvoiceMapper
            // already books its documents against the invoicing parent; filling this from
            // the ordering contact instead gave the same real customer two identities and
            // split its revenue between them.
            'commercial_partner_odoo_id' => $this->commercialPartnerFor(OdooValue::id($record['partner_id'] ?? null)),
            'partner_name' => OdooValue::label($record['partner_id'] ?? null),
            'date_order' => $dateOrder,
            'commitment_date' => OdooValue::dateTime($record['commitment_date'] ?? null),
            'state' => OdooValue::string($record['state'] ?? null, 'draft'),
            'invoice_status' => OdooValue::string($record['invoice_status'] ?? null),
            'delivery_status' => OdooValue::string($record['delivery_status'] ?? null),
            'currency_code' => $currency,
            'amount_untaxed' => OdooValue::decimal($record['amount_untaxed'] ?? null),
            'amount_tax' => OdooValue::decimal($record['amount_tax'] ?? null),
            'amount_total' => OdooValue::decimal($record['amount_total'] ?? null),
            'company_currency_code' => $this->currencyFor($companyId),
            'salesperson_odoo_id' => OdooValue::id($record['user_id'] ?? null),
            'salesperson_name' => OdooValue::label($record['user_id'] ?? null),
            'team_odoo_id' => OdooValue::id($record['team_id'] ?? null),
            'team_name' => OdooValue::label($record['team_id'] ?? null),
            'client_order_ref' => OdooValue::string($record['client_order_ref'] ?? null),
            'note' => OdooValue::string($record['note'] ?? null),
            'odoo_create_date' => OdooValue::dateTime($record['create_date'] ?? null),
            ...$this->subscription($record, $resolver),
        ];
    }

    /**
     * The subscription half of an order, on the shape Odoo 17 and newer use — V3 §17.
     *
     * From 17.0 a subscription has no record of its own: it is one of these orders, carrying
     * `is_subscription` and pointing at a plan for its billing cycle. The fields come with the
     * enterprise `sale_subscription` module, so on most databases none of them was even
     * requested, and every one of these columns is written null.
     *
     * Null is the point. `is_subscription` is false only when Odoo said false — when the field
     * was never asked for, the answer is "not read", and that is a different fact from "not a
     * subscription". A mirror that collapsed the two would let a recurring-revenue figure read
     * zero over a database it had simply never asked, which is the one failure §17 is written to
     * prevent. Every figure built on these columns therefore filters on `is_subscription` being
     * true, never on its not being false.
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function subscription(array $record, ReferenceResolver $resolver): array
    {
        // 17.0 renamed 16.4's `recurrence_id` to `plan_id` and renamed the model behind it at the
        // same time. Whichever one this database answered with is the one read, as with
        // `product_uom_id`/`product_uom` on the lines.
        $planField = array_key_exists('plan_id', $record) ? 'plan_id' : 'recurrence_id';
        $planOdooId = OdooValue::id($record[$planField] ?? null);

        return [
            'is_subscription' => array_key_exists('is_subscription', $record)
                ? OdooValue::bool($record['is_subscription'], false)
                : null,
            'subscription_state' => OdooValue::string($record['subscription_state'] ?? null),
            // Null on a 16.4 database even when the id is known: `recurrence_id` points at
            // `sale.temporal.recurrence`, which this mirror does not hold. The id and the label
            // are kept all the same, so the order can still say which plan it is on.
            'subscription_plan_id' => $planField === 'plan_id'
                ? $resolver->resolve('subscription_plans', $planOdooId)
                : null,
            'subscription_plan_odoo_id' => $planOdooId,
            'subscription_plan_name' => OdooValue::label($record[$planField] ?? null),
            'recurring_monthly' => OdooValue::nullableDecimal($record['recurring_monthly'] ?? null),
            'next_invoice_date' => OdooValue::date($record['next_invoice_date'] ?? null),
            'subscription_start_date' => OdooValue::date($record['start_date'] ?? null),
            'subscription_end_date' => OdooValue::date($record['end_date'] ?? null),
            'first_contract_date' => OdooValue::date($record['first_contract_date'] ?? null),
            /*
             * The order this one renews, by Odoo's id — `subscription_id`, "Parent Contract".
             *
             * Odoo's own id and not a resolved foreign key: a successor can be mirrored in the
             * same page as its predecessor or before it, and a constrained column would refuse
             * the row. `SubscriptionMovement::bridge()` resolves it against `(connection,
             * odoo_id)`, which is the pair that identifies an order anyway.
             *
             * Absent on a database without the Subscriptions app, in which case the key is not
             * in `$record` at all and this stays null — "not known", which is not "no parent".
             */
            'subscription_parent_odoo_id' => OdooValue::id($record['subscription_id'] ?? null),
        ];
    }

    /**
     * The commercial entity behind an ordering contact, falling back to the contact itself.
     *
     * A contact that is its own commercial entity — most of them — maps to itself, so the
     * fallback is also the right answer whenever the partner simply has no parent. It is
     * the wrong answer in one case: an order read before the contact it names has been
     * mirrored, on a database busy enough for an order to overtake its partner. That case
     * is repaired by PostSyncPasses::refreshDenormalisedDates, which is also what carries
     * the fix back over orders mirrored before this mapper learned the difference.
     */
    private function commercialPartnerFor(?int $partnerOdooId): ?int
    {
        if ($partnerOdooId === null) {
            return null;
        }

        return $this->commercialPartner[$partnerOdooId] ?? $partnerOdooId;
    }

    private function currencyFor(int $companyId): string
    {
        return $this->companyCurrency[$companyId] ??= (string) (
            Company::query()->whereKey($companyId)->value('currency_code')
            ?: config('premier.default_reporting_currency', 'KWD')
        );
    }
}
