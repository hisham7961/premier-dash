<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Analytics\Support\Freshness;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Sync\MapperRegistry;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceTax;
use App\Models\OdooConnection;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Shipment;
use App\Models\SyncCheckpoint;
use Illuminate\Database\Eloquent\Collection;

/**
 * Whether what a figure is made of was ever read from Odoo, asked of every account behind it.
 *
 * The distinction is not a formality:
 *
 *   - "No invoices were posted in this period" is a verified zero. A business that invoiced nothing in a
 *     week invoiced nothing, and that zero must stay a zero.
 *   - "The ledger has never been read from Odoo" is not a measurement. A sum over an empty mirror
 *     produces 0.000, and printing it next to a currency code states that the business holds no cash,
 *     is owed nothing and owes nothing.
 *
 * The sync checkpoint is what tells the two apart, which is why it, and not the row count alone, decides.
 * The probe is deliberately the WHOLE mirror of the companies in scope rather than one figure's own
 * filtered query: a company with sales but no receivables has a real zero receivable, and the ledger
 * plainly arrived.
 *
 * Two sums are too small and cannot show it: one over several Odoo accounts of which one was never read,
 * and one over a first reading that has not come to its end. Each keeps its value and becomes an estimate
 * that says why.
 */
final class WhatWasRead
{
    /** The datasets by the step of the synchronisation that fills them. */
    public const INVOICES = 'invoices';

    public const LEDGER = 'ledger_lines';

    public const ORDERS = 'sales_orders';

    public const ORDER_LINES = 'sales_order_lines';

    public const STOCK = 'quants';

    private const HELD_IN = [
        self::INVOICES => Invoice::class,
        'invoice_items' => InvoiceItem::class,
        'invoice_taxes' => InvoiceTax::class,
        self::LEDGER => AccountingEntryLine::class,
        'payments' => Payment::class,
        self::ORDERS => SalesOrder::class,
        self::ORDER_LINES => SalesOrderItem::class,
        'purchase_orders' => PurchaseOrder::class,
        'purchase_order_lines' => PurchaseOrderItem::class,
        self::STOCK => InventoryBalance::class,
        'stock_moves' => InventoryMovement::class,
        'shipments' => Shipment::class,
    ];

    /** What comes with every Odoo that keeps books. Of the rest an account without the app has none, and nothing is missing. */
    private const THE_BOOKS = [self::INVOICES, 'invoice_items', 'invoice_taxes', self::LEDGER, 'payments'];

    private const READ = 'read';

    private const UNREAD = 'unread';

    private const BEGUN = 'begun';

    private const SAID = [
        self::UNREAD => [
            'en' => 'At least one of the Odoo accounts in view has never been read for this, so what belongs to its companies is missing.',
            'ar' => 'حساب واحد على الأقل من حسابات أودو المعروضة لم تُقرأ منه قط هذه البيانات، فما يخص شركاته غائب.',
        ],
        self::BEGUN => [
            'en' => 'The first reading of this data from Odoo has not come to its end, so only what has arrived so far is counted.',
            'ar' => 'لم تكتمل بعد القراءة الأولى لهذه البيانات من أودو، فلا يُحتسب إلا ما وصل منها حتى الآن.',
        ],
    ];

    /**
     * Per-instance memo, keyed by dataset and company scope.
     *
     * One finance view asks the same question of the ledger eight times. The answer cannot change
     * inside a single request, because the synchronisation runs in another process, so it is looked up once.
     *
     * @var array<string, list<string>>
     */
    private array $accounts = [];

    /** The figure to answer with where nobody has ever read what it is made of, or null where somebody has. */
    public function missing(MetricContext $context, string $dataset): ?Metric
    {
        return $this->nobodyRead($context->companyIds, $dataset)
            ? Metric::unavailable(Unavailable::NEVER_SYNCED)
            : null;
    }

    /** The same figure, no surer than its accounts allow. */
    public function marked(Metric $figure, MetricContext $context, string $dataset): Metric
    {
        foreach ($this->shortOf($context->companyIds, $dataset) as $said) {
            $figure = $figure->doubted($said['en'], $said['ar']);
        }

        return $figure;
    }

