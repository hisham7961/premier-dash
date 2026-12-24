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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Rows;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Two parties that became one are one in the records of every piece: all of them follow, or none does.
 *
 * What a row that went over asks its reader for is kept, and what the one that stayed asks for is asked as well.
 */
final readonly class JoinedParties
{
    public function __construct(private Container $parts, private Changes $changes, private CompanyKnowledge $knowledge) {}

    /**
     * Whoever went and has not been followed yet comes along, so that nothing is left behind by a try that failed.
     * Each goes by itself: one that cannot be followed holds nobody else back.
     *
     * @return int how many rows went over
     */
    public function follow(Knowledge $who, int $went): int
    {
        $all = self::whoWent((int) $who->company->id)->where(static fn (Builder $any): Builder => $any->whereNull('went_over_at')->orWhere('id', $went))->orderBy('id')->pluck('id');
        [$rows, $failed] = $this->eachByItself($who, $all->all());

        return isset($failed[$went]) ? throw $failed[$went] : $rows;
    }

    /**
     * Those who were not followed, and those something was written about after they were: whoever wrote it had begun
     * before the two were joined.
     *
     * @return array{int, int} how many of them were followed, and how many could not be
     */
    public function takeAlong(Knowledge $who): array
    {
        $company = (int) $who->company->id;
        $all = self::whoWent($company)->where(function (Builder $any) use ($company): void {
            $any->whereNull('went_over_at');

            foreach ($this->columns() as [$table, $column]) {
                $any->orWhereIn('id', DB::table($table)->select($column)->where('legal_entity_id', $company)->whereNotNull($column)->when(Schema::hasColumn($table, 'joined_into_id'), static fn (Rows $some): Rows => $some->whereNull('joined_into_id')));
            }
        })->orderBy('id')->pluck('id')->all();
        [, $failed] = $this->eachByItself($who, $all);

        return [count($all) - count($failed), count($failed)];
    }

    /** @return Builder<StrategyParty> whoever was joined with another, whatever their reader holds */
    public static function whoWent(int $company): Builder
    {
        return StrategyParty::query()->whateverItNeeds()->where('legal_entity_id', $company)->where('state', StrategyParty::MERGED);
    }

    /**
     * @param  list<int>  $all
     * @return array{int, array<int, Throwable>} the rows that went over, and why some did not, by the party
     */
    private function eachByItself(Knowledge $who, array $all): array
    {
        $rows = 0;
        $failed = [];

        foreach ($all as $id) {
            try {
                $rows += DB::transaction(function () use ($who, $id): int {
                    PartyBook::oneAfterAnother((int) $who->company->id);

                    return $this->one($who, self::whoWent((int) $who->company->id)->findOrFail($id));
                });
            } catch (Throwable $e) {
                $failed[(int) $id] = $e;
                Log::warning('strategy.party.not_followed', ['entity' => (int) $who->company->id, 'party' => (int) $id, 'why' => $e::class]);
            }
        }

        return [$rows, $failed];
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

        $this->askWhatTheyAsk($stayed);

        // It is told once, and when it is true everywhere.
        if ($went->went_over_at === null) {
            $went->forceFill(['went_over_at' => now()])->save();
            $this->changes->tell($who->company, new Change(Change::PARTY, now()->toDateTimeImmutable(), $went->getTable(), (int) $went->id, ['party:'.$stayed]));
        }

        return $rows;
    }

    /** Whoever may not read the one there is now is told nothing of it on any page, and not that there were two. */
    private function askWhatTheyAsk(int $stayed): void
    {
        $needs = StrategyParty::query()->whateverItNeeds()->findOrFail($stayed)->needs;

        foreach ($needs === [] ? [] : $this->columns() as [$table, $column]) {
            foreach ($needs as $need) {
                $one = json_encode([$need], JSON_THROW_ON_ERROR);
                // What a row says of itself does not change by this, nor the day it was last written.
                DB::update("update {$table} set needs = needs || ?::jsonb where {$column} = ? and not needs @> ?::jsonb", [$one, $stayed, $one]);
            }
        }
    }

    /** @return list<array{string, string}> every table and column the pieces answer for */
    private function columns(): array
    {
        $all = [];

        foreach ($this->parts->tagged(KeepsRowsOfAParty::class) as $part) {
            array_push($all, ...array_map(static fn (string $one): array => explode('.', $one), $part::answersFor()));
        }

        return $all;
    }
}
