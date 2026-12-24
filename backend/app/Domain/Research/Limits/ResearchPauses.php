<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Domain\Access\AuditLogger;
use App\Models\AppSetting;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;
use App\Models\ResearchPause;
use App\Models\StrategyCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What stands still: all research of the installation, that of one company, or only the reading of pages.
 *
 * Asked at every page and every paid call, and read from the database each time. Work on what the company
 * knows already is never stopped here.
 */
final readonly class ResearchPauses
{
    /** The switch the reader of public pages asks before each request. There is one, and this turns the same. */
    public const READING_EVERYWHERE = 'research.paused';

    /** What it was turned for, by whom, when and why. It counts only while the switch above is on. */
    private const EVERYWHERE = 'research.stopped';

    public function __construct(private AuditLogger $audit, private BudgetsInForce $budgets) {}

    /** @return array{what: string, by: int|null, since: string|null, because: string|null}|null */
    public function everywhere(): ?array
    {
        $kept = AppSetting::query()->whereIn('key', [self::READING_EVERYWHERE, self::EVERYWHERE])->get()->keyBy('key');

        if (! ($kept->get(self::READING_EVERYWHERE)?->value['v'] ?? false)) {
            return null;
        }

        return [
            'what' => ResearchPause::READING, 'by' => null, 'since' => null, 'because' => null,
            ...(array) ($kept->get(self::EVERYWHERE)?->value['v'] ?? []),
        ];
    }

    public function everywhereIs(?string $what, User $by, ?string $because = null): void
    {
        DB::transaction(function () use ($what, $by, $because): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::EVERYWHERE]);
            $before = $this->everywhere();

            if (($before['what'] ?? null) === $what) {
                return;
            }

            AppSetting::set(self::EVERYWHERE, $what === null ? null : ['what' => $what, 'by' => (int) $by->id, 'since' => now()->toIso8601String(), 'because' => $because], 'research', userId: (int) $by->id);
            AppSetting::set(self::READING_EVERYWHERE, $what !== null, 'research', userId: (int) $by->id);
            $this->audit->log($what === null ? 'research.resumed' : 'research.paused', null, [], array_filter(['what' => $what]), $by);
        });
    }

    /** Whether everything on the web stands still, for all companies and for what belongs to none. */
    public function stopsEverything(): bool
    {
        return ($this->everywhere()['what'] ?? null) === ResearchPause::RESEARCH;
    }

    /**
     * What stands still for a company now. What a used up budget stopped stands still for as long as that
     * budget holds, and not beyond its last day. Inside the scope of the company.
     *
     * @return Builder<ResearchPause>
     */
    public function open(int $companyId): Builder
    {
        $open = ResearchPause::query()->where('legal_entity_id', $companyId)->whereNull('resumed_at');

        return (clone $open)->whereNotNull('research_budget_id')->doesntExist() ? $open : $open->where(
            fn (Builder $pauses): Builder => $pauses->whereNull('research_budget_id')->orWhereIn('research_budget_id', $this->budgets->of($companyId)->modelKeys()),
        );
    }

    /**
     * The pause that holds this back, or null. Inside the scope of the company.
     *
     * @param  string|null  $provider  who would be paid. What stopped for one paid source holds back nothing else
     */
    public function holding(Errand $errand, bool $isReading, ?string $provider = null): ResearchPause|true|null
    {
        // The company paused its center: nothing is looked for that nobody asked for. The law is not a part of it.
        if ($errand->askedBy === null && $errand->module !== ResearchModule::LAW
            && StrategyCompany::query()->where('legal_entity_id', $errand->companyId)->first()?->rests() === true) {
            return true;
        }

        if ($errand->isInternal() && ! $isReading) {
            return null;
        }

        $everywhere = $this->everywhere();

        if ($everywhere !== null && ($isReading || $everywhere['what'] === ResearchPause::RESEARCH)) {
            return true;
        }

        return $this->open($errand->companyId)
            ->where(static fn ($pauses) => $pauses->whereNull('module')->orWhere('module', $errand->module))
            ->where(static fn ($pauses) => $pauses->whereNull('watchlist_id')->orWhere('watchlist_id', $errand->watchlistId))
            ->where(static fn ($pauses) => $pauses->whereNull('provider')->when($provider !== null, static fn ($or) => $or->orWhere('provider', $provider)))
            ->when(! $isReading, static fn ($pauses) => $pauses->where('what', ResearchPause::RESEARCH))
            ->orderByRaw('provider is not null, id')->first();
    }

    /** What a person said for this company. Null lets it go on, also where a budget had stopped it. */
    public function companyIs(LegalEntity $company, ?string $what, User $by, ?string $because = null): void
    {
        DB::transaction(function () use ($company, $what, $by, $because): void {
            LegalEntity::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();
            $open = ResearchPause::query()->where('legal_entity_id', $company->id)->whereNull('resumed_at');
            $theirs = (clone $open)->where('cause', ResearchPause::BY_A_PERSON)->first();

            if ($what !== null && $theirs?->what === $what) {
                return;
            }

            $ended = ($what === null ? $open : $open->where('cause', ResearchPause::BY_A_PERSON))->update(['resumed_at' => now(), 'resumed_by' => $by->id]);

            if ($what !== null) {
                $pause = ResearchPause::query()->create([
                    'legal_entity_id' => $company->id, 'what' => $what, 'because' => $because, 'paused_by' => $by->id, 'paused_at' => now(),
                ]);
                $this->audit->log('research.company_paused', $pause, [], ['what' => $what], $by);
            } elseif ($ended > 0) {
                $this->audit->log('research.company_resumed', $theirs, [], ['legal_entity_id' => (int) $company->id], $by);
            }
        });
    }

    /**
     * What a person said should follow once a budget is used up for the day or the month, where that is to
     * stop or to ask: the work that budget is for stands still, and no other. Inside the scope of the company.
     *
     * Work over the company's own records stops nothing. Research that finds the budget used up says so itself.
     */
    public function carryOut(Errand $errand, UsedUp $no): void
    {
        if ($errand->isInternal() || $no->code !== UsedUp::LIMIT || $no->budgetId === null
            || ! in_array($no->window, [Unit::DAY, Unit::MONTH], true) || ! in_array($no->then, [ResearchBudget::PAUSE, ResearchBudget::ASK], true)) {
            return;
        }

        $budget = ResearchBudget::query()->findOrFail($no->budgetId);
        ResearchPause::query()->insertOrIgnore([
            'legal_entity_id' => $errand->companyId, 'what' => ResearchPause::RESEARCH, 'research_budget_id' => $budget->id,
            'module' => $budget->module, 'watchlist_id' => $budget->watchlist_id, 'provider' => $budget->provider,
            'cause' => $no->then === ResearchBudget::ASK ? ResearchPause::ASKS : ResearchPause::USED_UP, 'paused_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
