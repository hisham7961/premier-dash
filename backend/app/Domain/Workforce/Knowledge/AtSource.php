<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

/** A record of a source as it stands now, with a mark over what it says, so that a change is seen. */
final readonly class AtSource
{
    /**
     * @param  list<string>  $needs  permissions its reader has to hold
     * @param  bool  $holds  it is there and says what it said, and it does not hold any more: whatever rests on it is out of date
     */
    public function __construct(public string $mark, public ?string $title = null, public ?string $version = null, public ?string $on = null, public array $needs = [], public ?string $link = null, public bool $holds = true) {}

    public static function markOf(mixed ...$of): string
    {
        return hash('sha256', json_encode($of, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
