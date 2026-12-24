<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxRegistrations;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\WindowOfBooks;
use App\Domain\Reporting\Statements\RecordedTax;
use App\Domain\Reporting\Statements\StatementBooks;
use App\Domain\Tax\TaxConsistency;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * What an entity's tax answer was worked out without.
 *
 * Each figure already says why it is missing. This is the other way round: everything that is not on
 * record, in one list, whether or not it emptied a figure. A tax worked out from books that were read
 * for part of a period, or under a registration nobody has recorded, looks like any other.
 *
 * The rules are the legal module's, the books are the reporting module's and the taxes the tax
 * module's. None of the three may ask another, so they are put side by side here.
 */
final readonly class TaxMissingData
{
    public const BOOKS = 'books';

    public const TAX_LINES = 'tax_lines';

    public const EXCHANGE_RATE = 'exchange_rate';

    public const APPROVED_RULE = 'approved_rule';

    public const SALES = 'sales';

    public const LINE_KINDS = 'line_kinds';

    public const TAXES = 'taxes';

    public const REGISTRATION = 'registration';

    public function __construct(private TaxConsistency $taxes, private TaxRegistrations $registrations) {}

    /**
     * @param  array<string, mixed>  $position  what `TaxPosition` answered for the same entity and days
     * @return list<array{what: string, reason: string, company: ?string, count: ?int, detail: string, detail_ar: string}>
     */
    public function of(LegalEntity $entity, string $from, string $to, array $position, TaxDisclosure $disclosure): array
    {
        $verified = EntityBooks::verifiedCompanies($entity);
        $withheld = EntityBooks::whyNotReadable($verified);

        if ($withheld !== null) {
            // What is missing names a company and counts its documents, so it costs that company too.
            return [
                self::item(self::BOOKS, (string) $withheld->reason, (string) $withheld->detail, (string) $withheld->detailAr),
                ...self::ofTheRules($position),
            ];
        }

        $companies = Company::query()->whereIn('id', $verified)->orderBy('id')->get();
        $apart = EntityBooks::whyKeptApart($verified);

        return [
            // Nothing that is missing below would give these books one amount, so it comes first.
            ...($apart === null ? [] : [self::item(self::BOOKS, (string) $apart->reason, (string) $apart->detail, (string) $apart->detailAr)]),
            ...$this->ofTheBooks($entity, $companies->all(), $from, $to, $disclosure),
            ...self::ofTheRates($position),
            ...self::ofTheRules($position),
            ...self::ofTheSales($position),
            ...self::ofTheLines($position),
            ...$this->ofTheRegistrations($entity, $companies->all(), $from, $to, (string) ($position['tax'] ?? TaxType::VAT), $disclosure),
        ];
    }

    /**
     * @param  list<Company>  $companies
     * @return list<array<string, mixed>>
     */
    private function ofTheBooks(LegalEntity $entity, array $companies, string $from, string $to, TaxDisclosure $disclosure): array
    {
        $missing = $companies !== [] ? [] : self::withoutACompany($entity, $from, $to);

        foreach ($companies as $company) {
            $problem = StatementBooks::of($company, $from, $to, balances: false)->problem;

            if ($problem !== null) {
                $missing[] = self::item(self::BOOKS, $problem['reason'], $problem['en'], $problem['ar'], $company);
            } elseif (($documents = WindowOfBooks::of($entity, [(int) $company->id])->whyNotWhole($from, $to, linesOf: [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES], ofTaxes: true)) !== null) {
                $missing[] = self::item(self::BOOKS, (string) $documents->reason, (string) $documents->detail, (string) $documents->detailAr, $company);
            }

            if (! $disclosure->recorded) {
                continue;
            }

            $short = RecordedTax::linesMissing($company, $from, $to, [...Invoice::CUSTOMER_TYPES, ...Invoice::SUPPLIER_TYPES]);

            if ($short !== null) {
                $missing[] = self::item(self::TAX_LINES, (string) $short->reason, (string) $short->detail, (string) $short->detailAr, $company, (int) $short->meta['documents']);
            }

            $unsorted = $this->taxes->unsortedTaxes((int) $company->id);

            if ($unsorted > 0) {
                $missing[] = self::item(
                    self::TAXES, Unavailable::TAXES_NOT_SORTED,
                    'Taxes in these books that nobody has placed on a line of the return: '.$unsorted.'.',
                    'ضرائب في هذه الدفاتر لم يضعها أحد في بند من بنود الإقرار: '.$unsorted.'.',
                    $company, $unsorted,
                );
            }
        }

        return $missing;
    }

    /**
     * For an entity with no company on Odoo: what its own entries leave unsaid, or that nothing says
     * anything.
     *
     * @return list<array<string, mixed>>
     */
    private static function withoutACompany(LegalEntity $entity, string $from, string $to): array
    {
        $entries = OwnBooks::over($entity, $from, $to);

        if ($entries === null) {
            return [self::item(
                self::BOOKS, Unavailable::NO_COMPANY_IN_SCOPE,
                'No set of books is verified as this entity\'s, so there is nothing to work a tax out from.',
                'لم يُتحقَّق من دفاتر تعود إلى هذا الكيان، فلا يوجد ما تُحتسب منه ضريبة.',
            )];
        }

        return array_map(
            static fn (Metric $why): array => self::item(self::BOOKS, (string) $why->reason, (string) $why->detail, (string) $why->detailAr),
            [
                ...($entries->hasSomethingInEveryMonth() ? [] : [$entries->whyNotWhole()]),
                ...($entries->isApproved() ? [] : [Metric::missing(Unavailable::DATA_NOT_AVAILABLE, $entries->saidOfTheState('en'), $entries->saidOfTheState('ar'))]),
                OwnBooks::doNotSay(OwnBooks::TAXES),
            ],
        );
    }

    /**
     * The days and currencies no exchange rate is held for, each said once however many figures it
     * emptied.
     *
     * @param  array<string, mixed>  $position
     * @return list<array<string, mixed>>
     */
    private static function ofTheRates(array $position): array
    {
        $missing = [];

        foreach ($position['figures'] as $figure) {
            if ($figure instanceof Metric && $figure->reason === Unavailable::MISSING_EXCHANGE_RATE) {
                $missing[(string) $figure->detail] = self::item(
                    self::EXCHANGE_RATE, Unavailable::MISSING_EXCHANGE_RATE, (string) $figure->detail, (string) ($figure->detailAr ?? $figure->detail),
                );
            }
        }

        return array_values($missing);
    }

    /**
     * @param  array<string, mixed>  $position
     * @return list<array<string, mixed>>
     */
    private static function ofTheRules(array $position): array
    {
        $basis = $position['basis'];

        return $basis['rates_in_force'] !== [] || $basis['rules_ambiguous'] !== [] ? [] : [self::item(
            self::APPROVED_RULE, Unavailable::NO_RATE_RULE_IN_FORCE,
            'No approved rule states a rate for tax on sales here in this period.',
            'لا توجد قاعدة معتمدة تنصّ على نسبة للضريبة على المبيعات هنا في هذه الفترة.',
        )];
    }

    /**
     * Sales an approved rule was asked about and could not answer, with what it had to know.
     *
     * @param  array<string, mixed>  $position
     * @return list<array<string, mixed>>
     */
    private static function ofTheSales(array $position): array
    {
        $undecided = (int) ($position['basis']['sale_shapes_undecided'] ?? 0);

        // Where no rule states a rate, no sale could be classified by one: that is said above.
        if ($undecided === 0 || $position['basis']['rates_in_force'] === []) {
            return [];
        }

        $asked = [];

        foreach ($position['classification']['shapes'] ?? [] as $shape) {
            // The sales a rule did settle have nothing to add, whatever is not recorded on them.
            if ($shape['gaps'] !== []) {
                $asked = [...$asked, ...array_keys(array_filter($shape['attributes'], static fn (mixed $read): bool => $read === null || $read === ''))];
            }
        }

        $asked = array_values(array_unique($asked));
        $named = static fn (bool $arabic): string => implode($arabic ? '، ' : ', ', array_map(static fn (string $key): string => SaleAttribute::nameOf($key, $arabic), $asked));

        return [self::item(
            self::SALES, Unavailable::RATE_NOT_SETTLED,
            'Kinds of sale no approved rate was settled for: '.$undecided.'.'.($asked === [] ? '' : ' Not recorded on them: '.$named(false).'.'),
            'أنواع مبيعات لم تُحسم لها نسبة معتمدة: '.$undecided.'.'.($asked === [] ? '' : ' وما لم يُسجَّل عليها: '.$named(true).'.'),
            count: $undecided,
        )];
    }

    /**
     * Lines counted among the sales of which Odoo has not said what kind they are. The tax on them comes
     * out right, and how many sales there were may not.
     *
     * @param  array<string, mixed>  $position
     * @return list<array<string, mixed>>
     */
    private static function ofTheLines(array $position): array
    {
        $shapes = $position['classification']['shapes'] ?? [];
        $kindNotSaid = (int) array_sum(array_column($shapes, 'kind_not_said'));

        return array_map(
            static fn (array $said): array => self::item(self::LINE_KINDS, Unavailable::LINES_NOT_CLASSIFIED, $said['en'], $said['ar'], count: $kindNotSaid),
            CommercialBasis::remarks((int) array_sum(array_column($shapes, 'lines')), $kindNotSaid),
        );
    }

    /**
     * Whether the entity is registered for the tax its approved rules charge, and wherever else its
     * books hold tax for.
     *
     * @param  list<Company>  $companies
     * @return list<array<string, mixed>>
     */
    private function ofTheRegistrations(LegalEntity $entity, array $companies, string $from, string $to, string $tax, TaxDisclosure $disclosure): array
    {
        $on = CarbonImmutable::parse($to);
        $place = $entity->jurisdiction;
        $missing = [];

        $recorded = array_filter(
            $this->registrations->of($entity, $on),
            static fn (array $row): bool => in_array($row['domain'], TaxType::ON_SALES, true),
        );
        $said = array_filter(
            $this->registrations->statedByTheOwner($entity, $on),
            static fn (array $company): bool => $company['registered'] !== null,
        );

        if ($place !== null && $recorded === [] && $said === []) {
            $missing[] = self::item(
                self::REGISTRATION, Unavailable::NO_REGISTRATION_ON_RECORD,
                'Nobody has recorded whether this entity is registered for '.TaxDomain::label($tax).' in '.$place->name.'.',
                'لم يسجّل أحد هل هذا الكيان مسجَّل في '.TaxDomain::labelAr($tax).' في '.($place->name_ar ?? $place->name).'.',
            );
        }

        foreach ($disclosure->recorded ? $companies : [] as $company) {
            foreach ($this->taxes->registrationFindings((int) $company->id, (string) $company->name, DateRange::of($from, $to)) as $finding) {
                if ($finding['code'] === TaxConsistency::RECORDED_WHERE_NOT_REGISTERED) {
                    $country = (string) $finding['evidence']['country'];
                    $missing[] = self::item(
                        self::REGISTRATION, Unavailable::NO_REGISTRATION_ON_RECORD,
                        'These books charged tax of '.$country.' in this period, and no registration there is on record.',
                        'حمّلت هذه الدفاتر ضريبة تخص '.$country.' في هذه الفترة، ولا يوجد في السجل تسجيل هناك.',
                        $company,
                    );
                }
            }
        }

        return $missing;
    }

    /** @return array{what: string, reason: string, company: ?string, count: ?int, detail: string, detail_ar: string} */
    private static function item(string $what, string $reason, string $en, string $ar, ?Company $company = null, ?int $count = null): array
    {
        return [
            'what' => $what,
            'reason' => $reason,
            'company' => $company?->displayName(),
            'count' => $count,
            'detail' => $en,
            'detail_ar' => $ar,
        ];
    }
}
