<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Ai\Executives\TaxOnProfit;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\CreditsApplied;
use App\Domain\Legal\Tax\ProfitTaxPlaces;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * The tax on profit as the tax page shows it: the figures of the report of that name.
 *
 * It starts from the profit of one set of books, so an entity with several has one in each and none
 * here. It costs what the report costs, because the profit can be read back out of it.
 */
final readonly class ProfitTaxStated implements TaxOnProfit
{
    public function __construct(
        private RuleWorkings $workings,
        private ReadableBooks $books,
        private CreditsApplied $credits,
        private CorporateTaxComputation $onProfit,
    ) {}

    /**
     * @param  array<string, mixed>  $row  what the tax page says of the rules, with no figure
     * @return array<string, mixed>
     */
    public function fill(array $row, LegalEntity $entity, string $from, string $to, User $reader): array
    {
        $verified = EntityBooks::verifiedCompanies($entity);

        if (count($verified) > 1) {
            return self::saying($row, EntityBooks::whyKeptApart($verified, EntityBooks::CHOOSE_ONE) ?? Metric::unavailable(
                Unavailable::RULES_DO_NOT_SETTLE_IT,
                'This entity keeps several sets of books, and the tax on profit is worked out from the profit of each. Open the report for one of them.',
                [],
                'لهذا الكيان أكثر من مجموعة دفاتر، وتُحتسب الضريبة على الأرباح من ربح كل منها. افتح التقرير لإحداها.',
            ));
        }

        $missing = ReportCatalogue::get(CorporateTaxComputation::KIND)->whatIsMissing($reader);

        if ($missing !== null) {
            return self::saying($row, TaxDisclosure::withheld($missing, $reader));
        }

        $book = $this->books->chosen($entity, $verified[0] ?? null);

        return match (true) {
            $book === null => $row,
            // Not on Odoo, and no entry of its own was ever brought in: there is no profit to begin from.
            $book instanceof LegalEntity && ! OwnBooks::areKept($book) => self::saying($row, EntityBooks::whyThereAreNone()),
            default => $this->worked($row, $entity, $book, $from, $to),
        };
    }

    public function charged(LegalEntity $entity, string $from, string $to, User $reader): array
    {
        $stated = $this->fill([], $entity, $from, $to, $reader);

        return [$stated['estimated'] ?? Metric::unavailable(
            Unavailable::DATA_NOT_AVAILABLE,
            'No set of books is confirmed as belonging to this entity.',
            [],
            'لم تُؤكَّد أي دفاتر على أنها لهذا الكيان.',
        ), $stated['rule_version_ids'] ?? []];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function worked(array $row, LegalEntity $entity, Company|LegalEntity $book, string $from, string $to): array
    {
        $working = $this->workings->of(CorporateTaxComputation::KIND, $book, $from, $to);
        $places = ProfitTaxPlaces::of($entity, $to);

        if ($working->refused !== null || $places->taxing === []) {
            return self::saying($row, $working->figure(CorporateTaxComputation::CHARGE));
        }

        $figure = static fn (Jurisdiction $place, string $name): Metric => $working->figure((string) CorporateTaxComputation::keyIn($places, $place, $name));
        // The entity's own country comes first. A state in it charges a tax of its own, and the two
        // are owed to two authorities.
        $own = $places->taxing[0];
        $charge = $figure($own, CorporateTaxComputation::CHARGE);

        return [
            ...$row,
            'base' => $figure($own, CorporateTaxComputation::TAXABLE_PROFIT),
            'estimated' => $charge,
            'rule_version_ids' => $working->ruleVersionIds(),
            'credits' => $this->credits->against(
                $entity, TaxType::CORPORATE_INCOME, $from, $to, $charge, $working->currency, new TaxDisclosure(recorded: true, modelled: true),
                (int) $own->id, array_slice($places->ids(), 1), $this->onProfit->abroad($working, $places, $own, $entity, $book),
            ),
            'places' => array_map(static fn (Jurisdiction $place): array => [
                'jurisdiction' => ['id' => (int) $place->id, 'name' => (string) $place->name, 'name_ar' => $place->name_ar],
                'base' => $figure($place, CorporateTaxComputation::TAXABLE_PROFIT),
                'estimated' => $figure($place, CorporateTaxComputation::CHARGE),
                'after_credits' => $figure($place, CorporateTaxComputation::DUE),
            ], $places->taxing),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function saying(array $row, Metric $why): array
    {
        return [...$row, 'base' => $why, 'estimated' => $why];
    }
}
