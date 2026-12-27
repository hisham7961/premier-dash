<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Views\Blocks\Beside;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Unit as OfAPage;
use App\Domain\Intelligence\WhatIf\Models\ModelLine;
use App\Domain\Intelligence\WhatIf\Models\Number;
use App\Domain\Intelligence\WhatIf\Models\ScenarioModel;
use App\Domain\Intelligence\WhatIf\Models\Tried;
use App\Domain\Intelligence\WhatIf\Models\Unit;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Domain\Support\Figures as InWords;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Lang;

/**
 * A scenario as every client reads it: the cases beside each other, what speaks against it, what moves it and what it rests
 * on. It reads what is kept of one, so one just tried and one kept a year ago are read in the same way.
 */
final readonly class Page
{
    /** Limits whose numbers are all amounts. */
    private const array OF_MONEY = ['cash_short', 'restricted_is_left_out', 'between_needs_review', 'between_does_not_fit', 'below_break_even_price', 'more_than_cash', 'each_leaves_nothing', 'beyond_what_was_seen'];

    /**
     * @param  array<string, mixed>  $assumed  of `Tried`: the middle case and what a person said of the outer ones
     * @param  array<string, mixed>  $result  of `Kept::result()`
     * @param  array<string, mixed>  $ground  of `GroundTold::toKept()`, with `advice` where there is one
     */
    public function __construct(private ScenarioModel $model, private string $currency, private array $assumed, private array $result, private array $ground) {}

    /** @return list<Block> */
    public function blocks(): array
    {
        return array_values(array_filter([
            $this->cases(), $this->against(), $this->ofTheParts(), $this->advice(), ...$this->moves(), ...$this->assumed(), $this->twice(),
            ($this->ground['notes'] ?? []) === [] ? null : new Sentences('to_know', self::word('blocks.to_know'), array_map(static fn (Said $one): array => ['said' => $one, 'tone' => null, 'link' => null], [...Said::allFromKept($this->ground['notes']), self::word('nothing_changes')])),
        ]));
    }

    /** @param  array<string, string|int|array{en: string, ar: string}|Said>  $with */
    public static function word(string $key, array $with = []): Said
    {
        return Said::of('enterprise_whatif.'.$key, $with);
    }

    /** One line of the cases, for a comparison with other scenarios. */
    public function line(string $case, ModelLine $line): Metric
    {
        return $this->figure($this->result['cases'][$case]['lines'][$line->key], $line->unit);
    }

    private function cases(): Beside
    {
        return new Beside('cases', self::word('blocks.cases'), array_map(static fn (string $case): array => ['key' => $case, 'title' => self::word('cases.'.$case), 'link' => null], Tried::CASES), array_map(fn (ModelLine $line): array => [
            'key' => $line->key, 'title' => $this->called($line->key), 'better' => null,
            'values' => array_combine(Tried::CASES, array_map(fn (string $case): Metric => $this->line($case, $line), Tried::CASES)),
        ], $this->model->lines()), self::word('blocks.cases_say'));
    }

    private function ofTheParts(): ?Table
    {
        $parts = $this->result['cases']['middle']['parts'];

        if ($parts === []) {
            return null;
        }

        $lines = $this->model->linesOfAPart();

        return new Table('of_the_parts', self::word('blocks.of_the_parts'), [
            new Column('part', self::word('parts.'.$this->model->key()), Column::WORDS, true),
            ...array_map(fn (ModelLine $one, int $at): Column => new Column($one->key, self::word('of_a_part.'.$this->model->key().'.'.$one->key), Column::FIGURE, $at < 2), $lines, array_keys($lines)),
        ], array_map(fn (int|string $key, array $its): array => ['key' => (string) $key, 'link' => null, 'tone' => null, 'cells' => [
            'part' => $this->part((string) $key), ...array_combine(array_column($lines, 'key'), array_map(fn (ModelLine $one): Metric => $this->figure($its[$one->key], $one->unit), $lines)),
        ]], array_keys($parts), $parts));
    }

    /** What speaks against it, with the outer case in which it does where that is not so in the middle one. */
    private function against(): ?Sentences
    {
        $found = [];

        foreach (['middle', 'careful', 'hopeful'] as $case) {
            foreach ($this->result['cases'][$case]['limits'] as $one) {
                $key = $one['key'].'|'.$one['part'];

                if (isset($found[$key])) {
                    continue;
                }

                $said = self::word('limits.'.$this->model->key().'.'.$one['key'], [...array_map(fn (array $number): string => $this->inWords($number['value'], in_array($one['key'], self::OF_MONEY, true)), $one['with']), ...($one['part'] === null ? [] : ['part' => $this->part($one['part'])])]);
                $found[$key] = ['said' => $case === 'middle' ? $said : self::word('limits.in_the_'.$case.'_case', ['what' => $said]), 'tone' => $one['tone'], 'link' => null];
            }
        }

        return $found === [] ? null : new Sentences('against', self::word('blocks.against'), array_values($found));
    }

    /** @return list<Table> */
    private function moves(): array
    {
        $line = array_find($this->model->lines(), fn (ModelLine $one): bool => $one->key === $this->result['by']);
        $of = $this->result['sensitivity'];

        return $of === [] ? [] : [new Table('moves', self::word('blocks.moves'), [
            new Column('lever', self::word('columns.lever'), Column::WORDS, true), ...$this->hasParts($of) ? [new Column('part', self::word('columns.part'))] : [], new Column('less', self::word('columns.less'), Column::FIGURE, true),
            new Column('more', self::word('columns.more'), Column::FIGURE, true), new Column('moves', self::word('columns.moves'), Column::FIGURE),
        ], array_map(fn (array $one): array => ['key' => $one['lever'].'-'.$one['part'], 'link' => null, 'tone' => null, 'cells' => array_filter([
            'lever' => $this->lever($one['lever']), 'part' => $one['part'] === null ? null : $this->part($one['part']),
            ...array_map(fn (string $its): Metric => $this->figure(['value' => $one[$its], 'lacks' => null], $line->unit), ['less' => 'less', 'more' => 'more', 'moves' => 'moves']),
        ])], $of), says: self::word('blocks.moves_say', ['line' => $this->called($line->key)]))];
    }

    /** Every value it rests on: the whole first, then each part. @return list<Table> */
    private function assumed(): array
    {
        [$rows, $outer] = [[], []];

        foreach ($this->result['differs'] as $one) {
            $outer[$one['lever'].'|'.$one['part']] = $one;
        }

        $of = [[null, $this->model->levers(), $this->assumed['middle']['whole']], ...array_map(fn (int|string $key, array $part): array => [(string) $key, $this->model->leversOfAPart(), $part['values']], array_keys($this->assumed['middle']['parts']), $this->assumed['middle']['parts'])];

        foreach ($of as [$part, $levers, $values]) {
            foreach ($levers as $lever) {
                $its = $values[$lever->key] ?? ['value' => null, 'by' => 'usual', 'was' => null];
                $present = $part === null ? ($this->ground['whole'][$lever->key] ?? null) : ($this->ground['parts'][$part]['values'][$lever->key] ?? null);
                $stands = match (true) {
                    $its['value'] === null => ($present['state'] ?? null) === Present::WITHHELD ? 'withheld' : 'missing',
                    $its['by'] === 'read' => $present['state'] ?? 'read',
                    default => $its['by'],
                };

                // One nobody touched, nobody knows and nobody has to know says nothing.
                if (($its['by'] === 'usual' && $its['value'] !== null && Number::of($its['value'])->value?->isZero() === true) || ($its['value'] === null && ! $lever->isNeeded && $stands === 'missing')) {
                    continue;
                }

                $case = $outer[$lever->key.'|'.$part] ?? null;
                $figure = fn (?string $value): Metric => $this->figure(['value' => $value, 'lacks' => $lever->key], $lever->unit, $stands === 'read');
                $rows[] = ['key' => ($part ?? 'whole').'-'.$lever->key, 'link' => null, 'tone' => null, 'cells' => array_filter([
                    'lever' => $this->lever($lever->key), 'part' => $part === null ? null : $this->part($part), 'middle' => $figure($its['value']),
                    'careful' => $case === null ? null : $figure($case['careful']), 'hopeful' => $case === null ? null : $figure($case['hopeful']),
                    'now' => $its['by'] === 'said' && $its['was'] !== null ? $figure($its['was']) : null,
                    'stands' => Column::state(self::word('stands.'.$stands), in_array($stands, ['missing', 'withheld'], true) ? 'watch' : null),
                ], static fn (mixed $cell): bool => $cell !== null)];
            }
        }

        return $rows === [] ? [] : [new Table('assumed', self::word('blocks.assumed'), [
            new Column('lever', self::word('columns.lever'), Column::WORDS, true), ...array_any($rows, static fn (array $one): bool => isset($one['cells']['part'])) ? [new Column('part', self::word('columns.part'))] : [],
            new Column('middle', self::word('columns.middle'), Column::FIGURE, true), new Column('now', self::word('columns.now'), Column::FIGURE), new Column('careful', self::word('columns.careful'), Column::FIGURE), new Column('hopeful', self::word('columns.hopeful'), Column::FIGURE), new Column('stands', self::word('columns.stands'), Column::STATE, true),
        ], $rows)];
    }

    private function twice(): ?Sentences
    {
        $told = $this->ground['twice'] ?? [];
        $units = [];

        foreach ([...$this->model->leversOfAPart(), ...$this->model->linesOfAPart()] as $one) {
            $units[$one->key] ??= $one->unit;
        }

        return $told === [] ? null : new Sentences('twice', self::word('blocks.twice'), array_map(fn (array $one): array => ['said' => self::word('twice.'.($one['says'] ?? 'says'), [
            ...(isset($one['taken']) ? ['taken' => $this->inWords($one['taken'], true)] : []), 'who' => self::word('questions.'.$one['counted']), 'other' => self::word('questions.'.$one['other']), 'what' => self::word(($one['lever'] === 'sales' ? 'of_a_part.' : 'levers.').$this->model->key().'.'.$one['lever']),
            'value' => $this->inWords($one['value'], $units[$one['lever']] === Unit::MONEY), 'said' => $this->inWords($one['said'], $units[$one['lever']] === Unit::MONEY),
        ]), 'tone' => $one['agrees'] ? null : 'watch', 'link' => null], $told));
    }

    /** @return ?Block where another amount would bring most, as the facts of that day told it */
    private function advice(): ?Block
    {
        $advice = $this->ground['advice'] ?? null;

        return $advice === null ? null : self::advised($advice, $this->currency);
    }

    /** @param  array<string, mixed>  $advice  of `Advice::of()` */
    public static function advised(array $advice, string $currency): Block
    {
        if ($advice['why'] !== null) {
            return new Sentences('advice', self::word('blocks.advice'), [['said' => self::word('advice.'.$advice['why']), 'tone' => null, 'link' => null]]);
        }

        $money = static fn (?string $value): Metric => $value === null
            ? Metric::missing(Unavailable::WORKED_OUT_FROM_AN_UNKNOWN, (string) __('enterprise_whatif.advice.nothing_learned', locale: 'en'), (string) __('enterprise_whatif.advice.nothing_learned', locale: 'ar'))
            : self::estimated(Money::of(Number::of($value)->told(CurrencyPrecision::for($currency)) ?? '0', $currency));

        return new Table('advice', self::word('blocks.advice'), [
            new Column('channel', self::word('columns.channel'), Column::WORDS, true), new Column('advice', self::word('columns.advice'), Column::STATE, true), new Column('now', self::word('columns.now_a_week'), Column::FIGURE), new Column('to', self::word('columns.to_a_week'), Column::FIGURE, true),
            new Column('brings_now', self::word('columns.brings_now'), Column::FIGURE), new Column('brings_then', self::word('columns.brings_then'), Column::FIGURE), new Column('held', self::word('blocks.to_know')),
        ], array_map(static fn (array $one): array => ['key' => (string) $one['key'], 'link' => null, 'tone' => null, 'cells' => array_filter([
            'channel' => $one['name'], 'advice' => Column::state(self::word('advice.'.$one['state'])), 'now' => $money($one['now']),
            'to' => $one['state'] === 'not_known' ? $money(null) : ($one['least'] === $one['most'] ? $money($one['to']) : Metric::range($money($one['least'])->money(), $money($one['most'])->money(), (string) __('enterprise_whatif.estimated', locale: 'en'), basisAr: (string) __('enterprise_whatif.estimated', locale: 'ar'))),
            'brings_now' => $money($one['brings_now']), 'brings_then' => $money($one['brings_then']), 'held' => $one['held_by'] === null ? null : self::word('advice.held_by_'.$one['held_by'], ['part' => ['en' => $one['name'], 'ar' => $one['name']]]),
        ])], $advice['channels']), says: self::word('advice.in_all', [
            'more' => self::word('advice.brings_more', ['least' => (string) InWords::money($advice['more_least'], $currency), 'most' => (string) InWords::money($advice['more_most'], $currency)]),
            'why' => self::word('advice.'.($advice['stopped_by'][0] ?? 'sum_given_out')), 'says' => self::word('advice.says'),
        ]));
    }

    /** @param  array{value: ?string, lacks: ?string}  $told */
    public function figure(array $told, string $unit, bool $isRead = false): Metric
    {
        if ($told['value'] === null) {
            $lever = $told['lacks'] !== null && ! Lang::has('enterprise_whatif.lacks.'.$told['lacks'], 'en') ? $this->lever($told['lacks']) : null;
            $said = $lever === null ? self::word('lacks.'.($told['lacks'] ?? 'no_parts')) : self::word('lacks.lever', ['what' => $lever]);

            return Metric::missing(Unavailable::WORKED_OUT_FROM_AN_UNKNOWN, $said->in('en'), $said->in('ar'));
        }

        $its = Number::of($told['value']);
        $places = match ($unit) {
            Unit::MONEY => CurrencyPrecision::for($this->currency), Unit::NUMBER => $its->isBelow(10) && $its->isAbove(-10) ? 2 : 1, default => Unit::places($unit, 2),
        };
        $value = BigDecimal::of((string) $its->told($places));

        return match ($unit) {
            Unit::MONEY => $isRead ? Metric::ok(Money::of($value, $this->currency)) : self::estimated(Money::of($value, $this->currency)),
            Unit::PERCENT, Unit::CHANGE => OfAPage::on($isRead ? Metric::ok($value) : self::estimated($value), OfAPage::PERCENT),
            Unit::TIMES => OfAPage::on($isRead ? Metric::ok($value) : self::estimated($value), OfAPage::TIMES), Unit::DAYS => OfAPage::on($isRead ? Metric::ok($value) : self::estimated($value), OfAPage::DAYS),
            default => $isRead ? Metric::ok(self::short($value)) : self::estimated(self::short($value)),
        };
    }

    public static function estimated(Money|BigDecimal $value): Metric
    {
        return Metric::estimated($value, (string) __('enterprise_whatif.estimated', locale: 'en'), basisAr: (string) __('enterprise_whatif.estimated', locale: 'ar'));
    }

    /** A number in a sentence, an amount with its currency. */
    private function inWords(?string $value, bool $isMoney): string
    {
        if ($value === null) {
            return '?';
        }

        return $isMoney ? (string) InWords::money($value, $this->currency) : InWords::group((string) self::short(BigDecimal::of((string) Number::of($value)->told(4))));
    }

    /** Without the noughts at its end, and never as 1E+3. */
    private static function short(BigDecimal $value): BigDecimal
    {
        $short = $value->strippedOfTrailingZeros();

        return $short->getScale() < 0 ? $short->toScale(0) : $short;
    }

    private function called(string $line): Said
    {
        return self::word('lines.'.$this->model->key().'.'.$line);
    }

    private function lever(string $lever): Said
    {
        return self::word('levers.'.$this->model->key().'.'.$lever);
    }

    /** @return array{en: string, ar: string} the name of a part, as a word of its own in a sentence */
    private function part(string $key): string|array
    {
        $name = (string) ($this->assumed['middle']['parts'][$key]['name'] ?? $key);

        return ['en' => $name, 'ar' => $name];
    }

    /** @param  list<array<string, mixed>>  $of */
    private function hasParts(array $of): bool
    {
        return array_any($of, static fn (array $one): bool => $one['part'] !== null);
    }
}
