<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Odoo\SubscriptionSource;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Records what each subscription is worth today, so that tomorrow there is something to compare.
 *
 * Runs as a post-sync pass, after `sales_orders` has landed. It writes nothing to Odoo, reads only
 * the mirror, and is idempotent within a day: running twice on the same day updates that day's row
 * rather than adding a second measurement of the same moment.
 *
 * ## What counts as a change
 *
 * A row is written when any of four things differs from the last observation of that subscription:
 * its stage, its monthly amount, its currency, or its plan. Those are exactly the fields a
 * recurring-revenue figure reads, so a change in one of them is a change in an answer. The order's
 * other columns move constantly — a delivery status, an invoice status — and recording those would
 * fill the table with rows no figure can see.
 *
 * ## What is deliberately not done
 *
 * **No backfill.** The first observation of a subscription is dated the day it was first seen, and
 * is marked `first_sighting` so no figure can mistake it for the contract beginning. §17 asks for
 * new recurring revenue and cohorts, and both are tempting to synthesise out of
 * `subscription_start_date` — but an amount dated to a start date is a measurement nobody took, and
 * the amount may have changed many times in between. A cohort's *membership* is read from the start
 * date, which Odoo does record; its *revenue over time* is read from observations, which begin when
 * they begin.
 *
 * **No gap filling.** If this platform did not run for a fortnight, that fortnight is not observed,
 * and `subscription_observation_runs` records the absence so a figure can refuse the window rather
 * than interpolate across it.
 *
 * **Nothing for a shape the mirror does not read.** An account whose subscriptions live in a model
 * this platform does not mirror has no subscription rows to observe, and the run is skipped rather
 * than recorded as a day on which nothing changed.
 *
 * ## Why this lives in the sync layer
 *
 * It asks which subscription shape the connection was discovered to have, and `LayeringTest`'s
 * first rule forbids the business layer from knowing that — correctly: `SubscriptionCoverage`,
 * `SubscriptionMovement` and `SubscriptionCohorts` all read these observations without caring where
 * they came from, which is exactly the property that rule protects. Recording them is the mirror's
 * own work and belongs beside the other post-sync passes.
 */
final class SubscriptionObserver
{
    public function __construct(private readonly OdooConnection $connection) {}

