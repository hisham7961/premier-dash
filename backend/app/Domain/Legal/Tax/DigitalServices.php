<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\DeterminationView;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RatesForEntity;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tax on services supplied over a network, in each country the customers are in.
 *
 * Two things have to be known about a sale before it is part of this base, and the books hold
 * neither: that what was sold is a service supplied online, which a person classifies, and which
 * country taxes it, which an approved rule on the place of supply answers. A sale missing either
 * leaves the whole figure unavailable and says which was missing, because a base over the sales
 * somebody happened to classify would be read as the base.
 *
 * A sale to a customer in the entity's own country crosses no border, so there is no place to work
 * out: it is supplied there.
 */
final readonly class DigitalServices
{
    /** What a sale is waiting for. */
    public const NOT_CLASSIFIED = 'nobody_has_said_what_was_sold';

    public const NO_CUSTOMER_COUNTRY = 'the_customers_country_is_not_recorded';

    public const NOT_ASKED = 'the_place_of_supply_has_not_been_asked';

    public const NOT_SETTLED = 'the_place_of_supply_is_not_settled';

    public function __construct(private RulesInForce $rules = new RulesInForce) {}

    /**
     * @param  list<int>  $companies  the entity's verified companies
     * @return array{base: Metric, estimated: Metric, places: list<array<string, mixed>>, waiting_for: list<array<string, mixed>>, rules: list<array<string, mixed>>, ambiguous: list<array{rule_key: string, rule_id: int, version_ids: list<int>}>}
     */
    public function of(LegalEntity $entity, array $companies, string $from, string $to, ?string $currency): array
    {
        $refused = EntityBooks::whyNothingCanBeAdded($companies, $currency, $from);

        if ($refused !== null) {
            return ['base' => $refused, 'estimated' => $refused, 'places' => [], 'waiting_for' => [], 'rules' => [], 'ambiguous' => []];
        }

        $sales = $this->sales($entity, $companies, $from, $to);
        $home = strtoupper(trim((string) $entity->country_code));
        $register = Jurisdiction::query()->where('level', 'country')->pluck('id', 'country_code');
        [$placed, $waiting] = self::sorted($entity, $sales, $home, $register);

        $places = [];
        $rules = [];
        $ambiguous = [];

        foreach ($placed as $id => $rows) {
            $answer = $this->inPlace($entity, Jurisdiction::query()->findOrFail($id), $rows, $from, $to, (string) $currency);
            $places[] = $answer['place'];
            array_push($rules, ...$answer['rules']);
            array_push($ambiguous, ...$answer['ambiguous']);
        }

        // A country customers may be in is asked too, so that a rule nobody could apply is still named.
        $asked = array_keys($placed);

        foreach (array_unique(array_filter([$entity->jurisdiction_id, ...array_column($waiting, 'where')])) as $id) {
            if (! in_array((int) $id, $asked, true)) {
                $found = $this->ratesIn((int) $id, $entity, $from, $to);
                array_push($rules, ...$found['rules']);
                array_push($ambiguous, ...$found['ambiguous']);
            }
        }

        $base = self::baseOf($places, $waiting, (string) $currency);

        return [
            'base' => $base,
            'estimated' => self::estimateOf($base, $places, $rules, $ambiguous, (string) $currency, $to),
            'places' => $places,
            'waiting_for' => array_map(static fn (array $one): array => array_diff_key($one, ['where' => true]), $waiting),
            'rules' => $rules,
            'ambiguous' => $ambiguous,
        ];
    }

    /**
     * What was sold online, or may have been, one row for each document and day.
     *
     * Goods are left out by the books' own product type: something kept in stock is not supplied
     * over a network. A service nobody has classified, or a line naming no product, may be.
     *
     * @param  list<int>  $companies
     * @return Collection<int, \stdClass>
     */
    private function sales(LegalEntity $entity, array $companies, string $from, string $to): Collection
    {
        $kind = 'coalesce(said.supply_kind, class.kind)';

        $lines = DB::table('invoice_items as line')
            ->join('invoices as document', static fn ($join) => $join
                ->on('document.odoo_id', '=', 'line.move_odoo_id')->on('document.odoo_connection_id', '=', 'line.odoo_connection_id'))
            ->leftJoin('partners as customer', static fn ($join) => $join
                ->on('customer.odoo_id', '=', 'document.partner_odoo_id')->on('customer.odoo_connection_id', '=', 'document.odoo_connection_id'))
            ->leftJoin('products as product', static fn ($join) => $join
                ->on('product.odoo_id', '=', 'line.product_odoo_id')->on('product.odoo_connection_id', '=', 'line.odoo_connection_id'))
            ->leftJoin('cross_border_facts as said', static fn ($join) => $join
                ->on('said.invoice_id', '=', 'document.id')->where('said.legal_entity_id', $entity->id)
                ->whereNull('said.superseded_by_id')->where('said.provenance', '<>', LegalFactKey::AI_PROPOSED))
            ->leftJoin('supply_classifications as class', static fn ($join) => $join
                ->on('class.product_id', '=', 'product.id')->where('class.legal_entity_id', $entity->id)
                ->whereNull('class.superseded_by_id')->where('class.provenance', '<>', LegalFactKey::AI_PROPOSED)
                ->on('class.effective_from', '<=', 'document.invoice_date')
                ->where(static fn ($q) => $q->whereNull('class.effective_to')->orWhereColumn('class.effective_to', '>=', 'document.invoice_date')))
            ->leftJoin('cross_border_determinations as answer', static fn ($join) => $join
                ->on('answer.subject_id', '=', 'document.id')->where('answer.legal_entity_id', $entity->id)
                ->where('answer.subject_type', CrossBorderVocabulary::ABOUT_AN_INVOICE)
                ->where('answer.question', CrossBorderVocabulary::PLACE_OF_SUPPLY)
                ->whereNull('answer.superseded_by_id'))
            ->whereIn('line.company_id', $companies)
            ->whereNull('line.removed_at')
            ->whereIn('line.move_type', Invoice::CUSTOMER_TYPES)
            ->where('line.move_state', 'posted')
            ->whereNotNull('line.invoice_date')
            ->whereBetween('line.invoice_date', [$from, $to])
            ->where(static fn ($q) => $q
                ->whereRaw($kind.' = ?', [CrossBorderVocabulary::ELECTRONICALLY_SUPPLIED])
                ->orWhereRaw($kind." is null and coalesce(product.product_type, 'service') <> 'consu'"));

        InvoiceItem::commercialLineCondition($lines, 'line.display_type');

        return $lines
            ->groupByRaw("document.id, line.company_id, line.invoice_date, line.currency_code, {$kind}, said.customer_country, customer.country_code, answer.status, answer.jurisdiction_id, answer.id")
            ->orderBy('line.invoice_date')->orderBy('document.id')
            ->selectRaw("document.id as document, line.company_id, line.invoice_date as day, line.currency_code as code, {$kind} as kind,
                upper(coalesce(said.customer_country, customer.country_code, '')) as country, answer.status, answer.jurisdiction_id, answer.id as answer_id,
                sum(line.price_subtotal * line.sign) as amount, count(*) as lines")
            ->get();
    }

    /**
     * The sales by the country that taxes each, and what the rest are waiting for.
     *
     * @param  Collection<int, \stdClass>  $sales
     * @param  Collection<string, int>  $register  country code => its entry on the register
     * @return array{0: array<int, list<\stdClass>>, 1: list<array{key: string, documents: int, names: list<string>, text: string, text_ar: string, where: int|null}>}
     */
    private static function sorted(LegalEntity $entity, Collection $sales, string $home, Collection $register): array
    {
        $placed = [];
        $waiting = [];

        foreach ($sales as $row) {
            $isAtHome = $row->country !== '' && $row->country === $home && $register->has($home);
            $settled = $row->status === CrossBorderVocabulary::DETERMINED && $row->jurisdiction_id !== null;

            if ($row->kind !== null && ($isAtHome || $settled)) {
                // An answer that was given stands over the address: a person or a rule looked at it.
                $placed[(int) ($settled ? $row->jurisdiction_id : $register[$home])][] = $row;

                continue;
            }

            $key = match (true) {
                $row->kind === null => self::NOT_CLASSIFIED,
                $row->country === '' => self::NO_CUSTOMER_COUNTRY,
                $row->answer_id === null => self::NOT_ASKED,
                default => self::NOT_SETTLED,
            };

            $waiting[$key]['documents'][(int) $row->document] = true;
            $waiting[$key]['answers'][] = $row->answer_id;
            $waiting[$key]['where'] = $row->country === '' ? null : ($register[$row->country] ?? null);
        }

        $told = [];

        foreach ($waiting as $key => $one) {
            $why = $key === self::NOT_SETTLED ? self::whyNotSettled($entity, array_values(array_filter($one['answers']))) : [];
            $count = count($one['documents']);

            $told[] = [
                'key' => $key,
                'documents' => $count,
                'names' => array_values(array_unique(array_merge(...array_column($why, 'names')))),
                'text' => trim(trans_choice('legal.digital_services_waiting.'.$key, $count, ['count' => $count], 'en').' '.implode(' ', array_unique(array_column($why, 'text')))),
                'text_ar' => trim(trans_choice('legal.digital_services_waiting.'.$key, $count, ['count' => $count], 'ar').' '.implode(' ', array_unique(array_column($why, 'text_ar')))),
                'where' => $one['where'],
            ];
        }

        return [$placed, $told];
    }

    /**
     * What the stored answers say is missing: whether the customer is a business, say.
     *
     * @param  list<int>  $answers
     * @return list<array{key: string, names: list<string>, text: string, text_ar: string}>
     */
    private static function whyNotSettled(LegalEntity $entity, array $answers): array
    {
        $places = Jurisdiction::query()->get(['id', 'code', 'country_code', 'level', 'name', 'name_ar'])->keyBy('id');

        return DB::table('cross_border_determinations')->where('legal_entity_id', $entity->id)
            ->whereIn('id', array_unique($answers))->orderBy('id')->pluck('result')
            ->flatMap(static fn (string $result): array => DeterminationView::reasons(json_decode($result, true)['reasons'] ?? [], $places))
            ->all();
    }

    /**
     * @param  list<\stdClass>  $rows
     * @return array{place: array<string, mixed>, rules: list<array<string, mixed>>, ambiguous: list<array{rule_key: string, rule_id: int, version_ids: list<int>}>}
     */
    private function inPlace(LegalEntity $entity, Jurisdiction $place, array $rows, string $from, string $to, string $currency): array
    {
        $rates = $this->ratesIn((int) $place->id, $entity, $from, $to);
        $in = TaxCurrency::statedBy(RatesInForce::in($this->rules, (int) $place->id, TaxType::DIGITAL_SERVICES, $from, $to)->governing(), $currency, $to);
        $parts = [];

        foreach ($rates['stretches'] as $stretch) {
            $within = array_values(array_filter($rows, static fn (\stdClass $row): bool => $row->day >= $stretch['from'] && $row->day <= $stretch['to']));

            if ($within !== []) {
                $parts[] = [
                    'from' => $stretch['from'], 'to' => $stretch['to'], 'documents' => count(array_unique(array_column($within, 'document'))),
                    ...self::part($within, $stretch['rate'], $in, TaxCurrency::ofTheBooks($currency, $to)),
                ];
            }
        }

        return [
            'place' => [
                'jurisdiction' => DeterminationView::place($place),
                'base' => self::added($rows, TaxCurrency::ofTheBooks($currency, $to)),
                'tax_currency' => $in instanceof TaxCurrency ? $in : null,
                // That country's own tax, in the currency it is charged in.
                'estimated' => self::together($parts),
                'parts' => $parts,
            ],
            'rules' => $rates['rules'],
            'ambiguous' => $rates['ambiguous'],
        ];
    }

    /** @param  list<array<string, mixed>>  $parts */
    private static function together(array $parts): Metric
    {
        $total = null;

        foreach ($parts as $part) {
            $money = $part['estimated']->money();

            if ($money === null) {
                return $part['estimated'];
            }

            $total = $total === null ? $money : $total->plus($money);
        }

        return $total === null
            ? Metric::unavailable(Unavailable::NOTHING_TO_COMPARE, 'Nothing was supplied online there in this period.', [], 'لم تُقدَّم خدمات عبر الإنترنت هناك في هذه الفترة.')
            : Metric::estimated(
                $total, 'The approved rate on the services supplied online to customers there.', [],
                'النسبة المعتمدة على الخدمات المقدَّمة عبر الإنترنت لعملاء هناك.',
            );
    }

    /**
     * What was sold to one country under one state of its law, and the tax on it.
     *
     * @param  non-empty-list<\stdClass>  $rows
     * @param  array{rate: string|null, rule_key: string, rule_version_id: int, pack_version: string, title: string, title_ar: string, terms: RateTerms, relief: array<string, mixed>|null}|Metric  $rate
     * @return array<string, mixed>
     */
    private static function part(array $rows, array|Metric $rate, TaxCurrency|Metric $in, TaxCurrency $books): array
    {
        $working = match (true) {
            $rate instanceof Metric => $rate,
            $in instanceof Metric => $in,
            default => TaxWorking::at(
                array_map(static fn (\stdClass $row): array => [
                    'amount' => (string) $row->amount, 'code' => (string) $row->code, 'date' => (string) $row->day, 'company_id' => (int) $row->company_id,
                ], $rows),
                ['kind' => 'sale_lines', 'count' => (int) array_sum(array_column($rows, 'lines'))],
                $in, $rate,
            ),
        };

        return [
            'base' => $working instanceof TaxWorking ? Metric::ok($working->base) : self::added($rows, $in instanceof TaxCurrency ? $in : $books),
            'rate' => is_array($rate) ? $rate['rate'] : null,
            'rule_key' => is_array($rate) ? $rate['rule_key'] : null,
            'rule_version_id' => is_array($rate) ? $rate['rule_version_id'] : null,
            'relief' => is_array($rate) ? $rate['relief'] : null,
            'estimated' => $working instanceof Metric ? $working : Metric::estimated(
                $working->tax,
                'The approved rate on the services supplied online to customers there.', [],
                'النسبة المعتمدة على الخدمات المقدَّمة عبر الإنترنت لعملاء هناك.',
            ),
            'working' => $working instanceof TaxWorking ? $working : null,
        ];
    }

    /**
     * @return array{stretches: list<array{from: string, to: string, rate: array{rate: string|null, rule_key: string, rule_version_id: int, pack_version: string, title: string, title_ar: string, terms: RateTerms, relief: array<string, mixed>|null}|Metric}>, rules: list<array<string, mixed>>, ambiguous: list<array{rule_key: string, rule_id: int, version_ids: list<int>}>}
     */
    private function ratesIn(int $place, LegalEntity $entity, string $from, string $to): array
    {
        $rates = new RatesForEntity($this->rules);
        $stretches = [];
        $rules = [];
        $ambiguous = [];

        foreach ($this->rules->stretchesOf($place, $from, $to, [RuleOutcome::RATE], RatesForEntity::about(TaxType::DIGITAL_SERVICES, null)) as $stretch) {
            array_push($ambiguous, ...$stretch['ambiguous']);
            $published = [];

            foreach ($stretch['governing'] as [, $version]) {
                $published[(int) $version->id] = (string) $version->packVersion?->version_label;
            }

            // Asked by what was on record on the last day the law stood, as the other taxes are.
            foreach ($rates->all($entity, $place, $stretch['to'], TaxType::DIGITAL_SERVICES, null) as $row) {
                if ($row['version_id'] === null) {
                    continue;
                }

                $rules[$row['version_id']] = [
                    'key' => $row['key'], 'title' => $row['title'], 'title_ar' => $row['title_ar'],
                    'rule_version_id' => $row['version_id'], 'pack_version' => $published[$row['version_id']] ?? '', 'rate' => $row['rate'],
                    'from' => $rules[$row['version_id']]['from'] ?? $stretch['from'], 'to' => $stretch['to'], 'applies' => $row['verdict'],
                ];
            }

            $stretches[] = ['from' => $stretch['from'], 'to' => $stretch['to'], 'rate' => $rates->one($entity, $place, $stretch['to'], TaxType::DIGITAL_SERVICES, null, [
                'No approved rule says whether a digital services tax is charged there.',
                'لا توجد قاعدة معتمدة تبيّن هل تُفرض هناك ضريبة على الخدمات الرقمية.',
            ])];
        }

        return ['stretches' => $stretches, 'rules' => array_values($rules), 'ambiguous' => $ambiguous];
    }

    /**
     * @param  list<array<string, mixed>>  $places
     * @param  list<array{key: string, documents: int, names: list<string>, text: string, text_ar: string, where: int|null}>  $waiting
     */
    private static function baseOf(array $places, array $waiting, string $currency): Metric
    {
        if ($waiting !== []) {
            return Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                implode(' ', array_column($waiting, 'text')),
                ['waiting_for' => array_column($waiting, 'key')],
                implode(' ', array_column($waiting, 'text_ar')),
            );
        }

        $sum = new MoneySum($currency, CurrencyConverter::make());

        foreach ($places as $place) {
            $money = $place['base']->money();

            if ($money === null) {
                return $place['base'];
            }

            $sum->add($money->toDecimalString(), $currency, CarbonImmutable::now());
        }

        return Metric::estimated(
            $sum->total(),
            'Sales somebody classified as supplied online, in the countries an approved rule places them.',
            [],
            'مبيعات صنّفها شخص على أنها مقدَّمة عبر الإنترنت، في الدول التي تضعها فيها قاعدة معتمدة.',
        );
    }

    /**
     * Every place's tax together in the currency of the books, or why there is none to state.
     *
     * Each country's own figure stands in the currency it taxes in. This one is for reading at a
     * glance, so what is in another currency is brought in at the rate of the last day.
     *
     * @param  list<array<string, mixed>>  $places
     * @param  list<array<string, mixed>>  $rules
     * @param  list<array<string, mixed>>  $ambiguous
     */
    private static function estimateOf(Metric $base, array $places, array $rules, array $ambiguous, string $currency, string $to): Metric
    {
        if ($rules === [] && $ambiguous === []) {
            return Metric::unavailable(
                Unavailable::NO_RATE_RULE_IN_FORCE,
                'No approved rule states a digital services tax in any country these sales may be taxed in.', [],
                'لا توجد قاعدة معتمدة تنصّ على ضريبة خدمات رقمية في أي دولة قد تُفرض فيها الضريبة على هذه المبيعات.',
            );
        }

        if (! $base->isAvailable()) {
            return $base;
        }

        $sum = new MoneySum($currency, CurrencyConverter::make());

        foreach ($places as $place) {
            foreach ($place['parts'] as $part) {
                $money = $part['estimated']->money();

                if ($money === null) {
                    return $part['estimated'];
                }

                $sum->addMoney($money, CarbonImmutable::parse($to));
            }
        }

        return ! $sum->isComplete() ? Metric::summed($sum) : Metric::estimated(
            $sum->total(),
            'Each country\'s approved rate on the services supplied online to customers there.', [],
            'نسبة كل دولة المعتمدة على الخدمات المقدَّمة عبر الإنترنت لعملائها.',
        );
    }

    /** @param  list<\stdClass>  $rows */
    private static function added(array $rows, TaxCurrency $in): Metric
    {
        $sum = new MoneySum($in->code, CurrencyConverter::make());

        foreach ($rows as $row) {
            $sum->add((string) $row->amount, (string) $row->code, $in->dayFor((string) $row->day), (int) $row->company_id);
        }

        return $in->refusal(array_column($rows, 'code')) ?? Metric::summed($sum);
    }
}
