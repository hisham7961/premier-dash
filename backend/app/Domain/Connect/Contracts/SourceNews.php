<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

/** Something about a source itself, not about what it told. Codes and numbers, never a word of the provider. */
final readonly class SourceNews
{
    /** The right of the account ended. Told once, for the company that holds it. */
    public const AUTHORITY_ENDED = 'authority_ended';

    /** Nothing new came for too long. */
    public const LATE = 'late';

    /** Rows were turned down that never were before. */
    public const REFUSED = 'refused';

    /** A word nobody described, or a field that was always there and is not. */
    public const SHAPE_CHANGED = 'shape_changed';

    /** It does not go on by itself. */
    public const STANDS = 'stands';

    /** It reads again after one of these. */
    public const RECOVERED = 'recovered';

    /** @param  array<string, scalar|list<string>|null>  $facts */
    public function __construct(public string $kind, public int $company, public int $account, public ?int $source = null, public ?string $dataset = null, public ?int $run = null, public array $facts = []) {}
}
