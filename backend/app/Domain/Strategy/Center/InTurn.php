<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Domain\Access\LegalEntityContext;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One company after the other, each as if its reader had opened it alone.
 *
 * Every part of the center speaks about the one company in view, and rights are held company by company. With
 * two in view an answer about one could rest on what is held for the other.
 */
final readonly class InTurn
{
    public function __construct(private LegalEntityContext $entities) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $ask
     * @return T
     */
    public function in(LegalEntity $company, User $reader, Closure $ask): mixed
    {
        return $this->entities->runOverThese($reader, [(int) $company->id], $ask);
    }

    /**
     * The same, where one that fails must not take the others with it.
     *
     * @template T
     *
     * @param  Closure(): T  $ask
     * @param  Closure(): T  $otherwise  what says that it failed
     * @return T
     */
    public function orElse(LegalEntity $company, User $reader, Closure $ask, Closure $otherwise): mixed
    {
        try {
            return $this->in($company, $reader, $ask);
        } catch (Throwable $failed) {
            // The kind of failure and no more: what it says may hold a figure of the company.
            Log::warning('A part of the portfolio did not answer.', ['legal_entity_id' => (int) $company->id, 'failure' => $failed::class]);

            return $otherwise();
        }
    }
}
