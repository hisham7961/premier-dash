<?php

declare(strict_types=1);

namespace App\Jobs\Enterprise;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Build\Builder;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Connect\Ports\ProposesFromPages;
use App\Domain\Connect\Ports\ReadsDocumentation;
use App\Models\ConnectProposal;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Has the pages of documentation read that somebody named for a connector. It runs in the lane of the public web,
 * whose worker holds no right of any account.
 */
final class ReadDocumentation implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [60];

    public int $timeout = 300;

    public function __construct(public readonly int $company, public readonly int $proposal, public readonly int $seen)
    {
        $this->onQueue('research');
        $this->afterCommit();
    }

    public function handle(LegalEntityContext $entities, Builder $builder, ReadsDocumentation $pages, SaysWhetherToRead $switch): void
    {
        $proposal = $entities->runOnly($this->company, fn (): ?ConnectProposal => ConnectProposal::query()->find($this->proposal));

        // Dropped, changed or asked anew meanwhile.
        if ($proposal === null || $proposal->state !== ConnectProposal::READING || $proposal->lock_version !== $this->seen) {
            return;
        }

        if ($switch->whyNot($this->company) !== null) {
            $this->letGo('stopped');

            return;
        }

        $read = $pages->read(array_column($proposal->pages, 'address'));
        $builder->pagesCame($proposal, $read, $this->seen, app()->bound(ProposesFromPages::class) ? app(ProposesFromPages::class) : null);
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('enterprise.documentation_not_read', ['entity' => $this->company, 'proposal' => $this->proposal, 'why' => $e === null ? null : $e::class]);
        $this->letGo('failed');
    }

    /** Nobody is left waiting for pages that do not come. */
    private function letGo(string $why): void
    {
        app(LegalEntityContext::class)->runOnly($this->company, function () use ($why): void {
            $now = ConnectProposal::query()->whereKey($this->proposal)->where('state', ConnectProposal::READING)->where('lock_version', $this->seen)->first();
            $now?->update(['state' => ConnectProposal::OPEN, 'lock_version' => $now->lock_version + 1, 'pages' => array_map(static fn (array $one): array => ['why' => $why] + $one, $now->pages)]);
        });
    }
}
