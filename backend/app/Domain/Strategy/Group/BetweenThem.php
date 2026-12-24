<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/** What the compliance center holds on dealings between each two of these companies, as far as the reader may read it. */
final readonly class BetweenThem
{
    public function __construct(private ReadsTheLaw $law) {}

    /**
     * @param  Collection<int, LegalEntity>  $companies
     * @return list<array{one: int, other: int, standing: LegalStanding}>
     */
    public function all(Collection $companies): array
    {
        $all = $companies->values()->all();
        $pairs = [];

        foreach ($all as $at => $one) {
            foreach (array_slice($all, $at + 1) as $other) {
                $pairs[] = ['one' => (int) $one->id, 'other' => (int) $other->id, 'standing' => $this->standing($one, $other)];
            }
        }

        return $pairs;
    }

    private function standing(LegalEntity $one, LegalEntity $other): LegalStanding
    {
        try {
            return $this->law->between($one, $other);
        } catch (Throwable $failed) {
            Log::warning('The law between two companies did not answer.', ['failure' => $failed::class]);

            // Not looked into is not the same as nothing in the way, and it stops what waits for a clear answer.
            return new LegalStanding(LegalStanding::NOT_RESEARCHED, conditions: [Said::of('strategy_group.did_not_answer')]);
        }
    }
}
