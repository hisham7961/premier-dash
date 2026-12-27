<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;

/** What was billed, collected and handed over next to what should have been, for whoever minds the money. */
final readonly class MissingMoneyView implements View
{
    use OfLeaks;

    public const KEY = 'treasury.leaks';

    public function definition(): ViewDefinition
    {
        return self::defined(self::KEY, 'treasury', P::ENTERPRISE_VIEW_TREASURY);
    }

    public function answer(Ask $ask): Answer
    {
        return self::told($ask);
    }
}
