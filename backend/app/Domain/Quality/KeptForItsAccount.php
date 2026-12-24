<?php

declare(strict_types=1);

namespace App\Domain\Quality;

/**
 * A check that reads whole tables of the mirror, whose findings are worked out after a reading and kept.
 *
 * It says the same to everybody who holds the same companies: it asks nothing about the reader, and nothing
 * about how the readings themselves are going, which is another thing every minute. A check that does either
 * runs whenever somebody looks. Only a {@see QualityCheck} is one.
 */
interface KeptForItsAccount
{
    /**
     * What it rests on besides the records of its account, as a text. Another text, and what was kept is not
     * used.
     */
    public function restsOn(): string;
}
