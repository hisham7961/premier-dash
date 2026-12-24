<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy;

use App\Domain\Strategy\Parties\PublicPlace;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The address of a page anybody can open, for every form of the center that takes one: {@see PublicPlace::isAPage()}. */
final class PublicPage implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! PublicPlace::isAPage($value)) {
            $fail('strategy_core.not_a_public_page')->translate();
        }
    }
}
