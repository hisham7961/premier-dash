<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms\Reading;

use App\Domain\Support\Reading\Folded;

/** What one sentence of a contract seems to promise. It is a proposal: nothing is worked out from it. */
final readonly class Proposal
{
    /**
     * @param  array<string, mixed>  $body  only what the sentence says; what it leaves open is not there
     * @param  ?string  $from  the first day, where the sentence names it
     */
    public function __construct(public string $kind, public array $body, public Place $place, public ?string $from = null, public ?string $to = null, public ?int $noticeDays = null, public ?int $claimDays = null) {}

    /** @param  int  $nth  which of the same words in the same paper this is */
    public function key(int $nth): string
    {
        return self::keyOf($this->kind, $this->place->words, $nth);
    }

    /** The same for one clause however often it is read, and by whatever way. */
    public static function keyOf(string $kind, string $words, int $nth): string
    {
        return hash('sha256', $kind.'|'.mb_strtolower(trim(preg_replace('/\s+/u', ' ', Folded::text($words)) ?? $words)).'|'.$nth);
    }
}
