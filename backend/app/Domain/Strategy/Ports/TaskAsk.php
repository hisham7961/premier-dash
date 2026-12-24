<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

/** What a task says. Written by a person, or by the center in the language of whoever it is for. */
final readonly class TaskAsk
{
    /** @param  string|null  $targetOn  a day in the company's own calendar */
    public function __construct(public string $title, public ?string $detail = null, public ?string $targetOn = null) {}
}
