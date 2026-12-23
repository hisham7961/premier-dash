<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Legal\Packs\FormsOfCompany;
use App\Models\Jurisdiction;

/**
 * The forms of company a place offers, each against the share this study intends to hold.
 *
 * Read from the approved rules and from nothing somebody looked up for the study. An owner who is not
 * from the place is counted as from abroad, which is how the share of a rule is stated; who else a
 * law treats as its own is for an adviser.
 */
final readonly class PlaceForms
{
    /** The owners are from the place itself, so a limit on ownership from abroad is not about them. */
    public const NOT_FROM_ABROAD = 'not_from_abroad';

    /** Some are and some are not, and a study says what they hold together and not what each holds. */
    public const OWNERS_ARE_MIXED = 'owners_are_mixed';

    /** @var list<string> */
    public const ANSWERS = [...FormsOfCompany::ANSWERS, self::NOT_FROM_ABROAD, self::OWNERS_ARE_MIXED];

    public function __construct(private FormsOfCompany $forms = new FormsOfCompany) {}

    /** @return array{forms: list<array<string, mixed>>, unsettled: list<array<string, mixed>>} */
    public function for(Jurisdiction $place, string $on, ExpansionProfile $profile): array
    {
        $found = $this->forms->in((int) $place->id, $on);
        $here = mb_strtoupper((string) $place->country_code);
        $fromAbroad = array_values(array_filter($profile->ownerNationalities, static fn (string $code): bool => $code !== $here));

        return [
            'forms' => array_map(static function (array $form) use ($profile, $fromAbroad): array {
                $answer = match (true) {
                    $fromAbroad === [] => self::NOT_FROM_ABROAD,
                    count($fromAbroad) < count($profile->ownerNationalities) => self::OWNERS_ARE_MIXED,
                    default => FormsOfCompany::fits($form, $profile->intendedOwnershipPercent),
                };

                return [...$form, 'answer' => [
                    'code' => $answer,
                    'en' => (string) __('legal_forms.answer.'.$answer, [], 'en'),
                    'ar' => (string) __('legal_forms.answer.'.$answer, [], 'ar'),
                ]];
            }, $found['forms']),
            'unsettled' => $found['unsettled'],
        ];
    }
}
