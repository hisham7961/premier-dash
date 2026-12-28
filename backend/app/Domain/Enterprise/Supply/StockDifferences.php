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
        $by = $this->sides($companies);
        $looks = EnterpriseStockLook::query()->withoutGlobalScopes()->whereIn('legal_entity_id', $companies)->whereIn('id', DB::table('enterprise_stock_looks')->whereIn('legal_entity_id', $companies)->groupBy('legal_entity_id', 'fabric_entity_id')->selectRaw('max(id)'))->with('lookedBy:id,name')->get()
            ->keyBy(static fn (EnterpriseStockLook $one): string => $one->legal_entity_id.'|'.$one->fabric_entity_id);
        $found = [];

        foreach ($by as $key => $one) {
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

    /**
     * How many articles were compared at all: where it is none, no difference is no agreement.
     *
     * @param  non-empty-list<int>  $companies
     */
    public function compared(array $companies): int
    {
        return count($this->sides($companies));
    }

    /**
     * Articles both sides count today, in one unit. An old count is not laid beside the books of today, and of what is
     * counted in a unit nobody knows the size of there is no number to compare.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<string, array{company: int, thing: int, name: string, on: string, counted: BigDecimal, in_books: BigDecimal}> by company and thing
     */
    private function sides(array $companies): array
    {
        [$by, $not] = [[], []];

        foreach ($this->stock->of($companies, true) as $one) {
            if ($one->thing === null || (! $one->isOfTheBooks() && $one->storeKind !== 'own')) {
                continue;
            }

            [$key, $side] = [$one->company.'|'.$one->thing, $one->isOfTheBooks() ? 'in_books' : 'counted'];

            if ($one->isOld() || $one->isApart()) {
                $not[$key] = true;
            }

            $its = $by[$key] ?? ['company' => $one->company, 'thing' => $one->thing, 'name' => $one->name, 'on' => null];
            $its[$side] = ($its[$side] ?? BigDecimal::zero())->plus($one->onHand);
            // Stores are counted on days of their own, and the count of all of them is as old as the oldest.
            $its['on'] = $side === 'in_books' ? $its['on'] : min($its['on'] ?? $one->on, $one->on);
            $by[$key] = $its;
        }

        // What a count no longer has, or the books, is none of it there.
        $alone = array_filter(array_diff_key($by, $not), static fn (array $one): bool => ! isset($one['counted'], $one['in_books']));

        foreach ($this->stock->goneOf($companies, true, array_values(array_map(static fn (array $one): string => 'thing:'.$one['thing'], $alone))) as $one) {
            [$key, $side] = [$one->company.'|'.$one->thing, $one->isOfTheBooks() ? 'in_books' : 'counted'];

            if (isset($alone[$key]) && ! isset($alone[$key][$side]) && ! $one->isOld() && ($one->isOfTheBooks() || $one->storeKind === 'own')) {
                $by[$key][$side] = BigDecimal::zero();
                $by[$key]['on'] ??= $one->on;
            }
        }

        return array_filter(array_diff_key($by, $not), static fn (array $one): bool => isset($one['counted'], $one['in_books']));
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
