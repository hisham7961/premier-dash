<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** A part whose statement the database turns down. */
final class BreaksWhenAsked implements SaysWhatWaits, SpeaksInABrief, TellsTheTower
{
    public function part(BriefAsk $ask): ?BriefPart
    {
        DB::statement('select nothing_of_the_kind');

        return null;
    }

    public function cards(TowerAsk $ask): array
    {
        DB::statement('select nothing_of_the_kind');

        return [];
    }

    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        DB::statement('select nothing_of_the_kind');

        return [];
    }
}
