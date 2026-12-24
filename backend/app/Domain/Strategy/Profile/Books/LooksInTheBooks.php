<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Books;

use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** Once a week the books are asked again who the company is. What they say that is new waits for a person. */
final readonly class LooksInTheBooks implements TakesATurn
{
    public function __construct(private FactsFromTheBooks $books) {}

    public function name(): string
    {
        return 'strategy.know.books';
    }

    public function queue(): string
    {
        return 'strategy';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $now->startOfWeek(CarbonImmutable::MONDAY)->toDateString();
    }

    public function take(Turn $turn): TurnTold
    {
        $looked = $this->books->look($turn->company);
        $counts = $looked->counts();
        $couldNot = $looked->couldNot();
        $read = array_sum($counts);

        return new TurnTold(
            match (true) {
                $read === 0 => TurnTold::NOTHING,
                $couldNot !== [] => TurnTold::PARTLY,
                default => TurnTold::DONE,
            },
            $read === 0 ? [] : [Said::of('strategy_know.turns.books', ['new' => $counts[FactBook::NEW], 'known' => $counts[FactBook::KNOWN]])], $couldNot, $counts,
        );
    }
}
