<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Models\LegalFiling;
use App\Models\LegalFilingSubmission;
use App\Models\LegalObligation;
use App\Models\LegalTaxBookEntry;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxRefundClaim;

/**
 * One tax of one place for one period, with everything on record about it and no figure worked out yet.
 */
final class TaxOnRecord
{
    public ?string $dueOn = null;

    /** The filing duty the day comes from, whether it is settled that it applies, and whether nothing was ever recorded about it. @var array{id: int, applies: string, untold: bool}|null */
    public ?array $duty = null;

    /** @var array{filing: LegalFiling, taxes: list<string>, due: Metric, submission: LegalFilingSubmission}|null */
    public ?array $filed = null;

    /** The return above was turned down, and nothing has taken its place. What it declared is owed all the same. */
    public bool $turnedDown = false;

    /** What the authority set the tax at, where it did. */
    public ?LegalTaxLiabilityEvent $assessed = null;

    /** @var list<LegalTaxLiabilityEvent> penalties, and what was taken off, that stand */
    public array $events = [];

    /** @var list<LegalTaxLiabilityEvent> what somebody asked for and nobody has decided */
    public array $waiting = [];

    /** @var list<LegalTaxPayment> */
    public array $payments = [];

    /** @var list<LegalTaxRefundClaim> */
    public array $claims = [];

    public ?LegalTaxBookEntry $tie = null;

    public ?TaxEntryToday $entry = null;

    /** What is left of it, where that is settled without working anything out. */
    public ?Metric $leftOpen = null;

    /** Why no estimate is made of it any more, where a register that was turned off asked for that. @var array{0: string, 1: string}|null */
    public ?array $stopped = null;

    /** Something that happened by the day asked about was written down only after it. */
    public bool $knownLater = false;

    /** @var list<int> the duties whose period this is */
    private array $duties = [];

    /** @var list<array{0: string, 1: string}> the days it is known by: its own, and those of the duty it answers */
    private array $spans;

    public function __construct(
        public readonly int $place,
        public readonly string $tax,
        public readonly string $from,
        public readonly string $to,
    ) {
        $this->spans = [[$from, $to]];
    }

    public function key(): string
    {
        return implode('|', [$this->place, $this->tax, $this->from, $this->to]);
    }

    public function isAbout(int $place, string $tax, string $from, string $to): bool
    {
        return $this->place === $place && $this->tax === $tax && in_array([$from, $to], $this->spans, true);
    }

    public function owes(LegalObligation $duty): void
    {
        $this->duties[] = (int) $duty->id;
        $this->dueOn = $duty->due_on?->toDateString();
        $this->duty = ['id' => (int) $duty->id, 'applies' => (string) $duty->applicability, 'untold' => $duty->isUntold()];
    }

    /**
     * Take over a duty from the days it was given for, because the return for it gives others.
     *
     * @return bool whether nothing else is known of those days, so that they are no tax of their own
     */
    public function answers(self $asked, LegalObligation $duty): bool
    {
        $this->owes($duty);
        $this->spans[] = [$asked->from, $asked->to];
        $asked->duties = array_values(array_diff($asked->duties, [(int) $duty->id]));

        return $asked->duties === [] && $asked->filed === null;
    }

    /** Whether something on record says that this much is owed: a return, an assessment, or an entry in the books. */
    public function isRecorded(): bool
    {
        return $this->filed !== null || $this->assessed !== null || $this->entry?->carriesIt() === true;
    }

    /** Whether something was charged on it that is owed whatever the tax itself comes to: a penalty, or interest. */
    public function isCharged(): bool
    {
        return array_any($this->events, static fn (LegalTaxLiabilityEvent $event): bool => $event->addsToWhatIsOwed());
    }

    /** Whether nobody has said a word about what became of it. */
    public function isSilent(): bool
    {
        return ! $this->isRecorded() && $this->payments === [] && $this->claims === [] && $this->events === [];
    }

    /** @param  array<string, Metric>  $balance  {@see TaxBalance::of()} */
    public function kind(array $balance): string
    {
        $owed = $balance['outstanding']->money();

        return match (true) {
            ! $this->isRecorded() => TaxRecordKind::ESTIMATED_OBLIGATION,
            $owed === null || $owed->isPositive() => TaxRecordKind::RECORDED_LIABILITY,
            // Below nought with nothing paid and nothing taken off, it is the authority that owes.
            $owed->isNegative() && ! $balance['paid']->isAvailable() && ! $balance['removed']->isAvailable() => TaxRecordKind::OWED_BACK,
            default => TaxRecordKind::SETTLED_LIABILITY,
        };
    }
}
