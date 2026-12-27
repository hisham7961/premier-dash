<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Life\NotSo;
use DomainException;

/** Why something about a connector written here was not done. The sentences stand in `enterprise_builder.problems`. */
final class NotBuilt extends DomainException
{
    /** @param  non-empty-list<string>  $problems  what follows a colon names the place */
    public function __construct(public readonly array $problems, public readonly string $catalogue = 'enterprise_builder')
    {
        parent::__construct(implode(', ', $problems));
    }

    public static function because(string ...$problems): self
    {
        return new self(array_values($problems));
    }

    /** A provider that was not asked or did not answer, in the words the desk of an account has for it. */
    public static function of(Refused $refused): self
    {
        return new self([NotSo::word($refused->why, $refused->detail)], 'enterprise_wire');
    }
}
