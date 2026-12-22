<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives;

/**
 * What one executive puts into a review.
 *
 * It reads an engine that exists and writes down what the engine said. No figure is worked out here
 * and none is asked of a model: a specialist may put the step into words afterwards, and the step
 * stands without them.
 */
interface ExecutiveStep
{
    public function key(): string;

    /** One of the six, by its key in the map of executive roles. */
    public function role(): string;

    /** The task its specialist is asked under, or null where nobody is asked for words. */
    public function task(): ?string;

    /** @return list<string> the permissions without which nothing of it is read */
    public function needs(): array;

    /**
     * Permissions that each open one part of it.
     *
     * Whoever the review runs for may lack one, and that part then says so. Those they do hold are
     * kept with the step, because its figures were read under them.
     *
     * @return list<string>
     */
    public function opens(): array;

    public function take(StepAt $at): StepTold;
}
