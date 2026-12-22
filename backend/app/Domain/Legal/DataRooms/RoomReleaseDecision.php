<?php

declare(strict_types=1);

namespace App\Domain\Legal\DataRooms;

use App\Domain\Approvals\DecisionRule;
use App\Models\Approval;
use App\Models\LegalDataRoom;
use App\Models\User;

/**
 * What a yes to sharing papers does where they are in a room, on whichever page it is said.
 *
 * The operation is wider than rooms. Anything else that asks under it is left to whoever asked.
 */
final class RoomReleaseDecision implements DecisionRule
{
    public function __construct(private readonly RoomReleases $releases) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        return self::isAboutARoom($request) && $decision === Approval::APPROVED ? $this->releases->objections($request) : [];
    }

    public function decided(Approval $decided, User $by): void
    {
        if (self::isAboutARoom($decided) && $decided->isApproved()) {
            $this->releases->carryOut($decided, $by);
        }
    }

    private static function isAboutARoom(Approval $request): bool
    {
        return $request->subject_type === LegalDataRoom::class;
    }
}
