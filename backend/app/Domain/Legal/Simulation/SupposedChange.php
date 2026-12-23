<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Unavailable;
use App\Models\LegalEntity;
use Closure;

/**
 * What a scenario does to one company in a year, before any books are opened.
 *
 * What it brings in, what it costs once and every year, and which of these nobody has stated. A
 * missing one is named with the field of the form that would state it, and leaves the profit unsaid:
 * a profit that is silent about a cost is the figure somebody decides on.
 */
final class SupposedChange
{
    public const COMPANY = 'company';

    /** A company nobody has formed. All of what is worked out for it is supposed. */
    public const PLANNED = 'planned';

    /** The scenario names no company, so there are no books to set it against. */
    public const UNNAMED = 'unnamed';

    public SupposedAmount $sales;

    /** What it costs in each year it lasts, and what it costs once. */
    public SupposedAmount $yearly;

    public SupposedAmount $once;

    /** Leaves the company without being a cost: a distribution to its owners. */
    public ?SupposedAmount $paidOut = null;

    /** The sales and costs are the whole of what the company would have, and not what is added to it. */
    public bool $isTheWhole = false;

    /** Whether there are later years to speak of. One consignment has none. */
    public bool $recurs = true;

    /** The place whose rules charge the profit, where it is not the company's own. */
    public ?int $taxedIn = null;

    /** The business as the rules of that place see it, and as they saw it before a change of form. */
    public ?Supposition $shape = null;

    public ?Supposition $shapeBefore = null;

    /** A profit the change leaves as it is, where the author states one. The books have it otherwise. */
    public ?SupposedAmount $profitEitherWay = null;

    /** @var list<array{key: string, label: string, label_ar: string, amount: SupposedAmount, paid: string, adds: bool, stated_by: string|null}> */
    public array $madeOf = [];

    /** @var array<string, array{key: string, en: string, ar: string, field: string|null}> */
    public array $unknown = [];

    /** @var list<array{en: string, ar: string}> */
    public array $notes = [];

    /** @var array<string, StatedRate> */
    public array $rates = [];

    /** @param  Closure(SupposedAmount, self): SupposedAmount  $inItsMoney  an amount in the currency this is worked out in, on a stated rate or not at all */
    public function __construct(
        public readonly string $whose,
        public readonly ?LegalEntity $entity,
        /** The place this is about, where the scenario compares several or supposes a company there. */
        public readonly ?int $place,
        public readonly string $currency,
        private readonly Closure $inItsMoney,
    ) {
        $this->sales = $this->yearly = $this->once = SupposedAmount::of(0, $currency);
    }

    /** Sales this would bring: in each year, or once where it happens once. */
    public function brings(string $key, string $en, string $ar, SupposedAmount $amount, string $paid = ScenarioCosts::YEARLY): void
    {
        $this->sales = $this->sales->plus($this->line($key, $en, $ar, $amount, $paid, true, ScenarioCosts::BY_AUTHOR));
    }

    /** Something it would cost, once or in every year. */
    public function costs(string $key, string $en, string $ar, SupposedAmount $amount, string $paid, ?string $statedBy = null): void
    {
        $amount = $this->line($key, $en, $ar, $amount, $paid, false, $statedBy);

        if ($paid === ScenarioCosts::YEARLY) {
            $this->yearly = $this->yearly->plus($amount);
        } else {
            $this->once = $this->once->plus($amount);
        }
    }

    /**
     * Something this needs and nobody has stated, as an amount that has none.
     *
     * @param  array{0: string, 1: string}  $says
     */
    public function lacks(?string $field, array $says, ?string $key = null): SupposedAmount
    {
        $this->unknown[$key ?? (string) $field] = ['key' => $key ?? (string) $field, 'en' => $says[0], 'ar' => $says[1], 'field' => $field];

        return SupposedAmount::unknown(SimulatedBasis::unavailable(Unavailable::DATA_NOT_AVAILABLE, $says[0], $says[1], $field === null ? [] : ['field' => $field]));
    }

    public function note(string $en, string $ar): void
    {
        $this->notes[] = ['en' => $en, 'ar' => $ar];
    }

    public function profit(): SupposedAmount
    {
        return $this->laterProfit()->minus($this->once);
    }

    /** The same without what is paid only once. */
    public function laterProfit(): SupposedAmount
    {
        return $this->sales->minus($this->yearly);
    }

    private function line(string $key, string $en, string $ar, SupposedAmount $amount, string $paid, bool $adds, ?string $statedBy): SupposedAmount
    {
        if ($amount->isKnown() && $amount->currency !== $this->currency) {
            $amount = ($this->inItsMoney)($amount, $this);
        }

        if ($amount->isKnown()) {
            $this->madeOf[] = ['key' => $key, 'label' => $en, 'label_ar' => $ar, 'amount' => $amount, 'paid' => $paid, 'adds' => $adds, 'stated_by' => $statedBy];
        }

        return $amount;
    }
}
