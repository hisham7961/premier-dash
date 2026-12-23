<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Evidence;

use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\RecordPage;
use App\Models\ComplianceEvidence;
use App\Models\LegalObligationEvidence;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What rests on a paper: whatever of a compliance area it was put under as proof, and the duties it is
 * the evidence of.
 *
 * Asked for all the versions of a paper together, because whoever replaces one has to know what still
 * stands on the one before it. What belongs to an area this reader may not open is counted and not
 * named.
 */
final class ReliedOn
{
    /**
     * @param  list<int>  $versions  the documents that are versions of one paper
     * @return array{entries: list<array<string, mixed>>, withheld: int}
     */
    public static function across(array $versions, User $reader): array
    {
        $evidence = ComplianceEvidence::query()
            ->whereIn('legal_document_id', $versions)
            ->with([...Supported::WITH, 'step.run.record', 'step.run.requirement', 'step.run.obligation', 'step.run.workflow'])
            ->orderByDesc('linked_at')->orderByDesc('id')
            ->get()->toBase();

        $named = $evidence->filter(static fn (ComplianceEvidence $row): bool => self::mayName($row, $reader));

        return [
            'entries' => [...self::duties($versions), ...$named->map(self::entry(...))->values()->all()],
            'withheld' => $evidence->count() - $named->count(),
        ];
    }

    /**
     * Evidence somebody refused, took back or put another in place of holds nothing up any more.
     *
     * @param  list<int>  $versions
     * @return list<array<string, mixed>>
     */
    private static function duties(array $versions): array
    {
        return LegalObligationEvidence::query()
            ->whereIn('legal_document_id', $versions)
            ->whereIn('review_state', [LegalObligationEvidence::ACCEPTED, LegalObligationEvidence::AWAITING])
            ->with(['obligation.rule', 'document:id,legal_entity_id,version'])
            ->orderByDesc('recorded_at')->orderByDesc('id')
            ->get()
            // The same paper can be put under one duty twice. The one that was accepted says more.
            ->groupBy('legal_obligation_id')
            ->map(static fn (Collection $rows): LegalObligationEvidence => $rows->firstWhere('review_state', LegalObligationEvidence::ACCEPTED) ?? $rows->first())
            ->filter(static fn (LegalObligationEvidence $row): bool => $row->obligation !== null)
            ->map(static fn (LegalObligationEvidence $row): array => [
                'key' => 'duty:'.$row->legal_obligation_id,
                'record_kind' => null,
                'sort' => 'A duty',
                'sort_ar' => 'التزام',
                'area' => null,
                'area_ar' => null,
                'title' => $row->obligation->called()['en'],
                'title_ar' => $row->obligation->called()['ar'],
                // The same duty falls due every quarter, so its period is part of its name.
                'period' => $row->obligation->period_key,
                'page' => RecordPage::of(RecordPage::about($row->obligation), (int) $row->legal_entity_id),
                'document_id' => (int) $row->legal_document_id,
                'version' => $row->document === null ? null : (int) $row->document->version,
                'on' => $row->recorded_at?->toIso8601String(),
                'accepted' => $row->review_state === LegalObligationEvidence::ACCEPTED,
            ])
            ->values()->all();
    }

    /** @return array<string, mixed> */
    private static function entry(ComplianceEvidence $row): array
    {
        $supported = Supported::by($row);
        $area = ComplianceModuleRegistry::get($supported->module);

        return [
            'key' => 'compliance:'.$row->id,
            // Which register the entry is in, so a contract nobody has recorded yet can be told from one that is.
            'record_kind' => $row->record?->kind,
            'sort' => $supported->sort,
            'sort_ar' => $supported->sortAr,
            'area' => $area?->label,
            'area_ar' => $area?->labelAr,
            'title' => $supported->title,
            'title_ar' => $supported->titleAr,
            'period' => null,
            'page' => RecordPage::of(self::pageOf($row), (int) $row->legal_entity_id),
            'document_id' => (int) $row->legal_document_id,
            'version' => (int) $row->document_version,
            'on' => $row->linked_at?->toIso8601String(),
            // Nobody accepts a paper put under an entry. Whether it is enough is judged with the entry.
            'accepted' => null,
        ];
    }

    private static function pageOf(ComplianceEvidence $row): ?string
    {
        return RecordPage::about(
            $row->record ?? $row->requirement ?? $row->assessment?->requirement
                ?? $row->test?->control ?? $row->failure?->control ?? $row->notice ?? $row->step,
        );
    }

    /** A step is as open as what the workflow is run for, which can be an entry of another area. */
    private static function mayName(ComplianceEvidence $row, User $reader): bool
    {
        $areas = [Supported::by($row)->module, ($row->step?->run?->record ?? $row->step?->run?->requirement)?->module_key];

        foreach (array_filter($areas) as $key) {
            $area = ComplianceModuleRegistry::get((string) $key);

            if ($area === null || ! $reader->hasPermission($area->permission)) {
                return false;
            }
        }

        return true;
    }
}
