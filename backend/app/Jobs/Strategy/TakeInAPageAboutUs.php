<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchAllowances;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Officer\Duties;
use App\Domain\Strategy\Officer\Mandates;
use App\Domain\Strategy\Presence\Reputation\Mentions;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\LegalEntity;
use App\Models\ResearchPageVersion;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** A public page somebody read for this company, or named by hand: where it names us, that is kept. */
final class TakeInAPageAboutUs implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $timeout = 180;

    public function __construct(public readonly int $legalEntityId, public readonly ?int $versionId, public readonly ?string $address = null, public readonly ?int $askedBy = null)
    {
        $this->onQueue('research');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-presence-page:{$this->legalEntityId}:".($this->versionId ?? hash('sha256', (string) $this->address));
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(Turns $turns, CompanyKnowledge $knowledge, Mentions $mentions, PageReader $pages, ResearchAllowances $allowances, Mandates $mandates): void
    {
        $turns->workFor($this->legalEntityId, function (LegalEntity $company) use ($mandates, $knowledge, $mentions, $pages, $allowances): void {
            if ($this->askedBy === null && ! $mandates->letsAlone((int) $company->id, Duties::CHANGE_DETECTION)) {
                return;
            }

            $who = $knowledge->of($company);
            $version = $this->versionId === null ? null : ResearchPageVersion::query()->find($this->versionId);

            if ($this->address !== null) {
                $allowance = $allowances->open(Errand::for($company, ResearchModule::PRESENCE, 'presence.page.'.substr(hash('sha256', $this->address), 0, 16).'.'.now()->toDateString(), askedBy: $this->askedBy === null ? null : User::query()->find($this->askedBy)));
                $read = $pages->read(new PageRequest($this->address, 'presence', mayRender: true), $allowance);
                $allowance->heard($read);
                $version = $read->version;
            }

            $version !== null && $mentions->take($who, $version, $this->address === null ? 'research' : 'person', $this->askedBy);
        }, $this->askedBy);
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('strategy.presence.page_not_taken_in', ['entity' => $this->legalEntityId, 'why' => $e === null ? null : $e::class]);
    }
}
