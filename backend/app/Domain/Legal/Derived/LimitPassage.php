<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Legal\WindowOfBooks;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Since when an entity is over a limit, and the times before that it was over it and fell back.
 *
 * The day is one the documents show, or there is none. Where what came just before it is not known, it is
 * the first day the entity was certainly over the limit, and it may have passed it earlier.
 */
final readonly class LimitPassage
{
    /**
     * @param  CarbonImmutable|null  $on  null where the entity is not over the limit on the day asked about, or nobody can say
     * @param  string|null  $because  why it may have been earlier, why there is none, or what else is known of the day
     * @param  LegalRuleVersion|null  $law  the version that was the law on that day
     * @param  BigDecimal|null  $figure  what is certain of the figure on that day, over the window that ends on it
     * @param  bool  $isAtLeast  whether it may have been more than that
     * @param  list<array{from: string, to: string, from_is_exact: bool, to_is_exact: bool}>  $earlier  the latest first
     * @param  string  $lookedFrom  the first day anybody looked at
     * @param  string|null  $open  why nobody knows how some day since then stood, or null where every one is settled
     */
    public function __construct(
        public ?CarbonImmutable $on,
        public ?string $because,
        public ?LegalRuleVersion $law,
        public ?BigDecimal $figure,
        public bool $isAtLeast,
        public array $earlier,
        public string $lookedFrom,
        public ?string $open = null,
    ) {}

    /** Whether it is the day itself, and not only the first one the entity was certainly over the limit. */
    public function isExact(): bool
    {
        return $this->on !== null && in_array($this->because, [null, LimitPassages::LAW_BEGAN], true);
    }

    /**
     * Why no last day to register can be counted from it, in the words of a duty with no date.
     *
     * A later day than the true one would be a deadline that is wrong, so none is counted from a day the
     * limit may have been passed before.
     */
    public function whyNoDay(): string
    {
        return match ($this->because) {
            FigureByDay::NOT_READ => 'the_day_it_was_passed_is_in_books_not_read_yet',
            FigureByDay::SILENT_MONTH => 'the_day_it_was_passed_turns_on_months_without_entries',
            Dealings::NO_COUNTRY_ON_SOME, Dealings::NO_STATE_ON_SOME, Dealings::NO_CHARACTER_ON_SOME => 'the_day_it_was_passed_turns_on_customers_without_an_address',
            FigureByDay::NO_RATE => 'the_day_it_was_passed_turns_on_an_exchange_rate',
            FigureByDay::UNTAXED => 'the_day_it_was_passed_turns_on_sales_without_a_tax',
            WindowOfBooks::BEGIN_LATER, WindowOfBooks::BEGIN_AND_NO_FORMATION, WindowOfBooks::NOTHING_POSTED => 'the_day_it_was_passed_may_be_before_the_books_begin',
            WindowOfBooks::NOT_CONFIRMED => 'the_day_it_was_passed_turns_on_a_company_not_confirmed',
            WindowOfBooks::LINES_NEVER_READ, WindowOfBooks::WITHOUT_LINES, WindowOfBooks::CREDIT_WITHOUT_LINES,
            WindowOfBooks::READ_UP_TO => 'the_day_it_was_passed_is_in_books_not_read_yet',
            LimitPassages::LAW_NOT_SETTLED => 'the_law_of_the_days_before_is_not_settled',
            LimitPassages::NOT_SAID => 'the_limit_does_not_say_what_it_is_measured_on',
            default => 'the_books_do_not_show_the_limit_as_passed',
        };
    }
}
