<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances\Finders;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\FactSource as From;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Detectors;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Insights\Watch;
use App\Domain\Intelligence\Insights\Watch\ShapeOfBusiness;
use App\Domain\Intelligence\Insights\Watch\SourcesStand;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Strategy\Chances\ChanceType;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\CompanyBooks;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyOpportunitySign;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;

/**
 * What the engines of the product say about our own books that something could be made of: what grows, what is bought
 * together, who is about to renew or to leave, stock that lies still, and suppliers.
 *
 * Asked over the last ninety days whose books were read. A source that was not read, or not far enough back for what
 * is compared, gives no answer: half a period would look like growth or like a fall.
 */
final class InOurFigures implements Finder
{
    private const DAYS = 90;

    /**
     * The detector, the idea its findings speak for, their type and scope, what they rest on and what the subject is.
     * `compares` is a question that needs the days before as well.
     */
    private const ASKED = [
        'growing_product' => ['of' => [Watch\LinesOfSales::class, ['dimension' => 'product', 'rising' => true]], 'idea' => 'more_of_product', 'type' => ChanceType::PRODUCT, 'scope' => 'offer', 'from' => [From::SALES_LINES], 'compares' => true],
        'growing_category' => ['of' => [Watch\LinesOfSales::class, ['dimension' => 'category', 'rising' => true]], 'idea' => 'more_of_category', 'type' => ChanceType::PRODUCT, 'scope' => 'offer', 'from' => [From::SALES_LINES], 'compares' => true],
        'growing_country' => ['of' => [Watch\LinesOfSales::class, ['dimension' => 'country', 'rising' => true]], 'idea' => 'more_in_country', 'type' => ChanceType::MARKET, 'scope' => 'market', 'from' => [From::SALES_LINES], 'compares' => true],
        'bought_together' => ['of' => [Watch\BoughtTogether::class, []], 'idea' => 'bundle', 'type' => ChanceType::PRODUCT, 'scope' => 'offer', 'from' => [From::SALES_LINES], 'subject' => 'pair', 'size' => 'orders_with_both'],
        'upcoming_renewals' => ['of' => [Detectors\UpcomingRenewals::class, []], 'idea' => 'renewal', 'type' => ChanceType::CUSTOMER_GROWTH, 'scope' => 'customer', 'from' => [From::SUBSCRIPTIONS], 'subject' => 'subscription', 'needs_subject' => true, 'size' => 'recurring_monthly'],
        'customer_inactivity' => ['of' => [Detectors\CustomerInactivity::class, []], 'idea' => 'win_back', 'type' => ChanceType::CUSTOMER_GROWTH, 'scope' => 'customer', 'from' => [From::SALES_LINES], 'subject' => 'customer', 'size' => 'days_since'],
        'important_customers_buy_less' => ['of' => [Watch\ImportantCustomersBuyLess::class, []], 'idea' => 'win_back', 'type' => ChanceType::CUSTOMER_GROWTH, 'scope' => 'customer', 'from' => [From::SALES_LINES], 'subject' => 'customer', 'compares' => true],
        'excess_inventory' => ['of' => [Detectors\ExcessInventory::class, []], 'idea' => 'free_stock', 'type' => ChanceType::EFFICIENCY, 'scope' => 'offer', 'from' => [From::INVENTORY, From::SALES_LINES], 'subject' => 'product', 'size' => 'cover_days'],
        'one_supplier' => ['of' => [Watch\SupplyInTrouble::class, ['which' => 'one_supplier']], 'idea' => 'second_source', 'type' => ChanceType::SUPPLIER, 'scope' => 'supplier', 'from' => [From::PURCHASE_LINES], 'subject' => 'supplier'],
        'supplier_price_increase' => ['of' => [Detectors\SupplierPriceIncrease::class, []], 'idea' => 'better_price', 'type' => ChanceType::SUPPLIER, 'scope' => 'supplier', 'from' => [From::PURCHASE_LINES], 'subject' => 'price', 'compares' => true],
        'creeping_supplier_prices' => ['of' => [Watch\CreepingSupplierPrices::class, []], 'idea' => 'better_price', 'type' => ChanceType::SUPPLIER, 'scope' => 'supplier', 'from' => [From::PURCHASE_LINES], 'subject' => 'price', 'compares' => true],
        'late_supply' => ['of' => [Watch\SupplyInTrouble::class, ['which' => 'late_supply']], 'idea' => 'steady_supply', 'type' => ChanceType::SUPPLIER, 'scope' => 'supplier', 'from' => [From::RECEIPTS], 'subject' => 'supplier'],
        'creeping_cost' => ['of' => [Watch\CreepingCost::class, []], 'idea' => 'lower_cost', 'type' => ChanceType::EFFICIENCY, 'scope' => 'company', 'from' => [From::SALES_LINES], 'subject' => 'direct_costs', 'compares' => true],
    ];

