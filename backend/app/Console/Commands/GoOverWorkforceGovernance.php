<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Governance\ApprovalNotices;
use App\Domain\Workforce\Governance\GrantDesk;
use App\Domain\Workforce\Governance\HoldBook;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\WorkforceGrant;
use App\Models\WorkforceOffice;
use Illuminate\Console\Command;

final class GoOverWorkforceGovernance extends Command
{
    protected $signature = 'premier:workforce-governance';

    protected $description = 'Put down when the work under a pause or a stop has come to rest, take back what was asked for until a day that is over, and tell of decisions that wait';

    public function handle(HoldBook $book, ApprovalNotices $notices, GrantDesk $grants, OfficeContext $offices): int
    {
        $settled = $book->settle();

        foreach ($offices->upkeep(static fn () => WorkforceOffice::query()->with('members')->whereIn('id', WorkforceGrant::query()->select('office_id')->where('state', WorkforceGrant::ASKED)->where('ends_at', '<', now()))->orderBy('id')->get()) as $office) {
            $offices->upkeep(static fn (): int => $grants->tidy($office), $office);
        }

        $this->info($settled.' came to rest, '.$notices->tell().' decisions gone over.');

        return self::SUCCESS;
    }
}
