<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\Permissions;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Grants;
use App\Domain\Workforce\Contracts\Holds;
use App\Domain\Workforce\Contracts\Pulse;
use App\Domain\Workforce\Contracts\Purses;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk as Contract;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Missing\NoPulse;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSkillUse;
use Throwable;

/**
 * The one way to a skill. Holding a skill is only the right to ask: who asks, for whom, in which office and with what
 * is asked at every use, against what the database says at that moment. A refusal is a result with its reason, and every
 * use leaves a line that says neither what was asked nor what came out.
 */
final readonly class SkillDesk implements Contract
{
    /** What leaves nothing behind goes on under an older version of a skill. What leaves something does not. */
    private const ACTS = ['none' => 'read_records', 'draft' => 'draft_document', 'task' => 'open_task', 'notice' => 'notify'];

    public function __construct(
        private SkillCatalogue $catalogue,
        private SkillRegister $register,
        private OfficeContext $offices,
        private WorkforceSwitch $switch,
        private AuthorityCeiling $ceiling,
    ) {}

    /** @param  array<string, mixed>  $input */
    public function use(ActingFor $acting, string $skill, array $input, ?Pulse $pulse = null): SkillResult
    {
        $known = $this->catalogue->get($skill);

        if ($known === null) {
            return SkillResult::without(SkillResult::REFUSED, 'skill_not_known');
        }

        $speaks = app()->getLocale();
        $began = hrtime(true);

        try {
            return $this->offices->as($acting, function (WorkforceOffice $office, User $reader) use ($acting, $known, $input, $pulse, $began): SkillResult {
                app()->setLocale(in_array($reader->locale, ['ar', 'en'], true) ? $reader->locale : 'ar');
                $deployment = $acting->deployment === null ? null : WorkforceDeployment::query()->with('version')->find($acting->deployment->id);
                [$result, $spent] = $this->asked($acting, $office, $reader, $deployment, $known, $input, $pulse ?? new NoPulse);
                $this->write($acting, $office, $reader, $known, $result, $spent, (int) ((hrtime(true) - $began) / 1_000_000));

                return $result;
            });
        } catch (OfficeIsClosed $closed) {
            return SkillResult::without(SkillResult::REFUSED, $closed->why);
        } finally {
            app()->setLocale($speaks);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: SkillResult, 1: Amounts|null}
     */
    private function asked(ActingFor $acting, WorkforceOffice $office, User $reader, ?WorkforceDeployment $deployment, Skill $skill, array $input, Pulse $pulse): array
    {
        $refused = $this->whyNot($acting, $office, $reader, $deployment, $skill, $input);

        if ($refused !== null) {
            return [$refused, null];
        }

        $most = $skill instanceof Ability ? $skill->atMost() : ($skill->definition()->cost === 'none' ? Amounts::nothing() : new Amounts);
        $purse = app(Purses::class)->open($acting, $most);

        try {
            $result = match (true) {
                ! $purse->allows($most) => SkillResult::without(SkillResult::REFUSED, 'budget'),
                ! $pulse->beat($skill->definition()->key) => SkillResult::without(SkillResult::FAILED, 'stopped'),
                default => $this->ceiling->within($this->mayUse($acting, $deployment, $skill), static fn (): SkillResult => $skill->run(new SkillCall($acting, $input, $pulse, $purse))),
            };

            return [$this->held($skill, $result), $purse->taken()];
        } catch (Throwable $broken) {
            // The fault goes to the errors of the platform. Whoever asked hears that it went wrong, and nothing of it.
            report($broken);

            return [SkillResult::without(SkillResult::FAILED, 'went_wrong'), $purse->taken()];
        } finally {
            $purse->close();
        }
    }

    /**
     * Everything that has to be so before anything is read, from the widest to the narrowest.
     *
     * @param  array<string, mixed>  $input
     */
    private function whyNot(ActingFor $acting, WorkforceOffice $office, User $reader, ?WorkforceDeployment $deployment, Skill $skill, array $input): ?SkillResult
    {
        $is = $skill->definition();
        $no = static fn (string $why, array $what = []): SkillResult => new SkillResult(SkillResult::REFUSED, $why, unknown: array_values($what));
        $off = $this->register->whyOff($skill);

        if ($off !== null) {
            return $no($off);
        }

        if (! $this->switch->worksFor($office)) {
            return $no('office_does_not_work');
        }

        if ($acting->isAnEmployee()) {
            $held = $deployment?->isAtWork() ? self::heldBy($deployment, $is->key) : false;

            if ($deployment === null || ! $deployment->isAtWork()) {
                return $no('employee_not_at_work');
            }

            if ($held === false) {
                return $no('not_among_its_skills');
            }

            if ($held !== $is->version && $is->effect !== 'none') {
                return $no('terms_name_an_older_skill');
            }
        }

        if (app(Holds::class)->on($acting) !== null) {
            return $no('held');
        }

        $verdict = app(Capabilities::class)->of($acting, $skill instanceof Ability ? $skill->act : self::ACTS[$is->effect], $is);

        if (! $verdict->allowed) {
            return $no($verdict->needsAnApproval() ? 'needs_approval' : (string) $verdict->why, $verdict->needsAnApproval() ? ['approval:'.$verdict->asks, 'why:'.$verdict->why] : []);
        }

        $lacks = array_filter($is->permissions, static fn (string $right): bool => ! OfficesInReach::holdsFor($reader, $right, $office));

        if ($lacks !== []) {
            return $no('not_permitted', array_map(static fn (string $right): string => 'right:'.$right, $lacks));
        }

        $beyond = array_diff($is->permissions, $this->mayUse($acting, $deployment, $skill));

        if ($beyond !== []) {
            return $no('beyond_its_terms', array_map(static fn (string $right): string => 'right:'.$right, $beyond));
        }

        return $this->whatIsWrongWith($is, $input, $office) ?? $this->whatIsMissing($skill, $office);
    }

    /** @param  array<string, mixed>  $input */
    private function whatIsWrongWith(SkillDefinition $is, array $input, WorkforceOffice $office): ?SkillResult
    {
        $problems = Schema::problems($is->input, $input);
        $takes = $is->input['properties'] ?? [];

        // Two ends of a span belong together: half of one would quietly become the usual days.
        if (isset($takes['from'], $takes['to'])) {
            isset($input['from']) === isset($input['to']) || $problems += [isset($input['from']) ? 'to' : 'from' => Schema::MISSING];
            $problems === [] && isset($input['from']) && $input['from'] > $input['to'] && $problems['to'] = 'before_the_beginning';
        }

        if (isset($input['company']) && ! in_array($input['company'], $office->companyIds(), true)) {
            $problems['company'] = 'not_of_this_office';
        }

        if ($problems === []) {
            return null;
        }

        $missing = array_keys($problems, Schema::MISSING, true);

        return new SkillResult(SkillResult::NEEDS_INPUT, $missing === [] ? 'input_does_not_fit' : 'say_first', unknown: array_map(static fn (string $field): string => 'input:'.$field, array_map(strval(...), $missing === [] ? array_keys($problems) : $missing)));
    }

    private function whatIsMissing(Skill $skill, WorkforceOffice $office): ?SkillResult
    {
        $standing = $skill->standing($office);

        return $standing->ready ? null : new SkillResult(SkillResult::REFUSED, $standing->why, unknown: array_map(static fn (string $one): string => 'missing:'.$one, $standing->missing));
    }

    /**
     * The rights a skill reads with: those it may ever need, those of them its version and its grants name, and the
     * ones they stand on. What the person does not hold is not given by it; the ceiling only takes away.
     *
     * @return list<string>
     */
    private function mayUse(ActingFor $acting, ?WorkforceDeployment $deployment, Skill $skill): array
    {
        $all = self::withWhatTheyStandOn($skill instanceof Ability ? $skill->mayUse() : $skill->definition()->permissions);

        if ($acting->ceiling === null) {
            return $all;
        }

        // The version in force now, not the one that was in force when the work began.
        $names = array_intersect($acting->ceiling, (array) ($deployment?->version?->terms['permissions'] ?? $acting->ceiling));

        return array_values(array_intersect($all, self::withWhatTheyStandOn([...$names, ...app(Grants::class)->besideTheCeiling($acting)])));
    }

    /**
     * @param  array<array-key, string>  $rights
     * @return list<string>
     */
    private static function withWhatTheyStandOn(array $rights): array
    {
        $on = Permissions::refinements();
        $all = [];

        foreach ($rights as $right) {
            for ($one = $right; $one !== null && ! isset($all[$one]); $one = $on[$one] ?? null) {
                $all[$one] = true;
            }
        }

        return array_keys($all);
    }

    /** The version of the skill its terms name, or false where they do not name it. */
    private static function heldBy(WorkforceDeployment $deployment, string $key): int|false
    {
        foreach ((array) ($deployment->version?->terms['skills'] ?? []) as $one) {
            if (($one['key'] ?? null) === $key) {
                return (int) ($one['version'] ?? 0);
            }
        }

        return false;
    }

    /** What comes back is held to what the skill said it gives, and rests on the rights that were asked for. */
    private function held(Skill $skill, SkillResult $result): SkillResult
    {
        $is = $skill->definition();
        $gave = [
            'figures' => array_map(static fn (Figure $one): array => $one->toArray(), $result->figures), 'tables' => $result->tables, 'made' => $result->made,
        ];

        if (Schema::problems(array_intersect_key($is->output, ['type' => 1]) + ['properties' => array_intersect_key($is->output['properties'] ?? [], $gave)], $gave) !== []) {
            report(new \LogicException("The skill {$is->key} gave what it does not name."));

            return new SkillResult(SkillResult::FAILED, 'output_does_not_fit', made: $result->made);
        }

        return new SkillResult(
            $result->state, $result->why, $result->figures, $result->tables, $result->findings, $result->sources, $result->coverage, $result->unknown,
            array_values(array_unique([...$is->permissions, ...$result->restsOn])), $result->made, $result->words,
        );
    }

    private function write(ActingFor $acting, WorkforceOffice $office, User $reader, Skill $skill, SkillResult $result, ?Amounts $spent, int $took): void
    {
        WorkforceSkillUse::query()->create([
            'office_id' => $office->id, 'skill_key' => $skill->definition()->key, 'version' => $skill->definition()->version, 'on_behalf_of' => $reader->id,
            'deployment_id' => $acting->deployment?->id, 'order_id' => $acting->order?->id, 'state' => $result->state, 'why' => $result->why === null ? null : mb_substr($result->why, 0, 64),
            'took_ms' => $took, 'sources' => array_count_values(array_column($result->sources, 'kind')), 'made' => $result->made, 'rests_on' => $result->restsOn, 'coverage' => $result->coverage,
            'cost' => $spent?->money, 'cost_currency' => $spent?->money === null ? null : $spent->currency, 'used_at' => now(),
        ]);
    }
}
