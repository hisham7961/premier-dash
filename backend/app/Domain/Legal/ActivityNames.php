<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Support\Figures;
use App\Models\LegalEntityFact;

/**
 * What a business activity is called. A person reads "Cosmetics", and never the code a rule compares.
 *
 * As this platform calls it, in both languages; else as a record the reader may open calls it; else
 * by the code itself, which for a country's own list is what the licence says.
 */
final readonly class ActivityNames
{
    /** @param  array<string, array{en: string, ar: string}>  $ours  the activities this platform lists, which another module keeps */
    public function __construct(private array $ours = []) {}

    /**
     * @param  list<string>  $codes
     * @return array<string, array{en: string, ar: string}> by code, each one of them
     */
    public function of(array $codes): array
    {
        $recorded = $this->recorded(array_values(array_filter($codes, fn (string $code): bool => ! isset($this->ours[$code]))));
        $names = [];

        foreach ($codes as $code) {
            $names[$code] = $this->ours[$code] ?? self::both($recorded[$code] ?? str_replace('_', ' ', $code));
        }

        return $names;
    }

    /**
     * These activities, in this order, out of names already read. One that is not among them goes by
     * its code.
     *
     * @param  array<string, array{en: string, ar: string}>  $names  as {@see self::of()} gives them
     * @param  list<string>  $codes
     * @return list<array{en: string, ar: string}>
     */
    public static function among(array $names, array $codes): array
    {
        return array_map(static fn (string $code): array => $names[$code] ?? self::both(str_replace('_', ' ', $code)), $codes);
    }

    /**
     * Several of them in one sentence, each held apart from the words and the names beside it: they
     * are written in whichever language somebody wrote them.
     *
     * @param  list<array{en: string, ar: string}>  $names
     * @return array{en: string, ar: string}
     */
    public static function listed(array $names): array
    {
        return [
            'en' => implode(', ', array_map(Figures::name(...), array_column($names, 'en'))),
            'ar' => implode('، ', array_map(Figures::name(...), array_column($names, 'ar'))),
        ];
    }

    /** @return array{en: string, ar: string} */
    private static function both(string $said): array
    {
        return ['en' => $said, 'ar' => $said];
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, string> the newest name of each that has one
     */
    private function recorded(array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        return LegalEntityFact::query()
            ->whereIn('fact_key', [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY])
            ->whereIn('value->code', $codes)
            ->current()
            ->orderBy('id')
            ->get(['id', 'fact_key', 'value'])
            ->filter(static fn (LegalEntityFact $fact): bool => trim((string) ($fact->value['label'] ?? '')) !== '')
            ->mapWithKeys(static fn (LegalEntityFact $fact): array => [(string) $fact->value['code'] => trim((string) $fact->value['label'])])
            ->all();
    }
}
