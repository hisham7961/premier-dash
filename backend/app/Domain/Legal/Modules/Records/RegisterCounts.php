<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

use App\Domain\Legal\Modules\Records\RecordVocabulary as Words;
use App\Models\ComplianceRecord;
use Illuminate\Database\Eloquent\Builder;

/**
 * How many entries stand on the registers of one entity, counted beside a list of them.
 *
 * An entry that names no country and no activity is left out of a list narrowed by one, and is not
 * ruled out by it either. How many there are of those is counted by itself, so that the list does not
 * read as all there is.
 */
final readonly class RegisterCounts
{
    /**
     * @param  Builder<ComplianceRecord>  $registers  the entries the reader asked about
     * @param  Builder<ComplianceRecord>  $within  those of them in the chosen place and activity
     */
    public function __construct(
        private Builder $registers,
        private Builder $within,
        private bool $isNarrowedByPlace,
        private bool $isNarrowedByActivity,
    ) {}

    /**
     * @param  string  $today  the day that entity is on
     * @return array{live: int, ended: int, expired: int, names_no_place: int, names_no_activity: int, on_file: object}
     */
    public function of(int $entity, string $today): array
    {
        $whole = $this->registers->clone()->where('legal_entity_id', $entity);
        $within = $this->within->clone()->where('legal_entity_id', $entity);

        return [
            'live' => $within->clone()->live()->count(),
            'ended' => $within->clone()->whereNotIn('status', Words::LIVE)->count(),
            'expired' => $within->clone()->live()->whereDate('ends_on', '<', $today)->count(),
            'names_no_place' => $this->isNarrowedByPlace ? $whole->clone()->live()->whereNull('jurisdiction_id')->count() : 0,
            'names_no_activity' => $this->isNarrowedByActivity ? $whole->clone()->live()->whereNull('activity_code')->count() : 0,
            // By register, whatever became of the entry and wherever it is: which of them hold anything.
            'on_file' => (object) $whole->toBase()
                ->groupBy('kind')->selectRaw('kind, count(*) as n')->pluck('n', 'kind')->map(static fn (mixed $n): int => (int) $n)->all(),
        ];
    }
}
