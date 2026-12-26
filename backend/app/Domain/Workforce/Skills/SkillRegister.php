<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceSkill;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which version of a skill may be used, for every office alike. A skill that only reads what its reader may read, at
 * no cost, comes on with the release its tests passed in. Every other waits until somebody reviewed its risk, and a new
 * version of it waits again. What was turned off stays off, whatever version comes.
 */
final class SkillRegister
{
    public const IS_OFF = 'skill_is_off';

    public const WAITS = 'waits_for_review';

    public const CHANGED = 'changed_since_review';

    public const DID_NOT_PASS = 'did_not_pass';

    /** Why somebody who governs some of the offices decides nothing about a skill of all of them. */
    public const OF_EVERY_OFFICE = 'it_is_used_in_every_office';

    public function __construct(private readonly SkillCatalogue $catalogue, private readonly ContractCheck $check, private readonly AuditLogger $audit) {}

    /** Whether a version is looked at by a person before it is on. */
    public static function needsAReview(Skill $skill): bool
    {
        $is = $skill->definition();

        return $is->effect !== 'none' || $is->cost !== 'none' || $is->review === 'qualified' || $is->data === Classification::RESTRICTED || $is->reach !== 'company';
    }

    /** Null where it is on, or why it is not. */
    public function whyOff(Skill $skill): ?string
    {
        return self::reason($skill, $this->rowsOf([$skill->definition()->key]));
    }

    /**
     * The same for all of them at once.
     *
     * @return array<string, string|null> by key
     */
    public function whyEachIsOff(): array
    {
        $all = $this->catalogue->all();
        $rows = $this->rowsOf(array_keys($all))->groupBy('skill_key');

        return array_map(static fn (Skill $skill): ?string => self::reason($skill, $rows->get($skill->definition()->key) ?? new Collection), $all);
    }

    /** @return Collection<int, WorkforceSkill> every version somebody looked at, the newest first */
    public function versionsOf(string $key): Collection
    {
        return $this->rowsOf([$key])->load('reviewer');
    }

    /**
     * Checks the versions that are there now and puts them on in the name of whoever read them. All of them or none.
     *
     * @param  array<string, int>  $versions  the version that was read, by the key of the skill
     * @param  array<string, string|null>|null  $seen  what the page showed of each by {@see self::stampsOf()}; null for whoever reads and decides in one go
     * @return list<string> what stands in the way
     */
    public function review(array $versions, string $note, User $by, ?array $seen = null): array
    {
        if (! self::isDecidedBy($by)) {
            return [self::OF_EVERY_OFFICE];
        }

        $skills = array_map(fn (string $key): ?Skill => $this->catalogue->get($key), array_combine(array_keys($versions), array_keys($versions)));
        $problems = [];

        foreach ($skills as $key => $skill) {
            $problems = [...$problems, ...match (true) {
                $skill === null => ['skill_not_known:'.$key],
                $skill->definition()->version !== $versions[$key] => ['another_version:'.$key],
                default => array_map(static fn (string $one): string => 'found:'.$one, $this->check->of($skill)),
            }];
        }

        if ($problems !== []) {
            return array_values(array_unique($problems));
        }

        // In one order, so that two who review the same ones wait for each other and not for ever.
        ksort($skills);

        return DB::transaction(function () use ($skills, $note, $by, $seen): array {
            $rows = array_map($this->locked(...), $skills);
            $stamps = $seen === null ? [] : $this->stampsOf(array_keys($skills));

            // Asked once the rows are held. Somebody who turned one off in the meantime had a reason this reader never saw.
            if ($others = array_filter(array_keys($stamps), static fn (string $key): bool => $stamps[$key] !== ($seen[$key] ?? null))) {
                return array_map(static fn (string $key): string => 'another_state:'.$key, array_values($others));
            }

            foreach ($skills as $key => $skill) {
                $is = $skill->definition();
                $row = $rows[$key];
                $before = $row->is_on;
                $row->forceFill([
                    'digest' => self::digest($skill), 'effect' => $is->effect, 'checked_at' => now(), 'found' => [], 'is_on' => true, 'off_because' => null,
                    'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $note,
                ])->save();
                $this->audit->log('workforce.skill.reviewed', $row, ['is_on' => ['from' => $before, 'to' => true]], ['skill' => $is->key, 'version' => $is->version, 'effect' => $is->effect], $by);
            }

            return [];
        });
    }

