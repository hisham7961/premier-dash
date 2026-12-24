<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Registers;

use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Strategy\Profile\Facts\FactDraft;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyOffer;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What one company offers. A product found in two accounts of it is one offer only where its barcode is the
 * same, or its number and its name: the same seller's number alone is given to different things.
 */
final readonly class OfferBook
{
    private const COLUMNS = ['kind', 'name', 'name_ar', 'strategy_brand_id', 'family', 'category', 'sku', 'gtin', 'unit', 'pack', 'period_every', 'period_unit', 'features', 'limits', 'note'];

    public function __construct(private RegisterDesk $desk) {}

    /**
     * @param  array<string, mixed>  $said  by the columns above, and `links`: list of `of, account, number`
     * @param  list<EvidenceDraft>  $evidence
     * @param  list<Said>  $why
     * @param  list<string>  $needs
     * @return array{0: StrategyOffer, 1: bool} the row, and whether it is new
     */
    public function enter(LegalEntity $company, array $said, string $origin, ?User $by, array $evidence = [], array $why = [], array $needs = [], bool $isPublic = false): array
    {
        return DB::transaction(function () use ($company, $said, $origin, $by, $evidence, $why, $needs, $isPublic): array {
            LegalEntity::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();
            $known = $this->known($company, $said);

            if ($known !== null) {
                $links = self::joined($known->links, $said['links'] ?? []);
                $links === $known->links ? null : $known->update(['links' => $links]);
                $this->desk->rests($company, $known, $evidence);

                return [$known, false];
            }

            $row = new StrategyOffer([
                ...array_intersect_key($said, array_flip(self::COLUMNS)), 'folded' => BrandBook::folded((string) $said['name']),
                'gtin' => Gtin::of($said['gtin'] ?? null), 'links' => $said['links'] ?? [], 'origin' => $origin, 'why' => Said::allToKept($why), 'needs' => $needs,
            ]);

            return [$this->desk->enter($company, $row, $by, $evidence, $isPublic), true];
        });
    }

    /** @param  array<string, mixed>  $said */
    public function known(LegalEntity $company, array $said): ?StrategyOffer
    {
        $ours = StrategyOffer::query()->whateverItNeeds()->where('legal_entity_id', $company->id);

        foreach ($said['links'] ?? [] as $link) {
            $linked = (clone $ours)->whereJsonContains('links', [$link])->first();

            if ($linked !== null) {
                return $linked;
            }
        }

        $gtin = Gtin::of($said['gtin'] ?? null);
        $same = $gtin === null ? null : (clone $ours)->where('gtin', $gtin)->first();

        return $same ?? (clone $ours)->where('kind', $said['kind'])->where('folded', BrandBook::folded((string) $said['name']))->orderBy('id')->get()
            ->first(static fn (StrategyOffer $one): bool => ! self::isAnother($one, $said, $gtin));
    }

    /**
     * Rows that share a barcode or a seller's number and are not called the same: one of the two is wrong, or
     * the number was given twice.
     *
     * @param  Collection<int, StrategyOffer>  $offers
     * @return list<array{by: string, number: string, ids: list<int>}>
     */
    public static function doubles(Collection $offers): array
    {
        $found = [];

        foreach (['gtin', 'sku'] as $by) {
            foreach ($offers->whereNotNull($by)->groupBy($by) as $number => $rows) {
                if ($rows->count() > 1 && $rows->unique('folded')->count() > 1) {
                    $found[] = ['by' => $by, 'number' => (string) $number, 'ids' => $rows->map(static fn (StrategyOffer $one): int => (int) $one->id)->values()->all()];
                }
            }
        }

        return $found;
    }

    /**
     * What the company itself asks for an offer, as a thing that is said and may be contradicted. What it
     * earned with it is a figure of the books and stands beside it, never in it.
     *
     * @param  array{price: string, currency: string, per?: string|null, address?: string|null}  $asked
     * @param  list<EvidenceDraft>  $evidence
     */
    public static function price(StrategyOffer $offer, array $asked, string $origin, string $basis, string $on, array $evidence, ?string $country = null, ?Said $foundAs = null): FactDraft
    {
        return new FactDraft(
            section: Section::OFFERS,
            key: 'price:'.$offer->id,
            value: array_filter([
                'price' => self::amount($asked['price']), 'currency' => strtoupper($asked['currency']), 'per' => $asked['per'] ?? null, 'address' => $asked['address'] ?? null,
            ], static fn (?string $one): bool => $one !== null),
            origin: $origin, basis: $basis, on: $on, evidence: $evidence, foundAs: $foundAs, market: $country !== null && CountryCodes::known($country) ? $country : null,
        );
    }

    /** 12.50 and 12.5 are one price. */
    public static function amount(string $price): string
    {
        return str_contains($price, '.') ? rtrim(rtrim($price, '0'), '.') : $price;
    }

    /**
     * Whether something of the same name is another thing, because a number or the brand of it is another.
     *
     * @param  array<string, mixed>  $said
     */
    public static function isAnother(StrategyOffer $one, array $said, ?string $gtin): bool
    {
        $differs = static fn (mixed $held, mixed $new): bool => $held !== null && $new !== null && (string) $held !== (string) $new;

        return $differs($one->gtin, $gtin) || $differs($one->sku, $said['sku'] ?? null) || $differs($one->strategy_brand_id, $said['strategy_brand_id'] ?? null);
    }

    /**
     * @param  list<array<string, mixed>>  $held
     * @param  list<array<string, mixed>>  $new
     * @return list<array<string, mixed>>
     */
    private static function joined(array $held, array $new): array
    {
        foreach ($new as $link) {
            // In whichever order the database gives the parts of it back.
            if (array_filter($held, static fn (array $one): bool => $one == $link) === []) {
                $held[] = $link;
            }
        }

        return $held;
    }
}
