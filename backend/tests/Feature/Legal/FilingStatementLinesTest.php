<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Filings\FilingChecks;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Models\LegalTaxonomy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * Single lines of the balance sheet, the profit and loss and the cash flow on an authority's form, and
 * the same lines a year earlier.
 *
 * A return that states another figure than the statement does is a false statement to a government, so
 * each is held against the statement engine's own line. The form and the taxonomy are invented.
 */
final class FilingStatementLinesTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAFilingDesk();
        // A year ago, the money there was before November, and part of what customers owed being paid.
        $this->journalEntry($this->company, '2025-11-10', [['1100', '250.000', '0'], ['4000', '0', '250.000']], 'sale');
        $this->journalEntry($this->company, '2026-10-02', [['1010', '80.000', '0'], ['3000', '0', '80.000']], 'bank');
        $this->journalEntry($this->company, '2026-11-25', [['1010', '600.000', '0'], ['1100', '0', '600.000']], 'bank');
    }

    #[Test]
    public function a_form_takes_a_line_of_a_statement_as_the_statement_gives_it(): void
    {
        $lines = $this->linesOf($this->onALinesForm());

        self::assertSame(
            ['L1' => '595.000', 'L2' => '250.000', 'L3' => '900.000', 'L4' => '250.000', 'L5' => '80.000', 'L6' => null, 'D1' => null],
            array_map(static fn (array $line): ?string => $line['value'], $lines),
        );
        // Each is the statement's own line, and not a second working of it.
        $statements = app(FinancialStatements::class);
        $drawn = fn (string $kind, string $year): ?string => $statements->of($kind, $this->company, $year.'-11-01', $year.'-11-30')
            ->line(['balance_sheet' => 'type:asset_receivable', 'cash_flow_statement' => 'opening'][$kind])?->amount('amount')?->toScale(3)->__toString();
        self::assertSame([$drawn('balance_sheet', '2026'), $drawn('balance_sheet', '2025'), $drawn('cash_flow_statement', '2026')], [$lines['L1']['value'], $lines['L2']['value'], $lines['L5']['value']]);

        // Which days it is of is said wherever they are not the filing's own.
        self::assertSame(
            ['L1' => null, 'L2' => '30 November 2025', 'L3' => null, 'L4' => 'November 2025', 'L5' => '31 October 2026'],
            array_slice(array_map(static fn (array $line): ?string => $line['days'], $lines), 0, 5),
        );
        // There is no equipment in these books. That is not the same as equipment worth nought.
        self::assertSame(['unavailable', 'The statement for these days has no such line.'], [$lines['L6']['state'], $lines['L6']['why']]);
    }

    #[Test]
    public function each_line_is_reported_for_its_own_days_and_one_without_a_figure_is_left_out_and_named(): void
    {
        $filing = $this->onALinesForm();
        $taxonomy = $this->describedTaxonomy();
        $refused = fn (string $figure, string $concept, array $with = []): array => $this->mapped($taxonomy, $figure, $concept, $with)->assertUnprocessable()->json('problems');

        // What stands on one day has no name for a whole month, nor the other way round.
        self::assertSame(['concept_for_a_period:NetTax'], $refused('balance_sheet.type:asset_receivable', 'NetTax'));
        self::assertSame(['concept_for_a_day:TaxOwed'], $refused('profit_and_loss.type:income', 'TaxOwed'));
        // An amount somebody types is an amount, and words are not.
        self::assertSame(['concept_of_another_kind:TaxNumber'], $refused('answer.D1', 'TaxNumber', ['decimals' => null]));
        self::assertSame(['concept_of_another_kind:InputTax'], $refused('answer.C1', 'InputTax'));

        foreach ([
            'balance_sheet.type:asset_receivable' => 'TaxOwed', 'balance_sheet.type:asset_receivable@year_before' => 'TaxOwed', 'cash_flow_statement.opening' => 'TaxOwed',
            'profit_and_loss.type:income' => 'OutputTax', 'profit_and_loss.type:income@year_before' => 'OutputTax', 'answer.D1' => 'InputTax',
        ] as $figure => $concept) {
            $this->mapped($taxonomy, $figure, $concept)->assertOk();
        }

        $this->callAs($this->owner, 'POST', '/api/v1/legal/taxonomies/'.$taxonomy.'/approval')->assertCreated();
        $this->decideWaiting(LegalTaxonomy::class, $taxonomy);
        $this->callAs($this->owner, 'PUT', self::FILINGS.'/'.$filing.'/answers', ['answers' => ['D1' => '12.500']])->assertOk();

        $validation = $this->made($filing, 'xbrl', $taxonomy)->assertCreated()->json('data.documents.0.validation');
        self::assertSame([FilingChecks::NOT_VALIDATED, [], ['L6']], [$validation['outcome'], $validation['findings'], array_column($validation['left_out'], 'key')]);

        $document = new \DOMDocument;
        $document->loadXML($this->bytesOf($this->lastDocumentOf($filing)));
        $path = new \DOMXPath($document);
        $path->registerNamespace('xbrli', 'http://www.xbrl.org/2003/instance');
        $said = [];

        foreach ($path->query('//xbrli:xbrl/*[@contextRef]') ?: [] as $fact) {
            /** @var \DOMElement $fact */
            $said[$fact->localName.' '.trim((string) $path->query('//xbrli:context[@id="'.$fact->getAttribute('contextRef').'"]/xbrli:period')->item(0)?->textContent)] = $fact->textContent;
        }

        self::assertSame([
            'TaxOwed 2026-11-30' => '595.000', 'TaxOwed 2025-11-30' => '250.000', 'OutputTax 2026-11-012026-11-30' => '900.000',
            'OutputTax 2025-11-012025-11-30' => '250.000', 'TaxOwed 2026-10-31' => '80.000', 'InputTax 2026-11-012026-11-30' => '12.500',
        ], $said);
        self::assertStringContainsString('This file does not report "Equipment"', $document->saveXML());
    }

    /** A filing on a form that asks for five lines the books have, one they do not, and one amount somebody types. */
    private function onALinesForm(): int
    {
        $field = static fn (string $key, ?string $from, string $label = 'Line', bool $required = true): array => [
            'key' => $key, 'label' => $label, 'label_ar' => 'سطر '.$key, 'type' => 'money', 'source' => $from === null ? 'answer' : 'figure', 'from' => $from, 'required' => $required,
        ];

        return (int) $this->opening(['form_definition_id' => $this->adoptedForm([
            $field('L1', 'balance_sheet.type:asset_receivable'), $field('L2', 'balance_sheet.type:asset_receivable@year_before'),
            $field('L3', 'profit_and_loss.type:income'), $field('L4', 'profit_and_loss.type:income@year_before'),
            $field('L5', 'cash_flow_statement.opening'), $field('L6', 'balance_sheet.type:asset_fixed', 'Equipment', required: false),
            $field('D1', null),
        ])])->assertCreated()->json('data.id');
    }

    /** @return array<string, array<string, mixed>> */
    private function linesOf(int $filing): array
    {
        return array_column($this->filingSeenBy($this->owner, $filing)['lines'], null, 'key');
    }
}
