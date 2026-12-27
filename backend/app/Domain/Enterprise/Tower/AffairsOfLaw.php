<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\ControlTower;
use App\Domain\Support\ReadOnce;
use App\Models\User;

/** What the tower of the law says, asked of it for one company at a time, so that each line there is about that company. */
final readonly class AffairsOfLaw
{
    public function __construct(private ControlTower $tower, private LegalEntityContext $entities) {}

    /**
     * What wants somebody at these companies, asked once for all of them.
     *
     * @param  non-empty-list<int>  $companies
     * @return array{as_of: string, confirmed_critical: array<string, mixed>, attention: list<array<string, mixed>>, which: array<string, array<int, list<array{id: int|string, on: ?string}>>>}
     */
    public function wants(User $reader, array $companies): array
    {
        return ReadOnce::of('what the law wants of '.implode(',', $companies).' for '.$reader->id, fn (): array => $this->entities->runOverThese($reader, $companies, fn (): array => $this->tower->wants($reader)));
    }

    /**
     * How well its affairs are looked after, which takes much more to say.
     *
     * @return array<string, mixed>
     */
    public function of(User $reader, int $company): array
    {
        return ReadOnce::of('the law of '.$company.' for '.$reader->id, fn (): array => $this->entities->runOverThese($reader, [$company], fn (): array => $this->tower->figures(null, $reader->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE), null, $reader)));
    }
}
