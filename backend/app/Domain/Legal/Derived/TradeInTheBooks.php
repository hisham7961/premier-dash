<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\ExchangeRates;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * What the mirrored books hold of what an entity traded in: what each line sold or bought was, what came
 * in from abroad, and what the rest of the platform publishes of expenses, orders and subscriptions.
 *
 * What a line was is what a person said of its document, else what one said of the product as it stood
 * on the day of the document, else the kind Odoo gives the product. Odoo tells goods from a service and
 * nothing finer. What a model proposed and nobody accepted says nothing.
 *
 * Every row says in `counts` whether it belongs to what is asked about: true, or the reason nobody can
 * say, one of the constants of {@see Traded}. What does not belong is left out. The books passed in lie
 * in one Odoo account and are whole for the days asked about; whoever asks has made sure of both.
 *
 * `$at` are the rates of each document's own day, where they are not those of the books: the law behind a
 * limit may ask for the ones its authority publishes.
 *
 * @phpstan-type Row array{country: string|null, state?: string|null, customer?: string, counts: true|string, invoiced: Metric, credited: Metric}
 */
interface TradeInTheBooks
{
    /**
     * What was sold, by the country of the customer and by who it is or the state it is in.
     *
     * @param  list<int>  $companies
     * @param  string  $by  {@see DealingsInTheBooks::BY_CUSTOMER} or {@see DealingsInTheBooks::BY_STATE}
     * @return list<Row>|Metric why there is none
     */
    public function sold(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?PartOfTrade $only, string $by, ?ExchangeRates $at = null): array|Metric;

    /**
     * What suppliers invoiced, by the country of the supplier: the one of its address, or else the one a
     * person recorded for the document.
     *
     * @param  list<int>  $companies
     * @return list<Row>|Metric
     */
    public function bought(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?PartOfTrade $only, ?ExchangeRates $at = null): array|Metric;

    /**
     * Goods bought that came into the entity's own country, by the country of the supplier.
     *
     * Certain where a person recorded that they were sent from another country and arrived in this one. A
     * supplier abroad whose goods nobody described may have sent them from a store at home, so those are
     * rows nobody can place. One at home whose goods nobody described sent nothing in from abroad.
     *
     * @param  list<int>  $companies
     * @return list<Row>|Metric
     */
    public function broughtIn(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?PartOfTrade $only, ?ExchangeRates $at = null): array|Metric;

    /**
     * What suppliers invoiced with no tax on it in the books, by the country of the supplier.
     *
     * @param  list<int>  $companies
     * @return list<Row>|Metric
     */
    public function untaxed(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?ExchangeRates $at = null): array|Metric;

    /**
     * How many subscriptions of customers are live and had begun by a day, or null where the account of
     * these books was not found to keep any.
     *
     * @param  list<int>  $companies
     */
    public function subscriptions(array $companies, CarbonImmutable $on): ?int;

    /**
     * What the platform publishes over these days under one of {@see DealingFigure::PUBLISHED}.
     *
     * @param  list<int>  $companies
     */
    public function published(string $name, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?ExchangeRates $at = null): Metric;
}
