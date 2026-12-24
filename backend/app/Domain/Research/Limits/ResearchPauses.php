<?php

declare(strict_types=1);

namespace App\Domain\Research\Limits;

use App\Domain\Access\AuditLogger;
use App\Models\AppSetting;
use App\Models\LegalEntity;
use App\Models\ResearchPause;
use App\Models\User;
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

    public function __construct(private AuditLogger $audit) {}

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

    /** The pause that holds this back, or null. Inside the scope of the company. */
    public function holding(Errand $errand, bool $isReading): ResearchPause|true|null
    {
        if ($errand->isInternal() && ! $isReading) {
            return null;
        }

        $everywhere = $this->everywhere();

        if ($everywhere !== null && ($isReading || $everywhere['what'] === ResearchPause::RESEARCH)) {
            return true;
        }

        return ResearchPause::query()->where('legal_entity_id', $errand->companyId)->whereNull('resumed_at')
            ->where(static fn ($pauses) => $pauses->whereNull('module')->orWhere('module', $errand->module))
            ->when(! $isReading, static fn ($pauses) => $pauses->where('what', ResearchPause::RESEARCH))
            ->orderBy('id')->first();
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

    /** A budget is used up and says to stop, or to ask first. */
    public function becauseUsedUp(Errand $errand, int $budgetId, ?string $module, bool $asks): void
    {
        ResearchPause::query()->insertOrIgnore([
            'legal_entity_id' => $errand->companyId, 'what' => ResearchPause::RESEARCH, 'module' => $module, 'research_budget_id' => $budgetId,
            'cause' => $asks ? ResearchPause::ASKS : ResearchPause::USED_UP, 'paused_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
