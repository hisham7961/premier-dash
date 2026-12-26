<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Asked;

use App\Domain\Strategy\Said;
use Illuminate\Validation\ValidationException;

/** A question a view cannot be asked, with what is wrong of each part of it. Nothing is guessed, and nothing is left out in silence. */
final class CannotBeAsked extends ValidationException
{
    /** @param  non-empty-array<string, Said>  $wrong */
    public static function because(array $wrong): self
    {
        $locale = app()->getLocale();
        $validator = validator([], []);

        foreach ($wrong as $field => $why) {
            $validator->errors()->add($field, $why->in($locale));
        }

        return new self($validator);
    }
}
