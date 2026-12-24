<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Mirror of stock.lot — batch and expiry tracking where the Odoo database enables it.
 */
class InventoryLot extends Model
{
    use CompanyScoped, HasFactory, MirrorsOdoo;

    protected $table = 'inventory_lots';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expiration_date' => 'date',
            'removal_date' => 'date',
            'product_qty' => 'decimal:6',
            'odoo_write_date' => 'datetime',
            'odoo_create_date' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function companyColumnIsNullable(): bool
    {
        return true;
    }

    /**
     * The lots these companies hold, with what lies on their own shelves as `shelf_quantity`.
     *
     * A lot that Odoo shares between companies names none, and belongs to whoever has it in stock.
     * The quantity is added up from the shelves, not taken from the lot: Odoo works the lot's own
     * figure out over all of its companies and does not mark the lot as changed when it moves. That
     * figure is used only for an account whose stock was never read.
     *
     * @param  Builder<self>  $query
     * @param  list<int>  $companyIds
     * @return Builder<self>
     */
    public function scopeHeldBy(Builder $query, array $companyIds): Builder
    {
        if ($query->toBase()->columns === null) {
            $query->select('inventory_lots.*');
        }

        return $query
            ->where(static fn (Builder $theirs) => $theirs
                ->whereIn('inventory_lots.company_id', $companyIds)
                ->orWhere(static fn (Builder $shared) => $shared
                    ->whereNull('inventory_lots.company_id')
                    ->whereExists(self::shelves($companyIds)->selectRaw('1'))))
            ->selectSub(self::shelfQuantity($companyIds), 'shelf_quantity');
    }

    /**
     * That quantity as an expression, which a question may ask for or be narrowed by.
     *
     * @param  list<int>  $companyIds
     */
    private static function shelfQuantity(array $companyIds): QueryBuilder
    {
        $shelf = self::shelves($companyIds)->selectRaw('sum(shelf.quantity)');

        return DB::query()->selectRaw(
            'case when exists (select 1 from inventory_balances as any_shelf where any_shelf.odoo_connection_id = inventory_lots.odoo_connection_id) '
                .'then coalesce(('.$shelf->toSql().'), 0) else inventory_lots.product_qty end',
            $shelf->getBindings(),
        );
    }

    /**
     * Only what these companies still have some of.
     *
     * @param  Builder<self>  $query
     * @param  list<int>  $companyIds
     * @return Builder<self>
     */
    public function scopeStillHeldBy(Builder $query, array $companyIds): Builder
    {
        return $query->heldBy($companyIds)->where(self::shelfQuantity($companyIds), '>', 0);
    }

    /**
     * The lots these companies have or had, whatever is left of them.
     *
     * A lot that names no company is theirs where it is or was on one of their shelves, and where it
     * is on none at all. One that lies with another company alone is that company's.
     *
     * @param  Builder<self>  $query
     * @param  list<int>  $companyIds
     * @return Builder<self>
     */
    public function scopeKnownTo(Builder $query, array $companyIds): Builder
    {
        $anywhere = static fn (): QueryBuilder => DB::table('inventory_balances as lay')->selectRaw('1')->whereColumn('lay.inventory_lot_id', 'inventory_lots.id');

        return $query->where(static fn (Builder $theirs) => $theirs
            ->whereIn('inventory_lots.company_id', $companyIds)
            ->orWhere(static fn (Builder $shared) => $shared
                ->whereNull('inventory_lots.company_id')
                ->where(static fn (Builder $where) => $where
                    ->whereExists($anywhere()->whereIn('lay.company_id', $companyIds))
                    ->orWhereNotExists($anywhere()))));
    }

    /**
     * What lies on the shelves of these companies, of the lot in the question around it.
     *
     * @param  list<int>  $companyIds
     */
    private static function shelves(array $companyIds): QueryBuilder
    {
        return DB::table('inventory_balances as shelf')
            ->whereColumn('shelf.inventory_lot_id', 'inventory_lots.id')
            ->whereNull('shelf.removed_at')
            ->where('shelf.location_usage', 'internal')
            ->whereIn('shelf.company_id', $companyIds);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
