<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Facts;

use App\Domain\Strategy\Standing;

/** Who says a thing about a company, and what that alone makes of it. */
final class Origin
{
    /** The mirror of Odoo or books kept here. */
    public const BOOKS = 'books';

    /** The registers of the compliance center. */
    public const REGISTER = 'register';

    /** Worked out from the books by a method that is named. */
    public const DERIVED = 'derived';

    public const PERSON = 'person';

    /** A table or a paper somebody of the company brought. */
    public const IMPORT = 'import';

    public const PUBLIC = 'public';

    public const MODEL = 'model';

    /** Two of one voice follow each other. Two of different voices that disagree are a conflict. */
    private const VOICES = [
        self::BOOKS => 'books', self::REGISTER => 'books', self::DERIVED => 'books',
        self::PERSON => 'people', self::IMPORT => 'people',
        self::PUBLIC => 'outside', self::MODEL => 'outside',
    ];

    public static function speaksWithOneVoice(string $one, string $other): bool
    {
        return self::VOICES[$one] === self::VOICES[$other];
    }

    public static function standing(string $origin): string
    {
        return match ($origin) {
            self::BOOKS, self::REGISTER => Standing::VERIFIED_INTERNAL,
            self::PERSON, self::IMPORT => Standing::OWNER_STATED,
            self::PUBLIC => Standing::OBSERVED_PUBLIC,
            default => Standing::INFERRED,
        };
    }
}
