<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\WhatIf\Models;

/**
 * What each company would have at the end of a span of days, and who would be short.
 *
 * Money of one company is not money another one may use, so nothing free is ever added up; what would go between two of
 * them stands on both sides and is a question for their books, taxes and contracts. 100 and 45 coming in, less 35, 60
 * and 15, are 35 at the end.
 */
final readonly class TreasuryAhead implements ScenarioModel
{
    public const string KEY = 'treasury';

    public function key(): string
    {
        return self::KEY;
    }

    public function version(): int
    {
        return 2;
    }

    public function levers(): array
    {
        return [new ModelLever('days', Unit::DAYS, '1', '366', usual: '90')];
    }

    public function leversOfAPart(): array
    {
        $amount = static fn (string $key, int $sways = 0, string $spread = '10', bool $isNeeded = false, ?string $usual = '0'): ModelLever => new ModelLever($key, Unit::MONEY, '0', '1000000000000', $sways, $spread, $isNeeded, $usual);

        return [
            new ModelLever('opening', Unit::MONEY, '-1000000000000', '1000000000000'), $amount('restricted'), $amount('receipts', isNeeded: true, usual: null),
            new ModelLever('receipts_share', Unit::PERCENT, '0', '100', 1, '10', false, '100'),
            $amount('operations', -1, '5', true, null), $amount('suppliers', -1, '5', true, null), $amount('debt_and_tax'), $amount('other'),
            $amount('funding'), $amount('from_others'), $amount('to_others'), $amount('kept_least'),
        ];
    }

    public function lines(): array
    {
        return [new ModelLine('lowest_usable', Unit::MONEY, true), new ModelLine('ending', Unit::MONEY, true), new ModelLine('short', Unit::MONEY, false), new ModelLine('between', Unit::MONEY)];
    }

    public function linesOfAPart(): array
    {
        return [new ModelLine('ending', Unit::MONEY, true), new ModelLine('usable', Unit::MONEY, true), new ModelLine('comes_in', Unit::MONEY, true), new ModelLine('goes_out', Unit::MONEY, false), new ModelLine('short', Unit::MONEY, false)];
    }

    public function problems(Supposed $in): array
    {
        return $in->parts === [] ? ['no_parts'] : [];
    }

    public function run(Supposed $in): Outcome
    {
        [$parts, $limits] = [[], []];

        foreach (array_keys($in->parts) as $key) {
            $of = static fn (string $lever): Number => $in->of((string) $key, $lever);
            $comes = $of('receipts')->times($of('receipts_share')->part())->plus($of('funding'))->plus($of('from_others'));
            $goes = Number::sum(array_map($of, ['operations', 'suppliers', 'debt_and_tax', 'other', 'to_others']));
            $ending = $of('opening')->plus($comes)->minus($goes);
            $usable = $ending->minus($of('restricted'));
            $short = $of('kept_least')->minus($usable)->atLeast(0);
            $parts[$key] = ['ending' => $ending, 'usable' => $usable, 'comes_in' => $comes, 'goes_out' => $goes, 'short' => $short];

            if ($short->isAbove(0)) {
                $limits[] = Outcome::limit('cash_short', (string) $key, ['short' => $short, 'usable' => $usable], 'act');
            }

            if ($of('restricted')->isAbove(0)) {
                $limits[] = Outcome::limit('restricted_is_left_out', (string) $key, ['amount' => $of('restricted')]);
            } elseif (($in->parts[$key]['values']['restricted']['by'] ?? null) === Supposed::USUAL) {
                $limits[] = Outcome::limit('restricted_not_told', (string) $key);
            }
        }

        $given = Number::sum(array_map(static fn (int|string $key): Number => $in->of((string) $key, 'to_others'), array_keys($in->parts)));
        $taken = Number::sum(array_map(static fn (int|string $key): Number => $in->of((string) $key, 'from_others'), array_keys($in->parts)));

        if ($given->isAbove(0) || $taken->isAbove(0)) {
            $limits[] = Outcome::limit('between_needs_review', null, ['amount' => $given->atLeast($taken)]);
        }

        if ($given->isAbove($taken) || $given->isBelow($taken)) {
            $limits[] = Outcome::limit('between_does_not_fit', null, ['given' => $given, 'taken' => $taken], 'act');
        }

        $lowest = null;

        foreach (array_column($parts, 'usable') as $usable) {
            $lowest = $lowest === null ? $usable : $lowest->atMost($usable);
        }

        return new Outcome([
            'lowest_usable' => $lowest ?? Number::of(null, 'no_parts'), 'ending' => count($parts) === 1 ? array_values($parts)[0]['ending'] : Number::of(null, 'each_company_by_itself'),
            'short' => Number::sum(array_column($parts, 'short')), 'between' => $given,
        ], $parts, $limits);
    }
}
