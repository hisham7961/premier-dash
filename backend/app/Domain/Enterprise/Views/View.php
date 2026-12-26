<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

/**
 * One page of the center, told by the server: what it is and what stands on it.
 *
 * The web, the phone, a file, a widget, the assistant and an employee all read this one answer. It is asked through
 * `Views` only, which has judged the reader, the companies and the filters before.
 */
interface View
{
    public function definition(): ViewDefinition;

    public function answer(Ask $ask): Answer;
}
