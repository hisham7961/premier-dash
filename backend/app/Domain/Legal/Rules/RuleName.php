<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Support\Figures;
use App\Models\LegalRule;

/**
 * An approved rule as a sentence names it: by its title, in the quotation marks of the language.
 *
 * The key a rule is found by belongs to the people who write rules. It stays in the data beside the
 * sentence, and stands in the sentence only where nothing kept with the answer says the title.
 */
final class RuleName
{
    /**
     * @param  LegalRule|array<string, mixed>  $rule  the rule, or what an answer carries of one
     * @param  string|int|null  $version  where the sentence rests on one version of it
     * @return array{0: string, 1: string} in English and in Arabic
     */
    public static function of(LegalRule|array $rule, string|int|null $version = null): array
    {
        $about = $rule instanceof LegalRule ? $rule->only(['key', 'title', 'title_ar']) : $rule;
        $title = (string) (($about['title'] ?? '') ?: ($about['rule_key'] ?? $about['key'] ?? ''));
        $titleAr = (string) (($about['title_ar'] ?? $about['titleAr'] ?? '') ?: $title);

        return [
            '“'.Figures::name($title).'”'.($version === null ? '' : ' (version '.$version.')'),
            '«'.Figures::name($titleAr).'»'.($version === null ? '' : ' (الإصدار '.$version.')'),
        ];
    }

    /**
     * Several rules, each once: two countries often give a rule the same title.
     *
     * @param  array<array-key, LegalRule|array<string, mixed>>  $rules
     * @param  int|null  $most  how many to name before the rest are counted
     * @return array{0: string, 1: string}
     */
    public static function several(array $rules, ?int $most = null): array
    {
        $named = array_map(self::of(...), array_values($rules));

        return [
            self::listed(array_column($named, 0), ', ', ', and %d more', $most),
            self::listed(array_column($named, 1), '، ', '، و%d غيرها', $most),
        ];
    }

    /**
     * Several rules, each with the percentage it states, or with all of them where its versions differ.
     *
     * A country and a part of it may each have a rule under one key. They come in together, and each is
     * called by its own name beside its own percentage.
     *
     * @param  array<array-key, non-empty-list<array<string, mixed>>>  $rules  the versions of each, with their `rate`
     * @return array{0: string, 1: string}
     */
    public static function withRates(array $rules): array
    {
        $named = [];

        foreach (array_values($rules) as $versions) {
            $byName = [];

            foreach ($versions as $version) {
                [$name, $nameAr] = self::of($version);
                $byName[$name] ??= [$nameAr, []];

                if (($version['rate'] ?? null) !== null) {
                    $byName[$name][1][] = $version['rate'];
                }
            }

            foreach ($byName as $name => [$nameAr, $rates]) {
                $named[] = $rates === []
                    ? [$name, $nameAr]
                    : [$name.' ('.implode('%, ', $rates).'%)', $nameAr.' ('.implode('%، ', $rates).'%)'];
            }
        }

        return [implode(', ', array_column($named, 0)), implode('، ', array_column($named, 1))];
    }

    /** @param  list<string>  $names */
    private static function listed(array $names, string $between, string $more, ?int $most): string
    {
        $names = array_values(array_unique($names));
        $rest = $most === null ? 0 : count($names) - $most;

        // One left over is shorter to name than to count.
        return $rest > 1
            ? implode($between, array_slice($names, 0, $most)).sprintf($more, $rest)
            : implode($between, $names);
    }
}
