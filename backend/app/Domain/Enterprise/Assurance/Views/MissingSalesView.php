<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Assurance\LeakKinds;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;

/** What was sold and not billed or not paid, for whoever sells. */
final readonly class MissingSalesView implements View
{
    use OfLeaks;

    public const KEY = 'commerce.leaks';

    public function definition(): ViewDefinition
    {
        return self::defined(self::KEY, 'commerce', P::ENTERPRISE_VIEW_COMMERCE);
    }

    public function answer(Ask $ask): Answer
    {
        return self::told($ask, LeakKinds::OF_SELLING);
    }
}
