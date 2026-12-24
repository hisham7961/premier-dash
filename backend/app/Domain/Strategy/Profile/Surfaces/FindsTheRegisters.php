<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Surfaces;

use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Profile\Registers\Gtin;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyOffer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Finds the brands, the offers and the addresses of a company by a name, a number or a part of an address. */
final readonly class FindsTheRegisters implements IsFoundBySearch
{
    private const ALIVE = [StrategyBrand::PROPOSED, StrategyBrand::CONFIRMED];

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        $like = '%'.addcslashes($words, '%_\\').'%';
        $find = static fn (Builder $some, array $columns): Builder => $some->where('legal_entity_id', $company->id)->whereIn('state', self::ALIVE)
            ->where(static function (Builder $any) use ($columns, $like): void {
                foreach ($columns as $column) {
                    $any->orWhere($column, 'ilike', $like);
                }
            })->orderBy('id')->limit($limit);
        $name = static fn (StrategyBrand|StrategyOffer|StrategyAsset $one): string => (string) (app()->getLocale() === 'ar' ? $one->name_ar ?? $one->name : $one->name ?? $one->name_ar);
        $state = static fn (StrategyBrand|StrategyOffer|StrategyAsset $one): Said => Said::of('strategy_know.states.'.$one->state);
        $gtin = Gtin::of($words);

        return [
            ...$find(StrategyBrand::query(), ['name', 'name_ar'])->get()->map(static fn (StrategyBrand $one): Found => new Found('strategy_brand', (int) $one->id, $name($one), '/strategy/brands/'.$one->id, $state($one)))->all(),
            ...$find(StrategyOffer::query(), ['name', 'name_ar', 'sku', ...($gtin === null ? [] : ['gtin'])])->get()
                ->map(static fn (StrategyOffer $one): Found => new Found('strategy_offer', (int) $one->id, $name($one), '/strategy/brands?tab=offers&offer='.$one->id, $state($one)))->all(),
            ...$find(StrategyAsset::query(), ['name', 'name_ar', 'address'])->get()
                ->map(static fn (StrategyAsset $one): Found => new Found('strategy_asset', (int) $one->id, $name($one) !== '' ? $name($one) : (string) $one->address, '/strategy/assets?asset='.$one->id, $state($one)))->all(),
        ];
    }
}
