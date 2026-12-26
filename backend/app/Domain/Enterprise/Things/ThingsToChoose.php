<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Things;

use App\Domain\Enterprise\Views\Asked\FindsAChoice;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Strategy\Said;
use App\Models\FabricEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The things of the companies as a choice: a campaign, a supplier and a place out of a list, an article as well where
 * there are few, and any thing by its number. One that became part of another is asked for as that one.
 */
final readonly class ThingsToChoose implements FindsAChoice
{
    public const FILTERS = [Filter::PRODUCT => 'product', Filter::CUSTOMER => 'customer', Filter::ORDER => 'order', Filter::CAMPAIGN => 'campaign', Filter::SUPPLIER => 'supplier', Filter::PLACE => 'place'];

    /** Longer, and it is no list any more. */
    private const AT_MOST = 200;

    public function __construct(private string $filter) {}

    public function filter(): string
    {
        return $this->filter;
    }

    public function choices(User $reader, array $companies): array
    {
        if (in_array($this->filter, [Filter::CUSTOMER, Filter::ORDER], true)) {
            return [];
        }

        return self::of($this->filter, $companies)->where('state', FabricEntity::STANDS)->whereNotNull('name')->orderBy('name')->orderBy('id')->limit(self::AT_MOST)->get()->map(self::choice(...))->values()->all();
    }

    public function find(User $reader, array $companies, string $value): ?array
    {
        if (preg_match('/^[1-9]\d{0,17}$/', $value) !== 1) {
            return null;
        }

        $thing = self::of($this->filter, $companies)->whereKey((int) $value)->first();

        return $thing === null ? null : self::choice($thing);
    }

    /** @return array{value: int, title: Said|string} */
    private static function choice(FabricEntity $thing): array
    {
        return ['value' => (int) $thing->id, 'title' => $thing->name ?? Said::of('enterprise_links.number.'.$thing->kind, ['number' => (string) $thing->id])];
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return Builder<FabricEntity>
     */
    private static function of(string $filter, array $companies): Builder
    {
        return FabricEntity::query()->whereIn('legal_entity_id', $companies)->where('kind', self::FILTERS[$filter]);
    }
}
