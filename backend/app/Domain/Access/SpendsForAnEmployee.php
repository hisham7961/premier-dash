<?php

declare(strict_types=1);

namespace App\Domain\Access;

/**
 * Whether money may be spent for the employee who works at this moment, asked by whatever is about to pay. Answered
 * by the workforce center; where nobody answers, nothing is paid for an employee.
 */
interface SpendsForAnEmployee
{
    /** @param  string|null  $provider  who would be paid, where that is known already @return string|null a reason of {@see WhoPays}, or null where it may */
    public function whyNot(?string $provider): ?string;
}
