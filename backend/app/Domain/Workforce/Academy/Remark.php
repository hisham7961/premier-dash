<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

/** What somebody says of a result: a correction, praise or a lesson. The words are theirs and are never an instruction. */
final readonly class Remark
{
    /** @var list<string> */
    public const KINDS = ['correction', 'praise', 'lesson'];

    public function __construct(public string $kind, public string $said, public int $order, public ?int $deliverable = null, public ?string $step = null) {}
}
