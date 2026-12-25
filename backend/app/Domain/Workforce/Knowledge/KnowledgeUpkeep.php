<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceKnowledgeRead;
use App\Models\WorkforceKnowledgeTerm;
use App\Models\WorkforceOffice;
use Illuminate\Support\Facades\DB;

/** What time does to knowledge, for one office on the clock of its company: an end is written down, words go, old lines of the log go. */
final readonly class KnowledgeUpkeep
{
    /** How long it is kept who was told what. */
    private const LOG_KEPT_DAYS = 400;

    private const AT_ONCE = 500;

    public function __construct(private OfficeContext $offices, private OfficeDay $day) {}

    /** @return array{ended: int, forgotten: int, log: int} */
    public function of(WorkforceOffice $office): array
    {
        return $this->offices->upkeep(function () use ($office): array {
            $today = $this->day->of($office);

            return [
                'ended' => WorkforceKnowledge::query()->whereIn('state', [WorkforceKnowledge::PROPOSED, WorkforceKnowledge::APPROVED])->where('valid_until', '<', $today)
                    ->update(['state' => WorkforceKnowledge::EXPIRED, 'ended_at' => now()]),
                'forgotten' => $this->forget($today),
                'log' => WorkforceKnowledgeRead::query()->where('read_at', '<', now()->subDays(self::LOG_KEPT_DAYS))->delete(),
            ];
        }, $office);
    }

    private function forget(string $today): int
    {
        $gone = 0;

        foreach (WorkforceKnowledgeTerm::query()->whereNotNull('forget_after_days')->get() as $terms) {
            $gone += DB::transaction(static function () use ($terms, $today): int {
                $over = WorkforceKnowledge::query()->where('kind', $terms->kind)->whereNull('forgotten_at')->whereNull('held_at')
                    ->whereIn('state', [WorkforceKnowledge::REFUSED, WorkforceKnowledge::EXPIRED, WorkforceKnowledge::REPLACED])
                    // Counted from the day it was over: its last day, or the day somebody refused, ended or replaced it where that was earlier.
                    ->whereRaw('least(valid_until, (coalesce(ended_at, decided_at, updated_at) at time zone ?)::date) < ?::date - ?::int', ['UTC', $today, $terms->forget_after_days])
                    // Not while something that still holds was made from it.
                    ->whereNotExists(static fn ($one) => $one->from('workforce_knowledge as made')->whereRaw("made.source_kind = 'knowledge' and made.source_id = workforce_knowledge.id::text and made.state in ('proposed', 'approved') and made.office_id = workforce_knowledge.office_id"))
                    ->orderBy('id')->limit(self::AT_ONCE)->lockForUpdate()->get()->reject(KnowledgeDesk::isHeld(...));
                $over->each(static fn (WorkforceKnowledge $one) => KnowledgeDesk::erase($one, KnowledgeDesk::BY_TERM, null));

                return $over->count();
            });
        }

        return $gone;
    }
}
