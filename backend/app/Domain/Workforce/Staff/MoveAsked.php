<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceOffice;

/**
 * What a move somebody has in mind would do, and what it takes: which permission, a reason, work to be handed over, an
 * approval. It reads the desk and the registry; it decides nothing of its own.
 */
final readonly class MoveAsked
{
    public const PLACE = 'place';

    public const TRANSFER = 'transfer';

    public function __construct(private StaffDesk $desk, private StaffTransfer $transfer) {}

    /** @return array{foreseen: Foreseen, needs: array<string, mixed>} */
    public function ask(D $deployment, WorkforceOffice $office, string $to, ?int $department, ?int $there, ?D $successor, User $by): array
    {
        $foreseen = match ($to) {
            self::PLACE => $this->desk->wouldChange($deployment, 'place', ['department_id' => $department], $by),
            default => $this->desk->wouldChange($deployment, 'move', ['to' => $to === self::TRANSFER ? D::RETIRED : $to, 'successor' => $successor], $by),
        };

        if ($to === self::TRANSFER) {
            [, $problems] = $this->transfer->to($deployment, (int) $there, '-', $successor, $by, really: false);
            $foreseen = new Foreseen(array_values(array_unique([...$foreseen->problems, ...$problems])), $foreseen->changes, $foreseen->openOrders);
        }

        $ends = in_array($to, [D::RETIRED, self::TRANSFER], true);
        $takes = $to === self::PLACE
            ? [StaffMoves::hasTerms($deployment->state) ? Permissions::WORKFORCE_APPOINT : Permissions::WORKFORCE_STAFF]
            : StaffMoves::takes($deployment->state, $ends ? D::RETIRED : $to);

        return ['foreseen' => $foreseen, 'needs' => [
            'permissions' => $takes, 'held' => array_any($takes, static fn (string $one): bool => OfficesInReach::holdsFor($by, $one, $office)),
            'reason' => $to === self::TRANSFER || ($to !== self::PLACE && StaffMoves::isExplained($deployment->state, $to)),
            'handover' => $ends && $foreseen->openOrders > 0,
            // Whoever comes back, or begins in another company, is tested and approved before it works.
            'approval' => $to === self::TRANSFER || $to === D::APPROVED || $to === D::DRAFT || ($deployment->state === D::DRAFT && ! $ends && $to !== self::PLACE),
        ]];
    }
}
