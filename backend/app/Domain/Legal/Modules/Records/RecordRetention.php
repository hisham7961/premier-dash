<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

use App\Domain\Access\AuditLogger;
use App\Models\ComplianceNotice;
use App\Models\ComplianceRecord;
use App\Models\LegalContractText;
use App\Models\LegalContractTextVersion;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Erasing what describes a person once the last day a register said to keep it has passed.
 *
 * The entry stays, with its kind, its dates and what was decided: what the business did is its own
 * record, who it concerned is not. Anything drafted to or about that person goes the same day, and so
 * do the drafts of a contract, which name the other side in every version.
 */
final readonly class RecordRetention
{
    public function __construct(private AuditLogger $audit) {}

    /** @return array{records: int, notices: int, drafts: int} */
    public function eraseWhatIsPast(LegalEntity $entity, CarbonImmutable $today): array
    {
        $past = static fn ($query) => $query
            ->where('legal_entity_id', $entity->id)
            ->whereDate('retain_until', '<', $today->toDateString());

        $erased = ['records' => 0, 'notices' => 0, 'drafts' => 0];

        // Whatever its status: a closed or replaced entry describes the same person.
        $past(ComplianceRecord::query())->whereNotNull('personal_data')->select(['id', 'legal_entity_id', 'kind', 'retain_until'])
            ->chunkById(200, function ($records) use (&$erased): void {
                foreach ($records as $record) {
                    DB::transaction(function () use ($record): void {
                        $record->forceFill(['personal_data' => null, 'personal_data_erased_at' => now()])->save();
                        $this->note('legal.record.personal_data_erased', $record, (string) $record->retain_until->toDateString());
                    });
                    $erased['records']++;
                }
            });

        ComplianceNotice::query()
            ->where('legal_entity_id', $entity->id)
            ->whereNull('erased_at')
            ->whereHas('record', $past)
            ->with('record:id,legal_entity_id,kind,retain_until')
            ->chunkById(200, function ($notices) use (&$erased): void {
                foreach ($notices as $notice) {
                    DB::transaction(function () use ($notice): void {
                        $notice->forceFill(['recipient' => null, 'body' => null, 'erased_at' => now()])->save();
                        $this->note('legal.notice.erased', $notice, (string) $notice->record->retain_until->toDateString());
                    });
                    $erased['notices']++;
                }
            });

        LegalContractText::query()->drafts()
            ->where('legal_entity_id', $entity->id)
            ->whereHas('record', $past)
            ->whereHas('versions', static fn ($versions) => $versions->whereNull('erased_at'))
            ->with('record:id,legal_entity_id,kind,label,label_ar,retain_until')
            ->chunkById(200, function ($drafts) use (&$erased): void {
                foreach ($drafts as $draft) {
                    DB::transaction(function () use ($draft): void {
                        LegalContractTextVersion::query()->where('legal_contract_text_id', $draft->id)->whereNull('erased_at')
                            ->update(['clauses' => '[]', 'filled' => '[]', 'erased_at' => now()]);
                        // Called what its entry is called from now on, which names nobody. What somebody wrote
                        // about its end can name the other side as well.
                        $draft->forceFill([
                            'title' => $draft->record->label,
                            'title_ar' => $draft->record->label_ar ?? $draft->record->label,
                            'ended_because' => $draft->ended_because === null ? null : 'erased',
                        ])->save();
                        $this->note('legal.contract_text.erased', $draft, (string) $draft->record->retain_until->toDateString());
                    });
                    $erased['drafts']++;
                }
            });

        return $erased;
    }

    private function note(string $action, ComplianceRecord|ComplianceNotice|LegalContractText $subject, string $keptUntil): void
    {
        // That it was erased and why, never what it was.
        $this->audit->log($action, $subject, context: [
            'legal_entity_id' => (int) $subject->legal_entity_id,
            'kept_until' => $keptUntil,
        ]);
    }
}
