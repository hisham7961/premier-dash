<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

/** One case of a process as it was told. */
final readonly class CaseWent
{
    /**
     * @param  string  $began  the day of its first step
     * @param  bool  $isOver  its last step was told as its last; without that nobody knows what is still to come
     * @param  list<array{activity: string, at: string}>  $steps  by their moments
     */
    public function __construct(public string $key, public string $began, public bool $isOver, public array $steps, public ?string $link = null) {}
}
