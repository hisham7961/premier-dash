<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Monitoring\MonitoringRuns;
use App\Domain\Legal\Monitoring\Watch\MonitoringPass;
use App\Domain\Legal\Monitoring\Watch\MonitoringSubjects;
use App\Domain\Legal\Monitoring\Watch\WatchedCompanies;
use App\Domain\Legal\Monitoring\Watch\WatchTurn;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Look at one legal entity, at everything whose turn it is.
 *
 * Whose books it may open is asked again here and not taken from whoever queued it, and it runs held
 * to that one entity and those companies, so a query that forgets to say whose records it wants can
 * only ever come back with these.
 */
class WatchLegalEntity implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [120, 900];

    public int $timeout = 600;

    /**
     * @param  string  $setAt  when it was set, which decides whose turn it is however late it runs
     * @param  list<int>  $companyIds  the companies the entity had then
     */
    public function __construct(
        public readonly int $legalEntityId,
        public readonly string $cadence,
        public readonly string $setAt,
        public readonly array $companyIds = [],
    ) {
        $this->onQueue('legal');
    }

    public function uniqueId(): string
    {
        return 'legal-monitoring:'.$this->legalEntityId.':'.$this->turn()->slot;
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(LegalEntityContext $entities, CompanyContext $companies, MonitoringPass $pass): void
    {
        $entities->runOnly($this->legalEntityId, function () use ($companies, $pass): void {
            $entity = LegalEntity::query()->find($this->legalEntityId);

            if (! $entity instanceof LegalEntity || ! $entity->isRegisteredAndLive()) {
                return;
            }

            $whose = WatchedCompanies::of($entity, $this->companyIds);
            $failure = null;

            foreach (MonitoringSubjects::on($this->cadence) as $subject) {
                try {
                    $companies->runOver($whose['read'], fn () => $pass->look($entity, $subject, $this->turn(), $whose));
                } catch (Throwable $e) {
                    // One subject that cannot be looked at is no reason to leave the others alone.
                    // The queue is told at the end, and a second try takes up only what failed.
                    $failure ??= $e;
                }
            }

            if ($failure !== null) {
                throw $failure;
            }
        });
    }

    /** A worker that was killed closed nothing, so what it left running is closed here. */
    public function failed(?Throwable $e): void
    {
        app(LegalEntityContext::class)->runOnly($this->legalEntityId, function (): void {
            $left = LegalMonitoringRun::query()
                ->where('slot', $this->turn()->slot)
                ->whereIn('subject', MonitoringSubjects::all())
                ->where('state', LegalMonitoringRun::RUNNING)
                ->get();

            foreach ($left as $run) {
                app(MonitoringRuns::class)->fail($run);
            }
        });
    }

    private function turn(): WatchTurn
    {
        return WatchTurn::at($this->cadence, CarbonImmutable::parse($this->setAt)->setTimezone(BusinessTime::zone()));
    }
}
