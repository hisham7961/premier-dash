<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Hub;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Fabric\Contracts\SaysWhetherToWake;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;

/** Off or stopped, what happened waits. Of a source that was taken from the company, or whose account is over, nothing wakes anybody any more. */
final readonly class WakesWhatMay implements SaysWhetherToWake
{
    public function __construct(private SaysWhetherToRead $switch, private LegalEntityContext $entities) {}

    public function whyNot(int $company, ?int $source): ?string
    {
        return $source !== null && ! $this->isStillTheirs($company, $source) ? self::TAKEN_AWAY : $this->switch->whyNot($company);
    }

    private function isStillTheirs(int $company, int $id): bool
    {
        $source = $this->entities->runOnly($company, static fn (): ?ConnectSource => ConnectSource::query()->find($id));

        if ($source === null || $source->state !== ConnectSource::GIVEN) {
            return false;
        }

        $account = $this->entities->runOnly((int) $source->held_by, static fn (): ?ConnectAccount => ConnectAccount::query()->find($source->connect_account_id));

        return $account !== null && ! $account->isOver();
    }
}
