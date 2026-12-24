<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Support\Reading\Folded;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunitySign;

/**
 * Why an opportunity fits this company, by what its approved profile says, and what the profile leaves out.
 *
 * Only what is found there is said. A goal that names neither the market nor the offer is not told as a reason.
 */
final class WhyUs
{
    /**
     * @param  list<int>  $productIds
     * @return list<array{said: array<string, mixed>, keys: list<string>, needs: list<string>}>
     */
    public static function reasons(Knowledge $who, StrategyOpportunity $one, array $productIds): array
    {
        $reasons = [];
        $names = [];

        foreach ($who->offers() as $offer) {
            if ((is_array($offer->value) && array_intersect($productIds, $offer->value['product_ids'] ?? []) !== []) || in_array($offer->key, $one->offer_keys, true)) {
                $names[] = $offer;
                $reasons[] = self::reason('offer', self::named($offer), $offer);
            }
        }

        foreach ($who->markets() as $market) {
            if ($one->country !== null && is_array($market->value) && ($market->value['country'] ?? null) === $one->country) {
                $names[] = $market;
                $reasons[] = self::reason($market->value['state'] === 'present' ? 'market' : 'planned_market', self::named($market), $market);
            }
        }

        foreach ($who->goals() as $goal) {
            $text = is_array($goal->value) ? implode(' ', array_filter([$goal->value['name'] ?? null, $goal->value['name_ar'] ?? null, $goal->value['text'] ?? null])) : '';

            foreach ($names as $statement) {
                $named = array_filter(self::named($statement), static fn (?string $name): bool => $name !== null && mb_strlen($name) > 2 && self::holds($text, $name));

                if ($named !== []) {
                    $reasons[] = self::reason('goal', self::named($goal), $goal, $statement);

                    break;
                }
            }
        }

        return array_slice($reasons, 0, 6);
    }

    /** Which statement of the profile leaves this out, or null. */
    public static function leftOutBy(Knowledge $who, ?string $country, string ...$words): ?Statement
    {
        $text = implode(' ', $words);
        $countries = $country === null ? [] : array_filter(array_map(static fn (string $locale): string => (string) \Locale::getDisplayRegion('-'.$country, $locale), ['en', 'ar']));

        foreach ($who->exclusions() as $one) {
            $kind = is_array($one->value) ? ($one->value['kind'] ?? null) : null;
            $names = array_filter([$one->value['name'] ?? null, $one->value['name_ar'] ?? null]);

            foreach ($names as $name) {
                $isIt = match ($kind) {
                    'market' => strtoupper($name) === $country || array_filter($countries, static fn (string $its): bool => Folded::text($its) === Folded::text($name)) !== [],
                    'party', 'activity' => self::holds($text, $name),
                    default => false,
                };

                if ($isIt) {
                    return $one;
                }
            }
        }

        return null;
    }

    /** @return array{en: string|null, ar: string|null} */
    public static function named(Statement $one): array
    {
        $of = is_array($one->value) ? $one->value : ['name' => (string) $one->value];
        $any = $of['name'] ?? $of['name_ar'] ?? $of['text'] ?? $of['country'] ?? $one->key;

        return ['en' => $of['name'] ?? $any, 'ar' => $of['name_ar'] ?? $any];
    }

    /** @return list<int> */
    public static function productsOf(StrategyOpportunity $one): array
    {
        return $one->signs()->whateverItNeeds()->get(['figures', 'needs'])
            ->flatMap(static fn (StrategyOpportunitySign $sign): array => $sign->figures['product_ids'] ?? [])->map(intval(...))->unique()->values()->all();
    }

    /**
     * @param  array{en: string|null, ar: string|null}  $name
     * @return array{said: array<string, mixed>, keys: list<string>, needs: list<string>}
     */
    private static function reason(string $because, array $name, Statement ...$by): array
    {
        return [
            'said' => Said::of('strategy_chances.why_us.'.$because, ['name' => ['en' => (string) $name['en'], 'ar' => (string) $name['ar']]])->toKept(),
            'keys' => array_map(static fn (Statement $one): string => $one->key, $by),
            'needs' => array_values(array_unique(array_merge(...array_map(static fn (Statement $one): array => $one->needs, $by)))),
        ];
    }

    private static function holds(string $text, string $name): bool
    {
        $fold = static fn (string $one): string => ' '.trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(Folded::text($one)))).' ';

        return trim($fold($name)) !== '' && str_contains($fold($text), $fold($name));
    }
}
