<?php

declare(strict_types=1);

namespace App\Domain\Ai\Budget;

use App\Domain\Ai\Gateway\AiAnswer;

/**
 * An answer that was paid for, kept until what it was asked for is written down. A worker may die between the two,
 * and the one that takes its work up asks the same question: it is given the answer and nothing is paid twice.
 * Answered by the workforce center. Where nobody answers, or no run is under way, every question is a new one.
 */
interface KeepsPaidAnswers
{
    /** @param  string  $digest  of the model and every word that is sent */
    public function before(string $digest): ?AiAnswer;

    /** Within the transaction that writes the bill. */
    public function keep(string $digest, AiAnswer $answer): void;
}
