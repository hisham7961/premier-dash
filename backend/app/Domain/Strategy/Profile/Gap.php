<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use App\Domain\Strategy\Said;
use JsonSerializable;

/** Something the profile does not say, or says twice. */
final readonly class Gap implements JsonSerializable
{
    /** Nobody has written it down. */
    public const MISSING = 'missing';

    /** It is written down, and what is written is that nobody knows. */
    public const UNKNOWN = 'unknown';

    /** Two sources disagree and nobody has decided. */
    public const CONFLICTING = 'conflicting';

    /** It is there and this reader may not see it. */
    public const WITHHELD = 'withheld';

    public function __construct(public string $section, public string $kind, public ?string $statementKey = null) {}

    public function said(): Said
    {
        return Said::of('strategy_core.gaps.'.$this->kind, ['section' => Said::of('strategy_core.sections.'.$this->section)]);
    }

    /** @return array{section: string, kind: string, statement: string|null, said: Said} */
    public function jsonSerialize(): array
    {
        return ['section' => $this->section, 'kind' => $this->kind, 'statement' => $this->statementKey, 'said' => $this->said()];
    }
}