    /** @var array{0: int, 1: CompanyBooks, 2: array<string, SourceStanding>, 3: list<string>}|null what was read once for all questions about one company */
    private ?array $read = null;

    public function __construct(
        private readonly Application $app,
        private readonly BooksOfACompany $books,
        private readonly CompanyContext $companies,
        private readonly SourcesStand $sources,
        private readonly ShapeOfBusiness $shape,
    ) {}

    public function questions(Knowledge $who): array
    {
        $this->read = null;

        return array_map(fn (array $one): array => self::needsOf($this->detector($one)), self::ASKED);
    }

    public function ask(string $question, Knowledge $who, CarbonImmutable $today, ?string $since): Answer
    {
        $one = self::ASKED[$question];
        [, $books, $standing, $does] = $this->readOnce($who);

        if ($books->whyNotRead !== null) {
            return Answer::none(Answer::DOES_NOT_APPLY, $books->whyNotRead);
        }

        if ($books->keptHere) {
            return Answer::none(Answer::DOES_NOT_APPLY, Said::of('strategy_chances.looked.no_lines'));
        }

        $rests = array_filter(array_map(static fn (string $source): ?string => ShapeOfBusiness::BEHIND[$source] ?? null, $one['from']));

        if (array_diff($rests, $does) !== []) {
            return Answer::none(Answer::DOES_NOT_APPLY);
        }

        $its = array_intersect_key($standing, array_flip($one['from']));
        $bad = array_filter($one['from'], static fn (string $source): bool => ! isset($its[$source]) || $its[$source]->lastRead === null || in_array($its[$source]->state, SourceStanding::CANNOT_BE_TRUSTED, true));

        if ($bad !== []) {
            return Answer::none(Answer::HELD, Said::of('strategy_chances.looked.not_read', ['sources' => self::names($bad)]));
        }

        // The day on which something was read last is not over in it.
        $asOf = min(array_map(static fn (SourceStanding $source): CarbonImmutable => $source->lastRead, $its));
        $last = min($today->subDay()->toDateString(), $asOf->setTimezone($today->getTimezone())->subDay()->toDateString());
        $days = DateRange::of(CarbonImmutable::parse($last)->subDays(self::DAYS - 1)->toDateString(), $last);
        $from = ($one['compares'] ?? false) ? $days->previous()->startDate() : $days->startDate();
        $short = array_filter($its, static fn (SourceStanding $source): bool => $source->readBackTo !== null && $source->readBackTo > $from);

        if ($short !== []) {
            return Answer::none(Answer::HELD, Said::of('strategy_chances.looked.not_far_back', ['sources' => self::names(array_keys($short)), 'from' => $from]));
        }

        return $this->over($question, $one, $books, $days, $asOf);
    }

    /** @param  array<string, mixed>  $one */
    private function over(string $question, array $one, CompanyBooks $books, DateRange $days, CarbonImmutable $asOf): Answer
    {
        $detector = $this->detector($one);
        $asked = $detector->tuned([]);
        [$signs, $why] = [[], null];

        foreach (self::partsOf($books) as $part) {
            $answer = $this->companies->runOver($part['companies'], fn (): array|Unavailable => $asked->detect(MetricContext::from($this->companies, $days, $part['currency']), null));

            if ($answer instanceof Unavailable) {
                $why ??= $answer->said;

                continue;
            }

            foreach ($answer as $found) {
                if (($one['needs_subject'] ?? false) && $found->subject === null) {
                    continue;
                }

                $signs[] = $this->sign($question, $one, $found, $part, $days, $asOf, array_values(array_unique([...self::needsOf($detector), ...$detector->alsoNeeds($found)])));
            }
        }

        return $signs === [] && $why !== null
            ? Answer::none(Answer::UNAVAILABLE, Said::of('strategy_chances.looked.too_little', ['why' => $why]))
            : Answer::of($signs, $days->endDate());
    }

