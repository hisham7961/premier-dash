<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Filings\FilingChecks;
use App\Domain\Legal\Filings\InstanceCheck;
use App\Domain\Legal\Filings\NoTaxonomyValidator;
use App\Domain\Legal\Filings\TaxonomyValidator;
use App\Models\LegalTaxonomy;
use App\Models\LegalTaxonomyFile;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\DecidesWithoutADatabase;
use Tests\Support\InventsATaxonomy;
use Tests\TestCase;

/**
 * A filing document read back beside the taxonomy it is written in, with one thing wrong at a time.
 *
 * What is wrong is told by the name of the field it is wrong with, because somebody has to put it
 * right. The taxonomy is invented: no authority's own is in this repository, so none of this says
 * that an authority would take the document.
 */
final class InstanceCheckTest extends TestCase
{
    use DecidesWithoutADatabase;
    use InventsATaxonomy;

    /** @return iterable<string, array{0: string, 1: list<string>}> what the document reports, and the rules it breaks */
    public static function reported(): iterable
    {
        $sound = self::amount('OutputTax', '45.000').self::amount('InputTax', '6.000').self::amount('NetTax', '39.000')
            .self::amount('TaxOwed', '39.000', 'last_day').self::text('TaxNumber', 'FIX-1');

        yield 'nothing is wrong with it' => [$sound, []];

        // Against the schema: a name, a period, a unit and a kind of value for every field.
        yield 'a name the taxonomy does not have' => [self::amount('OutputTaks', '45.000'), ['concept:OutputTaks']];
        yield 'a heading, which nothing is reported under' => [self::text('ReturnHeading', 'A heading'), ['concept:ReturnHeading']];
        yield 'a period the document does not describe' => [self::amount('OutputTax', '45.000', 'nowhere'), ['context:OutputTax']];
        yield 'one day, where a month is asked for' => [self::amount('OutputTax', '45.000', 'last_day'), ['period:OutputTax']];
        yield 'a month, where one day is asked for' => [self::amount('TaxOwed', '39.000'), ['period:TaxOwed']];
        yield 'an amount in no currency' => [self::amount('OutputTax', '45.000', unit: 'plain'), ['unit:OutputTax']];
        yield 'an amount that does not say how exact it is' => [self::amount('OutputTax', '45.000', decimals: null), ['decimals:OutputTax']];
        yield 'words where an amount goes' => [self::amount('OutputTax', 'forty-five'), ['value:OutputTax']];
        yield 'a text left empty' => [self::text('TaxNumber', ' '), ['value:TaxNumber']];
        yield 'two things wrong with one field' => [self::amount('OutputTax', 'forty-five', 'last_day'), ['period:OutputTax', 'value:OutputTax']];

        // Against its own rules: a figure is said once, and the net is the output less the input.
        yield 'one figure said twice with two values' => [self::amount('OutputTax', '45.000').self::amount('OutputTax', '46.000'), ['contradiction:OutputTax']];
        yield 'one figure said twice with one' => [self::amount('OutputTax', '45.000').self::amount('OutputTax', '45.000'), []];
        yield 'a net that is out by a fils' => [
            self::amount('OutputTax', '45.000').self::amount('InputTax', '6.000').self::amount('NetTax', '39.001'), ['calculation:NetTax'],
        ];
        // 39.001 said to two places is 39.00, which is what the parts come to.
        yield 'the same net, said to be exact to two places' => [
            self::amount('OutputTax', '45.000').self::amount('InputTax', '6.000').self::amount('NetTax', '39.001', decimals: '2'), [],
        ];
        yield 'a net with neither of its parts beside it' => [self::amount('NetTax', '39.001'), []];

        // The same facts in a page a person can read, where the sign stands beside the amount.
        yield 'more given back than taken, in a page' => [
            self::inPage('OutputTax', '6.000').self::inPage('InputTax', '45.000').self::inPage('NetTax', '39.000', '-'), [],
        ];
        yield 'the same without the sign' => [
            self::inPage('OutputTax', '6.000').self::inPage('InputTax', '45.000').self::inPage('NetTax', '39.000'), ['calculation:NetTax'],
        ];
        yield 'a name it does not have, in a page' => [self::inPage('NetTaks', '39.000'), ['concept:NetTaks']];
    }

