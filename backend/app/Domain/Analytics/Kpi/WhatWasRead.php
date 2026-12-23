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
use App\Models\Invoice;
use App\Models\OdooConnection;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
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
 * Over several Odoo accounts of which one was never read, a sum is too small and cannot show it. It keeps
 * its value then and becomes an estimate that says why.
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
        self::LEDGER => AccountingEntryLine::class,
        self::ORDERS => SalesOrder::class,
        self::ORDER_LINES => SalesOrderItem::class,
        self::STOCK => InventoryBalance::class,
    ];

    /** What comes with an Odoo app of its own. An account without the app has none of it, and nothing is missing. */
    private const OF_AN_APP = [self::ORDERS, self::ORDER_LINES, self::STOCK];

    private const PARTLY = 'At least one of the Odoo accounts in view has never been read for this figure, so its companies are missing from it.';

    private const PARTLY_AR = 'حساب واحد على الأقل من حسابات أودو المعروضة لم تُقرأ منه قط بيانات هذا الرقم، فشركاته غائبة عنه.';

    /**
     * Per-instance memo, keyed by dataset and company scope.
     *
     * One finance view asks the same question of the ledger eight times. The answer cannot change
     * inside a single request — the sync runs in another process — so it is looked up once.
     *
     * @var array<string, array{all: int, unread: int}>
     */
    private array $accounts = [];

    /** The figure to answer with where nobody has ever read what it is made of, or null where somebody has. */
    public function missing(MetricContext $context, string $dataset): ?Metric
    {
        ['all' => $all, 'unread' => $unread] = $this->accounts($context, $dataset);

        return $unread < $all ? null : Metric::unavailable(Unavailable::NEVER_SYNCED);
    }

    /** The same figure, no surer than its accounts allow. */
    public function marked(Metric $figure, MetricContext $context, string $dataset): Metric
    {
        return $this->accounts($context, $dataset)['unread'] === 0
            ? $figure
            : $figure->doubted(self::PARTLY, self::PARTLY_AR);
    }

    /**
     * How many Odoo accounts stand behind the companies in scope, and how many were never read.
     *
     * @return array{all: int, unread: int}
     */
    private function accounts(MetricContext $context, string $dataset): array
    {
        $ids = $context->companyIds;
        sort($ids);

        return $this->accounts[$dataset.'|'.implode(',', $ids)] ??= (function () use ($ids, $dataset): array {
            $accounts = Company::query()->whereIn('id', $ids)->get(['id', 'odoo_connection_id'])->groupBy('odoo_connection_id');

            return [
                'all' => $accounts->count(),
                'unread' => $accounts->reject(static fn (Collection $companies, int $account): bool => self::wasRead($companies->modelKeys(), $dataset)
                    || self::hasNoSuchApp($account, $dataset))->count(),
            ];
        })();
    }

    /**
     * A row is proof as good as a checkpoint, which can be pruned, or missing from a restored backup. So is
     * one that Odoo no longer has: it was read once.
     *
     * @param  list<int>  $companies  of one account
     */
    private static function wasRead(array $companies, string $dataset): bool
    {
        return (self::HELD_IN[$dataset])::query()->withoutGlobalScopes()->whereIn('company_id', $companies)->exists()
            || Freshness::hasEverSynced([$dataset], $companies);
    }

    private static function hasNoSuchApp(int $account, string $dataset): bool
    {
        return in_array($dataset, self::OF_AN_APP, true) && in_array(
            MapperRegistry::step($dataset)['model'] ?? null,
            Freshness::modelsNotOffered(OdooConnection::query()->findOrFail($account)),
            true,
        );
    }
}
