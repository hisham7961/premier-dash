<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Intake;

use RuntimeException;

/** A row that cannot be taken in, with a code for the reason and the field. What the field held is not repeated. */
final class Broken extends RuntimeException
{
    /** What a row is turned down for. The words are in `lang/{en,ar}/enterprise_facts.php`. */
    public const REASONS = [
        'key_missing', 'key_not_usable', 'key_twice', 'name_twice', 'field_missing', 'part_unknown', 'not_a_text', 'not_an_amount', 'not_a_number', 'not_a_flag', 'not_a_moment', 'not_a_day',
        'not_a_country', 'not_a_currency', 'not_a_list', 'not_a_map', 'word_unknown', 'too_long', 'too_large', 'currency_unknown', 'person_in_clear', 'moment_ahead', 'past_keeping', 'source_not_given', 'not_a_row',
        // What was asked about by its number, and came back as something else or as two.
        'another_number', 'number_twice',
    ];

    public function __construct(public readonly string $why, public readonly ?string $field = null)
    {
        parent::__construct($field === null ? $why : $why.' at '.$field);
    }

    public function in(string $part): self
    {
        return new self($this->why, $part.'.'.$this->field);
    }
}
