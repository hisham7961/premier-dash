<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

/**
 * One question to a provider as its manifest names it. It carries no address and no secret: the gate finds the host in
 * the manifest in force and signs at the last moment.
 */
final readonly class Call
{
    /**
     * @param  string  $of  the key of what is asked in the manifest: `probe`, `granted`, a dataset or `dataset.then`
     * @param  array<string, scalar|list<scalar>>  $query
     * @param  array<string, mixed>|null  $body  only for a question the manifest names as reading by POST
     * @param  string  $bodyAs  how it is written, for whatever signs it: what is signed is what is sent
     * @param  array<string, string>  $headers  what the manifest puts beside it, for a signature that covers it
     */
    public function __construct(public string $of, public string $method, public string $host, public string $path, public array $query = [], public ?array $body = null, public int $ceiling = 8_388_608, public string $bodyAs = 'json', public array $headers = []) {}
}
