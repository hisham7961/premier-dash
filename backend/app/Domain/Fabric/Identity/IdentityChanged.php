<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Which things are one is another answer now (`identity.changed`): whoever keeps something that was worked out by thing
 * works it out anew. Told once it is written, and never for something that was taken back before.
 */
final readonly class IdentityChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const NAME = 'identity.changed';

    /**
     * @param  list<int>  $things  those it is about, empty where the rules only gave new keys a place
     * @param  ?int  $change  the decision it came from
     */
    public function __construct(public int $company, public string $kind, public array $things = [], public ?int $change = null) {}
}
