<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy;

use App\Domain\Support\Reading\AmountsInText;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The code of a currency some country pays in today. Any other three letters can never be converted or compared. */
final class CurrencyInUse implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! in_array($value, AmountsInText::inUse(), true)) {
            $fail('validation.currency_not_in_use')->translate();
        }
    }
}