    /** @param  list<string>  $broken */
    #[Test]
    #[DataProvider('reported')]
    public function every_fault_names_the_field_it_is_in(string $facts, array $broken): void
    {
        $isAPage = str_starts_with($facts, '<ix:');
        $findings = InstanceCheck::of($isAPage ? self::page($facts) : self::document($facts), self::taxonomy());

        self::assertSame($broken, array_column($findings, 'rule'));

        foreach ($findings as $finding) {
            $field = explode(':', $finding['rule'])[1];

            self::assertStringContainsString($field, $finding['message']);
            self::assertStringContainsString($field, $finding['message_ar']);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $finding['message_ar']);
        }
    }

    #[Test]
    public function a_document_that_is_not_one_of_this_taxonomy_is_told_what_it_is(): void
    {
        $rules = static fn (string $bytes): array => array_column(InstanceCheck::of($bytes, self::taxonomy()), 'rule');

        self::assertSame(['not_xml'], $rules('<xbrli:xbrl'));
        self::assertSame(['not_xml'], $rules('<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>'), 'a document that reads another file is not read');
        self::assertSame(['no_facts'], $rules(self::document('')));
        self::assertSame(
            ['schema_reference'],
            $rules(str_replace(self::ENTRY, 'http://another.example.invalid/return.xsd', self::document(self::amount('OutputTax', '45.000')))),
        );
    }

    #[Test]
    public function only_a_validator_makes_a_document_valid_and_anybody_can_find_it_wrong(): void
    {
        $sound = self::document(self::amount('OutputTax', '45.000'));
        $faulty = self::document(self::amount('OutputTax', 'forty-five'));
        $outcome = static fn (string $bytes, TaxonomyValidator $validator): string => FilingChecks::ofInstance($bytes, 'xbrl', self::taxonomy(), $validator)['outcome'];

        self::assertSame(FilingChecks::NOT_VALIDATED, $outcome($sound, new NoTaxonomyValidator), 'nothing found is not the same as valid');
        self::assertSame(FilingChecks::INVALID, $outcome($faulty, new NoTaxonomyValidator));
        self::assertSame(FilingChecks::VALID, $outcome($sound, self::validatorThatFinds([])));
        self::assertSame(FilingChecks::INVALID, $outcome($faulty, self::validatorThatFinds([])), 'what is found here is not outvoted');

        $said = FilingChecks::ofInstance($sound, 'xbrl', self::taxonomy(), self::validatorThatFinds(['rule' => 'FX-7:OutputTax', 'message' => 'x', 'message_ar' => 'س']));
        self::assertSame([FilingChecks::INVALID, 'Fixture validator', '7.2', ['FX-7:OutputTax']], [$said['outcome'], $said['validator'], $said['validator_version'], array_column($said['findings'], 'rule')]);
        self::assertNotContains($said['outcome'], FilingChecks::PASSED);
        self::assertNotContains(FilingChecks::NOT_VALIDATED, FilingChecks::PASSED);
    }

    private static function amount(string $name, string $value, string $period = 'month', string $unit = 'dinar', ?string $decimals = '3'): string
    {
        return "<fx:{$name} contextRef=\"{$period}\" unitRef=\"{$unit}\"".($decimals === null ? '' : " decimals=\"{$decimals}\"").">{$value}</fx:{$name}>";
    }

    private static function text(string $name, string $value): string
    {
        return "<fx:{$name} contextRef=\"month\">{$value}</fx:{$name}>";
    }

    private static function inPage(string $name, string $value, string $sign = ''): string
    {
        return "<ix:nonFraction name=\"fx:{$name}\" contextRef=\"month\" unitRef=\"dinar\" decimals=\"3\"".($sign === '' ? '' : " sign=\"{$sign}\"").">{$value}</ix:nonFraction>";
    }

    private static function document(string $facts): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><xbrli:xbrl '.self::names().'>'.self::pointsAndPeriods().$facts.'</xbrli:xbrl>';
    }

    private static function page(string $facts): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><html xmlns="http://www.w3.org/1999/xhtml" xmlns:ix="http://www.xbrl.org/2013/inlineXBRL" '.self::names().'>'
            .'<body><ix:header><ix:references>'.self::pointsAndPeriods().'</ix:references></ix:header><p>'.$facts.'</p></body></html>';
    }

    private static function names(): string
    {
        return 'xmlns:xbrli="http://www.xbrl.org/2003/instance" xmlns:link="http://www.xbrl.org/2003/linkbase" xmlns:xlink="http://www.w3.org/1999/xlink"'
            .' xmlns:iso4217="http://www.xbrl.org/2003/iso4217" xmlns:fx="'.self::NAMESPACE.'"';
    }

    /** The taxonomy it says it is in, a month, the last day of it, and two units: one of money and one of nothing. */
    private static function pointsAndPeriods(): string
    {
        $period = static fn (string $id, string $days): string => '<xbrli:context id="'.$id.'"><xbrli:entity><xbrli:identifier scheme="http://identifiers.example.invalid">FIX-1</xbrli:identifier></xbrli:entity>'
            .'<xbrli:period>'.$days.'</xbrli:period></xbrli:context>';

        return '<link:schemaRef xlink:type="simple" xlink:href="'.self::ENTRY.'"/>'
            .$period('month', '<xbrli:startDate>2026-11-01</xbrli:startDate><xbrli:endDate>2026-11-30</xbrli:endDate>')
            .$period('last_day', '<xbrli:instant>2026-11-30</xbrli:instant>')
            .'<xbrli:unit id="dinar"><xbrli:measure>iso4217:KWD</xbrli:measure></xbrli:unit>'
            .'<xbrli:unit id="plain"><xbrli:measure>xbrli:pure</xbrli:measure></xbrli:unit>';
    }

    /** The taxonomy the other filing tests describe, with its files handed over instead of looked up. */
    private static function taxonomy(): LegalTaxonomy
    {
        $taxonomy = new class extends LegalTaxonomy
        {
            /** @var Collection<int, LegalTaxonomyFile> */
            public Collection $published;

            public function files(): HasMany
            {
                return new class($this->published) extends HasMany
                {
                    /** @param  Collection<int, LegalTaxonomyFile>  $published */
                    public function __construct(private readonly Collection $published) {}

                    public function get($columns = ['*'])
                    {
                        return $this->published;
                    }
                };
            }
        };
        $taxonomy->published = new Collection([
            (new LegalTaxonomyFile)->forceFill(['path' => 'return.xsd', 'contents' => self::schema()]),
            (new LegalTaxonomyFile)->forceFill(['path' => 'return-cal.xml', 'contents' => self::sums()]),
        ]);

        return $taxonomy->forceFill(['entry_point' => self::ENTRY]);
    }

    /** @param  array{rule: string, message: string, message_ar: string}|array{}  $finding */
    private static function validatorThatFinds(array $finding): TaxonomyValidator
    {
        return new class($finding) implements TaxonomyValidator
        {
            /** @param  array<string, string>  $finding */
            public function __construct(private readonly array $finding) {}

            public function check(string $bytes, string $format, LegalTaxonomy $taxonomy): ?array
            {
                return ['validator' => 'Fixture validator', 'version' => '7.2', 'findings' => $this->finding === [] ? [] : [$this->finding]];
            }
        };
    }
}