    /**
     * Observe today, and answer what was recorded.
     *
     * @return array{observed: bool, observed_on: ?string, subscriptions: int, written: int, reason: ?string}
     */
    public function observe(): array
    {
        if (! SubscriptionSource::mirrors($this->connection->subscription_shape)) {
            return [
                'observed' => false,
                'observed_on' => null,
                'subscriptions' => 0,
                'written' => 0,
                'reason' => 'no_mirrored_subscription_source',
            ];
        }

        $today = BusinessTime::today()->toDateString();

        /*
         * The subscriptions as they stand, with the last thing recorded about each beside them.
         *
         * One statement rather than a row-by-row loop, because a connection can hold tens of
         * thousands of orders and this runs after every sync. The `distinct on` picks the newest
         * observation per subscription; PostgreSQL requires its expression to lead the ordering,
         * which is why the sort reads as it does.
         */
        $current = DB::table('sales_orders as o')
            ->selectRaw(implode(', ', [
                'o.id as sales_order_id',
                'o.company_id',
                'o.odoo_id as order_odoo_id',
                'o.subscription_state',
                'o.recurring_monthly',
                'o.currency_code',
                'o.subscription_plan_odoo_id',
                'p.billing_cycle_key',
                'coalesce(o.commercial_partner_odoo_id, o.partner_odoo_id) as commercial_partner_odoo_id',
                'o.odoo_write_date',
                'o.removed_at',
                'o.is_subscription',
                'last.subscription_state as was_state',
                'last.recurring_monthly as was_amount',
                'last.currency_code as was_currency',
                'last.subscription_plan_odoo_id as was_plan',
                'last.observed_on as was_observed_on',
            ]))
            ->leftJoin('subscription_plans as p', 'p.id', '=', 'o.subscription_plan_id')
            ->leftJoinSub(
                DB::table('subscription_observations')
                    ->selectRaw('distinct on (sales_order_id) sales_order_id, subscription_state, recurring_monthly, currency_code, subscription_plan_odoo_id, observed_on')
                    ->orderByRaw('sales_order_id, observed_on desc, id desc'),
                'last',
                'last.sales_order_id',
                '=',
                'o.id',
            )
            ->where('o.odoo_connection_id', $this->connection->id)
            /*
             * Contracts Odoo no longer has, and contracts it no longer flags, are selected too —
             * but only where this platform has already observed them. Without it the book
             * freezes: `is_subscription` is an optional Odoo field (`ModelRegistry.php:182`) and
             * `SalesOrderMapper` writes null when Odoo stops returning it, so an uninstalled
             * module or a narrowed read right empties this SELECT with `removed_at` still null,
             * and every contract's last billing observation stands for ever. Recurring revenue
             * then keeps reporting contracts nobody is billing and churn never reports them.
             * The observer is the only thing that can date that, because it is the thing that
             * looked.
             */
            ->where(function ($query): void {
                $query->where(function ($live): void {
                    $live->whereNull('o.removed_at')->where('o.is_subscription', true);
                })->orWhereNotNull('last.observed_on');
            })
            ->get();

        $rows = [];

        /*
         * Whether a contract that is no longer FLAGGED can be believed, which is a different
         * question from whether a contract Odoo no longer HAS can be. A removal was dated by
         * reconciliation, which reads the model whole and already refuses to mark anything when
         * the read came back empty (`SyncRunner::markRemoved()`). The flag has no such guard: it
         * is an optional field, and losing it de-flags the whole book at once. So the de-flagged
         * arm is believed only while some contract is still flagged — one account losing one of
         * three contracts is a measurement; an account whose every contract stopped being a
         * subscription on the same day is a field that stopped arriving, and recording that as
         * churn would invent the end of every contract the business has.
         */
        $live = 0;

        foreach ($current as $row) {
            if ($row->removed_at === null && (bool) $row->is_subscription === true) {
                $live++;
            }
        }

        $deflaggedIsBelievable = $live > 0;
        $suppressed = 0;

        foreach ($current as $row) {
            $removed = $row->removed_at !== null;
            $deflagged = ! $removed && (bool) $row->is_subscription !== true;

            if ($deflagged && ! $deflaggedIsBelievable) {
                if ($row->was_observed_on !== null) {
                    $suppressed++;
                }

                continue;
            }

            $gone = $removed || $deflagged;

            if ($gone && $row->was_observed_on === null) {
                // Never seen while Odoo had it. There is nothing to close, and a first sighting
                // of an absence is not a measurement of a contract.
                continue;
            }

            /*
             * What a gone contract is observed as. Its own columns are not read: a removed row
             * keeps whatever stage it last carried, which for most of them is a billing one, and
             * writing that would record the contract as still billing on the day it went. The
             * observation says what was true when the observer looked — not billing, worth
             * nothing — and `SubscriptionMovement::snapshot()` reads it as churn from that date.
             * `first_sighting` is false because a contract observed as gone was observed before.
             */
            $state = $gone ? SubscriptionState::CHURNED : $row->subscription_state;
            $amount = $gone ? null : $row->recurring_monthly;

            $first = ! $gone && $row->was_observed_on === null;

            // A change in any of the four fields a figure reads. Compared as strings because an
            // amount arrives from PostgreSQL as a decimal string and `'95.000000' === '95.000000'`
            // is exactly the comparison wanted: no float, no scale surprise.
            $changed = $first
                || (string) $state !== (string) $row->was_state
                || (string) $amount !== (string) $row->was_amount
                || (string) $row->currency_code !== (string) $row->was_currency
                || (string) $row->subscription_plan_odoo_id !== (string) $row->was_plan;

            // The day's own row is rewritten whatever else is true, so a second sync on the same
            // day corrects that day's measurement instead of leaving a stale one beside it.
            if (! $changed && (string) $row->was_observed_on !== $today) {
                continue;
            }

            $rows[] = [
                'odoo_connection_id' => $this->connection->id,
                'company_id' => $row->company_id,
                'sales_order_id' => $row->sales_order_id,
                'order_odoo_id' => $row->order_odoo_id,
                'observed_on' => $today,
                'subscription_state' => $state,
                'recurring_monthly' => $amount,
                'currency_code' => $row->currency_code,
                'subscription_plan_odoo_id' => $row->subscription_plan_odoo_id,
                'billing_cycle_key' => $row->billing_cycle_key,
                'commercial_partner_odoo_id' => $row->commercial_partner_odoo_id,
                'odoo_write_date' => $row->odoo_write_date,
                'first_sighting' => $first,
                'created_at' => now(),
            ];
        }

        if ($suppressed > 0) {
            Log::channel(config('odoo.log_channel', 'stack'))->warning('subscriptions.flag_stopped_arriving', [
                'odoo_connection_id' => $this->connection->id,
                'observed_on' => $today,
                'held' => $suppressed,
            ]);
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('subscription_observations')->upsert(
                $chunk,
                ['sales_order_id', 'observed_on'],
                [
                    'subscription_state', 'recurring_monthly', 'currency_code',
                    'subscription_plan_odoo_id', 'billing_cycle_key',
                    'commercial_partner_odoo_id', 'odoo_write_date',
                ],
            );
        }

        /*
         * The run itself, recorded whether or not anything changed and whether or not anything was
         * found. Nought subscriptions seen on a day the observer ran is an answer — this account
         * has none — and is a different fact from the observer not having run, which is a gap.
         */
        DB::table('subscription_observation_runs')->upsert(
            [[
                'odoo_connection_id' => $this->connection->id,
                'observed_on' => $today,
                // Live contracts only. The SELECT now also returns the ones that have gone, and
                // counting those would report a growing book on an account losing its contracts.
                'subscriptions_seen' => $live,
                'observations_written' => count($rows),
                'ran_at' => now(),
            ]],
            ['odoo_connection_id', 'observed_on'],
            ['subscriptions_seen', 'observations_written', 'ran_at'],
        );

        // The coverage boundary is set once and never moved forward: it is the first day this
        // platform looked, and a later sync does not make the earlier days observed.
        if ($this->connection->subscription_history_from === null) {
            $this->connection->forceFill(['subscription_history_from' => $today])->save();
        }

        return [
            'observed' => true,
            'observed_on' => $today,
            'subscriptions' => $live,
            'written' => count($rows),
            'reason' => null,
        ];
    }
}