    /**
     * What is to be said beside figures made of several datasets, or null where all of it was read.
     *
     * @param  list<int>  $companies
     * @param  list<string>  $datasets  what this class does not know is left out
     * @return array{en: string, ar: string}|null
     */
    public function remark(array $companies, array $datasets): ?array
    {
        $said = [];

        foreach ($companies === [] ? [] : array_intersect($datasets, array_keys(self::HELD_IN)) as $dataset) {
            array_push($said, ...($this->nobodyRead($companies, $dataset)
                ? [Unavailable::describe(Unavailable::NEVER_SYNCED)]
                : $this->shortOf($companies, $dataset)));
        }

        return $said === [] ? null : [
            'en' => implode(' ', array_unique(array_column($said, 'en'))),
            'ar' => implode(' ', array_unique(array_column($said, 'ar'))),
        ];
    }

    /**
     * Whether a figure that needs all of these datasets rests on one that nobody has ever read.
     *
     * @param  list<int>  $companies
     * @param  list<string>  $datasets  what this class does not know is left out
     */
    public function neverRead(array $companies, array $datasets): bool
    {
        foreach ($companies === [] ? [] : array_intersect($datasets, array_keys(self::HELD_IN)) as $dataset) {
            if ($this->nobodyRead($companies, $dataset)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether everything there is has been read for these companies, so that what is not found is not there.
     *
     * @param  list<int>  $companies
     */
    public function inFull(array $companies, string $dataset): bool
    {
        return $companies !== [] && array_diff($this->accounts($companies, $dataset), [self::READ]) === [];
    }

    /** @param  list<int>  $companies */
    private function nobodyRead(array $companies, string $dataset): bool
    {
        return array_diff($this->accounts($companies, $dataset), [self::UNREAD]) === [];
    }

    /**
     * What is not in a sum over this dataset.
     *
     * @param  list<int>  $companies
     * @return list<array{en: string, ar: string}>
     */
    private function shortOf(array $companies, string $dataset): array
    {
        return array_values(array_intersect_key(self::SAID, array_flip($this->accounts($companies, $dataset))));
    }

    /**
     * How far each Odoo account behind these companies was read.
     *
     * @param  list<int>  $ids
     * @return list<string>
     */
    private function accounts(array $ids, string $dataset): array
    {
        sort($ids);

        return $this->accounts[$dataset.'|'.implode(',', $ids)] ??= Company::query()
            ->whereIn('id', $ids)
            ->get(['id', 'odoo_connection_id'])
            ->groupBy('odoo_connection_id')
            ->map(static fn (Collection $companies, int $account): string => self::stateOf($account, $companies->modelKeys(), $dataset))
            ->values()
            ->all();
    }

    /** @param  list<int>  $companies  of this account */
    private static function stateOf(int $account, array $companies, string $dataset): string
    {
        if (Freshness::hasEverSynced([$dataset], $companies)) {
            return self::READ;
        }

        // One that Odoo no longer has counts as well: it was read once.
        if (! (self::HELD_IN[$dataset])::query()->withoutGlobalScopes()->whereIn('company_id', $companies)->exists()) {
            return self::hasNoSuchApp($account, $dataset) ? self::READ : self::UNREAD;
        }

        // Rows are proof as good as a checkpoint, which can be pruned, or missing from a restored backup. A
        // checkpoint that is there and never succeeded says that they are still arriving.
        return SyncCheckpoint::query()->where('odoo_connection_id', $account)->where('step_key', $dataset)->exists()
            ? self::BEGUN
            : self::READ;
    }

    private static function hasNoSuchApp(int $account, string $dataset): bool
    {
        return ! in_array($dataset, self::THE_BOOKS, true) && in_array(
            MapperRegistry::step($dataset)['model'] ?? null,
            Freshness::modelsNotOffered(OdooConnection::query()->findOrFail($account)),
            true,
        );
    }
}
