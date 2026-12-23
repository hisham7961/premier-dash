<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Filings\FilingContent;
use App\Domain\Legal\Filings\FilingLine;
use App\Domain\Legal\Filings\FormField;
use App\Domain\Legal\Filings\LayoutRules;
use App\Domain\Reporting\Files\LaidOut;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Providers\Legal\LaidOutFilings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\DecidesWithoutADatabase;
use Tests\TestCase;

/**
 * What a filing says, in the places an authority's own layout gives it, digit by digit.
 *
 * An amount in the wrong columns is another amount to whoever reads the file. So is one that was cut,
 * rounded without anybody saying so, or written as nought because nobody knew it. The layouts and the
 * figures are invented.
 */
final class LayoutFillTest extends TestCase
{
    use DecidesWithoutADatabase;

    /** @return iterable<string, array{0: ?string, 1: array<string, mixed>, 2: string}> an amount, its place, and what stands there */
    public static function amounts(): iterable
    {
        $filled = ['align' => 'right', 'filling' => '0'];

        yield 'without a mark, filled with noughts' => ['45.000', ['width' => 8, 'decimals' => 2, 'mark' => 'none', ...$filled], '00004500'];
        yield 'as many decimals as it has' => ['45.000', ['width' => 8, 'align' => 'right'], '  45.000'];
        yield 'a minus before the noughts and not among them' => ['-6.500', ['width' => 10, 'decimals' => 3, ...$filled], '-00006.500'];
        yield 'a letter for the minus, after the digits' => ['-6.500', ['width' => 8, 'decimals' => 2, 'mark' => 'comma', 'sign' => 'after', 'plus' => 'C', 'minus' => 'D', 'align' => 'right'], '   6,50D'];
        yield 'rounded where the layout says how' => ['-0.005', ['width' => 6, 'decimals' => 2, 'rounding' => 'half_up', ...$filled], '-00.01'];
        yield 'brought to fewer places without rounding' => ['12.349', ['width' => 6, 'decimals' => 2, 'rounding' => 'down', 'align' => 'right'], ' 12.34'];
        // Noughts would say that the amount is nought.
        yield 'nothing is there' => [null, ['width' => 6, 'without' => 'blank', ...$filled], '      '];
        yield 'nought, and known to be' => ['0.000', ['width' => 6, 'decimals' => 2, 'without' => 'blank', ...$filled], '000.00'];
    }

    /** @param  array<string, mixed>  $place */
    #[Test]
    #[DataProvider('amounts')]
    public function an_amount_stands_where_and_how_the_layout_says(?string $amount, array $place, string $written): void
    {
        [$file, $problems] = self::laidOut([['key' => 'amount', 'name' => 'Amount', 'source' => 'field', 'from' => 'B1', 'record' => 'one', 'position' => 1, ...$place]], ['B1' => $amount]);

        self::assertSame([], $problems);
        self::assertSame([$written], $file->lines);
    }

    /** @return iterable<string, array{0: string, 1: ?string, 2: array<string, mixed>, 3: string}> */
    public static function stopped(): iterable
    {
        yield 'it would have to be rounded' => ['B1', '12.345', ['width' => 9, 'decimals' => 2], 'layout_would_round:Amount'];
        yield 'it does not fit' => ['B1', '12345.00', ['width' => 6, 'decimals' => 2, 'mark' => 'none'], 'layout_has_no_room:Amount'];
        yield 'the place takes no minus' => ['B1', '-1.00', ['width' => 6, 'sign' => 'none'], 'layout_takes_no_minus:Amount'];
        yield 'nobody knows it' => ['B1', null, ['width' => 6], 'layout_needs:Amount'];
        yield 'the file has no such letter' => ['C1', 'محاسب', ['width' => 9], 'layout_lacks_a_character:Amount'];
        yield 'words that may not be cut' => ['C1', 'Fixture Accountant', ['width' => 9], 'layout_has_no_room:Amount'];
    }

    /** @param  array<string, mixed>  $place */
    #[Test]
    #[DataProvider('stopped')]
    public function what_does_not_fit_stops_the_file_and_is_named_by_its_place(string $field, ?string $value, array $place, string $problem): void
    {
        [, $problems] = self::laidOut([['key' => 'amount', 'name' => 'Amount', 'source' => 'field', 'from' => $field, 'record' => 'one', 'position' => 1, ...$place]], [$field => $value]);

        self::assertSame([$problem], $problems);
    }

