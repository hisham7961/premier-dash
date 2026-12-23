<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Legal\WindowOfBooks;
use App\Models\LegalEntityRegistration;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Since when an entity is over a limit, and the times before that it was over it and fell back.
 *
 * Which of them still asks something is answered in one place, {@see self::unanswered()}, for the duty of
 * tonight, the page of limits, the watch on them and the look back.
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
     * @param  list<self>  $passings  every time it was passed since then, the oldest first, the one above among them
     * @param  string|null  $endedOn  the last day of it, where the entity fell back since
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
        public array $passings = [],
        public ?string $endedOn = null,
    ) {}

    /** Whether it is the day itself, and not only the first one the entity was certainly over the limit. */
    public function isExact(): bool
    {
        return $this->on !== null && in_array($this->because, [null, LimitPassages::LAW_BEGAN], true);
    }

    /** The passings from a day on, as if nobody had looked further back. */
    public function from(string $day): self
    {
        return new self(
            $this->on, $this->because, $this->law, $this->figure, $this->isAtLeast, $this->earlier, $this->lookedFrom, $this->open,
            array_values(array_filter($this->passings, static fn (self $one): bool => $one->on?->toDateString() >= $day)), $this->endedOn,
        );
    }

    /**
     * The oldest passing that no registration followed, or null where each was answered by one or never
     * asked for anything any more.
     *
     * The day a limit is passed is what a law counts from, and passing it again gives nobody more time.
     * Falling back under it ends the duty only where the law of that day says so: of a rule that does not,
     * nobody can say that it does.
     *
     * @param  Collection<int, LegalEntityRegistration>  $registrations  those for the tax of the limit in its place
     */
    public function unanswered(Collection $registrations, string $asOf): ?self
    {
        return array_find($this->passings, static fn (self $one): bool => ! $one->isEndedByItsLaw() && ! $registrations->contains(static fn (LegalEntityRegistration $row): bool => self::follows($row, (string) $one->on?->toDateString(), $asOf)));
    }

    /**
     * The same, or else the oldest that a registration did follow, for a look back that shows both.
     *
     * @param  Collection<int, LegalEntityRegistration>  $registrations
     */
    public function toBeTold(Collection $registrations, string $asOf): ?self
    {
        return $this->unanswered($registrations, $asOf) ?? array_find($this->passings, static fn (self $one): bool => ! $one->isEndedByItsLaw());
    }

    private function isEndedByItsLaw(): bool
    {
        return $this->endedOn !== null && ($this->law?->outcome['ends_when_below'] ?? null) === true;
    }

    /** Whether the company was registered on some day between two. */
    private static function follows(LegalEntityRegistration $row, string $passed, string $asOf): bool
    {
        $since = max($passed, (string) ($row->effective_from ?? $row->registered_on)?->toDateString());

        return $since <= $asOf && $row->coveredOn($since);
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
