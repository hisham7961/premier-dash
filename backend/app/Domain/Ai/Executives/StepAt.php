<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives;

use App\Domain\Legal\Derived\OwnBooks;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalExecutiveRun;
use App\Models\LegalExecutiveStep;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** One step at work: for whom, about whom, over which books and which days. */
final readonly class StepAt
{
    /**
     * @param  Collection<int, Company>  $books  the entity's verified companies this person holds, each read by itself
     * @param  int  $booksNotTheirs  how many more there are that they do not hold
     * @param  Collection<string, LegalExecutiveStep>  $before  what the others have put in already, by its step
     */
    public function __construct(
        public LegalExecutiveRun $run,
        public User $by,
        public LegalEntity $entity,
        public CarbonImmutable $today,
        public Collection $books,
        public int $booksNotTheirs,
        public Collection $before,
    ) {}

    public function from(): string
    {
        return $this->run->period_from->toDateString();
    }

    public function to(): string
    {
        return $this->run->period_to->toDateString();
    }

    public function until(): string
    {
        return $this->today->addDays((int) $this->run->days_ahead)->toDateString();
    }

    /** Whether the entity is not on Odoo and keeps books of its own, which is where its figures come from then. */
    public function readsOwnBooks(): bool
    {
        return OwnBooks::areRead($this->entity);
    }
}
