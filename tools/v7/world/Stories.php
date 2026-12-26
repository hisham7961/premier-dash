<?php

declare(strict_types=1);

namespace World;

use LogicException;

/**
 * What is planted in the invented business: on which days before the last one, what is seen of it, and what of the
 * master asks for it. The figures are those a person works out from the rows, kept while the days are lived.
 */
final class Stories
{
    /** From so many days before the last one until so many before it. */
    public const BELOW_COST = [25, 19];

    public const BAD_LOT = [35, 12];

    public const EMPTY_SHELF = [17, 11];

    public const CORRECTED = [9, 3];

    /** On the day so many before the last one, or the first after it on which it can happen. */
    public const CONSIGNMENT = 28;

    public const CASH_KEPT = 40;

    public const LATE = 24;

    public const LATE_BY = 7;

    public const SHORT = 12;

    public const BUDGET_DOUBLED = 21;

    public const DISPUTED = 20;

    public const TYPED = 15;

    public const NO_RATE = 16;

    public const SILENT_FOR = 6;

    public const BILLED_TWICE = 14;

    public const ASKED_THRICE = 13;

    public const WAS_DOWN = 18;

    public const NOT_WATCHED = 8;

    /** Days after the last one. */
    public const RIGHT_ENDS_IN = 9;

    public const ENDS_IN = 24;

    /** What is seen of each, and what asks for it. The first list is of a company that trades, the second of one that sells a service, the third of both, the last of one whose orders stand in Odoo as well. */
    public const ALL = [
        'trades' => [
            'one_sale' => ['The first order, number 1001, stands in the shop, in Odoo, at the payment company, in its payout and at the bank, and two advertising platforms claim it. It is one sale. The other company has a number 1001 and an article ABC too.', 'Scenario A, D02.03, D03.05'],
            'payout_short' => ['A payout lacks one of the payments that name it, and nothing says why.', 'D02.05, D05.04'],
            'payout_late' => ['A payout was expected two days after it was made and reached the bank seven days later than that.', 'D05.04, D05.02'],
            'fee_rose' => ['The payment company takes 2.75 of a hundred instead of 2.40 from the first day of a month on.', 'D05.09, D04.12'],
            'below_cost' => ['For a week an article is sold for a tenth less than it cost.', 'D04.06, D04.07'],
            'empty_shelf' => ['Water spoils everything of one article, and its own campaign goes on spending until new goods arrive.', 'Scenario B, D03.04, D06.06'],
            'budget_doubled' => ['The daily budget of one campaign is doubled, and the orders it claims do not follow.', 'Scenario B, D03.03, D03.04'],
            'bad_lot' => ['The pieces of one lot come back from customers as faulty.', 'D06.17, D04.08'],
            'freight_spread' => ['The freight of a light article and a heavy one was spread by pieces, half to each, and not by what they weigh.', 'Scenario C, D06.05'],
            'cod_kept' => ['A carrier hands cash over nineteen days after the first of it was collected, and usually within eleven.', 'Scenario C, D05.11'],
            'restricted' => ['A part of what the bank account holds may not be used.', 'Scenario C, D05.01'],
            'silent_store' => ['The marketplace has told nothing since a noon six days ago. Its payouts still reach the bank.', 'Scenario E, D01.13, D05.14'],
            'right_ends' => ['The right to read the social platform ends in nine days.', 'Scenario E, D01.08'],
            'no_rate' => ['One bill is in Swedish crowns, for which there is no rate. What it is in dinars is not known, and not nought.', 'D05.06'],
            'dispute' => ['A customer disputes a payment, and the answer is due in three days.', 'D05.10'],
            'ads_corrected' => ['The social platform told a week too well and corrects it: fewer orders and more money.', 'D03.05, D02.09'],
            'table_contradicts' => ['A table typed by hand says ten dinars more for one order than the shop does.', 'D02.07'],
            'lot_ends' => ['A lot ends in twenty-four days, and more of it lies there than is sold until then.', 'Scenario C, D06.08'],
        ],
        'serves' => [
            'billed_twice' => ['A subscriber was billed twice for one month, and paid both.', 'Scenario D, D07.01, D11.01'],
        ],
        'both' => [
            'idle_server' => ['A server nobody uses costs the same each month.', 'Scenario G, D07.19, D08.02'],
            'unused_seats' => ['Of twenty-five seats of a tool nine are used.', 'D07.16, D08.11'],
            'model_asked_thrice' => ['From a day on a program asks the language model three times for each answer.', 'D07.08'],
            'service_down' => ['The checkout did not answer for 47 minutes.', 'D07.09'],
            'not_watched' => ['For seven hours nobody watched the interface. It was not down: it is not known.', 'Scenario E, D07.09'],
        ],
        'books' => [
            'in_odoo_twice' => ['Three orders of the shop stand in Odoo twice under one number, the second time with another amount.', 'D02.03, D02.05'],
            'not_in_odoo' => ['Most orders of the shop do not stand in Odoo.', 'D02.05, D11.01'],
        ],
    ];

