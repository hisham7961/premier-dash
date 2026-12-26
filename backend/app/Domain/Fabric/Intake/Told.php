<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Intake;

/** One row that was read and holds: what goes into the record (`body`) and what stands only in the fact (`sealed`). @internal */
final readonly class Told
{
    /**
     * @param  ?string  $at  the moment the source gives for this state, in UTC as `Reads::MOMENT` writes it
     * @param  array<string, mixed>  $body  fields that were told, and the parts under their own dataset
     * @param  array<string, string>  $sealed  texts of a bank, closed
     * @param  ?int  $workedOutFrom  the record it was read from again
     */
    public function __construct(public string $key, public ?string $at, public array $body, public array $sealed = [], public bool $isGone = false, public ?int $workedOutFrom = null) {}
}
