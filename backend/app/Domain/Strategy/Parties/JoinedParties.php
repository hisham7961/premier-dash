<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Parties;

use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\LegalEntity;
use App\Models\StrategyParty;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/**
 * Two parties that became one are one in the records of every piece: all of them follow, or none does.
 */
final readonly class JoinedParties
{
    public function __construct(private Container $parts, private Changes $changes, private CompanyKnowledge $knowledge) {}

    /**
     * Whoever went and has not been followed yet comes along, so that nothing is left behind by a try that failed.
     *
     * @return int how many rows went over
     */
    public function follow(Knowledge $who, int $went): int
    {
        return DB::transaction(function () use ($who, $went): int {
            PartyBook::oneAfterAnother((int) $who->company->id);
            $rows = 0;

            $all = StrategyParty::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('state', StrategyParty::MERGED)
                ->where(static fn ($any) => $any->whereNull('went_over_at')->orWhere('id', $went))->orderBy('id')->get();

            foreach ($all as $one) {
                $rows += $this->one($who, $one);
            }

            return $rows;
        });
    }

    /** The same for work that knows the company by its number alone. */
    public function followIn(int $entityId, int $went): int
    {
        return $this->follow($this->knowledge->of(LegalEntity::query()->findOrFail($entityId)), $went);
    }

    private function one(Knowledge $who, StrategyParty $went): int
    {
        $stayed = StrategyParty::whichCountsFor((int) $went->id);
        $rows = 0;

        foreach ($this->parts->tagged(KeepsRowsOfAParty::class) as $part) {
            $rows += $part->goesOver($who, (int) $went->id, $stayed);
        }

        // It is told once, and when it is true everywhere.
        if ($went->went_over_at === null) {
            $went->forceFill(['went_over_at' => now()])->save();
            $this->changes->tell($who->company, new Change(Change::PARTY, now()->toDateTimeImmutable(), $went->getTable(), (int) $went->id, ['party:'.$stayed]));
        }

        return $rows;
    }
}
