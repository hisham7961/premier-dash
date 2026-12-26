<?php

declare(strict_types=1);

namespace App\Domain\Ai\Budget;

use App\Domain\Ai\Gateway\AiAnswer;

/** An answer somebody paid for, and the model that was asked for it by its name at the gateway. */
final readonly class PaidAnswer
{
    public function __construct(public string $model, public AiAnswer $answer) {}
}
