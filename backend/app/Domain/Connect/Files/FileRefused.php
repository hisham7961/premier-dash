<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use RuntimeException;
use Throwable;

/** Why nothing of a file is taken. Told by a word and the line it was met at, and never with what stands there. */
final class FileRefused extends RuntimeException
{
    public const EMPTY = 'file_empty';

    public const TOO_LARGE = 'file_too_large';

    public const TOO_MANY_ROWS = 'too_many_rows';

    public const TOO_MANY_COLUMNS = 'too_many_columns';

    public const TOO_DEEP = 'too_deep';

    public const TOO_LONG = 'takes_too_long';

    public const CELL_TOO_LONG = 'cell_too_long';

    /** Everything after it would be one cell. */
    public const QUOTE_LEFT_OPEN = 'quote_left_open';

    /** It ends in the middle of something. */
    public const CUT_OFF = 'cut_off';

    /** Its bytes are something else than its name says. */
    public const NOT_WHAT_IT_SAYS = 'not_what_it_says';

    public const NOT_KNOWN = 'kind_not_known';

    /** An interim report of a bank, which has no balance to hold it against. */
    public const INTERIM = 'interim_report';

    public const BROKEN = 'file_broken';

    /** It brings a list of replacements of its own, or names another file. */
    public const ENTITIES = 'names_something_else';

    public const MACRO = 'holds_a_macro';

    public const LETTERS = 'letters_cannot_be_read';

    /** It says of itself that the bank could not answer. */
    public const ERROR_INSIDE = 'error_inside';

    public const NO_HEADINGS = 'no_headings';

    public const NOTHING_IN_IT = 'nothing_in_it';

    public const ALL = [
        self::EMPTY, self::TOO_LARGE, self::TOO_MANY_ROWS, self::TOO_MANY_COLUMNS, self::TOO_DEEP, self::TOO_LONG, self::CELL_TOO_LONG, self::QUOTE_LEFT_OPEN, self::CUT_OFF, self::NOT_WHAT_IT_SAYS,
        self::NOT_KNOWN, self::INTERIM, self::BROKEN, self::ENTITIES, self::MACRO, self::LETTERS, self::ERROR_INSIDE, self::NO_HEADINGS, self::NOTHING_IN_IT,
    ];

    public function __construct(public readonly string $why, public readonly ?int $place = null, ?Throwable $previous = null)
    {
        parent::__construct($place === null ? $why : "{$why} at {$place}", 0, $previous);
    }
}
