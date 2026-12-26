<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Fabric\Identity\Matcher;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Models\FabricEntity;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Gives what the sources of one company told its place among its things, and asks what no rule is certain of. */
final class LookForWhatIsOne implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 2;

    public int $backoff = 120;

    public int $timeout = 1500;

    public int $uniqueFor = 3600;

    public bool $failOnTimeout = true;

    /**
     * @param  list<string>  $kinds  of `FabricEntity::KINDS`, all of them where none is named
     * @param  ?string  $since  a moment: only the orders and customers that came in after it
     */
    public function __construct(public readonly int $company, public readonly array $kinds = [], public readonly ?string $since = null)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return $this->company.'|'.implode(',', $this->kinds).'|'.($this->since === null ? 'all' : 'new');
    }

    public function handle(EnterpriseSwitch $center, InsideOneCompany $inside, Matcher $matcher): void
    {
        foreach ($this->kinds === [] ? FabricEntity::KINDS : $this->kinds as $kind) {
            // Turned off or stopped while this waited or worked: the next kind is not begun.
            if (! $center->worksFor($this->company)) {
                return;
            }

            $inside->run($this->company, fn () => $matcher->propose($this->company, $kind, $this->since === null ? null : CarbonImmutable::parse($this->since)));
        }
    }

    public function failed(?Throwable $why): void
    {
        // Every kind is one transaction: what was done stands, and the next night looks at all of it again.
        Log::warning('Looking for what is one did not end.', ['legal_entity_id' => $this->company, 'why' => $why === null ? null : $why::class]);
    }
}
