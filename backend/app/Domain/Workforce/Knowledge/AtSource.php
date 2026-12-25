<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

/** A record of a source as it stands now, with a mark over what it says, so that a change is seen. */
final readonly class AtSource
{
    /** @param  list<string>  $needs  permissions its reader has to hold */
    public function __construct(public string $mark, public ?string $title = null, public ?string $version = null, public ?string $on = null, public array $needs = [], public ?string $link = null) {}

    public static function markOf(mixed ...$of): string
    {
        return hash('sha256', json_encode($of, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
