<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

/** What the other parts told of the world outside, and which of them could not say anything. */
final readonly class ToldFromOutside
{
    /**
     * @param  list<Finding>  $findings
     * @param  bool  $isWhole  whether every part could be asked at all
     * @param  list<string>  $silent  parts that did not read enough to say whether something changed
     */
    public function __construct(public array $findings, public bool $isWhole, public array $silent) {}
}
