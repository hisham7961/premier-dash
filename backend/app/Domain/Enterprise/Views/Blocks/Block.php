<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Blocks;

use App\Domain\Strategy\Said;
use JsonSerializable;

/**
 * A part of a view. The kinds are a closed list, because every one of them is drawn on the web, on the phone and in a
 * file, read out to somebody who does not see it, and told to a model.
 */
abstract readonly class Block implements JsonSerializable
{
    /** How something stands, wherever a block says it. Never told by colour alone. */
    public const GOOD = 'good';

    public const WATCH = 'watch';

    public const ACT = 'act';

    public const UNKNOWN = 'unknown';

    /** @param  ?Said  $says  how it is read, or what stands out */
    /** Every kind there is. Both clients draw exactly these, and tell one they do not know by its title. */
    public const array KINDS = ['figures', 'course', 'bars', 'shares', 'steps', 'funnel', 'table', 'cohorts', 'points', 'paths', 'beside', 'timeline', 'found', 'said', 'trust', 'leads'];

    public function __construct(public string $key, public Said $title, public ?Said $says = null) {}

    abstract public function kind(): string;

    /** @return array<string, mixed> */
    abstract protected function holds(): array;

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return ['kind' => $this->kind(), 'key' => $this->key, 'title' => $this->title, 'says' => $this->says, ...$this->holds()];
    }
}
