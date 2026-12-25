<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Tax\PostedTax;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\ExchangeRates;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;

/**
 * The figures about what an entity traded in, out of what {@see TradeInTheBooks} answers: goods,
 * services and those supplied online, categories of products, imports, purchases the buyer owes the tax
 * on, expenses, orders and subscriptions.
 *
 * Whose books they are and how far back they were read is settled before this is asked, as for
 * {@see Dealings}. Each figure comes back with how much of it is certain: a line nobody described may
 * belong to it, and a subscription kept outside Odoo is not in Odoo.
 */
final readonly class Traded
{
    public const KIND_NOT_SAID = 'some_lines_do_not_say_what_was_traded';

    public const ONLINE_NOT_SAID = 'nobody_said_which_services_are_supplied_online';

    public const CATEGORY_NOT_SAID = 'some_lines_have_no_product_category';

    public const ORIGIN_NOT_SAID = 'nobody_said_where_some_goods_were_sent_from';

    public const NO_COUNTRY_ON_SUPPLIERS = 'some_suppliers_have_no_country_on_record';

    public const ABROAD_WITHOUT_A_TAX = 'some_purchases_from_abroad_carry_no_tax_in_the_books';

    public const TAX_LINES_MISSING = 'some_documents_are_missing_their_tax_lines';

    public const ONLY_THOSE_IN_ODOO = 'only_subscriptions_kept_in_odoo_are_counted';

    public const NONE_ARE_KEPT = 'this_odoo_account_keeps_no_subscriptions';

    /** @param  User|null  $reader  who is to be shown the figure, or null where a rule asks */
    public function __construct(private TradeInTheBooks $books, private ?User $reader = null, private bool $isShown = false) {}

    /** What each figure costs to be shown: what the same figure costs elsewhere on the platform. */
    public static function permissionFor(string $figure): string
    {
        return match ($figure) {
            DealingFigure::OPERATING_EXPENSES => Permissions::FINANCE_VIEW_EXPENSES,
            DealingFigure::PURCHASES_ORDERED => Permissions::PURCHASES_VIEW,
            DealingFigure::LIVE_SUBSCRIPTIONS => Permissions::SALES_VIEW_SUBSCRIPTIONS,
            default => Permissions::FINANCE_VIEW,
        };
    }

    /** What an entry of a company that is not on Odoo leaves unsaid of each: see {@see OwnBooks::doNotSay()}. */
    public static function unsaidByAnEntry(string $figure): string
    {
        return match (true) {
            $figure === DealingFigure::OPERATING_EXPENSES => OwnBooks::COSTS,
            $figure === DealingFigure::UNDER_REVERSE_CHARGE => OwnBooks::TAXES,
            in_array($figure, [DerivedFigure::PURCHASES, DealingFigure::PURCHASES_ORDERED], true),
            (DealingFigure::catalogue()[$figure]['reads'] ?? null) === DealingFigure::FROM_PURCHASES => OwnBooks::PURCHASES,
            default => OwnBooks::TRADED,
        };
    }

    /**
     * @param  string  $figure  one of {@see DealingFigure::isOfTrade()}, or one of sales or purchases kept to a part of them
     * @param  list<int>  $companies  the entity's verified companies, in one Odoo account
     * @param  ExchangeRates|null  $at  the rates each amount is brought in at, where a rule asks for others than those of the books
     */
    public function figure(string $figure, LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?string $country = null, ?string $state = null, ?PartOfTrade $only = null, ?ExchangeRates $at = null): KnownAmount
    {
        if (($this->isShown || $this->reader !== null) && ! app(AuthorityCeiling::class)->opens($this->reader, self::permissionFor($figure))) {
            return KnownAmount::unknown(Metric::unavailable(Unavailable::NOT_PERMITTED), Dealings::NOT_OPEN);
        }

        $asked = DealingFigure::catalogue()[$figure] ?? [
            'reads' => $figure === DerivedFigure::PURCHASES ? DealingFigure::FROM_PURCHASES : DealingFigure::FROM_SALES,
            'where' => 'any', 'who' => null,
        ];

        return match ($asked['reads']) {
            DealingFigure::FROM_SUBSCRIPTIONS => $this->subscriptions($companies, $to),
            DealingFigure::FROM_PUBLISHED => self::told($this->books->published(DealingFigure::PUBLISHED[$figure], $companies, $from, $to, $currency, $at)),
            DealingFigure::FROM_TAXES => $this->underReverseCharge($entity, $companies, $from, $to, $currency, $at),
            DealingFigure::FROM_SALES => Dealings::outOfSales(
                $this->books->sold($entity, $companies, $from, $to, $currency, $only, $asked['where'] === 'state' ? DealingsInTheBooks::BY_STATE : DealingsInTheBooks::BY_CUSTOMER, $at),
                self::thatCount(Dealings::isMeant($asked, $entity, $country, $state)), $currency,
            ),
            default => $figure === DealingFigure::GOODS_BROUGHT_IN
                // Where they came from is what makes them imports, and not where the supplier has its office.
                ? Dealings::outOfSales($this->books->broughtIn($entity, $companies, $from, $to, $currency, $only, $at), self::thatCount(), $currency)
                : Dealings::outOfSales($this->books->bought($entity, $companies, $from, $to, $currency, $only, $at), self::thatCount(self::from($asked, $entity, $country)), $currency),
        };
    }

    /**
     * Whether a row belongs to the figure on both counts: what was traded, and with whom.
     *
     * @param  Closure(array<string, mixed>): (bool|string)|null  $isMeant
     * @return Closure(array<string, mixed>): (bool|string)
     */
    private static function thatCount(?Closure $isMeant = null): Closure
    {
        return static function (array $row) use ($isMeant): bool|string {
            $is = $isMeant === null ? true : $isMeant($row);

            return $is === true ? $row['counts'] : $is;
        };
    }

    /**
     * The supplier's country, with a reason of its own where nobody recorded one: it is another address
     * to complete than a customer's.
     *
     * @param  array{where: string, who: string|null, ...}  $asked
     * @return Closure(array<string, mixed>): (bool|string)
     */
    private static function from(array $asked, LegalEntity $entity, ?string $country = null): Closure
    {
        $isMeant = Dealings::isMeant($asked, $entity, $country);

        return static function (array $row) use ($isMeant): bool|string {
            $is = $isMeant($row);

            return $is === Dealings::NO_COUNTRY_ON_SOME ? self::NO_COUNTRY_ON_SUPPLIERS : $is;
        };
    }

    /**
     * What the buyer accounted for the tax of itself, as Odoo posted it, and beside it what may be more of
     * it: a purchase from abroad that carries no tax at all, of which nobody has said who owes any.
     *
     * Odoo posts two halves on one base, what may be recovered and what is owed. Where one of them carries
     * less, because part of the tax may not be recovered, the purchase is what the larger one says.
     *
     * @param  list<int>  $companies
     */
    private function underReverseCharge(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?ExchangeRates $at): KnownAmount
    {
        $missing = PostedTax::whyIncomplete($companies, $from->toDateString(), $to->toDateString(), onSales: false);

        if ($missing !== null) {
            return KnownAmount::unknown($missing, self::TAX_LINES_MISSING);
        }

        $untaxed = $this->books->untaxed($entity, $companies, $from, $to, $currency, $at);

        if ($untaxed instanceof Metric) {
            return self::told($untaxed);
        }

        /** @var array<string, MoneySum> $halves */
        $halves = [];

        foreach (PostedTax::onPurchases($companies, $from->toDateString(), $to->toDateString()) as $row) {
            if (in_array($row->part, [PostedTax::REVERSE_CHARGE, PostedTax::REVERSE_CHARGE_DUE], true)) {
                ($halves[$row->part] ??= new MoneySum($currency, $at ?? CurrencyConverter::make()))
                    ->add((string) $row->base, (string) $row->code, CarbonImmutable::parse((string) $row->date), (int) $row->company_id);
            }
        }

        $isFromAbroad = self::from(['where' => 'abroad', 'who' => null], $entity);

        return Dealings::outOfSales([
            [
                'country' => null, 'counts' => true, 'is_posted' => true,
                'invoiced' => Dealings::largest(array_map(Metric::summed(...), array_values($halves)), $currency),
                'credited' => Metric::ok(Money::zero($currency)),
            ],
            ...$untaxed,
        ], static function (array $row) use ($isFromAbroad): bool|string {
            $is = isset($row['is_posted']) ? true : $isFromAbroad($row);

            return $is === true ? $row['counts'] : $is;
        }, $currency);
    }

    /**
     * How many are live. A subscription somebody keeps outside Odoo is not in it, and the mirror holds no
     * history of those that have ended, so there may always be more.
     *
     * @param  list<int>  $companies
     */
    private function subscriptions(array $companies, CarbonImmutable $on): KnownAmount
    {
        $live = $this->books->subscriptions($companies, $on);

        return $live === null
            ? KnownAmount::unknown(Metric::unavailable(Unavailable::NO_SUBSCRIPTION_SOURCE), self::NONE_ARE_KEPT)
            : KnownAmount::orMore(Metric::ok($live), self::ONLY_THOSE_IN_ODOO);
    }

    private static function told(Metric $figure): KnownAmount
    {
        return $figure->isAvailable()
            ? KnownAmount::exactly($figure)
            : KnownAmount::unknown($figure, 'the_figures_could_not_be_stated_in_one_currency');
    }
}
