<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Workforce\Contracts\Projection;
use App\Domain\Workforce\Contracts\Seats;
use App\Domain\Workforce\Governance\HoldDesk;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;

/** An office as somebody sees it at a moment, also in the middle of a run. */
trait LooksAtAnOffice
{
    use WorkforceWorld;

    /** @return array<string, mixed> */
    private function look(?User $by = null, ?WorkforceOffice $at = null): array
    {
        return $this->inOffice($at ?? $this->oursOffice, $by ?? $this->insider, static fn (WorkforceOffice $office, User $reader): array => app(Projection::class)->now($office, $reader));
    }

    /**
     * @param  array<string, mixed>  $before
     * @return array<string, mixed>
     */
    private function since(array $before, ?User $by = null, ?WorkforceOffice $at = null): array
    {
        return $this->inOffice($at ?? $this->oursOffice, $by ?? $this->insider, static fn (WorkforceOffice $office, User $reader): array => app(Projection::class)->after($office, $reader, $before['seq'], $before['known']));
    }

    /** @return array<string, mixed>|null */
    private function figure(WorkforceDeployment|User $who, ?User $by = null, ?WorkforceOffice $at = null): ?array
    {
        return self::among($this->look($by, $at), $who);
    }

    /** @return array<string, mixed>|null */
    private static function among(array $picture, WorkforceDeployment|User $who): ?array
    {
        return array_find($picture['figures'], static fn (array $one): bool => $one['id'] === ($who instanceof User ? 'u' : 'd').$who->id);
    }

    private function furnish(?WorkforceOffice $office = null): void
    {
        $this->pastTheDoors(fn () => app(Seats::class)->settle(($office ?? $this->oursOffice)->refresh(), 'a_test'));
    }

    private function hold(string $scope, ?int $target = null, ?string $kind = null): WorkforceHold
    {
        $office = $scope === WorkforceHold::EVERYTHING ? null : $this->oursOffice->refresh();
        [$hold, $problems] = app(OfficeContext::class)->upkeep(fn (): array => app(HoldDesk::class)->place($office, $scope, $target, 'Look first', $this->owner, $kind));
        self::assertSame([], $problems);

        return $hold;
    }

    private function lift(WorkforceHold $hold): void
    {
        self::assertSame([], app(OfficeContext::class)->upkeep(fn (): array => app(HoldDesk::class)->lift($hold->refresh(), $hold->scope === WorkforceHold::EVERYTHING ? null : $this->oursOffice->refresh(), $this->owner, 'It is over')));
    }
}
