<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Status\MissingFacts;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Domain\Legal\Tax\TradeLines;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What an entity sold and bought over a period, as a page shows it: goods, services, those supplied
 * online and subscriptions, imports, purchases whose tax the buyer owes, orders and expenses, and its
 * sales by category of products.
 *
 * Each figure is asked of {@see Traded} under the name a rule asks for it by, so whoever writes a rule
 * reads here what it will be told. What is not certain of a figure stands beside it, with what would
 * settle it and where that is done.
 */
final readonly class TradeShown
{
    /** Each line is a figure, and the part of it the line keeps to. */
    private const SOLD = [
        [DerivedFigure::TURNOVER],
        [DerivedFigure::TURNOVER, PartOfTrade::GOODS],
        [DerivedFigure::TURNOVER, PartOfTrade::SERVICES],
        [DerivedFigure::TURNOVER, PartOfTrade::ONLINE],
        [DealingFigure::LIVE_SUBSCRIPTIONS],
    ];

    private const BOUGHT = [
        [DerivedFigure::PURCHASES],
        [DerivedFigure::PURCHASES, PartOfTrade::GOODS],
        [DerivedFigure::PURCHASES, PartOfTrade::SERVICES],
        [DealingFigure::PURCHASES_FROM_ABROAD],
        [DealingFigure::GOODS_BROUGHT_IN],
        [DealingFigure::UNDER_REVERSE_CHARGE],
        [DealingFigure::PURCHASES_ORDERED],
        [DealingFigure::OPERATING_EXPENSES],
    ];

    /** Under which name the rest of the platform publishes a line, where it does. */
    private const PUBLISHED = DealingFigure::PUBLISHED + [DerivedFigure::TURNOVER => 'invoiced_revenue'];

    /** Said of subscriptions, about which there is nothing to do here: Odoo keeps them or it does not. */
    private const NOTHING_TO_DO = [Traded::ONLY_THOSE_IN_ODOO, Traded::NONE_ARE_KEPT];

    /** The rest are told together, with how many they are. */
    private const CATEGORIES_NAMED = 20;

    public function __construct(private TradeInTheBooks $books, private TradeLines $lines) {}

    /**
     * @param  list<int>  $companies  the books asked about: all of the entity's, or one company's
     * @return array{currency: string|null, sold: list<array<string, mixed>>, bought: list<array<string, mixed>>, categories: array<string, mixed>}
     */
    public function over(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, User $reader): array
    {
        $currency = $companies === [] ? OwnBooks::currencyOf($entity) : EntityBooks::currencyFor($entity, $companies);
        $line = fn (array $asked): array => $this->line($asked[0], $asked[1] ?? null, $entity, $companies, $from, $to, $currency, $reader);

        return [
            'currency' => $currency,
            'sold' => array_map($line, self::SOLD),
            'bought' => array_map($line, self::BOUGHT),
            'categories' => $this->byCategory($entity, $companies, $from, $to, $currency, $reader),
        ];
    }

    /**
     * @param  list<int>  $companies
     * @return array<string, mixed>
     */
    private function line(string $figure, ?string $of, LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, ?string $currency, User $reader): array
    {
        $only = $of === null ? null : PartOfTrade::read(['of' => $of]);
        $isOpen = $reader->hasPermission(Traded::permissionFor($figure));
        $ofItsOwn = $companies === [] && $only === null && $figure === DerivedFigure::TURNOVER
            ? OwnBooks::over($entity, $from->toDateString(), $to->toDateString()) : null;
        $closed = $ofItsOwn === null || ! $isOpen ? null : AccountsClosed::whyNotTheTurnoverTo($reader, $entity, $from->toDateString(), $to->toDateString());

        return [
            'key' => $only === null ? $figure : $figure.':'.$only->code(),
            'called' => $only === null ? FigureName::of($figure) : RuleWords::say('part_of_trade.'.$only->of),
            // Of the line before it, and not beside it.
            'is_part' => $only !== null,
            'is_number' => DealingFigure::isANumber($figure),
            'metric' => $only === null ? self::PUBLISHED[$figure] ?? null : null,
            // Where a figure is read is said of one that can be read. The entries of a company not on Odoo leave the rest unsaid.
            'source' => match (true) {
                $ofItsOwn !== null => self::source('own_entries'),
                $companies === [] => null,
                default => self::source(self::readFrom($figure)),
            },
            'is_open' => $isOpen,
            ...($isOpen
                ? $this->told($closed ?? ($ofItsOwn === null
                    ? $this->read($figure, $only, $entity, $companies, $from, $to, $currency)
                    : self::outOf($ofItsOwn)), $entity)
                : ['amount' => null, 'at_least' => false, 'because' => null, 'to_do' => null]),
        ];
    }

    /**
     * What the books say, or why they say nothing.
     *
     * @param  list<int>  $companies
     */
    private function read(string $figure, ?PartOfTrade $only, LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, ?string $currency): KnownAmount|Metric
    {
        $why = EntityBooks::whyNothingCanBeAdded(
            $companies,
            // How many there are takes no currency, and how things stand on a day takes no days before it.
            DealingFigure::isANumber($figure) ? $currency ?? 'count' : $currency,
            (DealingFigure::isOfADay($figure) ? $to : $from)->toDateString(),
            EntityBooks::CHOOSE_ONE, DealingFigure::madeOf($figure), $entity, Traded::unsaidByAnEntry($figure),
        );

        return match (true) {
            $why !== null => $why,
            DealingFigure::isAbroad($figure) && trim((string) $entity->country_code) === '' => DealingsShown::noHome(),
            default => (new Traded($this->books))->figure($figure, $entity, $companies, $from, $to, (string) $currency, only: $only),
        };
    }

    /** All that the entries of a company which is not on Odoo say of what it sold: what came in, and which months they miss. */
    private static function outOf(EntriesRead $entries): KnownAmount
    {
        $turnover = $entries->saysAnything() ? $entries->turnover() : $entries->whyNotWhole();

        return match (true) {
            $entries->isVerified() => KnownAmount::exactly($turnover),
            $entries->hasSomethingInEveryMonth() => KnownAmount::orMore($turnover, 'its_own_books_are_not_known_to_be_complete'),
            default => KnownAmount::orMore($turnover, 'some_months_have_no_entry_in_its_own_books'),
        };
    }

    /** @return array{amount: array<string, mixed>, at_least: bool, because: array<string, string>|null, to_do: array<string, string|null>|null} */
    private function told(KnownAmount|Metric $known, LegalEntity $entity): array
    {
        if ($known instanceof Metric) {
            return ['amount' => $known->jsonSerialize(), 'at_least' => false, 'because' => null, 'to_do' => null];
        }

        return DealingsShown::known($known, 'legal.rule_gap_') + [
            'to_do' => $known->because === null || in_array($known->because, self::NOTHING_TO_DO, true)
                ? null : MissingFacts::whatToDo($known->because, (int) $entity->id),
        ];
    }

    /**
     * What was sold in each category of products, as Odoo writes the path to it, the largest first. What
     * is sold under none stands last, and those beyond the first few are told together.
     *
     * @param  list<int>  $companies
     * @return array<string, mixed>
     */
    private function byCategory(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, ?string $currency, User $reader): array
    {
        $isOpen = $reader->hasPermission(Traded::permissionFor(DerivedFigure::TURNOVER));
        $why = ! $isOpen ? null : EntityBooks::whyNothingCanBeAdded(
            $companies, $currency, $from->toDateString(), EntityBooks::CHOOSE_ONE, EntityBooks::DOCUMENTS, $entity, OwnBooks::TRADED,
        );
        $answer = ['is_open' => $isOpen, 'why' => $why?->jsonSerialize(), 'rows' => [], 'others' => null, 'none' => null];

        if (! $isOpen || $why !== null) {
            return $answer;
        }

        $rates = CurrencyConverter::make();
        $of = [];

        foreach ($this->lines->by([SaleAttribute::PRODUCT_CATEGORY], $companies, $from->toDateString(), $to->toDateString()) as $row) {
            ($of[trim((string) $row->a0)] ??= new MoneySum((string) $currency, $rates))
                ->add((string) $row->base, (string) $row->code, CarbonImmutable::parse((string) $row->date), (int) $row->company_id);
        }

        $of = array_map(Metric::summed(...), $of);
        $none = $of[''] ?? null;
        unset($of['']);

        // One with no rate for its currency comes first: nobody can say that it is a small one.
        uksort($of, static fn (int|string $one, int|string $other): int => match (true) {
            ! $of[$one]->isAvailable(), ! $of[$other]->isAvailable() => $of[$one]->isAvailable() <=> $of[$other]->isAvailable(),
            default => $of[$other]->money()?->compareTo($of[$one]->money()),
        } ?: strcmp((string) $one, (string) $other));

        $rest = array_slice($of, self::CATEGORIES_NAMED, preserve_keys: true);

        return [
            ...$answer,
            'rows' => array_map(
                static fn (int|string $path): array => ['category' => (string) $path, 'amount' => $of[$path]->jsonSerialize()],
                array_keys(array_slice($of, 0, self::CATEGORIES_NAMED, preserve_keys: true)),
            ),
            'others' => $rest === [] ? null : [
                'count' => count($rest), 'amount' => Dealings::added(array_values($rest), (string) $currency)->jsonSerialize(),
            ],
            'none' => $none === null ? null : [
                'amount' => $none->jsonSerialize(), 'to_do' => MissingFacts::whatToDo(Traded::CATEGORY_NOT_SAID, (int) $entity->id),
            ],
        ];
    }

    /** What a line is read from, by the name its sentence goes by. */
    private static function readFrom(string $figure): string
    {
        return match ($figure) {
            DerivedFigure::TURNOVER => 'sales',
            DealingFigure::GOODS_BROUGHT_IN => 'imports',
            DealingFigure::UNDER_REVERSE_CHARGE => 'taxes',
            DealingFigure::PURCHASES_ORDERED => 'orders',
            DealingFigure::OPERATING_EXPENSES => 'expenses',
            DealingFigure::LIVE_SUBSCRIPTIONS => 'subscriptions',
            default => 'purchases',
        };
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function source(string $code): array
    {
        $said = static fn (string $locale): string => (string) __('legal_cross_border.dealings.source.'.$code, [], $locale);

        return ['code' => $code, 'en' => $said('en'), 'ar' => $said('ar')];
    }
}
