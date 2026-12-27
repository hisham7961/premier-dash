<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Enterprise\Connecting\ConnectedSystem;
use App\Domain\Enterprise\Connecting\ConnectedSystems;
use App\Domain\Support\ReadOnce;

/** The connected systems of some companies, asked once however many parts of a page speak of them. */
final readonly class SystemsNow
{
    public function __construct(private ConnectedSystems $systems) {}

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<ConnectedSystem>
     */
    public function of(array $companies): array
    {
        return ReadOnce::of('the connected systems of '.implode(',', $companies), fn (): array => $this->systems->of($companies));
    }
}
