<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Research\Allowance;
use App\Domain\Research\PageRead;
use App\Domain\Research\SearchAnswer;
use App\Models\ResearchBudget;

/**
 * The allowance of one run of research, on the account of one company.
 *
 * Every unit is counted in the database before it is used, so several workers may carry one run. It says
 * no in two ways. For a paid source it may say no while free reading goes on; for everything else, and
 * where a person said that a used up budget is the end of it, nothing more is given.
 */
final class RunAllowance implements Allowance
{
    /** As budgets name the search services on the web that are paid by the search. */
    public const PAID_SEARCH = 'search_service';

    private const READING = [self::PAGES, self::BYTES, self::RENDERS];

    private ?UsedUp $no;

    /** Nothing at all is given any more. */
    private bool $isOver;

    private int $pages = 0;

    private int $pagesHeard = 0;

    private ?int $receipt = null;

    /**
     * @param  int|null  $maxAge  how old a kept copy may be, where a budget says
     * @param  int  $priority  1 comes first, 9 last
     */
    public function __construct(
        public readonly Errand $errand,
        private readonly Consumption $consumption,
        private readonly ResearchPauses $pauses,
        private readonly PaysForResearch $ledger,
        private readonly LegalEntityContext $entities,
        ?UsedUp $opening = null,
        public readonly ?int $maxAge = null,
        public readonly int $priority = 5,
    ) {
        $this->no = $opening;
        $this->isOver = $opening !== null;
    }

    public function take(string $unit, int $amount): bool
    {
        if ($this->isOver) {
            return false;
        }

        $no = $this->entities->runOnly($this->errand->companyId, fn (): ?UsedUp => $unit === self::MONEY
            ? $this->pay($amount)
            : $this->paused($unit) ?? $this->consumption->take($this->errand, $unit, max(0, $amount)));

        if ($no === null) {
            $this->pages += $unit === self::PAGES ? $amount : 0;

            return true;
        }

        $this->no = $no;
        // Without the paid source, without a browser or without a search there is still something to read.
        $this->isOver = $no->code === UsedUp::PAUSED || $unit === self::MONEY
            ? $no->code === UsedUp::PAUSED || ($no->code === UsedUp::LIMIT && $no->then !== ResearchBudget::GO_ON_FREE)
            : in_array($no->unit, [self::PAGES, self::BYTES, self::SECONDS], true);
        $this->carryOut($no);

        return false;
    }

    public function why(): ?string
    {
        return match ($this->no?->code) {
            null => null,
            UsedUp::LIMIT => $this->no->unit,
            default => $this->no->code,
        };
    }

    /** The same with all there is to it: which window, what should follow, and when there is something left again. */
    public function usedUp(): ?UsedUp
    {
        return $this->no;
    }

    public function isOver(): bool
    {
        return $this->isOver;
    }

    /** Whether a search may turn to a paid source at all. For `SearchRequest::$mayPay`. */
    public function mayPay(string $provider): bool
    {
        return $this->entities->runOnly($this->errand->companyId, fn (): bool => $this->ledger->mayPay($this->errand, $provider));
    }

    /** The row of the ledger the last paid call stands on, for whoever settles it with what it really cost. */
    public function receipt(): ?int
    {
        return $this->receipt;
    }

    /** What was paid last was not asked of anybody. Told by whoever would have asked. */
    public function wasNotAsked(): void
    {
        if ($this->receipt !== null) {
            $this->ledger->giveBack($this->receipt);
            $this->receipt = null;
        }
    }

    /** What came of a page, for the count of kept copies, refusals and failures. Told by whoever asked for it. */
    public function heard(PageRead $read): void
    {
        $cost = $this->pages > $this->pagesHeard;
        $this->pagesHeard = $this->pages;

        $this->tell(match (true) {
            $read->hasAPage() => $cost ? null : Unit::KEPT_COPIES,
            in_array($read->state, [PageRead::REFUSED, PageRead::BLOCKED], true) => Unit::REFUSALS,
            $read->state === PageRead::FAILED => Unit::FAILURES,
            default => null,
        });
    }

    /** The same of a search, by whoever was asked in it. */
    public function heardSearch(SearchAnswer $answer): void
    {
        foreach ($answer->asked as $way) {
            $this->tell(match ($way['state']) {
                SearchAnswer::ANSWERED => self::SEARCHES.'_answered',
                SearchAnswer::FAILED => Unit::FAILURES,
                default => null,
            }, $way['adapter']);
        }
    }

    public function triedAgain(string $provider = ''): void
    {
        $this->tell(Unit::RETRIES, $provider);
    }

    private function tell(?string $what, string $provider = ''): void
    {
        if ($what !== null) {
            $this->entities->runOnly($this->errand->companyId, fn () => $this->consumption->told($this->errand, $what, 1, $provider));
        }
    }

    private function paused(string $unit): ?UsedUp
    {
        return $this->pauses->holding($this->errand, in_array($unit, self::READING, true)) === null ? null : new UsedUp($unit, UsedUp::PAUSED);
    }

    private function pay(int $micros): ?UsedUp
    {
        $paid = $this->paused(self::MONEY) ?? $this->ledger->pay($this->errand, $micros, self::PAID_SEARCH);
        $this->receipt = is_int($paid) ? $paid : null;

        return is_int($paid) ? null : $paid;
    }

    /** What a person said should follow once a budget is used up for the day or the month. */
    private function carryOut(UsedUp $no): void
    {
        if ($no->code !== UsedUp::LIMIT || $no->budgetId === null || ! in_array($no->window, [Unit::DAY, Unit::MONTH], true) || ! in_array($no->then, [ResearchBudget::PAUSE, ResearchBudget::ASK], true)) {
            return;
        }

        $this->entities->runOnly($this->errand->companyId, fn () => $this->pauses->becauseUsedUp(
            $this->errand, $no->budgetId, ResearchBudget::query()->find($no->budgetId)?->module, $no->then === ResearchBudget::ASK,
        ));
    }
}
