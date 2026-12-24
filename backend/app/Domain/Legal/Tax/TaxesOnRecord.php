<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\Book;
use App\Domain\Access\EntityClock;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalTaxBookEntry;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxRefundClaim;
use App\Models\LegalTaxRefundStep;
use Closure;

/**
 * Every tax of every period there is something on record about, before any figure is worked out.
 *
 * A duty, a return, a payment, a claim, an entry in the books and an event about the liability each
 * name a tax, a place and a period, and one of any of them is enough. Whether the register is turned on
 * is not asked: a record does not stop being one.
 *
 * On an earlier day the same records are read as they stood on it, by the day each thing happened.
 */
final readonly class TaxesOnRecord
{
    public function __construct(
        private TaxSettlements $register,
        private TaxBookEntries $entries,
        private TaxEntriesToday $books,
        private LiabilityHistory $history,
        private EntityClock $clock,
    ) {}

    /**
     * @param  Closure(int): string  $named  what the rules of a place call its tax on value added in these
     *                                       days, for a return that could be of either
     * @param  ?string  $asOf  null for today
     * @return array<string, TaxOnRecord>
     */
    public function of(LegalEntity $entity, Book|int $book, string $from, string $to, Closure $named, ?string $asOf = null): array
    {
        $book = Book::of($book);
        /** @var array<string, TaxOnRecord> $rows */
        $rows = [];
        $open = static function (int $place, string $tax, string $from, string $to) use (&$rows): TaxOnRecord {
            foreach ($rows as $row) {
                if ($row->isAbout($place, $tax, $from, $to)) {
                    return $row;
                }
            }

            $row = new TaxOnRecord($place, $tax, $from, $to);

            return $rows[$row->key()] = $row;
        };
        $asked = [];

        foreach ($this->duties($entity, $from, $to) as [$duty, $tax]) {
            $asked[(int) $duty->id] = $row = $open((int) $duty->jurisdiction_id, $tax, $duty->period_start->toDateString(), $duty->period_end->toDateString());
            $row->owes($duty);
        }

        foreach (FiledTax::declared($entity, $book, $from, $to, $asOf) as $filed) {
            $filing = $filed['filing'];
            $said = self::taxOf($filing->obligation);
            $called = $said === null && count($filed['taxes']) > 1 ? $named((int) $filing->jurisdiction_id) : null;
            $tax = match (true) {
                $said !== null => $said,
                in_array($called, $filed['taxes'], true) => $called,
                default => $filed['taxes'][0] ?? null,
            };

            // A return of no tax, an information return for one, leaves nothing to pay.
            if ($tax === null) {
                continue;
            }

            $row = $open((int) $filing->jurisdiction_id, $tax, $filing->period_from->toDateString(), $filing->period_to->toDateString());
            $duty = $asked[(int) $filing->legal_obligation_id] ?? null;

            // A duty and the return that answers it are one tax, whatever days each of them gives.
            if ($duty !== null && $duty !== $row && $duty->place === $row->place && $duty->tax === $row->tax && $filing->obligation !== null) {
                if ($row->answers($duty, $filing->obligation)) {
                    unset($rows[$duty->key()]);
                }

                unset($asked[(int) $filing->legal_obligation_id]);
            }

            if ($filing->obligation !== null) {
                $row->dueOn ??= $filing->obligation->due_on?->toDateString();
                $row->duty ??= ['id' => (int) $filing->obligation->id, 'applies' => (string) $filing->obligation->applicability, 'untold' => false];
            }

            // What a return declared stays owed when the authority turns the return down, until another one,
            // an assessment or a documented event takes its place.
            if ($filed['stands'] || $row->filed === null) {
                $row->filed = ['filing' => $filing, 'taxes' => $filed['taxes'], 'due' => $filed['due'], 'submission' => $filed['submission']];
                $row->turnedDown = ! $filed['stands'];
            }
        }

        $day = $asOf ?? $this->clock->today($entity)->toDateString();
        // Only the ledger of a company on Odoo has an entry a tax can be tied to.
        $ties = $book->isOwn() ? [] : $this->entries->of($entity, (int) $book->companyId, $from, $to);
        $today = $book->isOwn() ? [] : $this->books->of((int) $book->companyId, $ties, $day);
        $of = static fn (LegalTaxPayment|LegalTaxRefundClaim|LegalTaxBookEntry|LegalTaxLiabilityEvent $held): TaxOnRecord => $open(
            (int) $held->jurisdiction_id, (string) $held->tax_domain, $held->period_from->toDateString(), $held->period_to->toDateString(),
        );

        foreach ($this->register->payments($entity, $book, $from, $to) as $payment) {
            if ($asOf === null || $payment->paid_on->toDateString() <= $asOf) {
                $row = $of($payment);
                $row->payments[] = $payment;
                $row->knownLater = $row->knownLater || self::writtenAfter($asOf, $payment->recorded_at?->toDateString());
            }
        }

        foreach ($this->register->claims($entity, $book, $from, $to) as $claim) {
            if ($asOf !== null) {
                $claim->setRelation('steps', $claim->steps->filter(static fn (LegalTaxRefundStep $step): bool => $step->happened_on->toDateString() <= $asOf)->values());
            }

            if ($claim->steps->isNotEmpty()) {
                $of($claim)->claims[] = $claim;
            }
        }

        foreach ($ties as $tie) {
            $row = $of($tie);
            $row->tie = $tie;
            $row->entry = $today[(int) $tie->id];
        }

        foreach ($this->history->of($entity, $book, $from, $to) as $event) {
            $this->put($event, $of, $asOf);
        }

        return $rows;
    }

    /** @param  callable(LegalTaxLiabilityEvent): TaxOnRecord  $of */
    private function put(LegalTaxLiabilityEvent $event, callable $of, ?string $asOf): void
    {
        if (! in_array($event->state, [LegalTaxLiabilityEvent::STANDS, LegalTaxLiabilityEvent::WAITING], true)
            || ($asOf !== null && $event->happened_on->toDateString() > $asOf)) {
            return;
        }

        $row = $of($event);

        if ($event->state === LegalTaxLiabilityEvent::WAITING) {
            $row->waiting[] = $event;

            return;
        }

        $row->knownLater = $row->knownLater || self::writtenAfter($asOf, ($event->decided_at ?? $event->recorded_at)->toDateString());

        if ($event->kind === LegalTaxLiabilityEvent::ASSESSED) {
            // They come in the order they happened, and the authority's last word is the one that holds.
            $row->assessed = $event;
        } else {
            $row->events[] = $event;
        }
    }

    private static function writtenAfter(?string $asOf, ?string $day): bool
    {
        return $asOf !== null && $day !== null && $day > $asOf;
    }

    /**
     * The filing duties of these days whose rule says which tax the return is of.
     *
     * One nobody could settle yet is among them. Whether it is owed is open, which is not a no.
     *
     * @return list<array{0: LegalObligation, 1: string}>
     */
    private function duties(LegalEntity $entity, string $from, string $to): array
    {
        $found = [];

        foreach (LegalObligation::query()
            ->with('determinedByVersion')
            ->where('legal_entity_id', $entity->id)
            ->whereIn('applicability', ['yes', 'unknown'])
            ->whereDate('period_start', '<=', $to)->whereDate('period_end', '>=', $from)
            ->exceptToRegister()
            ->orderBy('period_start')->orderBy('id')->get() as $duty) {
            $tax = self::taxOf($duty);

            if ($tax !== null) {
                $found[] = [$duty, $tax];
            }
        }

        return $found;
    }

    private static function taxOf(?LegalObligation $duty): ?string
    {
        $tax = $duty?->determinedByVersion?->outcome['tax'] ?? null;

        return is_string($tax) && in_array($tax, TaxDomain::CHARGED, true) ? $tax : null;
    }
}
