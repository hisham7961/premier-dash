<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseTerm;
use Carbon\CarbonImmutable;

/**
 * Something that happened beside what was agreed: a thing to ask about, with the clause it rests on. It says what a person
 * might ask for and until when, and never that somebody owes it: that is for somebody qualified who read the contract.
 */
final readonly class Aside
{
    public const string PAID_ABOVE = 'paid_above';

    public const string NOT_CREDITED = 'not_credited';

    public const string TOOK_MORE = 'took_more';

    public const string BELOW_LEAST = 'below_least';

    public const string DUE_EARLIER = 'due_earlier';

    public const string CAME_LATE = 'came_late';

    public const string DOWN_LONGER = 'down_longer';

    public const string SOLD_WHERE_ANOTHER_DOES = 'sold_where_another_does';

    public const array KINDS = [self::PAID_ABOVE, self::NOT_CREDITED, self::TOOK_MORE, self::BELOW_LEAST, self::DUE_EARLIER, self::CAME_LATE, self::DOWN_LONGER, self::SOLD_WHERE_ANOTHER_DOES];

    /** What belongs to the page of what is bought. The rest belongs to selling. */
    public const array OF_SUPPLY = [self::PAID_ABOVE, self::NOT_CREDITED, self::BELOW_LEAST, self::DUE_EARLIER, self::CAME_LATE];

    /**
     * @param  string  $key  one for one thing, so that it is found once however often it is looked for
     * @param  string  $on  the day it happened or ended, from which the days to ask are counted
     * @param  ?string  $name  the order, bill or store it is about
     * @param  array<string, string|int>  $with  what its sentence is filled with, never an amount
     * @param  ?Money  $worth  what it comes to by the words of the clause; null where they do not say
     * @param  ?EnterpriseTerm  $besides  the clause that says what follows, where it is another one
     */
    public function __construct(public string $kind, public string $key, public EnterpriseTerm $term, public string $on, public ?string $name, public array $with = [], public ?Money $worth = null, public ?string $link = null, public ?EnterpriseTerm $besides = null) {}

    /** What was found, as one sentence. The amount stands beside it and never in it. */
    public function said(): Said
    {
        $with = $this->with + ['name' => $this->name ?? ''];
        isset($with['country']) && $with['country'] = array_combine(['en', 'ar'], array_values(CountryCodes::names((string) $with['country'])));
        $how = match (true) {
            $this->kind === self::CAME_LATE && $with['here'] === 0 => '_still', $this->kind === self::DOWN_LONGER && $with['percent'] !== '' => '_credit', in_array($this->kind, [self::NOT_CREDITED, self::BELOW_LEAST], true) && ! $this->isSure() => '_unsure', default => '',
        };

        return Said::of("enterprise_terms.said.{$this->kind}{$how}", $with);
    }

    /** Whether what it rests on is all there is. */
    public function isSure(): bool
    {
        return ($this->with['sure'] ?? 1) === 1;
    }

    /** What it comes to as a figure, which is as sure as what it was worked out from. */
    public function figure(): ?Metric
    {
        $why = static fn (string $locale): string => (string) __('enterprise_terms.because.not_sure', locale: $locale);

        return $this->worth === null ? null : ($this->isSure() ? Metric::ok($this->worth) : Metric::ok($this->worth)->doubted($why('en'), $why('ar')));
    }

    /** The last day to ask by the clause that says what follows, or by the one it is about; null where neither says one. */
    public function askUntil(): ?string
    {
        $days = $this->besides?->claim_days ?? $this->term->claim_days;

        return $days === null ? null : CarbonImmutable::parse($this->on)->addDays($days)->toDateString();
    }
}
