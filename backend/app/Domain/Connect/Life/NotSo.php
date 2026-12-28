<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Connect\Contracts\Refused;
use DomainException;

/** Something a person wanted to do with an account and cannot. Each code has its sentence in `enterprise_wire.problems`. */
final class NotSo extends DomainException
{
    /**
     * @param  non-empty-list<string>  $problems  what follows a colon names the field
     * @param  list<int>  $sources  those it is about. Of each it is asked whether the reader may see it before it is named
     */
    public function __construct(public readonly array $problems, public readonly array $sources = [])
    {
        parent::__construct(implode(', ', $problems));
    }

    public static function because(string ...$problems): self
    {
        return new self(array_values($problems));
    }

    public static function of(Refused $refused): self
    {
        return self::because(self::word($refused->why, $refused->detail));
    }

    /**
     * The code with a sentence for why a provider was not asked or did not answer: the detail where it is one of ours,
     * the reason otherwise. A word out of an answer of a provider is never one.
     */
    public static function word(string $why, ?string $detail = null): string
    {
        $detail = $detail !== null && str_starts_with($detail, 'state_') ? 'state' : $detail;

        return $detail !== null && preg_match('/^[a-z_]{1,64}$/D', $detail) === 1 && trans()->has("enterprise_wire.problems.{$detail}", 'en', false) ? $detail : $why;
    }
}
