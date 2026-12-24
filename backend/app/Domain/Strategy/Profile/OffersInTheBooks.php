<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use App\Domain\Business\ProductCards;
use App\Models\LegalEntity;
use App\Models\StrategyOffer;

/**
 * Which products of the books an offer of the profile is, so that whoever compares it can ask for its figures.
 *
 * It is read each time and is part of no version: the books learn of another number of the same thing without
 * anybody having to approve the profile again.
 */
final readonly class OffersInTheBooks
{
    public function __construct(private ProductCards $cards) {}

    /**
     * @param  array<string, list<Statement>>  $sections
     * @return array<string, list<Statement>>
     */
    public function named(LegalEntity $company, array $sections): array
    {
        $ids = [];

        foreach ($sections[Section::OFFERS] ?? [] as $one) {
            preg_match('/^offer:(\d{1,18})$/D', $one->key, $number) === 1 && $ids[] = (int) $number[1];
        }

        $offers = $ids === [] ? collect() : StrategyOffer::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->whereKey($ids)->whereJsonLength('links', '>', 0)->get(['id', 'links'])->keyBy('id');

        if ($offers->isEmpty()) {
            return $sections;
        }

        $numbers = $offers->flatMap(static fn (StrategyOffer $one): array => $one->links)->where('of', 'product')->groupBy('account')
            ->map(fn ($links, int|string $account): array => $this->cards->rowsOf((int) $account, $links->pluck('number')->map(intval(...))->unique()->values()->all()));

        return [...$sections, Section::OFFERS => array_map(static function (Statement $one) use ($offers, $numbers): Statement {
            $links = $offers[(int) substr((string) strrchr($one->key, ':'), 1)]->links ?? [];
            $products = array_values(array_unique(array_filter(array_map(static fn (array $link): ?int => $link['of'] === 'product' ? $numbers[$link['account']][(int) $link['number']] ?? null : null, $links))));

            return $products === [] || ! is_array($one->value) ? $one : Statement::fromKept([...$one->toKept(), 'value' => [...$one->value, 'product_ids' => $products]]);
        }, $sections[Section::OFFERS])];
    }
}
