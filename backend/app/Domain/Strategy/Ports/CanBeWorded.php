<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

/** A finished record whose own piece says which of its sentences a text may be written from. */
interface CanBeWorded
{
    public function toWord(): ToWord;
}
