<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Enterprise\Procedures\Writing;
use App\Domain\Enterprise\Written\Versions;
use App\Models\EnterpriseProcedureVersion;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/** Procedures that hold since a day that is over. How one comes to hold, by the yes of somebody else, has tests of its own. */
trait WritesProcedures
{
    /**
     * @param  list<string>  $needs  what its reader has to hold
     * @param  int|null  $of  another version of this procedure
     */
    private function holds(LegalEntity $company, string $title, string $text, string $from, ?string $to = null, array $needs = [], ?int $of = null, ?int $paper = null): int
    {
        $says = ['title' => $title, 'summary' => null, 'text' => $paper === null ? $text : null, 'legal_document_id' => $paper, 'steps' => [], 'because' => 'Invented.'];

        return $this->inCompanyAsOwner($company, function () use ($company, $says, $from, $to, $needs, $of): int {
            $writing = app(Writing::class);
            $its = $of ?? (int) $writing->begin($company, ['kind' => 'procedure', 'area' => null, 'process' => null, 'needs' => $needs, 'owner_id' => (int) $this->owner->id, 'keeps_months' => null], $says, $this->owner)->id;
            $draft = $of === null ? EnterpriseProcedureVersion::query()->where('enterprise_procedure_id', $its)->firstOrFail() : $writing->draft($company, $of, $says, $this->owner);
            // Asked for from a day far ahead, and then put where the test needs it, as if it had been asked for in time.
            app(Versions::class)->ask($company, $draft, $draft->lock_version, '2090-01-01', '2091-01-01', $this->owner);
            DB::table('enterprise_procedure_versions')->where('id', $draft->id)->update(['state' => 'approved', 'from_day' => $from, 'to_day' => $to, 'decided_by' => $this->insider->id, 'decided_at' => now()]);

            return $its;
        });
    }
}
