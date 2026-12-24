<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;
use App\Models\ResearchPause;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The budgets of a company, version after version. Everything here is asked inside the scope of that company.
 *
 * Who may ask for one and who says yes is decided before: by the center, through the shared gate.
 */
final readonly class ResearchBudgets
{
    public function __construct(private EntityClock $clock, private PaysForResearch $ledger, private AuditLogger $audit) {}

    /**
     * Those that bind this errand today, the narrowest first.
     *
     * @return Collection<int, ResearchBudget>
     */
    public function binding(Errand $errand): Collection
    {
        return $this->inForce($errand->companyId)
            ->filter(static fn (ResearchBudget $one): bool => $one->module === null || $one->module === $errand->module)
            ->filter(static fn (ResearchBudget $one): bool => $one->watchlist_id === null || (int) $one->watchlist_id === $errand->watchlistId)
            ->sortByDesc(static fn (ResearchBudget $one): int => (int) ($one->watchlist_id !== null) * 4 + (int) ($one->module !== null) * 2 + (int) ($one->provider !== null))
            ->values();
    }

    /** @return Collection<int, ResearchBudget> */
    public function inForce(int $companyId): Collection
    {
        $budgets = ResearchBudget::query()->where('legal_entity_id', $companyId)->where('state', ResearchBudget::IN_FORCE)->orderBy('id')->get();

        if ($budgets->every(static fn (ResearchBudget $one): bool => $one->until === null)) {
            return $budgets;
        }

        $today = $this->clock->today(LegalEntity::query()->findOrFail($companyId))->toDateString();

        return $budgets->filter(static fn (ResearchBudget $one): bool => $one->until === null || $one->until->toDateString() >= $today)->values();
    }

    /**
     * A new version that waits for a yes. Inside the transaction of whoever asks for that yes.
     *
     * @param  array<string, mixed>  $says  the columns of the table that say something
     */
    public function propose(LegalEntity $company, array $says, User $by): ResearchBudget
    {
        return ResearchBudget::query()->create([
            ...$says,
            'legal_entity_id' => $company->id,
            'version' => (int) $this->sameWork($company, $says)->max('version') + 1,
            'state' => ResearchBudget::WAITING,
            'asked_by' => $by->id,
        ])->refresh();
    }

    /**
     * Every version of the budget for one part of the work of a company.
     *
     * @param  array<string, mixed>  $of  `module`, `watchlist_id` and `provider`, each of them empty for all
     * @return Builder<ResearchBudget>
     */
    public function sameWork(LegalEntity $company, array $of): Builder
    {
        return ResearchBudget::query()->where('legal_entity_id', $company->id)
            ->where('module', $of['module'] ?? null)->where('watchlist_id', $of['watchlist_id'] ?? null)->where('provider', $of['provider'] ?? null);
    }

    /** What a decision through the gate does. Inside its transaction, with the row locked. */
    public function decided(ResearchBudget $budget, Approval $decided, User $by): void
    {
        if ($budget->state !== ResearchBudget::WAITING) {
            return;
        }

        if ($decided->status !== Approval::APPROVED) {
            $budget->update(['state' => ResearchBudget::REFUSED, 'approval_id' => $decided->id, 'decided_by' => $by->id, 'decided_at' => now()]);

            return;
        }

        $before = ResearchBudget::query()->where('legal_entity_id', $budget->legal_entity_id)
            ->where('module', $budget->module)->where('watchlist_id', $budget->watchlist_id)->where('provider', $budget->provider)
            ->where('state', ResearchBudget::IN_FORCE)->lockForUpdate()->first();

        if ($before !== null) {
            $before->update(['state' => ResearchBudget::REPLACED, 'ended_by' => $by->id, 'ended_at' => now()]);
            $this->ledger->putOutOfForce($before);
        }

        $budget->update(['state' => ResearchBudget::IN_FORCE, 'approval_id' => $decided->id, 'decided_by' => $by->id, 'decided_at' => now()]);
        $this->ledger->putInForce($budget);

        // It stood still because the one before was used up. This one is the answer to that.
        ResearchPause::query()->where('legal_entity_id', $budget->legal_entity_id)->whereNull('resumed_at')->where('cause', '<>', ResearchPause::BY_A_PERSON)
            ->when($budget->module !== null, static fn ($pauses) => $pauses->where('module', $budget->module))
            ->update(['resumed_at' => now(), 'resumed_by' => $by->id]);
    }

    /** Nobody is asked about it any more. */
    public function withdraw(ResearchBudget $budget, ?User $by): void
    {
        ResearchBudget::query()->whereKey($budget->id)->where('state', ResearchBudget::WAITING)
            ->update(['state' => ResearchBudget::WITHDRAWN, 'ended_by' => $by?->id, 'ended_at' => now()]);
    }

    /** Ends one in force. Nothing paid is asked for under it from then on, and free reading keeps the common limits. */
    public function end(ResearchBudget $budget, User $by): bool
    {
        return DB::transaction(function () use ($budget, $by): bool {
            $held = ResearchBudget::query()->whereKey($budget->id)->lockForUpdate()->first();

            if ($held?->state !== ResearchBudget::IN_FORCE) {
                return false;
            }

            $held->update(['state' => ResearchBudget::ENDED, 'ended_by' => $by->id, 'ended_at' => now()]);
            $this->ledger->putOutOfForce($held);
            $this->audit->log('research.budget_ended', $held, [], ['legal_entity_id' => (int) $held->legal_entity_id, 'version' => (int) $held->version], $by);

            return true;
        });
    }
}
