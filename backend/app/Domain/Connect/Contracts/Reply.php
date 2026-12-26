<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

/** An answer that was judged and is what it says it is. Whatever else arrived is a `Refused`. */
final readonly class Reply
{
    /**
     * @param  array<string, string>  $headers  lower case, only those the manifest reads
     * @param  array<array-key, mixed>|string  $body  what the answer holds, or the text of a file
     */
    public function __construct(public int $status, public array $headers, public array|string $body, public int $bytes, public int $ms) {}
}
