<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\RelatedParties;
use App\Domain\Legal\CrossBorder\TwoSides;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Money\Money;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\RelatedParty;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Whom an entity dealt with over a period, as a page shows it: one line for each country, with what of
 * its sales went to businesses and what to individuals, one for each state, and one for each of the
 * owner's other entities, with the documents behind every line.
 *
 * The figures are the ones a rule is told, worked out by {@see Dealings} from the same answers. Each
 * part of the books costs its own permission, and a part that is withheld says so where it would
 * stand.
 */
final readonly class DealingsShown
{
    private const SALES = DealingFigure::FROM_SALES;

    private const OWN = DealingFigure::FROM_OWN;

    private const OF_A_RULE = 'monitoring.gap.';

    public function __construct(private DealingsInTheBooks $books, private TwoSides $sides, private RelatedParties $parties) {}

    /**
     * @param  list<int>  $companies  the books asked about: all of the entity's, or one company's
     * @return array<string, mixed>
     */
    public function over(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, User $reader): array
    {
        $currency = EntityBooks::currencyFor($entity, $companies);
        $why = static fn (string $what): ?Metric => EntityBooks::whyNothingCanBeAdded(
            $companies, $currency, $from->toDateString(), EntityBooks::CHOOSE_ONE, $what, $entity, OwnBooks::DEALINGS,
        );
        $whyNoDocuments = $why(EntityBooks::DOCUMENTS);
        $whyNoPayments = $why(EntityBooks::PAYMENTS);
        $home = strtoupper(trim((string) $entity->country_code));

        $may = [
            self::SALES => $reader->hasPermission(Dealings::permissionFor(self::SALES)),
            'received' => $reader->hasPermission(Dealings::permissionFor(DealingFigure::FROM_PAYMENTS, 'received')),
            'paid' => $reader->hasPermission(Dealings::permissionFor(DealingFigure::FROM_PAYMENTS, 'paid')),
            self::OWN => $reader->hasPermission(Dealings::permissionFor(self::OWN)),
        ];

        $sold = fn (string $by): array|Metric|null => $may[self::SALES] && $whyNoDocuments === null
            ? $this->books->sales($companies, $from, $to, (string) $currency, $reader, $by) : null;
        $sales = $sold(DealingsInTheBooks::BY_CUSTOMER);
        $byState = is_array($sales) ? $sold(DealingsInTheBooks::BY_STATE) : [];
        $payments = ($may['received'] || $may['paid']) && $whyNoPayments === null ? $this->books->payments($companies, $from, $to, (string) $currency) : null;
        $own = $may[self::OWN] && $whyNoDocuments === null ? $this->withOwn($entity, $companies, $from, $to, (string) $currency) : null;

        $payments = $payments === null ? null : [
            // A side this reader may not see is dropped before anything is made of it.
            'rows' => array_values(array_filter($payments['rows'], static fn (array $row): bool => $may[$row['side']])),
            'unsorted' => $payments['unsorted'],
        ];

        $countries = self::byCountry(is_array($sales) ? $sales : [], $payments['rows'] ?? [], $home, (string) $currency);

        return [
            'currency' => $currency,
            'home' => $home === '' ? null : ['code' => $home, ...RuleWords::country($home)],
            'parts' => [
                self::SALES => self::part($may[self::SALES], $whyNoDocuments ?? ($sales instanceof Metric ? $sales : null), 'sales')
                    + ($sales === null || $sales instanceof Metric ? [] : [
                        'total' => self::known(KnownAmount::exactly(Dealings::added([...array_column($sales, 'invoiced'), ...array_column($sales, 'credited')], (string) $currency))),
                        'abroad' => self::known($home === '' ? self::noHome() : Dealings::outOfSales(
                            $sales, Dealings::isMeant(DealingFigure::catalogue()[DealingFigure::SALES_ABROAD], $entity), (string) $currency,
                        )),
                        'invoices' => array_sum(array_column($sales, 'invoices')),
                        // With the customers of whom Odoo says too little by themselves, on neither side.
                        'customers' => self::byCustomer($sales, (string) $currency),
                    ]),
                'received' => $this->movement($entity, 'received', $may['received'], $whyNoPayments, $payments, $home, (string) $currency),
                'paid' => $this->movement($entity, 'paid', $may['paid'], $whyNoPayments, $payments, $home, (string) $currency),
                self::OWN => self::part($may[self::OWN], $whyNoDocuments, 'own_entities'),
            ],
            'countries' => $countries,
            'states' => [
                'why' => $byState instanceof Metric ? $byState->jsonSerialize() : null,
                'rows' => is_array($byState) ? self::byState($byState, array_column(array_column($countries, 'country'), 'code'), (string) $currency) : [],
            ],
            'own_entities' => $own ?? [],
        ];
    }

    /**
     * The documents or payments behind one line, or null where this reader may not see that part.
     *
     * A list adds nothing up, so it is of whichever of the entity's books this reader holds.
     *
     * @param  Collection<int, Company>  $companies  those books
     * @return array{page: LengthAwarePaginator<int, object>, rows: list<array<string, mixed>>}|null
     */
    public function behind(DealingLine $line, LegalEntity $entity, Collection $companies, CarbonImmutable $from, CarbonImmutable $to, User $reader, int $perPage): ?array
    {
        if (! $reader->hasPermission(Dealings::permissionFor($line->of, $line->side))) {
            return null;
        }

        $page = $this->books->behind($line, $entity, $companies->modelKeys(), $from, $to, $perPage);
        $found = collect($page->items());
        $mayName = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
        $byId = $companies->keyBy('id');
        $parties = RelatedParty::query()->where('legal_entity_id', $entity->id)->whereKey($found->pluck('party_id')->filter()->unique())->get()->keyBy('id');

        return ['page' => $page, 'rows' => $found->map(function (object $row) use ($mayName, $byId, $parties, $reader): array {
            $party = $parties->get((int) $row->party_id);
            $amount = Money::of((string) $row->amount, (string) $row->currency_code);

            return [
                'what' => (string) $row->what,
                'id' => (int) $row->id,
                'name' => $row->name,
                'reference' => $row->reference,
                'on' => substr((string) $row->on_day, 0, 10),
                'side' => (string) $row->side,
                'reverses' => (bool) $row->reverses,
                'company' => ['id' => (int) $row->company_id, 'name' => $byId->get((int) $row->company_id)?->displayName()],
                'party' => match (true) {
                    $party !== null => $this->parties->mayName($party, $reader) ? $party->name : null,
                    default => $mayName ? $row->party : null,
                },
                'country' => $row->country === null ? null : ['code' => (string) $row->country, ...RuleWords::country((string) $row->country)],
                // Of a sale: the state on the address, and whether Odoo says it was to a business.
                'state' => $row->state ?? null,
                'customer' => $row->customer ?? null,
                'amount' => Metric::ok($row->reverses ? $amount->negated() : $amount)->jsonSerialize(),
            ];
        })->all()];
    }

    /**
     * What was done with each of the owner's other entities that this reader holds.
     *
     * The others are not mentioned: to somebody who may not open one, nothing here says that its
     * books are on this platform. The note under the table says that such a line would be missing,
     * whether or not one is.
     *
     * @param  list<int>  $companies
     * @return list<array<string, mixed>>
     */
    private function withOwn(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency): array
    {
        $lines = [];

        foreach ($this->books->ownEntities($entity, $companies, $from, $to, $currency) as $row) {
            $other = $this->sides->held($row['entity_id']);

            if ($other === null) {
                continue;
            }

            $lines[$row['entity_id']] ??= [
                'entity' => ['id' => (int) $other->id, 'name' => $other->name, 'name_ar' => $other->name_ar], 'sold' => null, 'bought' => null,
            ];
            $lines[$row['entity_id']][$row['side']] = ['amount' => $row['amount']->jsonSerialize(), 'documents' => $row['documents']];
        }

        return array_values($lines);
    }

    /**
     * Money received or paid: what of it was with parties abroad, and the largest single payment.
     *
     * @param  array{rows: list<array<string, mixed>>, unsorted: array{paid: int, received: int}}|null  $payments
     * @return array<string, mixed>
     */
    private function movement(LegalEntity $entity, string $side, bool $isOpen, ?Metric $why, ?array $payments, string $home, string $currency): array
    {
        $part = self::part($isOpen, $why, 'payments');

        if (! $isOpen || $payments === null) {
            return $part;
        }

        $anywhere = static fn (?string $where): bool => true;
        $asked = static fn (string $takes, bool $cash = false): array => ['side' => $side, 'takes' => $takes, 'cash' => $cash];

        return $part + [
            'total' => self::known(Dealings::outOfPayments($payments, $asked('all'), $anywhere, $currency)),
            'abroad' => self::known($home === '' ? self::noHome() : Dealings::outOfPayments($payments, $asked('all'), Dealings::isAbroadOf($entity), $currency)),
            'largest' => self::known(Dealings::outOfPayments($payments, $asked('largest'), $anywhere, $currency)),
            'largest_in_cash' => self::known(Dealings::outOfPayments($payments, $asked('largest', cash: true), $anywhere, $currency)),
            // Odoo has not said of these whether the money left the company at all.
            'unsorted' => $payments['unsorted'][$side],
        ];
    }

    /** @return array<string, mixed> whether a part of the books is open to the reader, why it says nothing, and what it is read from */
    private static function part(bool $isOpen, ?Metric $why, string $source): array
    {
        $said = static fn (string $locale): string => (string) __('legal_cross_border.dealings.source.'.$source, [], $locale);

        return [
            'is_open' => $isOpen,
            'why' => $isOpen ? $why?->jsonSerialize() : null,
            'source' => $said('en'),
            'source_ar' => $said('ar'),
        ];
    }

    /**
     * One line for each country anything was done with. The entity's own comes first, and what has
     * no country on record comes last, where it is counted with none of them.
     *
     * @param  list<array<string, mixed>>  $sales
     * @param  list<array<string, mixed>>  $payments
     * @return list<array<string, mixed>>
     */
    private static function byCountry(array $sales, array $payments, string $home, string $currency): array
    {
        $lines = [];
        $parts = [];

        foreach ($sales as $row) {
            $part = &$parts[(string) $row['country']]['sales'];
            $part['rows'][] = $row;
            $part['amounts'] = [...$part['amounts'] ?? [], $row['invoiced'], $row['credited']];
            $part['documents'] = ($part['documents'] ?? 0) + $row['invoices'] + $row['credit_notes'];
            unset($part);
        }

        foreach ($payments as $row) {
            $part = &$parts[(string) $row['country']][$row['side']];
            $part['amounts'][] = $row['total'];
            $part['documents'] = ($part['documents'] ?? 0) + $row['payments'];
            unset($part);
        }

        foreach ($parts as $code => $of) {
            $code = (string) $code;
            $amounts = array_map(static fn (array $part): Metric => Dealings::added($part['amounts'], $currency), $of);
            $lines[] = [
                'country' => $code === '' ? null : ['code' => $code, ...RuleWords::country($code)],
                'is_home' => $code !== '' && $code === $home,
                'order' => [
                    $code === '' ? 1 : 0, $code === $home ? 0 : 1,
                    ...array_map(static fn (string $part): string => ($amounts[$part] ?? null)?->money()?->toDecimalString() ?? '0', ['sales', 'received', 'paid']),
                ],
                ...array_map(static fn (string $part): ?array => isset($of[$part]) ? [
                    'amount' => $amounts[$part]->jsonSerialize(), 'documents' => $of[$part]['documents'],
                    ...($part === 'sales' ? [
                        'invoices' => array_sum(array_column($of[$part]['rows'], 'invoices')),
                        'customers' => self::byCustomer($of[$part]['rows'], $currency),
                    ] : []),
                ] : null, ['sales' => 'sales', 'received' => 'received', 'paid' => 'paid']),
            ];
        }

        usort($lines, static fn (array $a, array $b): int => [$a['order'][0], $a['order'][1]] <=> [$b['order'][0], $b['order'][1]]
            ?: self::larger($a['order'], $b['order'])
            ?: ($a['country']['code'] ?? '') <=> ($b['country']['code'] ?? ''));

        return array_map(static fn (array $line): array => array_diff_key($line, ['order' => true]), $lines);
    }

    /**
     * What some rows of sales come to, on how many documents, and how many sales they are.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{amount: array<string, mixed>, documents: int, invoices: int}
     */
    private static function sold(array $rows, string $currency): array
    {
        $invoices = array_sum(array_column($rows, 'invoices'));

        return [
            'amount' => Dealings::added([...array_column($rows, 'invoiced'), ...array_column($rows, 'credited')], $currency)->jsonSerialize(),
            'documents' => $invoices + array_sum(array_column($rows, 'credit_notes')),
            'invoices' => $invoices,
        ];
    }

    /**
     * The same for each kind of customer, or null for a kind nothing was sold to.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, array{amount: array<string, mixed>, documents: int, invoices: int}|null>
     */
    private static function byCustomer(array $rows, string $currency): array
    {
        $of = [];

        foreach (DealingFigure::CUSTOMERS as $who) {
            $theirs = array_values(array_filter($rows, static fn (array $row): bool => $row['customer'] === $who));
            $of[$who] = $theirs === [] ? null : self::sold($theirs, $currency);
        }

        return $of;
    }

    /**
     * One line for each state sold into, in the words Odoo has for it, and one for the customers of the
     * same country who have none. A country where nobody has one is left to the list by country.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $countries  in the order they are listed in
     * @return list<array<string, mixed>>
     */
    private static function byState(array $rows, array $countries, string $currency): array
    {
        $lines = [];

        foreach ($countries as $code) {
            $there = array_values(array_filter($rows, static fn (array $row): bool => $row['country'] === $code));

            if (array_filter(array_column($there, 'state')) === []) {
                continue;
            }

            usort($there, static fn (array $a, array $b): int => [$a['state'] === null, -$a['invoices'], $a['state']] <=> [$b['state'] === null, -$b['invoices'], $b['state']]);

            foreach ($there as $row) {
                $lines[] = ['country' => ['code' => $code, ...RuleWords::country($code)], 'state' => $row['state'], ...self::sold([$row], $currency)];
            }
        }

        return $lines;
    }

    /**
     * @param  array<int, int|string>  $one
     * @param  array<int, int|string>  $other
     */
    private static function larger(array $one, array $other): int
    {
        foreach ([2, 3, 4] as $at) {
            $order = Money::of((string) $other[$at], 'KWD')->compareTo(Money::of((string) $one[$at], 'KWD'));

            if ($order !== 0) {
                return $order;
            }
        }

        return 0;
    }

    /**
     * An amount with what is not certain about it, in words. Between two amounts it is a band, which
     * both clients draw as one. With one end alone it is that amount, said to be the least it can be.
     *
     * @param  string  $sentences  where the reasons are written out: with a rule in mind that asks, or without one
     * @return array{amount: array<string, mixed>, at_least: bool, because: array{code: string, en: string, ar: string}|null}
     */
    public static function known(KnownAmount $known, string $sentences = self::OF_A_RULE): array
    {
        $because = $known->because === null ? null : self::why($known->because, $sentences);
        $amount = $known->upTo === null || $because === null
            ? $known->amount
            : Metric::range($known->amount->money() ?? $known->upTo, $known->upTo, $because['en'], [], $because['ar']);

        return ['amount' => $amount->jsonSerialize(), 'at_least' => ! $known->isExact && $known->upTo === null, 'because' => $because];
    }

    /** Of a figure about what is abroad, where nobody recorded which country is the entity's own. */
    public static function noHome(): KnownAmount
    {
        $said = self::why('this_entity_records_no_country');

        return KnownAmount::unknown(Metric::missing(Unavailable::DATA_NOT_AVAILABLE, $said['en'], $said['ar']), $said['code']);
    }

    /** @return array{code: string, en: string, ar: string} the words a rule's missing figure is explained with */
    private static function why(string $code, string $sentences = self::OF_A_RULE): array
    {
        return [
            'code' => $code,
            'en' => (string) __($sentences.$code, [], 'en'),
            'ar' => (string) __($sentences.$code, [], 'ar'),
        ];
    }
}
