<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Grants;
use App\Domain\Workforce\Contracts\Holds;
use App\Domain\Workforce\Contracts\Pulse;
use App\Domain\Workforce\Contracts\Purse;
use App\Domain\Workforce\Contracts\PurseOfARun;
use App\Domain\Workforce\Contracts\Purses;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk as Contract;
use App\Domain\Workforce\Costs\AccountInView;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Governance\Acts;
use App\Domain\Workforce\Governance\FieldsLent;
use App\Domain\Workforce\Missing\NoPulse;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Skills\Ways\MakesAFile;
use App\Domain\Workforce\Skills\Ways\Way;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSkillUse;
use Closure;
use Illuminate\Support\Facades\DB;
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
            return $this->offices->as($acting, function (WorkforceOffice $office, User $reader, ActingFor $now) use ($known, $input, $pulse, $began): SkillResult {
                app()->setLocale(in_array($reader->locale, ['ar', 'en'], true) ? $reader->locale : 'ar');
                $deployment = $now->deployment === null ? null : WorkforceDeployment::query()->with('version')->find($now->deployment->id);
                // The person, the office and the employee as they are at this moment, for everything that is asked from here on.
                $acting = $now->readAnew($reader, $office, $deployment);
                $refused = $this->refused($acting, $office, $reader, $deployment, $known, $input);
                $asked = $refused === null ? self::sameWork($acting, $known, $input) : null;
                $use = function (array $before = [], ?SkillResult $already = null) use ($acting, $office, $reader, $deployment, $known, $input, $pulse, $began, $refused, $asked): SkillResult {
                    [$result, $spent] = ($told = $refused ?? $already) === null ? $this->asked($acting, $deployment, $known, $input, $pulse ?? new NoPulse, $before) : [$told, null];
                    $this->write($acting, $office, $reader, $known, $result, $spent, (int) ((hrtime(true) - $began) / 1_000_000), $asked);

                    return $result;
                };

                return $asked === null ? $use() : $this->once($asked, $acting, $office, $deployment, $known, $use);
            });
        } catch (OfficeIsClosed $closed) {
            return SkillResult::without(SkillResult::REFUSED, $closed->why);
        } finally {
            app()->setLocale($speaks);
        }
    }

    public function whyNot(ActingFor $acting, string $skill, array $input, array $restsOn = []): ?string
    {
        $known = $this->catalogue->get($skill);

        try {
            return $known === null ? 'skill_not_known' : $this->offices->as($acting, function (WorkforceOffice $office, User $reader, ActingFor $now) use ($known, $input, $restsOn): ?string {
                $deployment = $now->deployment === null ? null : WorkforceDeployment::query()->with('version')->find($now->deployment->id);
                $acting = $now->readAnew($reader, $office, $deployment);

                return $this->refused($acting, $office, $reader, $deployment, $known, $input)?->why ?? ($this->isStillTheirs($restsOn, $acting, $office, $deployment, $known) ? null : 'not_permitted');
            });
        } catch (OfficeIsClosed $closed) {
            return $closed->why;
        }
    }

    /** @param  list<string>  $restsOn  the rights something was made with */
    private function isStillTheirs(array $restsOn, ActingFor $acting, WorkforceOffice $office, ?WorkforceDeployment $deployment, Skill $skill): bool
    {
        $mayUse = $this->mayUse($acting, $deployment, $skill);

        return array_all($restsOn, static fn (string $right): bool => OfficesInReach::holdsFor($acting->user, explode('@', $right)[0], $office) && in_array(explode('@', $right)[0], $mayUse, true));
    }

    /**
     * What leaves something behind does so once for one piece of work: whoever goes on after an interruption and asks
     * with the same words is given what is there. Two who ask at the same moment wait for each other.
     *
     * @param  Closure(list<array{kind: string, id: int}>, SkillResult|null): SkillResult  $use
     */
    private function once(string $asked, ActingFor $acting, WorkforceOffice $office, ?WorkforceDeployment $deployment, Skill $skill, Closure $use): SkillResult
    {
        DB::select('select pg_advisory_lock(hashtextextended(?, 0))', [$asked]);

        try {
            $isAFile = $skill instanceof Ability && array_any($skill->ways, static fn (Way $way): bool => $way instanceof MakesAFile);
            $before = WorkforceSkillUse::query()->where(['order_id' => $acting->order?->id, 'asked' => $asked])
                ->when($isAFile, static fn ($uses) => $uses->whereJsonLength('made', '>', 0), static fn ($uses) => $uses->where('state', SkillResult::DONE))->orderByDesc('id')->first();

            // Made with a right that is gone since, it is no longer theirs to be given.
            if ($before !== null && ! $this->isStillTheirs($before->rests_on, $acting, $office, $deployment, $skill)) {
                $before = null;
            }

            // A file takes a while, so it is not made inside a transaction, and finds what it made of each set of books by itself.
            if ($isAFile) {
                return $use($before?->made ?? []);
            }

            if ($before !== null && ($before->coverage === null || $before->coverage['covered'] >= $before->coverage['of'])) {
                return $use([], self::madeBefore($before));
            }

            // The record and the line that remembers it come together or not at all. What is paid for is begun by its desk,
            // which starts nothing twice.
            return $skill->definition()->cost === 'none' ? DB::transaction(static fn (): SkillResult => $use()) : $use();
        } finally {
            DB::select('select pg_advisory_unlock(hashtextextended(?, 0))', [$asked]);
        }
    }

    /**
     * What tells one thing to be done from another, for a piece of work that leaves something behind. A plan that was
     * changed since is another piece of work, and so is another person.
     *
     * @param  array<string, mixed>  $input
     */
    private static function sameWork(ActingFor $acting, Skill $skill, array $input): ?string
    {
        if ($acting->order === null || $skill->definition()->effect === 'none') {
            return null;
        }

        $plan = WorkforceOrder::query()->whereKey($acting->order->id)->value('plan_version');

        return hash('sha256', (string) json_encode([(int) $acting->office->id, (int) $acting->order->id, $plan, (int) $acting->user->id, $skill->definition()->key, self::inOrder($input)]));
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return array<array-key, mixed>
     */
    private static function inOrder(array $input): array
    {
        array_is_list($input) || ksort($input);

        return array_map(static fn (mixed $one): mixed => is_array($one) ? self::inOrder($one) : $one, $input);
    }

    private static function madeBefore(WorkforceSkillUse $before): SkillResult
    {
        $said = Words::both('findings.made_before');
        $made = array_map(static fn (array $one): array => ['kind' => (string) $one['kind'], 'id' => (int) $one['id']], $before->made);

        return new SkillResult(
            SkillResult::DONE, findings: [['key' => 'made_before', 'words' => $said, 'severity' => 'informational', 'rests_on' => []]],
            sources: array_map(static fn (array $one): array => [...$one, 'title' => null, 'as_of' => null], $made), restsOn: $before->rests_on, made: $made,
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<array{kind: string, id: int}>  $before
     * @return array{0: SkillResult, 1: Amounts|null}
     */
    private function asked(ActingFor $acting, ?WorkforceDeployment $deployment, Skill $skill, array $input, Pulse $pulse, array $before): array
    {
        $most = $skill instanceof Ability ? $skill->atMost() : ($skill->definition()->cost === 'none' ? Amounts::nothing() : new Amounts);
        $purse = app(Purses::class)->open($acting, $most);

        try {
            $result = match (true) {
                ! $purse->allows($most) => SkillResult::without(SkillResult::REFUSED, 'budget'),
                ! $pulse->beat($skill->definition()->key) => SkillResult::without(SkillResult::FAILED, 'stopped'),
                default => $this->ceiling->within($this->mayUse($acting, $deployment, $skill), static fn (): SkillResult => Parts::apart(static fn (): SkillResult => $skill->run(new SkillCall($acting, $input, $pulse, $purse, $before)))),
            };

            return [$this->withItsLimit($this->ofWhatWasLent($this->held($skill, $result), $acting, $deployment, $skill), $purse, $most), $purse->taken()];
        } catch (AiGatewayException $refused) {
            $result = NoModelForIt::says($refused) ?? SkillResult::without(SkillResult::FAILED, 'went_wrong');
            $result->state === SkillResult::FAILED && report($refused);

            return [$this->withItsLimit($result, $purse, $most), $purse->taken()];
        } catch (Throwable $broken) {
            // The fault goes to the errors of the platform. Whoever asked hears that it went wrong, and nothing of it.
            report($broken);

            return [SkillResult::without(SkillResult::FAILED, 'went_wrong'), $purse->taken()];
        } finally {
            $purse->close();
        }
    }

    /** Others may have taken the room while it worked. Then the purse says until when, and else the limit that refused the one call stands. */
    private function withItsLimit(SkillResult $result, Purse $purse, Amounts $most): SkillResult
    {
        if ($result->why === 'budget' && $purse instanceof PurseOfARun) {
            $refused = $purse->why();
            $purse->allows($most) && $refused !== null && app(AccountInView::class)->refusedBy($refused);
        }

        return $result;
    }

    /**
     * One look at who they are and what was given to them, for all that is asked of it before a skill begins.
     *
     * @param  array<string, mixed>  $input
     */
    private function refused(ActingFor $acting, WorkforceOffice $office, User $reader, ?WorkforceDeployment $deployment, Skill $skill, array $input): ?SkillResult
    {
        return ReadOnce::during(fn (): ?SkillResult => $this->whatStandsAgainst($acting, $office, $reader, $deployment, $skill, $input));
    }

    /**
     * Everything that has to be so before anything is read, from the widest to the narrowest.
     *
     * @param  array<string, mixed>  $input
     */
    private function whatStandsAgainst(ActingFor $acting, WorkforceOffice $office, User $reader, ?WorkforceDeployment $deployment, Skill $skill, array $input): ?SkillResult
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

        $verdict = app(Capabilities::class)->of($acting, self::actOf($skill), $is);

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

        // Out of a file or a record nothing can be left out afterwards, so only what was lent whole counts there.
        $lent = array_filter(app(Grants::class)->fields($acting, self::actOf($skill)), static fn (?array $fields): bool => $fields === null || $skill->definition()->effect === 'none');

        $rights = array_values(array_intersect($all, self::withWhatTheyStandOn([...$names, ...array_keys($lent)])));

        return $deployment === null ? $rights : $deployment->allowed($rights);
    }

    /** What was read with a permission that was lent for some kinds of data alone is given without the others, and says so. */
    private function ofWhatWasLent(SkillResult $result, ActingFor $acting, ?WorkforceDeployment $deployment, Skill $skill): SkillResult
    {
        $lent = $acting->ceiling === null ? [] : array_filter($fields = app(Grants::class)->fields($acting, self::actOf($skill)), is_array(...));

        if ($lent === []) {
            return $result;
        }

        $whole = [...array_intersect($acting->ceiling, (array) ($deployment?->version?->terms['permissions'] ?? $acting->ceiling)), ...array_keys(array_filter($fields, is_null(...)))];
        $rests = array_diff(array_map(static fn (string $right): string => explode('@', $right)[0], $result->restsOn), self::withWhatTheyStandOn($whole));

        foreach ($lent as $permission => $may) {
            array_intersect($rests, self::withWhatTheyStandOn([$permission])) === [] || $result = FieldsLent::only($result, $may);
        }

        return $result;
    }

    /**
     * Some rights with those they mean nothing without.
     *
     * @param  list<string>  $rights
     * @return list<string>
     */
    public static function withWhatTheyStandOn(array $rights): array
    {
        for ($at = 0; $at < count($rights); $at++) {
            $rights = [...$rights, ...array_diff(Permissions::parentsOf($rights[$at]), $rights)];
        }

        return $rights;
    }

    /** The act of {@see Acts} that using a skill is. */
    public static function actOf(Skill $skill): string
    {
        return $skill instanceof Ability ? $skill->act : self::ACTS[$skill->definition()->effect];
    }

    /**
     * Every right whoever uses it has to hold: what it reads, and what the act takes that it ends in. A ceiling that has
     * the first and not the second lets it begin and has it refused at its last step.
     *
     * @return list<string>
     */
    public static function takes(Skill $skill): array
    {
        return array_values(array_unique(array_filter([...$skill->definition()->permissions, Acts::takes(self::actOf($skill))])));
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

    private function write(ActingFor $acting, WorkforceOffice $office, User $reader, Skill $skill, SkillResult $result, ?Amounts $spent, int $took, ?string $asked): void
    {
        WorkforceSkillUse::query()->create([
            'office_id' => $office->id, 'skill_key' => $skill->definition()->key, 'version' => $skill->definition()->version, 'on_behalf_of' => $reader->id,
            'deployment_id' => $acting->deployment?->id, 'order_id' => $acting->order?->id, 'state' => $result->state, 'why' => $result->why === null ? null : mb_substr($result->why, 0, 64),
            'took_ms' => $took, 'asked' => $asked, 'sources' => array_count_values(array_column($result->sources, 'kind')), 'made' => $result->made, 'rests_on' => $result->restsOn, 'coverage' => $result->coverage,
            'cost' => $spent?->money, 'cost_currency' => $spent?->money === null ? null : $spent->currency, 'used_at' => now(),
        ]);
    }
}
