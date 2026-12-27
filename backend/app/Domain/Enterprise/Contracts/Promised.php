<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

use App\Domain\Fabric\Contracts\Span;

/** How much of its time a service is up by a contract or a term somebody confirmed. */
final readonly class Promised
{
    /**
     * @param  int  $source  the source that watches the service
     * @param  string  $percent  of a hundred, as it is written
     * @param  string  $where  what it is written in, as a reader knows it
     * @param  list<Span>  $excused  announced maintenance the contract leaves out
     */
    public function __construct(public int $source, public string $service, public string $percent, public string $where, public ?string $link = null, public array $excused = [], public ?string $from = null, public ?string $until = null) {}
}