    /** The sign beside an amount is that of what is written, and an amount can be rounded to nought. */
    #[Test]
    public function a_sign_of_its_own_speaks_of_the_amount_beside_it(): void
    {
        $places = [
            ['key' => 'amount', 'name' => 'Amount', 'source' => 'field', 'from' => 'B1', 'record' => 'one', 'position' => 1, 'width' => 5, 'decimals' => 2, 'rounding' => 'half_up', 'sign' => 'apart'],
            ['key' => 'sign', 'name' => 'Sign', 'source' => 'sign', 'from' => 'B1', 'record' => 'one', 'position' => 6, 'width' => 1, 'plus' => '+', 'minus' => '-'],
        ];

        foreach (['-1.25' => '1.25 -', '-0.004' => '0.00 +'] as $amount => $line) {
            self::assertSame([$line], self::laidOut($places, ['B1' => $amount])[0]->lines);
        }
    }

    /** One row for each amount, and none for the one nobody knows: it is named beside the file. */
    #[Test]
    public function what_is_repeated_is_repeated_for_what_is_there(): void
    {
        [$file, $problems, $leftOut] = LaidOutFilings::of(self::layout(LegalFormLayout::SHEET, ['file' => 'csv', 'each' => ['money']], [
            ['key' => 'code', 'name' => 'Code', 'source' => 'each_key'],
            ['key' => 'value', 'name' => 'Amount', 'source' => 'each_value', 'decimals' => 2],
        ]), self::content(['B1' => '45.000', 'B2' => null, 'C1' => 'Fixture Accountant']), static fn (): ?string => null);

        self::assertSame([], $problems);
        self::assertSame([['Code', 'Amount'], ['B1', '45.00']], $file->rows);
        self::assertSame(['B2' => 'Nobody knows it.', 'C1' => 'The authority\'s layout has no place for it.'], array_column($leftOut, 'why', 'key'));
    }

    /** A spreadsheet that opens the file must not work anything out. */
    #[Test]
    public function a_text_that_would_be_a_formula_stops_a_sheet(): void
    {
        $layout = self::layout(LegalFormLayout::SHEET, ['file' => 'csv'], [['key' => 'who', 'name' => 'Declared by', 'source' => 'field', 'from' => 'C1']]);

        self::assertSame(['layout_would_be_a_formula:Declared by'], LaidOutFilings::of($layout, self::content(['C1' => '=1+1']), static fn (): ?string => null)[1]);
    }

    /** Two places over each other, one past the end of the record, and an amount nobody could read. */
    #[Test]
    public function a_layout_that_would_put_one_figure_over_another_is_refused(): void
    {
        $place = static fn (string $key, int $from, int $width, array $with = []): array => ['key' => $key, 'name' => $key, 'source' => 'field', 'from' => 'B1', 'record' => 'one', 'position' => $from, 'width' => $width, ...$with];

        self::assertSame(
            ['place_overlaps:second', 'place_past_the_end:third', 'place_decimals_not_stated:fourth'],
            LayoutRules::of(self::layout(LegalFormLayout::FIXED, ['records' => [['key' => 'one', 'name' => 'One', 'type' => '', 'length' => 20]]], [
                $place('first', 1, 8), $place('second', 8, 4), $place('third', 18, 5), $place('fourth', 13, 5, ['mark' => 'none']),
            ]))->problems(),
        );
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: bool}> what fills a place with a number in it, and whether that is refused */
    public static function fillings(): iterable
    {
        yield 'noughts after it' => [['filling' => '0'], true];
        yield 'noughts before it' => [['filling' => '0', 'align' => 'right'], false];
        yield 'another digit before it' => [['filling' => '1', 'align' => 'right'], true];
        yield 'a minus before it' => [['filling' => '-', 'align' => 'right'], true];
        yield 'spaces after it' => [[], false];
        yield 'stars before it' => [['filling' => '*', 'align' => 'right'], false];
    }

    /** @param  array<string, mixed>  $how */
    #[Test]
    #[DataProvider('fillings')]
    public function what_fills_a_place_never_changes_the_number_in_it(array $how, bool $refused): void
    {
        $places = [['key' => 'amount', 'name' => 'Amount', 'source' => 'field', 'from' => 'B1', 'record' => 'one', 'position' => 1, 'width' => 12, ...$how]];
        $rules = LayoutRules::of(self::layout(LegalFormLayout::FIXED, ['records' => [['key' => 'one', 'name' => 'One', 'type' => '']]], $places));

        self::assertSame($refused ? ['place_filling_changes_the_number:amount'] : [], array_map(static fn (string $one): string => str_replace('Amount', 'amount', $one), $rules->problems()));
        // One approved before that was refused writes no file either.
        self::assertSame($refused ? ['layout_filling_changes_the_number:Amount'] : [], self::laidOut($places, ['B1' => '45.000'])[1]);
        // Where the number fills its place there is nothing to add.
        self::assertSame([], self::laidOut([[...$places[0], 'width' => 6]], ['B1' => '45.000'])[1]);
    }

