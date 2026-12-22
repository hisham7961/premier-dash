<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer;

use App\Domain\Legal\Registry\LegalRecords;
use App\Models\LegalEntity;
use App\Models\LegalOfficerItem;
use App\Models\LegalOfficerRun;
use App\Models\LegalOfficerStep;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * One step at work: on whose authority, on whose file, and what it says it read, made and could not do.
 *
 * What it made is written down in the same transaction as the thing itself, so a run that is killed
 * between the two has neither, and taking it up again makes one and not two.
 */
final class OfficerTurn
{
    /** Listed one by one up to here. The count goes on. */
    private const LISTED = 200;

    /** @var array<string, int> */
    private array $seen = [];

    /** @var array<string, int> */
    private array $undone = [];

    /**
     * @param  list<int>  $companies  the companies whose books this run reads
     * @param  int|null  $since  the last run before this one that got through, or null for the first
     */
    public function __construct(
        public readonly LegalOfficerRun $run,
        public readonly LegalOfficerStep $step,
        public readonly User $by,
        public readonly LegalEntity $entity,
        public readonly CarbonImmutable $today,
        public readonly array $companies,
        public readonly ?CarbonImmutable $since,
    ) {}

    /** How many of something it looked at. */
    public function saw(string $what, int $count): void
    {
        if ($count > 0) {
            $this->seen[$what] = ($this->seen[$what] ?? 0) + $count;
        }
    }

    /**
     * Records it read, by their numbers. What they say is not copied.
     *
     * @param  iterable<int>  $ids
     */
    public function read(string $kind, iterable $ids, ?int $companyId = null): void
    {
        $count = 0;

        foreach ($ids as $id) {
            if ($count++ < self::LISTED) {
                $this->item(LegalOfficerItem::READ, $kind, (int) $id, null, $companyId);
            }
        }

        $this->saw($kind, $count);
    }

    /**
     * Make something, and write down that this run made it.
     *
     * @param  callable(): ?int  $make  gives the number of the record it made, or null where it made none
     */
    public function make(string $kind, string $standsAs, callable $make, ?int $companyId = null): ?int
    {
        if (! in_array($standsAs, [LegalOfficerItem::AS_A_DRAFT, LegalOfficerItem::AS_A_PROPOSAL, LegalOfficerItem::AS_OPEN_WORK], true)) {
            throw new LogicException("A run cannot make a {$kind} that stands as {$standsAs}.");
        }

        return DB::transaction(function () use ($kind, $standsAs, $make, $companyId): ?int {
            $id = $make();

            if ($id !== null) {
                $this->item(LegalOfficerItem::MADE, $kind, $id, $standsAs, $companyId);
            }

            return $id;
        });
    }

    /**
     * Move something to its next stage, and write down what that rests on.
     *
     * A stage that says something happened outside is refused before anything is asked to move, whatever
     * the step had in mind.
     *
     * @param  callable(): list<string>  $move  the problems, or nothing where it moved
     */
    public function move(string $kind, int $id, string $to, string $restsOnKind, int $restsOnId, callable $move): bool
    {
        if (in_array($to, AutonomyCatalogue::STAGES_ONLY_A_PERSON_REPORTS, true)) {
            $this->couldNot('a_person_reports_that_stage');

            return false;
        }

        return DB::transaction(function () use ($kind, $id, $to, $restsOnKind, $restsOnId, $move): bool {
            $problems = $move();

            foreach ($problems as $problem) {
                $this->couldNot($problem);
            }

            if ($problems !== []) {
                return false;
            }

            $this->item(LegalOfficerItem::MOVED, $kind, $id, $to, null, [$restsOnKind, $restsOnId]);

            return true;
        });
    }

    /** Something it was there to do and did not. The reason is a code, and says nothing of a record. */
    public function couldNot(string $code, int $count = 1): void
    {
        if ($count > 0) {
            // What comes after the colon names something the reader may not be allowed to see.
            $code = explode(':', $code, 2)[0];
            $this->undone[$code] = ($this->undone[$code] ?? 0) + $count;
        }
    }

    /** @return list<array{what: string, count: int}> */
    public function seen(): array
    {
        return array_map(static fn (string $what, int $count): array => ['what' => $what, 'count' => $count], array_keys($this->seen), $this->seen);
    }

    /** @return list<array{code: string, count: int}> */
    public function undone(): array
    {
        return array_map(static fn (string $code, int $count): array => ['code' => $code, 'count' => $count], array_keys($this->undone), $this->undone);
    }

    /** @param  array{0: string, 1: int}|null  $restsOn */
    private function item(string $part, string $kind, int $id, ?string $standsAs, ?int $companyId, ?array $restsOn = null): void
    {
        LegalOfficerItem::query()->insertOrIgnore([
            'legal_officer_run_id' => (int) $this->run->id,
            'legal_officer_step_id' => (int) $this->step->id,
            'legal_entity_id' => (int) $this->run->legal_entity_id,
            'part' => $part,
            // Unknown kinds stop here, rather than on the page somebody opens the run on.
            'kind' => LegalRecords::get($kind)->key,
            'record_id' => $id,
            'company_id' => $companyId,
            'stands_as' => $standsAs,
            'rests_on_kind' => $restsOn === null ? null : LegalRecords::get($restsOn[0])->key,
            'rests_on_id' => $restsOn[1] ?? null,
            'created_at' => now(),
        ]);
    }
}
