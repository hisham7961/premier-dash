<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\ConnectImport;
use App\Models\ConnectSource;
use App\Models\LegalEntity;

/** Facts of a system as files bring them, so that the center knows for which days they are whole. For {@see EnterpriseWorld}. */
trait TellsByFile
{
    /** @param  list<array<string, mixed>>  $rows  as `takeIn` takes them */
    private function tellByFile(LegalEntity $company, string $kind, string $dataset, array $rows, string $from = '2026-05-01', string $to = '2026-05-31'): ConnectSource
    {
        $source = ConnectSource::query()->withoutLegalEntityScope()->where(['legal_entity_id' => $company->id, 'kind' => $kind, 'key' => 'file-'.$kind])->first()
            ?? $this->giveSource($this->accountOf($company, 'file', ['name' => 'Files of '.$kind]), $company, $kind, 'file-'.$kind);
        ConnectImport::query()->create([
            'legal_entity_id' => $company->id, 'connect_source_id' => $source->id, 'file_name' => "invented-{$dataset}.csv", 'file_sha256' => hash('sha256', $source->id.$dataset.count($rows)), 'file_bytes' => 1, 'format' => 'csv',
            'dataset' => $dataset, 'kind' => $dataset, 'state' => ConnectImport::TAKEN, 'rows_read' => count($rows), 'rows_fresh' => count($rows),
            'brought_by' => $this->owner->id, 'looked_by' => $this->owner->id, 'looked_at' => now(), 'taken_by' => $this->owner->id, 'taken_at' => now(), 'covers_from' => $from, 'covers_to' => $to,
        ]);
        self::assertSame([], $this->takeIn($source, $dataset, $rows)->refused);

        return $source;
    }
}
