<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Officer\OnBehalfOf;
use App\Domain\Legal\Outward\OutwardAct;
use App\Domain\Legal\Outward\OutwardActs;
use App\Domain\Legal\Outward\OutwardCaller;
use App\Domain\Legal\Outward\OutwardDoor;
use App\Jobs\Contracts\LegalWork;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\LegalOutwardAttempt;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Carry out one thing somebody was allowed to have done outside, once.
 *
 * It is tried once and never again, because trying again is how something goes out twice. Whoever
 * asked for it is looked up again here, and so are their access, the approval and the connection: what
 * was good when they pressed the button and is not any more is blocked, and says so on its record.
 */
class CarryOutwardAct implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> Never. A second attempt could do the same thing outside twice. */
    public array $backoff = [];

    public int $timeout = 120;

    public function __construct(
        public readonly string $operation,
        public readonly int $legalEntityId,
        public readonly int $userId,
        public readonly int $approvalId,
    ) {
        $this->onQueue('legal');
    }

    public function uniqueId(): string
    {
        return 'legal-outward:'.$this->approvalId;
    }

    public function uniqueFor(): int
    {
        return 600;
    }

    public function handle(OnBehalfOf $behalf, OutwardActs $acts, OutwardDoor $door): void
    {
        [, $why] = $behalf->run($this->userId, $this->legalEntityId, [], function (User $user, LegalEntity $entity) use ($acts, $door): bool {
            $approval = Approval::query()->find($this->approvalId);
            [$act] = $approval === null ? [null] : $acts->again($this->operation, $entity, $approval);
            $door->attempt($act ?? $this->bare(), OutwardCaller::person($user), null, $this->approvalId);

            return true;
        });

        if ($why !== null) {
            $this->turnedAway($door, $why === OnBehalfOf::GONE ? 'not_permitted' : 'out_of_reach');
        }
    }

    /** Stopped in the middle. Where it may already have gone out somebody finds out, and nobody tries again. */
    public function failed(?Throwable $e): void
    {
        app(LegalEntityContext::class)->runOnly($this->legalEntityId, function (): void {
            $door = app(OutwardDoor::class);
            $attempt = LegalOutwardAttempt::query()
                ->where('approval_id', '=', $this->approvalId)
                ->where('state', '=', LegalOutwardAttempt::UNKNOWN)
                ->latest('id')
                ->first();

            if ($attempt instanceof LegalOutwardAttempt) {
                $door->askWhatBecameOfIt($attempt, User::query()->find($this->userId));

                return;
            }

            $this->turnedAway($door, 'cut_off_before_it_went');
        });
    }

    private function turnedAway(OutwardDoor $door, string $why): void
    {
        $user = User::query()->withTrashed()->find($this->userId);

        $door->refuse(
            $this->bare(),
            $user instanceof User ? OutwardCaller::person($user) : OutwardCaller::schedule(),
            [$why],
        );
    }

    /** The act by its name alone, where what it was about can no longer be read. */
    private function bare(): OutwardAct
    {
        return new OutwardAct($this->operation, $this->legalEntityId);
    }
}
