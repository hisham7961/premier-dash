<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Strategy\Said;
use JsonSerializable;

/** One answer of the search inside the center. */
final readonly class Found implements JsonSerializable
{
    /**
     * @param  string  $title  what the record is called in the language of the reader
     * @param  Said|null  $about  one line on what it is
     */
    public function __construct(public string $kind, public int $id, public string $title, public string $link, public ?Said $about = null) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return get_object_vars($this);
    }
}
