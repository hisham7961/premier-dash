<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\ExchangeRates;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * What the mirrored books hold of whom an entity dealt with, added up, and the records behind it.
 *
 * Sales by country are a figure the analytics engine owns, and this module does not ask that engine:
 * it says here what it needs, and what answers is bound from outside. Every amount comes back in the
 * currency asked for, or as a figure that says which rate is missing. The books passed in lie in one
 * Odoo account and are whole for the days asked about; whoever asks has made sure of both.
 */
interface DealingsInTheBooks
{
    /** What may set the rows of sales apart beside the country: who the customer is, or the state it is in. */
    public const BY_CUSTOMER = 'customer';

    public const BY_STATE = 'state';

    /** What each row may be of, where it is not of the whole of the days asked about. */
    public const EVERY_MONTH = 'month';

    public const EVERY_DAY = 'day';

    /**
     * What customers in each country were invoiced, and what was credited back to them.
     *
     * A customer whose country nobody recorded is a row of its own, with no country, and is never
     * put with the entity's own. One whose state nobody recorded is a row with none, and one of whom
     * Odoo says too little to tell a business from an individual is a row that says so.
     *
     * @param  list<int>  $companies
     * @param  User|null  $reader  who is to be shown it, or null where a rule asks and nobody is
     * @param  string|null  $by  one of the two above, or null for the country alone
     * @param  string|null  $every  whether each month or each day is a row of its own, named in `on`
     * @param  ExchangeRates|null  $at  the rates of each document's own day where they are not those of the books
     * @return list<array{country: string|null, state?: string|null, customer?: string, on?: string, invoices: int, credit_notes: int, invoiced: Metric, credited: Metric}>|Metric why there is none
     */
    public function sales(array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?User $reader, ?string $by = null, ?string $every = null, ?ExchangeRates $at = null): array|Metric;

    /**
     * What was paid and received, by the country of the other party, cash apart.
     *
     * `unsorted` counts what Odoo does not say is a payment to or from somebody: money moved between
     * a company's own accounts looks the same until it does. None of it is in the rows.
     *
     * @param  list<int>  $companies
     * @return array{rows: list<array{side: string, country: string|null, in_cash: bool, payments: int, total: Metric, largest: Metric}>, unsorted: array{paid: int, received: int}}
     */
    public function payments(array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?ExchangeRates $at = null): array;

    /**
     * What was sold to and bought from each of the owner's other entities, out of this one's books
     * alone. The same invoice stands in the other entity's books as a bill, and is not read there.
     *
     * Several contacts of one entity are one row. Which contact is whose is what somebody declared
     * among the related parties, as it stood on the day of the document.
     *
     * @param  list<int>  $companies
     * @return list<array{entity_id: int, side: string, documents: int, amount: Metric}>
     */
    public function ownEntities(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?ExchangeRates $at = null): array;

    /**
     * What a period came to with each related party, by what kind of movement and currency.
     *
     * A party is one contact of one Odoo account, so nothing here is added across accounts, and the books
     * may lie in several. A credit note takes away from what was invoiced.
     *
     * @param  list<int>  $companies
     * @return array<int, list<array{flow: string, currency: string, count: int, amount: Money}>>
     */
    public function withRelated(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * The records one line of those figures was added up from, newest first.
     *
     * @param  list<int>  $companies
     * @return LengthAwarePaginator<int, object>
     */
    public function behind(DealingLine $line, LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, int $perPage): LengthAwarePaginator;
}
