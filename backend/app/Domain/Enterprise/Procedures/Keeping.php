<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Procedures;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Enterprise\Written\Written;
use App\Models\EnterpriseProcedureVersion;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/** Takes the words of a version away once they were kept for as long as its procedure says. That it was there, from when to when, who wrote it and who agreed stays, with the digest of its words. */
final readonly class Keeping
{
    private const AT_ONCE = 200;

    public function __construct(private AuditLogger $audit, private EntityClock $clock) {}

    public function work(LegalEntity $company): int
    {
        $today = $this->clock->today($company);

        return DB::transaction(function () use ($company, $today): int {
            $over = EnterpriseProcedureVersion::query()->whateverItNeeds()->select('enterprise_procedure_versions.*')->join('enterprise_procedures as p', 'p.id', '=', 'enterprise_procedure_versions.enterprise_procedure_id')
                ->where('enterprise_procedure_versions.legal_entity_id', $company->id)->where('enterprise_procedure_versions.state', EnterpriseProcedureVersion::APPROVED)->whereNotNull('p.keeps_months')->whereNull('forgotten_at')
                ->whereRaw('to_day + make_interval(months => p.keeps_months) < ?::date', [$today->toDateString()])->orderBy('enterprise_procedure_versions.id')->limit(self::AT_ONCE)->lock('for update of enterprise_procedure_versions skip locked')->get();

            foreach ($over as $one) {
                $one->forceFill(['text' => null, 'folded' => null, 'summary' => null, 'steps' => [], 'forgotten_at' => now(), 'lock_version' => $one->lock_version + 1])->save();
                $this->audit->log('enterprise.procedure.words_taken_away', $one, [], Written::named($one));
            }

            return $over->count();
        });
    }
}