    /**
     * @param  array<string, mixed>  $one
     * @param  array{id: int|null, name: string|null, currency: string|null, companies: list<int>}  $part
     * @param  list<string>  $needs
     */
    private function sign(string $question, array $one, Insight $found, array $part, DateRange $days, CarbonImmutable $asOf, array $needs): Sign
    {
        // Who stands behind growth is no part of what is said: their name goes to whoever may read customers.
        $behind = isset($found->figures[Watch\LinesOfSales::BEHIND]) ? array_values(array_filter($found->named, static fn (array $its): bool => $its['kind'] === 'customer'))[0] ?? null : null;
        $names = array_column(array_filter($found->named, static fn (array $its): bool => $its !== $behind), 'name');
        $name = (string) ($names[0] ?? $found->figures['member'] ?? '');
        $subject = match ($one['subject'] ?? null) {
            null => (string) $found->subject,
            'direct_costs' => 'direct_costs',
            default => $one['subject'].':'.$found->subject,
        };
        $key = str_starts_with($subject, 'country:') ? substr($subject, 8) : '';
        // The books name a country in one language, and a title is read in two.
        $title = Said::of('strategy_chances.ideas.'.$one['idea'], ['name' => preg_match('/^[A-Z]{2}$/', $key) !== 1 ? $name : [
            'en' => $name, 'ar' => \Locale::getDisplayRegion('-'.$key, 'ar') ?: $name,
        ], 'other' => (string) ($names[1] ?? '')]);

        return new Sign(
            $question, $one['type'], $one['scope'], $one['idea'], $part['id'] === null ? $subject : $part['id'].'/'.$subject,
            ['en' => $title->in('en'), 'ar' => $title->in('ar')], $found->title, $found->body, $found->method, $found->figures,
            self::size($found, $one['size'] ?? null),
            match (true) {
                $found->figures[Watch\LinesOfSales::OF_ONE] ?? false => StrategyOpportunitySign::THIN,
                $found->severity === Insight::URGENT => StrategyOpportunitySign::STRONG,
                $found->severity === Insight::NOTABLE => StrategyOpportunitySign::FAIR,
                default => StrategyOpportunitySign::FAINT,
            },
            array_values(array_filter($found->limitations, is_array(...))),
            isset($found->period['start'], $found->period['end']) ? [$found->period['start'], $found->period['end']] : [$days->startDate(), $days->endDate()],
            $asOf, self::link($found), preg_match('/^[A-Z]{2}$/', $key) === 1 ? $key : null,
            array_values(array_map(static fn (array $who): int => (int) $who['id'], array_filter($found->named, static fn (array $who): bool => $who['kind'] === 'product' && is_numeric($who['id'])))),
            companyIds: $part['companies'], needs: $needs, firstStep: Said::of('strategy_chances.first_steps.'.$one['idea']), largestCustomer: $behind === null ? null : ['id' => (string) $behind['id'], 'name' => $behind['name']],
        );
    }

    /** @param  array<string, mixed>  $one */
    private function detector(array $one): AnswersNobody&Detector
    {
        return $this->app->make($one['of'][0], $one['of'][1]);
    }

    /** @return list<string> */
    private static function needsOf(Detector $detector): array
    {
        return array_values(array_unique([Permissions::STRATEGY_VIEW_FINANCE, ...array_filter([$detector->permission()])]));
    }

    /** @return array{0: int, 1: CompanyBooks, 2: array<string, SourceStanding>, 3: list<string>} */
    private function readOnce(Knowledge $who): array
    {
        if ($this->read === null || $this->read[0] !== (int) $who->company->id) {
            $books = $this->books->of($who->company);
            $has = $books->whyNotRead === null && ! $books->keptHere;
            $does = $has ? $this->shape->of($books->companyIds()) : [];
            $from = array_values(array_filter(
                array_unique(array_merge(...array_column(self::ASKED, 'from'))), static fn (string $source): bool => ! isset(ShapeOfBusiness::BEHIND[$source]) || in_array(ShapeOfBusiness::BEHIND[$source], $does, true),
            ));
            $this->read = [(int) $who->company->id, $books, $has ? $this->sources->of($from, $books->companyIds()) : [], $does];
        }

        return $this->read;
    }

    /**
     * Two currencies have no common total: each of the books is asked by itself.
     *
     * @return list<array{id: int|null, currency: string|null, companies: list<int>}>
     */
    private static function partsOf(CompanyBooks $books): array
    {
        return $books->whyNotAdded === null
            ? [['id' => null, 'currency' => $books->currency ?? $books->inOdoo[0]['currency'] ?? null, 'companies' => $books->companyIds()]]
            : array_map(static fn (array $one): array => ['id' => (int) $one['company_id'], 'currency' => $one['currency'], 'companies' => [(int) $one['company_id']]], $books->inOdoo);
    }

    /** How large a finding is, in what its question counts in. */
    private static function size(Insight $found, ?string $in): ?string
    {
        foreach ($in === null ? ['change_percent', 'points', 'current_percent', 'share_percent'] : [$in] as $name) {
            if (isset($found->figures[$name]) && preg_match('/\d+(\.\d+)?/', str_replace(',', '', (string) $found->figures[$name]), $number) === 1) {
                return $number[0];
            }
        }

        return null;
    }

    private static function link(Insight $found): ?string
    {
        $where = $found->where;
        $route = is_string($where['route'] ?? null) ? $where['route'] : null;

        return $route === null ? null : mb_substr($route.(($where['query'] ?? []) === [] ? '' : '?'.http_build_query($where['query'])), 0, 255);
    }

    /**
     * @param  list<string>  $sources
     * @return array{en: string, ar: string}
     */
    private static function names(array $sources): array
    {
        $in = static fn (string $locale): string => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (string $one): string => (string) __('strategy_chances.sources.'.$one, [], $locale), $sources));

        return ['en' => $in('en'), 'ar' => $in('ar')];
    }
}
