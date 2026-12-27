<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Access\AuditLogger;
use App\Domain\Fabric\Authority\NotSettled;
use App\Models\EnterpriseStockLook;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Where the own stores count another number than the books hold. Somebody writes down what was found; neither the count nor
 * the books are changed by it, and once either of them moves it is asked about again.
 */
final readonly class StockDifferences
{
    /** A difference of no more than this, of a hundred, is what goods on their way between two counts come to. */
    private const NOTHING = 2;

    public function __construct(private Stock $stock, private AuditLogger $trail) {}

    /**
     * @param  non-empty-list<int>  $companies  of whom the reader may see the books
     * @return list<array{company: int, thing: int, name: string, counted: string, in_books: string, more: string, counted_on: string, look: ?EnterpriseStockLook}> those nobody looked at first, and of these the greatest first
     */
    public function of(array $companies): array
    {
        $by = [];

        foreach ($this->stock->of($companies, true) as $one) {
            if ($one->thing !== null && ($one->isOfTheBooks() || $one->storeKind === 'own')) {
                $side = $one->isOfTheBooks() ? 'in_books' : 'counted';
                $its = $by[$one->company.'|'.$one->thing] ?? ['company' => $one->company, 'thing' => $one->thing, 'name' => $one->name, 'on' => null];
                $its[$side] = ($its[$side] ?? BigDecimal::zero())->plus($one->onHand);
                $its['on'] = $side === 'counted' ? max($its['on'], $one->on) : $its['on'];
                $by[$one->company.'|'.$one->thing] = $its;
            }
        }

        $looks = EnterpriseStockLook::query()->withoutGlobalScopes()->whereIn('legal_entity_id', $companies)->whereIn('id', DB::table('enterprise_stock_looks')->whereIn('legal_entity_id', $companies)->groupBy('legal_entity_id', 'fabric_entity_id')->selectRaw('max(id)'))->with('lookedBy:id,name')->get()
            ->keyBy(static fn (EnterpriseStockLook $one): string => $one->legal_entity_id.'|'.$one->fabric_entity_id);
        $found = [];

        foreach ($by as $key => $one) {
            if (! isset($one['counted'], $one['in_books'])) {
                continue;
            }

            $more = $one['counted']->minus($one['in_books']);

            if ($more->abs()->multipliedBy(100)->isLessThanOrEqualTo(BigDecimal::max($one['counted'], $one['in_books'])->multipliedBy(self::NOTHING))) {
                continue;
            }

            $look = $looks[$key] ?? null;
            $holds = $look !== null && BigDecimal::of($look->counted)->isEqualTo($one['counted']) && BigDecimal::of($look->in_books)->isEqualTo($one['in_books']);
            $found[] = ['company' => $one['company'], 'thing' => $one['thing'], 'name' => $one['name'], 'counted' => (string) $one['counted']->strippedOfTrailingZeros(), 'in_books' => (string) $one['in_books']->strippedOfTrailingZeros(), 'more' => (string) $more->strippedOfTrailingZeros(), 'counted_on' => (string) $one['on'], 'look' => $holds ? $look : null];
        }

        usort($found, static fn (array $one, array $other): int => ($one['look'] !== null) <=> ($other['look'] !== null) ?: BigDecimal::of($other['more'])->abs()->compareTo(BigDecimal::of($one['more'])->abs()));

        return $found;
    }

    /** @param  array{article: int, counted: string, in_books: string, found: string, note: string}  $said  with the numbers that were on the page */
    public function look(int $company, array $said, User $by): EnterpriseStockLook
    {
        return DB::transaction(function () use ($company, $said, $by): EnterpriseStockLook {
            DB::statement('select pg_advisory_xact_lock(hashtext(?), ?)', ['enterprise_stock_looks', $company]);
            $its = array_find($this->of([$company]), static fn (array $one): bool => $one['thing'] === $said['article']);
            $its !== null || throw new NotSettled(['no_difference']);
            // Said of what was seen, and not of what came in meanwhile.
            BigDecimal::of($its['counted'])->isEqualTo($said['counted']) && BigDecimal::of($its['in_books'])->isEqualTo($said['in_books']) || throw new NotSettled(['counted_again']);
            $its['look'] === null || throw new NotSettled(['looked_already']);

            $look = EnterpriseStockLook::query()->create(['legal_entity_id' => $company, 'fabric_entity_id' => $its['thing'], 'counted' => $its['counted'], 'in_books' => $its['in_books'], 'counted_on' => $its['counted_on'], 'found' => $said['found'], 'note' => trim($said['note']), 'looked_by' => $by->id])->refresh();
            $this->trail->log('enterprise.stock_difference.looked', $look, [], ['legal_entity_id' => $company, 'found' => $look->found], $by);

            return $look;
        });
    }
}
