<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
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
     * Checks the version that is there now and puts it on in the name of whoever read it.
     *
     * @return list<string> what stands in the way
     */
    public function review(Skill $skill, int $version, string $note, User $by): array
    {
        $is = $skill->definition();

        if ($is->version !== $version) {
            return ['another_version'];
        }

        $found = $this->check->of($skill);
        DB::transaction(function () use ($skill, $is, $note, $by, $found): void {
            $row = $this->locked($skill);
            $before = $row->is_on;
            $row->forceFill([
                'digest' => self::digest($skill), 'effect' => $is->effect, 'checked_at' => now(), 'found' => $found, 'is_on' => $found === [], 'off_because' => null,
                'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $note,
            ])->save();
            $this->audit->log('workforce.skill.reviewed', $row, ['is_on' => ['from' => $before, 'to' => $row->is_on]], ['skill' => $is->key, 'version' => $is->version, 'effect' => $is->effect, 'found' => $found], $by);
        });

        return $found === [] ? [] : [self::DID_NOT_PASS, ...array_map(static fn (string $one): string => 'found:'.$one, $found)];
    }

    /**
     * Takes a skill out of use in every office at once, with a reason. The next use of it is refused.
     *
     * @return list<string>
     */
    public function turnOff(Skill $skill, string $because, User $by): array
    {
        $is = $skill->definition();
        DB::transaction(function () use ($skill, $is, $because, $by): void {
            $row = $this->locked($skill);
            $wasOn = self::reason($skill, $this->rowsOf([$is->key])) === null;
            $row->forceFill(['is_on' => false, 'off_because' => $because])->save();
            $this->audit->log('workforce.skill.turned_off', $row, ['is_on' => ['from' => $wasOn, 'to' => false]], ['skill' => $is->key, 'version' => $is->version], $by);
        });

        return [];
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
            // A decision to do without it is not undone by a release.
            $rows->first()?->off_because !== null || $row?->off_because !== null => self::IS_OFF,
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
