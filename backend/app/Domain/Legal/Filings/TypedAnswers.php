<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalFormDefinition;

/**
 * What the forms of one authority leave for a person to type, by the name a taxonomy has for it.
 */
final class TypedAnswers
{
    /** Before the key of the field. */
    private const NAMED = 'answer.';

    public static function nameOf(string $field): string
    {
        return self::NAMED.$field;
    }

    public static function isOne(string $name): bool
    {
        return preg_match('/^answer\.[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $name) === 1;
    }

    /**
     * Each as the latest version that asks for it has it. A form that is no longer used asks for nothing.
     *
     * @return array<string, array{label: string, label_ar: string, type: string}>
     */
    public static function askedBy(int $authorityId): array
    {
        $asked = [];

        foreach (LegalFormDefinition::query()
            ->where('authority_id', '=', $authorityId)
            ->where('status', '<>', LegalFormDefinition::RETIRED)
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->get() as $form) {
            foreach (array_map(FormField::read(...), $form->fields) as $field) {
                if ($field->source === FormField::ANSWER) {
                    $asked[self::nameOf($field->key)] ??= ['label' => $field->label, 'label_ar' => $field->labelAr, 'type' => $field->type];
                }
            }
        }

        return $asked;
    }
}