    /** A name may be cut in a record that is written for each field. A number that stands in the same place may not. */
    #[Test]
    public function a_number_on_record_is_not_cut_where_it_is_repeated(): void
    {
        $line = static fn (string $key, string $from, string $value): FilingLine => new FilingLine(
            key: $key, label: $key, labelAr: $key, type: FormField::TEXT, state: FilingLine::FILLED, source: FormField::FACT, from: $from, required: false, value: $value, currency: null,
        );
        $layout = self::layout(LegalFormLayout::FIXED, ['characters' => 'ascii', 'records' => [['key' => 'one', 'name' => 'One', 'type' => '', 'each' => ['text']]]], [
            ['key' => 'value', 'name' => 'Value', 'source' => 'each_value', 'record' => 'one', 'position' => 1, 'width' => 12, 'cut' => true],
        ]);
        $written = static fn (FilingLine ...$lines): array => LaidOutFilings::of($layout, new FilingContent(kind: LegalFilingArtifact::FORM, lines: $lines, currency: 'XTS', ruleVersionIds: []), static fn (): ?string => null);

        [$file, $problems] = $written($line('A1', 'entity.name', 'An invented company'));
        self::assertSame([[], ['An invented ']], [$problems, $file->lines]);
        self::assertSame(['layout_has_no_room:Value'], $written($line('A2', 'entity.tax_identification_number', '100200300400500'))[1]);

        // Whoever approves the layout is told before any number is on record.
        $field = static fn (string $from): array => ['key' => 'A1', 'label' => 'A1', 'label_ar' => 'A1', 'type' => FormField::TEXT, 'source' => FormField::FACT, 'from' => $from, 'required' => false];
        $previewed = static function (string $from) use ($layout, $field): array {
            $layout->effective_from = '2026-01-01';
            $layout->setRelation('form', (new LegalFormDefinition)->forceFill(['fields' => [$field($from)]]));

            return LaidOutFilings::preview($layout, 'A layout with invented figures')[1];
        };
        self::assertSame(['layout_has_no_room:Value'], $previewed('entity.tax_identification_number'));
        self::assertSame([], $previewed('entity.name'));
    }

    /**
     * One record in plain letters, with these places in it.
     *
     * @param  list<array<string, mixed>>  $places
     * @param  array<string, ?string>  $values
     * @return array{0: LaidOut, 1: list<string>, 2: list<array<string, string>>}
     */
    private static function laidOut(array $places, array $values): array
    {
        $layout = self::layout(LegalFormLayout::FIXED, ['characters' => 'ascii', 'records' => [['key' => 'one', 'name' => 'One', 'type' => '']]], $places);

        return LaidOutFilings::of($layout, self::content($values), static fn (): ?string => null);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  list<array<string, mixed>>  $places
     */
    private static function layout(string $kind, array $settings, array $places): LegalFormLayout
    {
        $form = (new LegalFormDefinition)->forceFill(['fields' => array_map(
            static fn (FilingLine $line): array => ['key' => $line->key, 'label' => $line->label, 'label_ar' => $line->labelAr, 'type' => $line->type, 'source' => $line->source, 'from' => $line->from],
            self::content([])->lines,
        )]);

        return (new LegalFormLayout)->forceFill(['kind' => $kind, 'settings' => $settings, 'places' => $places])->setRelation('form', $form);
    }

    /** @param  array<string, ?string>  $values  what each field holds. One that is not named holds nothing */
    private static function content(array $values): FilingContent
    {
        $line = static fn (string $key, string $label, string $type, string $source): FilingLine => new FilingLine(
            key: $key, label: $label, labelAr: 'حقل', type: $type,
            state: isset($values[$key]) ? FilingLine::FILLED : FilingLine::UNAVAILABLE,
            source: $source, from: $source === FormField::FIGURE ? 'vat_return.net_tax' : null, required: false,
            value: $values[$key] ?? null, currency: $type === FormField::MONEY ? 'XTS' : null,
            why: 'Nobody knows it.', whyAr: 'لا أحد يعرفه.',
        );

        return new FilingContent(kind: LegalFilingArtifact::FORM, lines: [
            $line('B1', 'Tax on sales', FormField::MONEY, FormField::FIGURE),
            $line('B2', 'Tax on purchases', FormField::MONEY, FormField::FIGURE),
            $line('C1', 'Declared by', FormField::TEXT, FormField::ANSWER),
        ], currency: 'XTS', ruleVersionIds: []);
    }
}
