<?php

declare(strict_types=1);

namespace App\Http\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * The framework's validator, saying what was not accepted to the person who reads it.
 *
 * A field goes by the name a reader knows and never by the one a request writes it with, and a date is
 * shown as one to copy rather than as a format.
 */
final class SpokenValidator extends Validator
{
    /** The last day of 2026 at half past two: no part of it can be taken for another. */
    private const EXAMPLE = 1798727400;

    public function getDisplayableAttribute($attribute): string
    {
        foreach ([(string) $attribute, (string) $this->getPrimaryAttribute($attribute)] as $written) {
            $said = $this->customAttributes === [] ? null : $this->getAttributeFromLocalArray($written);

            if (is_string($said) && $said !== '') {
                return $said;
            }
        }

        return self::nameOf((string) $attribute);
    }

    /** What a reader calls a field. A nested one goes by its last word, whichever row of a list it stands in. */
    public static function nameOf(string $field, ?string $locale = null): string
    {
        $words = array_filter(explode('.', $field), static fn (string $part): bool => $part !== '*' && ! ctype_digit($part));
        $word = (string) (end($words) ?: $field);

        $names = trans('validation.attributes', locale: $locale);

        if (is_array($names) && is_string($names[$word] ?? null)) {
            return $names[$word];
        }

        // Only a language that cannot borrow the program's own English word has a line for this.
        $unnamed = app('translator')->get('validation.unnamed', [], $locale, false);

        return $unnamed === 'validation.unnamed'
            ? str_replace('_', ' ', (string) preg_replace('/_ids?$/', '', Str::snake($word)))
            : (string) $unnamed;
    }

    /** `today` in a rule is a word of the program's, and it is shown as the reader's own. */
    public function getDisplayableValue($attribute, $value)
    {
        $days = $this->translator->get('validation.days');

        return is_string($value) && is_array($days) && isset($days[$value])
            ? $days[$value]
            : parent::getDisplayableValue($attribute, $value);
    }

    protected function replaceDateFormat($message, $attribute, $rule, $parameters): string
    {
        return str_replace(':format', gmdate((string) $parameters[0], self::EXAMPLE), $message);
    }
}
