<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\DocumentsThere;
use App\Domain\Legal\Tax\RatesInForce;
use App\Domain\Legal\Tax\RegisteredPlace;
use App\Domain\Legal\Tax\SalesTaxByPlace;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\VatReturn;
use App\Domain\Legal\Tax\WithholdingReturn;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What an entity's registrations outside its own country come to, one place, one tax and one set of books
 * at a time.
 *
 * Each is worked out by the rules of its own place, in the currency of that place, from the documents
 * that fall under it. No two of them are added to each other, nor to the entity's own country.
 */
final readonly class TaxesAbroad
{
    /**
     * The figures of each working that are shown, and which half of them a reader has to be allowed: what
     * the books recorded, what a rule works out, or both at once.
     */
    private const FIGURES = [
        VatReturn::KIND => [
            VatReturn::OUTPUT_TAX => ['modelled', 'Tax worked out on what was sold', 'الضريبة المحتسبة على المبيعات'],
            'sales:recorded' => ['recorded', 'Tax on the same sales in the books', 'الضريبة على المبيعات نفسها في الدفاتر'],
            VatReturn::INPUT_TAX => ['both', 'Tax on purchases that may be recovered', 'ضريبة المشتريات القابلة للاسترداد'],
            VatReturn::NET => ['both', 'What the return comes to', 'صافي الإقرار'],
        ],
        SalesTaxByPlace::KIND => [SalesTaxByPlace::TOTAL => ['modelled', 'Sales tax worked out', 'ضريبة المبيعات المحتسبة']],
        WithholdingReturn::KIND => [WithholdingReturn::TOTAL => ['modelled', 'Withholding worked out', 'ضريبة الاستقطاع المحتسبة']],
    ];

    public function __construct(private RuleWorkings $workings, private ReadableBooks $books, private RulesInForce $rules) {}

    /**
     * Which registrations there are at all, before anything is worked out for one.
     *
     * @return list<array<string, mixed>> the `kind` of working each has, and the place as it is told
     */
    public static function registered(LegalEntity $entity, string $from, string $to): array
    {
        $rows = [];

        foreach (array_keys(self::FIGURES) as $kind) {
            foreach (RuleWorkings::placesAbroad($kind, $entity, $from, $to) as $place) {
                $rows[] = ['kind' => $kind, ...$place->told()];
            }
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    public function of(LegalEntity $entity, string $from, string $to, User $reader): array
    {
        $may = TaxDisclosure::visibleTo($reader);
        $books = $this->books->sets($entity);
        $rows = [];

        foreach (array_keys(self::FIGURES) as $kind) {
            foreach (RuleWorkings::placesAbroad($kind, $entity, $from, $to) as $place) {
                foreach ($books as $book) {
                    $rows[] = $this->one($kind, $place, $entity, $book, $from, $to, $may, $reader);
                }
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function one(string $kind, RegisteredPlace $place, LegalEntity $entity, Company|LegalEntity $book, string $from, string $to, TaxDisclosure $may, User $reader): array
    {
        // An entity's own entries hold no documents, and the working says so.
        $there = $book instanceof Company ? $this->workings->documentsIn($place, $entity, $book) : null;
        $worked = $this->workings->in($place, $kind, $book, $from, $to, there: $there);
        $tax = $kind === VatReturn::KIND ? RatesInForce::onValueAdded($this->rules, $place->seen($entity), $from, $to)[0] : $place->tax;
        $said = $worked->refused ?? $worked->notApplicable;

        return [
            'kind' => $kind,
            'tax' => $tax,
            'label' => TaxDomain::label($tax),
            'label_ar' => TaxDomain::labelAr($tax),
            'place' => $place->told(),
            'company' => EntityBooks::told($book),
            'currency' => $worked->currency,
            // How many documents fall there and how many nobody can place is read from the books.
            'documents' => $may->recorded && $there !== null ? self::counted($kind, $there) : null,
            'figures' => self::figures($kind, $worked, $may, $reader),
            'refused' => $said === null ? null : ['en' => $said['en'], 'ar' => $said['ar']],
            // The same working costs the grants of the report of its name.
            'may_open' => ReportCatalogue::get($kind)->permits($reader),
        ];
    }

    /** @return array<string, mixed> */
    private static function counted(string $kind, DocumentsThere $there): array
    {
        // What is withheld is withheld on purchases, and a sales tax is charged on sales. The return
        // needs both, so it gives the reason of whichever are open.
        $why = match ($kind) {
            WithholdingReturn::KIND => $there->whyOpen(false),
            SalesTaxByPlace::KIND => $there->whyOpen(),
            default => $there->whyOpen() ?? $there->whyOpen(false),
        };

        return [
            'sales' => $kind === WithholdingReturn::KIND ? null : count($there->sales),
            'open_sales' => $kind === WithholdingReturn::KIND ? null : count($there->openSales),
            'purchases' => $kind === SalesTaxByPlace::KIND ? null : count($there->purchases),
            'open_purchases' => $kind === SalesTaxByPlace::KIND ? null : count($there->openPurchases),
            'said_by' => $kind === WithholdingReturn::KIND ? [] : self::saidBy($there),
            'why_open' => $why === null ? null : ['en' => $why[0], 'ar' => $why[1]],
        ];
    }

    /** @return list<array{by: string, sales: int, label: string, label_ar: string}> */
    private static function saidBy(DocumentsThere $there): array
    {
        $said = [
            DocumentsThere::BY_A_RULE => ['By an approved rule on the place of supply', 'بقاعدة معتمدة عن مكان التوريد'],
            DocumentsThere::BY_A_PERSON => ['By the place recorded for it', 'بالمكان المسجَّل للبيع نفسه'],
            DocumentsThere::BY_THE_BOOKS => ['By a fiscal position with a tax number of that country', 'بوضع ضريبي يحمل رقماً ضريبياً في تلك الدولة'],
            DocumentsThere::BY_THE_ADDRESS => ["By the customer's address", 'بعنوان العميل'],
        ];
        $rows = [];

        foreach (array_intersect_key($said, $there->saidBy) as $by => [$label, $labelAr]) {
            $rows[] = ['by' => $by, 'sales' => $there->saidBy[$by], 'label' => $label, 'label_ar' => $labelAr];
        }

        return $rows;
    }

    /** @return list<array{key: string, label: string, label_ar: string, amount: Metric}> */
    private static function figures(string $kind, TaxComputation $worked, TaxDisclosure $may, User $reader): array
    {
        $missing = ReportCatalogue::get($kind)->whatIsMissing($reader);
        $rows = [];

        foreach (self::FIGURES[$kind] as $key => [$half, $label, $labelAr]) {
            $rows[] = ['key' => $key, 'label' => $label, 'label_ar' => $labelAr, 'amount' => match (true) {
                $half === 'recorded' && ! $may->recorded => $may->withheldFromTheRecord(),
                $half === 'modelled' && ! $may->modelled => $may->withheldFromTheEstimate(),
                $half === 'both' && $missing !== null => TaxDisclosure::withheld($missing, $reader),
                default => $worked->figure($key),
            }];
        }

        return $rows;
    }
}