    /** @var array<string, array{days: list<string>, source: string, dataset: string, keys: list<string>, figures: array<string, string>}> */
    private array $told = [];

    /** @var array<string, mixed> */
    private array $kept = [];

    /** @var array<string, int> */
    private array $articles = [];

    /** @var array{0: int, 1: int} */
    private array $lightAndHeavy = [0, 1];

    public function __construct(private readonly Plan $plan)
    {
        if ($plan->trades) {
            $this->castThem();
        }

        $this->tell('right_ends', [$plan->until + self::RIGHT_ENDS_IN], 'social', '', [], ['days_left' => (string) self::RIGHT_ENDS_IN]);
    }

    /** Which article plays which part: those that sell well and whose cost is known, each only once. */
    private function castThem(): void
    {
        $all = array_filter($this->plan->products, static fn (array $one): bool => $one['cost'] !== null && $one['sku'] !== 'ABC');
        uasort($all, static fn (array $one, array $other): int => $one['price'] <=> $other['price'] ?: strcmp($one['sku'], $other['sku']));
        $free = array_keys($all);

        if (count($free) < 6) {
            throw new LogicException('Six articles with a cost are needed for the stories.');
        }

        foreach (['bad_lot' => 0, 'empty_shelf' => 1, 'below_cost' => 2, 'lot_ends' => 3] as $story => $which) {
            $this->articles[$story] = $free[$which];
        }

        $rest = array_slice($free, 4);
        usort($rest, fn (int $one, int $other): int => $this->plan->products[$one]['grams'] <=> $this->plan->products[$other]['grams'] ?: $one <=> $other);
        $this->lightAndHeavy = [$rest[0], $rest[count($rest) - 1]];
    }

    public function article(string $story): int
    {
        return $this->articles[$story];
    }

    /** @return array{0: int, 1: int} */
    public function lightAndHeavy(): array
    {
        return $this->lightAndHeavy;
    }

    /** What is asked for more than usual on a day, by article. @return array<int, int> */
    public function moreWanted(int $day): array
    {
        $ago = $this->plan->until - $day;

        return ($ago <= self::BELOW_COST[0] && $ago >= self::BELOW_COST[1] ? [$this->articles['below_cost'] => 4] : []) + ($ago <= self::BAD_LOT[0] && $ago >= self::BAD_LOT[1] ? [$this->articles['bad_lot'] => 3] : []);
    }

    /** The first day of the last month of which at least a fortnight is over. */
    public function feeRises(): int
    {
        return Calendar::month($this->plan->until - 14);
    }

    /**
     * @template T
     *
     * @param  T  $what
     * @return T
     */
    public function keep(string $name, mixed $what): mixed
    {
        return $this->kept[$name] = $what;
    }

    public function kept(string $name): mixed
    {
        return $this->kept[$name] ?? throw new LogicException("Nobody kept {$name}.");
    }

    public function keptOr(string $name, mixed $else = null): mixed
    {
        return $this->kept[$name] ?? $else;
    }

    public function isTold(string $story): bool
    {
        return isset($this->told[$story]);
    }

    /**
     * @param  list<int>  $days  counted from 1970
     * @param  list<string>  $keys  where it is seen
     * @param  array<string, string>  $figures
     */
    public function tell(string $story, array $days, string $source, string $dataset, array $keys, array $figures): void
    {
        if (! in_array($story, $this->ofThisCompany(), true)) {
            return;
        }

        if ($this->isTold($story)) {
            throw new LogicException("{$story} happened twice.");
        }

        $this->told[$story] = ['days' => array_map(Calendar::told(...), $days), 'source' => $source, 'dataset' => $dataset, 'keys' => $keys, 'figures' => $figures];
    }

    /** @return list<string> */
    public function ofThisCompany(): array
    {
        return array_keys(($this->plan->trades ? self::ALL['trades'] : []) + ($this->plan->subscribersADay > 0 ? self::ALL['serves'] : []) + self::ALL['both'] + ($this->plan->mirror === [] ? [] : self::ALL['books']));
    }

    /** What the business itself tells. The last two are told by whoever writes into the mirror. */
    public function areAllThere(): void
    {
        $missing = array_diff($this->ofThisCompany(), array_keys($this->told), array_keys(self::ALL['books']));

        if ($missing !== []) {
            throw new LogicException('Did not happen: '.implode(', ', $missing).'.');
        }
    }

    /** @return array<string, array{days: list<string>, source: string, dataset: string, keys: list<string>, figures: array<string, string>}> */
    public function all(): array
    {
        return $this->told;
    }
}
