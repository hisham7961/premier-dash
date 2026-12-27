<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Access\EntityClock;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseValue;
use App\Models\LegalEntity;

/**
 * What nobody has to ask for: what the board said is heard, what may be the same money is asked about, a result is read once
 * its days are over, and an amount whose figure says something else by now is marked. Nothing is approved or verified here.
 */
final readonly class AfterTheirDays
{
    public function __construct(private Improvements $improvements, private Overlaps $overlaps, private Results $results, private EntityClock $clock) {}

    /** @return array{heard: int, asked: int, measured: int, moved: int} */
    public function look(LegalEntity $company): array
    {
        $done = ['heard' => $this->improvements->hearTheBoard($company), 'asked' => $this->overlaps->lookFor((int) $company->id), 'measured' => 0, 'moved' => 0];
        $today = $this->clock->today($company)->toDateString();
        $due = EnterpriseImprovement::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->where('stage', EnterpriseImprovement::CARRIED_OUT)->where('look_on', '<=', $today)->whereDoesntHave('values', static fn ($some) => $some->where('kind', EnterpriseValue::MEASURED)->whereNull('ended_at'))->get();

        foreach ($due as $one) {
            try {
                $this->results->measure($one, $one->lock_version, null);
                $done['measured']++;
            } catch (DecisionRefused) {
                // Its days are not over or not read, or a person has to say it. The page says which.
            }
        }

        $written = EnterpriseValue::query()->where('legal_entity_id', $company->id)->whereNull('ended_at')->whereIn('kind', [EnterpriseValue::MEASURED, EnterpriseValue::VERIFIED])->whereRaw("ground->>'by' in ('figure', 'cases')")->orderBy('id')->get();

        foreach ($written as $value) {
            $done['moved'] += (int) $this->results->isGroundMoved($value, $company);
        }

        return $done;
    }
}
