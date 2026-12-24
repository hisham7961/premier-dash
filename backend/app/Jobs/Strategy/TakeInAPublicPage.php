<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Officer\Duties;
use App\Domain\Strategy\Officer\Mandates;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Domain\Strategy\Rivals\RivalNews;
use App\Domain\Strategy\Rivals\RivalReader;
use App\Domain\Strategy\Rivals\RivalReading;
use App\Models\LegalEntity;
use App\Models\ResearchObservation;
use App\Models\ResearchPage;
use App\Models\ResearchPageVersion;
use App\Models\StrategyParty;
use App\Models\StrategyRivalPage;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** A page somebody else read for this company: where it is one of a competitor, what it says goes into its history. */
final class TakeInAPublicPage implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const KNOWS = ['research_observations', 'research_page_versions', 'research_pages'];

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $timeout = 120;

    public function __construct(public readonly int $legalEntityId, public readonly string $recordType, public readonly int $recordId)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-rivals-page:{$this->legalEntityId}:{$this->recordType}:{$this->recordId}";
    }

    public function uniqueFor(): int
    {
        return 600;
    }

    public function handle(LegalEntityContext $entities, StrategySwitch $switch, CompanyKnowledge $knowledge, RivalReading $reading, RivalBook $book, RivalNews $news, Mandates $mandates): void
    {
        $version = $this->version();

        if ($version === null) {
            return;
        }

        $entities->runOnly($this->legalEntityId, function () use ($mandates, $switch, $knowledge, $reading, $book, $news, $version): void {
            $company = LegalEntity::query()->find($this->legalEntityId);

            if ($company === null || ! $switch->worksFor($company) || ! $mandates->letsAlone((int) $company->id, Duties::CHANGE_DETECTION)) {
                return;
            }

            $who = $knowledge->of($company);
            $address = $version->page->canonical_address ?? $version->page->address;

            foreach (RivalBook::followed()->whateverItNeeds()->get()->filter(static fn (StrategyParty $one): bool => RivalBook::isTheirs($one, $address)) as $party) {
                $page = StrategyRivalPage::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->where('research_page_id', $version->research_page_id)->first()
                    ?? $book->follow($who, $party, $address, RivalReader::kindOf($address) ?? 'site', StrategyRivalPage::RESEARCH);

                if ($page === null) {
                    continue;
                }

                $page->update(['research_page_id' => $version->research_page_id, 'state' => 'read', 'reason' => null, 'tried_at' => now(), 'read_at' => $version->page->read_at ?? $version->observed_at]);
                $reading->take($who, $party, $page, $version, $version->page->read_at?->toImmutable());
            }

            $news->tell($who);
        });
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('strategy.rivals.page_not_taken_in', ['entity' => $this->legalEntityId, 'why' => $e === null ? null : $e::class]);
    }

    private function version(): ?ResearchPageVersion
    {
        $id = match ($this->recordType) {
            'research_observations' => ResearchObservation::query()->whereKey($this->recordId)->value('research_page_version_id'),
            'research_pages' => ResearchPage::query()->find($this->recordId)?->newestVersion()?->id,
            default => $this->recordId,
        };

        return $id === null ? null : ResearchPageVersion::query()->with('page')->find($id);
    }
}