    /**
     * What people decided about some skills until now, in a few letters, to be sent back with a review. Null for one
     * nobody decided anything about.
     *
     * @param  list<string>  $keys
     * @return array<string, string|null> by key
     */
    public function stampsOf(array $keys): array
    {
        $rows = $this->rowsOf($keys)->filter(static fn (WorkforceSkill $one): bool => $one->reviewed_at !== null || $one->off_because !== null)->groupBy('skill_key');

        return array_map(static fn (string $key): ?string => $rows->has($key) ? substr(hash('sha256', (string) json_encode($rows->get($key)->map(static fn (WorkforceSkill $one): array => [
            $one->version, $one->is_on, $one->off_because, $one->reviewed_at?->toIso8601String(), $one->reviewed_by,
        ])->all())), 0, 16) : null, array_combine($keys, $keys));
    }

    /**
     * Goes through all of them once a day: one that no longer holds to its contract goes off, and one that comes on by
     * itself gets its row. Nothing that waits for a person is put on by it.
     *
     * @return int how many went off
     */
    public function settle(): int
    {
        $off = 0;

        foreach ($this->catalogue->all() as $skill) {
            $found = $this->check->of($skill);
            DB::transaction(function () use ($skill, $found, &$off): void {
                $row = $this->locked($skill);
                $goesOff = $found !== [] && $row->is_on;
                $off += (int) $goesOff;
                $row->forceFill([
                    'checked_at' => now(), 'found' => $found,
                    'is_on' => $found === [] && ($row->is_on || (! self::needsAReview($skill) && $row->off_because === null && $row->digest === self::digest($skill) && $this->whyOff($skill) !== self::IS_OFF)),
                ])->save();

                if ($goesOff) {
                    $this->audit->log('workforce.skill.did_not_pass', $row, ['is_on' => ['from' => true, 'to' => false]], ['skill' => $row->skill_key, 'version' => $row->version, 'found' => $found]);
                }
            });
        }

        return $off;
    }

    /**
     * Takes a skill out of use in every office at once, with a reason. The next use of it is refused. It comes on again
     * by a review.
     *
     * @return list<string> what stands in the way
     */
    public function turnOff(Skill $skill, string $because, User $by): array
    {
        if (! self::isDecidedBy($by)) {
            return [self::OF_EVERY_OFFICE];
        }

        $is = $skill->definition();
        DB::transaction(function () use ($skill, $is, $because, $by): void {
            $row = $this->locked($skill);
            $wasOn = self::reason($skill, $this->rowsOf([$is->key])) === null;
            $row->forceFill(['is_on' => false, 'off_because' => $because])->save();
            $this->audit->log('workforce.skill.turned_off', $row, ['is_on' => ['from' => $wasOn, 'to' => false]], ['skill' => $is->key, 'version' => $is->version], $by);
        });

        return [];
    }

    /**
     * Who decides about a skill, which is on or off for every company at once: whoever governs, and administers the
     * center or governs every office there is. It is what a stop of every office asks.
     */
    public static function isDecidedBy(User $person): bool
    {
        return $person->hasPermission(Permissions::WORKFORCE_GOVERN)
            && ($person->hasPermission(Permissions::WORKFORCE_ADMINISTER) || OfficesInReach::holdsInEveryOffice($person, [Permissions::WORKFORCE_GOVERN]));
    }

    /** What makes it do what it does, in a few letters. */
    public static function digest(Skill $skill): string
    {
        return $skill instanceof Ability ? $skill->digest() : hash('sha256', (string) json_encode([$skill::class, get_object_vars($skill->definition())]));
    }

    /** @param  Collection<int, WorkforceSkill>  $rows  of this skill, the newest version first */
    private static function reason(Skill $skill, Collection $rows): ?string
    {
        $row = $rows->firstWhere('version', $skill->definition()->version);

        return match (true) {
            // A decision to do without it is not undone by a release: what a person said last counts, of whichever version.
            $rows->first(static fn (WorkforceSkill $one): bool => $one->off_because !== null || $one->reviewed_at !== null)?->off_because !== null || $row?->off_because !== null => self::IS_OFF,
            $row === null, $row->checked_at === null => self::needsAReview($skill) ? self::WAITS : null,
            $row->digest !== self::digest($skill) => self::CHANGED,
            $row->found !== [] => self::DID_NOT_PASS,
            default => $row->is_on ? null : self::WAITS,
        };
    }

    /**
     * @param  list<string>  $keys
     * @return Collection<int, WorkforceSkill>
     */
    private function rowsOf(array $keys): Collection
    {
        return WorkforceSkill::query()->whereIn('skill_key', $keys)->orderBy('skill_key')->orderByDesc('version')->get();
    }

    private function locked(Skill $skill): WorkforceSkill
    {
        $is = $skill->definition();
        WorkforceSkill::query()->insertOrIgnore([
            'skill_key' => $is->key, 'version' => $is->version, 'digest' => self::digest($skill), 'effect' => $is->effect, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return WorkforceSkill::query()->where('skill_key', $is->key)->where('version', $is->version)->lockForUpdate()->firstOrFail();
    }
}
