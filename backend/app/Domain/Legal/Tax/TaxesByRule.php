<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\Money;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * Any tax a place charges an entity, rule by rule, from the code that works that tax out everywhere else.
 *
 * Nothing is calculated here. Each tax has one owner, and this asks it and lays its answer out by the
 * version of the rule that decided each part, in the currency that owner works in. A tax this platform
 * reads no base for says so, and so does a place the entity is not registered in.
 *
 * What is said of the disclosure of these figures is for whoever asks: every one is worked out whole.
 * One of them takes more than the permissions on tax, and {@see self::withheldFrom()} says which.
 */
final readonly class TaxesByRule
{
    public function __construct(
        private TaxPosition $position,
        private PositionAbroad $abroad,
        private VatReturn $return,
        private SalesTaxByPlace $salesTax,
        private PlacedDocuments $documents,
        private ProfitTaxOfBooks $profit,
    ) {}

    /** What stands in place of a tax for a reader who may see figures of tax and not this one, or null. */
    public function withheldFrom(string $tax, User $reader): ?Metric
    {
        return $tax === TaxType::CORPORATE_INCOME ? $this->profit->withheldFrom($reader) : null;
    }

    /**
     * @param  list<string|null>  $bases  what the rules asked about are a share of, as {@see RateBasis::of()} says it.
     *                                    A tax on value added is two workings, what is owed on sales and what is
     *                                    recovered on purchases, and only the one asked about is done
     */
    public function of(string $tax, array $bases, Jurisdiction $place, LegalEntity $entity, string $from, string $to): TaxByRule|Metric
    {
        // Asked before anything is added up: records nobody may read, or nobody has imported, come to no
        // lines at all, and a sum over none of them would be nought.
        $companies = EntityBooks::verifiedCompanies($entity);

        // Entries of its own say what came in and what went out, which is all this one tax begins from.
        if ($tax === TaxType::CORPORATE_INCOME && $companies === [] && OwnBooks::areRead($entity)) {
            return $this->onProfit($place, $entity, [$entity], $from, $to);
        }

        $currency = EntityBooks::currencyFor($entity, $companies);
        $refused = EntityBooks::whyNothingCanBeAdded($companies, $currency, $from, of: $entity);

        if ($refused !== null) {
            return $refused;
        }

        $books = Company::query()->whereKey($companies)->orderBy('id')->get()->all();

        if ($tax === TaxType::CORPORATE_INCOME) {
            return $this->onProfit($place, $entity, $books, $from, $to);
        }

        if ($tax === TaxType::DIGITAL_SERVICES) {
            return self::onDigitalServices($place, $entity, $companies, $from, $to, (string) $currency);
        }

        $why = TaxType::whyNotEstimable($tax);

        if ($why !== null) {
            return Metric::missing(Unavailable::BASE_NOT_MIRRORED, $why['reason'], $why['reason_ar']);
        }

        $where = self::where($tax, $place, $entity, $from, $to);

        return match (true) {
            $where instanceof Metric => $where,
            $tax === TaxType::SALES => $this->onSalesByPlace($place, $where, $entity, $books, $from, $to),
            $tax === TaxType::WITHHOLDING => $this->withheld($where, $entity, $companies, $from, $to, (string) $currency),
            default => $this->onValueAdded($bases, $where, $entity, $books, $from, $to),
        };
    }

    /**
     * The registration abroad a rule of this place is about, or null where it is a rule of the entity's own
     * country. A sales tax is charged by every part of a country a customer is in; any other tax by the
     * place the entity answers to and what that is a part of.
     */
    private static function where(string $tax, Jurisdiction $place, LegalEntity $entity, string $from, string $to): RegisteredPlace|Metric|null
    {
        $isHome = $tax === TaxType::SALES
            ? strtoupper((string) $place->country_code) === RegisteredPlaces::homeOf($entity)
            : $entity->jurisdiction_id !== null && in_array((int) $place->id, LawOfAPlace::reaching((int) $entity->jurisdiction_id), true);

        if ($isHome) {
            return null;
        }

        $registered = RegisteredPlaces::abroad($entity, $tax, $from, $to);

        foreach ($registered as $one) {
            if (in_array((int) $place->id, LawOfAPlace::reaching($one->id()), true)) {
                return $one;
            }
        }

        return RegisteredPlaces::holding($registered, $place) ?? RegisteredPlaces::whyNone($place);
    }

    /**
     * @param  list<string|null>  $bases
     * @param  list<Company>  $books
     */
    private function onValueAdded(array $bases, ?RegisteredPlace $where, LegalEntity $entity, array $books, string $from, string $to): TaxByRule|Metric
    {
        $all = new TaxDisclosure(recorded: true, modelled: true);
        $worked = null;

        if (in_array(null, $bases, true)) {
            $position = $where === null
                ? $this->position->for($entity, $from, $to, $all)
                : $this->abroad->in($where, $entity, $from, $to, $all);
            $settled = $position['figures']['base_at_a_decided_rate'];

            if ($position['tax_currency_problem'] instanceof Metric || $settled->reason === Unavailable::RATE_NOT_SETTLED) {
                // No one currency to work it out in, or too many kinds of sale to look at each.
                return $position['tax_currency_problem'] ?? $settled;
            }

            // Where no approved rule states a rate, what the tax came to is not known. Every sale left open
            // beside a total of nought would read as a tax that came to nothing.
            if ($position['figures']['tax_estimated']->reason === Unavailable::NO_RATE_RULE_IN_FORCE) {
                return $position['figures']['tax_estimated'];
            }

            $worked = new TaxByRule((string) $position['currency']);

            foreach ($position['classification']['shapes'] as $shape) {
                self::sold($worked, $shape);
            }

            $open = ($position['documents'] ?? null)?->whyOpen();

            if ($open !== null) {
                $worked->leavesOpen('sales nobody placed', Metric::missing(Unavailable::RULES_DO_NOT_SETTLE_IT, ...$open));
            }
        }

        return in_array(RateBasis::INPUT_TAX, $bases, true) ? $this->recovered($worked, $where, $entity, $books, $from, $to) : $worked ?? Metric::unavailable(Unavailable::NO_RATE_RULE_IN_FORCE);
    }

    /** @param  array<string, mixed>  $shape  one kind of sale, as {@see TaxPosition} settled it */
    private static function sold(TaxByRule $worked, array $shape): void
    {
        $base = $shape['base']->money();
        $tax = $shape['tax']?->money();

        if (! in_array($shape['state'], [RateDecision::DECIDED, RateDecision::RELIEVED], true) || $base === null || ($shape['tax'] !== null && $tax === null)) {
            ksort($shape['attributes']);

            $worked->leavesOpen($shape['from'].json_encode($shape['attributes']), match (true) {
                $base === null => $shape['base'],
                $shape['tax'] !== null && $tax === null => $shape['tax'],
                default => Metric::unavailable(Unavailable::RATE_NOT_SETTLED, $shape['reason'], [], $shape['reason_ar']),
            });

            return;
        }

        $worked->charged((int) $shape['rule_version_id'], (string) $shape['rule_key'], $shape['rate'], $base, $tax ?? Money::zero($base->currency));
    }

    /**
     * What an approved share lets the business recover of the tax on its purchases, which is taken off what it owes.
     *
     * @param  list<Company>  $books
     */
    private function recovered(?TaxByRule $worked, ?RegisteredPlace $where, LegalEntity $entity, array $books, string $from, string $to): TaxByRule|Metric
    {
        foreach ($books as $book) {
            $return = $where === null
                ? $this->return->of($book, $entity, $from, $to)
                : $this->return->of($book, $where->seen($entity), $from, $to, there: $this->documents->under($where, $entity, [(int) $book->id]));

            if ($return->refused !== null) {
                return Metric::unavailable($return->refused['reason'], $return->refused['en'], [], $return->refused['ar']);
            }

            $worked ??= new TaxByRule((string) $return->currency);

            if ($worked->currency !== $return->currency) {
                return self::inTwoCurrencies();
            }

            foreach ($return->lines as $line) {
                if (! str_starts_with($line->key, 'purchases:') || $line->level !== TaxComputationLine::LINE) {
                    continue;
                }

                $money = $line->amount?->money();

                if ($money === null) {
                    $worked->leavesOpen($book->id.' '.$line->key, $line->amount ?? Metric::unavailable(Unavailable::RATE_NOT_SETTLED));
                } elseif ($line->ruleVersionId !== null) {
                    $worked->charged($line->ruleVersionId, (string) $line->ruleKey, $line->rate, $line->working?->base ?? $line->base?->money() ?? Money::zero($money->currency), $money->negated());
                }
            }
        }

        return $worked ?? Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE);
    }

    /** @param  list<Company>  $books */
    private function onSalesByPlace(Jurisdiction $place, ?RegisteredPlace $where, LegalEntity $entity, array $books, string $from, string $to): TaxByRule|Metric
    {
        $charging = array_map(
            static fn (Jurisdiction $one): string => $one->code.':',
            $this->salesTax->placesCharging($place, $from, $to),
        );
        // What was sold to another part of the country is not this place's, whether or not a rule charges it
        // there, and no wording of this place's rules moves it.
        $others = [...array_diff($charging, [$place->code.':']), 'uncovered:'];
        $worked = null;

        foreach ($books as $book) {
            $whole = $where === null
                ? $this->salesTax->of($book, $entity, $from, $to)
                : $this->salesTax->of($book, $where->seen($entity), $from, $to, there: $this->documents->under($where, $entity, [(int) $book->id]));

            if ($whole->refused !== null || $whole->notApplicable !== null || ! in_array($place->code.':', $charging, true)) {
                return SalesTaxByPlace::chargedBy($whole, $place);
            }

            $worked ??= new TaxByRule((string) $whole->currency);

            if ($worked->currency !== $whole->currency) {
                return self::inTwoCurrencies();
            }

            foreach ($whole->lines as $line) {
                if ($line->level !== TaxComputationLine::LINE || array_filter($others, static fn (string $code): bool => str_starts_with($line->key, $code)) !== []) {
                    continue;
                }

                self::line($worked, $line, $book->id.' ');
            }
        }

        return $worked ?? Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE);
    }

    private static function line(TaxByRule $worked, TaxComputationLine $line, string $whose): void
    {
        $tax = $line->amount?->money();
        $base = $line->working?->base ?? $line->base?->money();

        if ($tax === null || $base === null) {
            $worked->leavesOpen($whose.$line->key, $line->amount !== null && $tax === null ? $line->amount : $line->base ?? Metric::unavailable(Unavailable::RATE_NOT_SETTLED));
        } elseif ($line->ruleVersionId !== null) {
            $worked->charged($line->ruleVersionId, (string) $line->ruleKey, $line->rate, $base, $tax);
        }
    }

    /** @param  list<int>  $companies */
    private function withheld(?RegisteredPlace $where, LegalEntity $entity, array $companies, string $from, string $to, string $currency): TaxByRule|Metric
    {
        $there = $where === null ? null : $this->documents->under($where, $entity, $companies);
        $schedule = WithholdingSchedule::of(new RulesInForce, $where?->seen($entity) ?? $entity, $companies, $from, $to, $currency, $there);
        $whole = $schedule->estimated();

        if (! $schedule->currency instanceof TaxCurrency || $whole->reason === Unavailable::NO_RATE_RULE_IN_FORCE) {
            return $schedule->currency instanceof Metric ? $schedule->currency : $whole;
        }

        $worked = new TaxByRule($schedule->currency->code);

        foreach ($schedule->lines as $line) {
            $working = $line['working'];
            $document = 'document '.$line['document']['id'];

            if ($working instanceof TaxWorking) {
                $worked->charged((int) $line['settled']['rule_version_id'], (string) $line['settled']['rule_key'], $line['settled']['rate'], $working->base, $working->tax);
            } elseif ($working instanceof Metric) {
                $worked->leavesOpen($document, $working);
            } elseif ($line['state'] === WithholdingSchedule::NO_COUNTRY) {
                $worked->leavesOpen($document, Metric::missing(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'The country of a supplier is not recorded, so whether a rate reaches what it was paid is not known.',
                    'لم تُسجَّل دولة أحد الموردين، فلا يُعرف هل تشمل نسبةٌ ما دُفع له.',
                ));
            } elseif ($line['state'] === WithholdingSchedule::OPEN) {
                $worked->leavesOpen($document, Metric::unavailable(Unavailable::RATE_NOT_SETTLED, $line['why'][0] ?? null, [], $line['why'][1] ?? null));
            }
        }

        $open = $there?->whyOpen(ofSales: false);

        if ($open !== null) {
            $worked->leavesOpen('documents nobody placed', Metric::missing(Unavailable::RULES_DO_NOT_SETTLE_IT, ...$open));
        }

        return $worked;
    }

    /** @param  list<int>  $companies */
    private static function onDigitalServices(Jurisdiction $place, LegalEntity $entity, array $companies, string $from, string $to, string $currency): TaxByRule|Metric
    {
        $found = (new DigitalServices(new RulesInForce))->of($entity, $companies, $from, $to, $currency);
        $here = null;

        foreach ($found['places'] as $one) {
            $here = (int) ($one['jurisdiction']['id'] ?? 0) === (int) $place->id ? $one : $here;
        }

        // A currency the rules leave open leaves every part below it without a figure, for that reason.
        $worked = new TaxByRule($here !== null && $here['tax_currency'] instanceof TaxCurrency ? $here['tax_currency']->code : $currency);

        foreach ($here['parts'] ?? [] as $part) {
            $tax = $part['estimated']->money();
            $base = $part['base']->money();

            if ($tax === null || $base === null || $part['rule_version_id'] === null) {
                $worked->leavesOpen('place from '.$part['from'], $tax === null ? $part['estimated'] : $part['base']);
            } else {
                $worked->charged((int) $part['rule_version_id'], (string) $part['rule_key'], $part['rate'], $base, $tax);
            }
        }

        foreach ($found['waiting_for'] as $waiting) {
            $worked->leavesOpen('waiting '.$waiting['key'], Metric::missing(Unavailable::RULES_DO_NOT_SETTLE_IT, $waiting['text'], $waiting['text_ar']));
        }

        return $worked;
    }

    /** @param  non-empty-list<Company|LegalEntity>  $books */
    private function onProfit(Jurisdiction $place, LegalEntity $entity, array $books, string $from, string $to): TaxByRule|Metric
    {
        $taxing = ProfitTaxPlaces::of($entity, $to);
        $key = CorporateTaxComputation::keyIn($taxing, $place, CorporateTaxComputation::CHARGE);

        // The first of several sets of books already says why no loss can be set against either of them.
        $whole = $this->profit->onProfit($books[0], $from, $to);

        if ($whole->refused !== null || $key === null) {
            return $whole->refused === null ? self::notTaxedThere($place) : $whole->figure(CorporateTaxComputation::CHARGE);
        }

        $charge = $whole->line($key);
        $tax = $charge?->amount?->money();

        $prefix = substr($key, 0, -strlen(CorporateTaxComputation::CHARGE));

        if ($charge === null || $tax === null) {
            return self::whatKeepsItOpen($whole, $prefix) ?? $whole->figure($key);
        }

        $worked = new TaxByRule($tax->currency);
        $worked->comesTo($tax);

        foreach ($whole->lines as $line) {
            $charges = $line->key === $key || str_starts_with($line->key, $prefix.'band:');
            $divides = in_array($line->key, [$prefix.CorporateTaxComputation::ACCOUNTING_PROFIT, $prefix.CorporateTaxComputation::TAXED_HERE], true);

            $adjusts = str_starts_with($line->key, $prefix.'adjustment:') || str_starts_with($line->key, $prefix.ReliefAbroad::LINE);

            if ($line->ruleVersionId === null || (! $charges && ! $divides && ! $adjusts)) {
                continue;
            }

            // What a rule puts back onto the profit, leaves out of it or gives this place of it is an amount of
            // profit. Its own part of the tax is seen only in the whole of it.
            $worked->stated(
                $line->ruleVersionId, (string) $line->ruleKey, $line->rate,
                match (true) {
                    $charges => $line->working?->base,
                    $divides => $line->amount?->money(),
                    default => $line->base?->money(),
                } ?? Money::zero($tax->currency),
                ($charges ? $line->amount?->money() : null) ?? Money::zero($tax->currency),
            );
        }

        return $worked;
    }

    /** The first line of a place's working that has no figure, by its name: what a reader would have to settle. */
    private static function whatKeepsItOpen(TaxComputation $whole, string $prefix): ?Metric
    {
        foreach ($whole->lines as $line) {
            if ($line->level === TaxComputationLine::LINE && $line->amount?->isAvailable() === false && str_starts_with($line->key, $prefix)) {
                // A reason given in one language alone is said by its name, which both clients have words for.
                return $line->amount->detailAr === null ? Metric::missingAs($line->amount) : Metric::missing(
                    (string) $line->amount->reason,
                    'The tax on the profit is not known. '.$line->label.': '.$line->amount->detail,
                    'الضريبة على الأرباح غير معروفة. '.$line->labelAr.': '.$line->amount->detailAr,
                );
            }
        }

        return null;
    }

    private static function notTaxedThere(Jurisdiction $place): Metric
    {
        return Metric::missing(
            Unavailable::NO_RATE_RULE_IN_FORCE,
            'Nothing on record puts this entity where '.$place->name.' taxes a profit, or no approved rule there does.',
            'لا يوجد في السجل ما يضع هذا الكيان حيث تُفرض ضريبة على الأرباح في '.($place->name_ar ?? $place->name).'، أو لا تنصّ عليها قاعدة معتمدة هناك.',
        );
    }

    private static function inTwoCurrencies(): Metric
    {
        return Metric::missing(
            Unavailable::UNITS_DO_NOT_CONVERT,
            'This entity keeps books in more than one currency and the approved rule names none for the tax, so there is no one figure.',
            'يمسك هذا الكيان دفاتر بأكثر من عملة ولا تحدّد القاعدة المعتمدة عملة للضريبة، فلا يوجد رقم واحد.',
        );
    }
}
