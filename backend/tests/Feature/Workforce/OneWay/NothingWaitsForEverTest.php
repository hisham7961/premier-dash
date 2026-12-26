<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\OneWay;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WhatWaitsInAnOffice;
use Tests\TestCase;
use Throwable;

/**
 * Everything that can wait in an office, against everything that can happen meanwhile. After each of them what waited
 * is still answered with a yes and with a no, or it is over and stands nowhere as waiting, or it says what would end
 * its waiting and that ends it. The office is put back after each pair, so that no pair leans on the one before.
 *
 * Each event is walked with the kinds it touches, by {@see self::TOUCHES}. A kind no event names is walked with all
 * of them, and `EVERY_PAIR=1` walks each kind with each event; `ONLY` is a pattern for the events to walk.
 */
final class NothingWaitsForEverTest extends TestCase
{
    use RefreshDatabase;
    use WhatWaitsInAnOffice;

    /** Each state something waits in, by its table. */
    private const array WAITS = [
        'workforce_orders' => ['draft', 'planned', 'queued', 'waiting', 'in_review', 'needs_answer', 'needs_approval', 'blocked', 'paused', 'failed', 'requested', 'reopened', 'retry_scheduled'],
        'workforce_reviews' => ['waiting'], 'workforce_projects' => ['planning', 'proposed', 'running', 'stuck', 'to_decide'],
        'workforce_deployment_versions' => ['draft', 'testing', 'in_review'], 'workforce_deployments' => ['draft', 'testing', 'in_review', 'approved', 'suspended'],
        'workforce_trials' => ['asked', 'running'], 'workforce_grants' => ['asked'], 'workforce_budgets' => ['waiting'], 'workforce_materials' => ['draft', 'read'], 'workforce_exercises' => ['draft'],
        'workforce_curricula' => ['draft'], 'workforce_lessons' => ['draft', 'reviewed', 'proposed'], 'workforce_feedback' => ['open'], 'workforce_knowledge' => ['proposed'],
        'workforce_meetings' => ['asked', 'planned', 'open'], 'workforce_meeting_items' => ['open', 'proposed'], 'workforce_schedules' => ['proposed', 'on', 'stopped'], 'workforce_layouts' => ['draft'],
    ];

    /** The states nobody waits in, and those of a table that waits with something above. */
    private const array DOES_NOT_WAIT = [
        'workforce_orders' => ['running', 'stopping', 'completed', 'closed', 'cancelled'], 'workforce_reviews' => ['given', 'withdrawn'], 'workforce_projects' => ['completed', 'refused', 'cancelled'],
        'workforce_deployment_versions' => ['approved', 'refused', 'replaced'], 'workforce_deployments' => ['active', 'limited', 'retired'], 'workforce_trials' => ['ended', 'not_run'],
        'workforce_grants' => ['in_force', 'refused', 'withdrawn', 'taken_back'], 'workforce_budgets' => ['in_force', 'refused', 'withdrawn', 'replaced', 'ended'], 'workforce_materials' => ['approved', 'ended'],
        'workforce_exercises' => ['approved', 'ended'], 'workforce_curricula' => ['approved', 'ended'], 'workforce_lessons' => ['adopted', 'refused', 'ended'], 'workforce_feedback' => ['accepted', 'rejected'],
        'workforce_knowledge' => ['approved', 'refused', 'expired', 'replaced'], 'workforce_meetings' => ['ended', 'called_off', 'declined'],
        'workforce_meeting_items' => ['noted', 'answered', 'approved', 'refused', 'given', 'withdrawn'], 'workforce_schedules' => ['ended'], 'workforce_layouts' => ['current', 'past'],
        // A result waits with its look, a run and its steps with their work, a plan with its project.
        'workforce_deliverables' => ['made', 'in_review', 'passed', 'sent_back', 'refused', 'kept_back'], 'workforce_plans' => ['asks', 'proposed', 'accepted', 'replaced', 'refused'],
        'workforce_runs' => ['queued', 'running', 'stopping', 'ended'], 'workforce_run_steps' => ['waiting', 'running', 'done', 'kept', 'skipped', 'asks', 'refused', 'failed', 'stopped', 'unclear'],
        // What was found, and not what is asked.
        'workforce_checks' => ['passed', 'noted', 'failed', 'not_applicable'], 'workforce_measures' => ['verified', 'sampled', 'self', 'pending', 'unavailable'],
        'workforce_skill_uses' => ['done', 'nothing_found', 'needs_input', 'refused', 'failed'], 'workforce_trial_answers' => ['right', 'wrong', 'not_run'],
        // The office itself is what happens here, and what was heard is worked through by the clock alone.
        'workforce_offices' => ['off', 'on', 'paused', 'stopped'], 'workforce_heard' => ['waiting', 'given', 'joined', 'nothing'],
        // Of the center and of no office: it is answered by the center, whatever happens in an office.
        'workforce_public_knowledge' => ['proposed', 'approved', 'refused', 'withdrawn', 'replaced'],
    ];

    /** What stands behind each approval: the state in which it is asked for. */
    private const array BEHIND = [
        ApprovalOperation::WORKFORCE_BUDGET_RAISE => ['workforce_budgets', 'waiting'], ApprovalOperation::WORKFORCE_VERSION_APPROVE => ['workforce_deployment_versions', 'in_review'],
        ApprovalOperation::WORKFORCE_GRANT_GIVE => ['workforce_grants', 'asked'], ApprovalOperation::WORKFORCE_WORK_APPROVE => ['workforce_orders', 'needs_approval'],
        ApprovalOperation::WORKFORCE_PLAN_START => ['workforce_projects', 'proposed'], ApprovalOperation::WORKFORCE_LESSON_ADOPT => ['workforce_lessons', 'proposed'],
        ApprovalOperation::WORKFORCE_DELIVERABLE_ACCEPT => ['workforce_projects', 'to_decide'],
    ];

    /** The kinds each event is walked with. */
    private const array TOUCHES = [
        'nothing' => 'work not begun|work paused|work declined|work for money|project under way|project that asks|newcomer tried|employee put aside|newcomer read|money asked for|paper to read|exercise|curriculum|what was said of a result|meeting open|draft of the house',
        'work: another aim' => 'work for a yes|work to look at',
        'work: called off' => 'work for a yes|work for an answer|work after another|work to look at|look by a person|lesson',
        'work: handed on' => 'work for a yes|work asked back',
        'work: laid by' => 'work for a yes|work for an answer|work to look at',
        'staff: moved' => 'work for a yes|new terms read',
        'staff: hand over' => 'work to look at|act to give',
        'staff: paused' => 'work to look at|hour set',
        'staff: let go' => 'work to look at|new terms read|right asked for|hour set|act to give|something to remember|paper for a yes',
        'gives: closes the account' => 'work for a yes|work to look at|plan for a yes|meeting called',
        'decides: closes the account' => 'work of a person|work asked back|point to decide',
        'looks: closes the account' => 'look by sample|new terms read',
        'governs: closes the account' => 'right asked for|lesson',
        'held: office pause' => 'work for a yes|meeting called|look by a person',
        'held: office stop, and on again' => 'work to look at',
        'held: employee pause' => 'work to look at|hour set',
        'office: off, and on again' => 'new terms tried|trial',
        'center: off, and on again' => 'work to look at|hour set',
        'department: closed' => 'work for a yes|new terms read',
        'rule: forbids now' => 'work for a yes|project that asks',
        'skill: off' => 'work to look at|hour set',
        'model and research: off' => 'work for money',
        'money: given, and ended' => 'work for money',
        'project: called off' => 'plan for a yes|project under way',
        'time: forty days go by' => 'right asked for|something to remember|lesson|meeting called|hour proposed',
    ];

    /** After these each number of the tower is held against the list behind it as well. */
    private const array WITH_EVERY_LIST = ['work: laid by', 'gives: closes the account', 'time: forty days go by'];

    /** What says the same of whoever or whatever else, or the half of what is above: walked with `EVERY_PAIR=1` alone. */
    private const string WALKED_BY_HAND = '~^(work: opened again|staff: (named otherwise|promoted)|project: planned anew|\w+: (loses the rights|leaves the company|closes the account|is past the last day)|held: .*|office: paused.*|rule: (ended|wants a yes of everybody)|money: given)$~';

    /** What cannot be, or is nobody's to answer. */
    private const array LEFT_OUT = [
        '~^writes: .* / draft of the house$~' => 'a draft is the sheet of whoever drew it: nobody else sees it, and it keeps nobody from drawing their own',
    ];

    private const array ALL = ['gives', 'decides', 'governs', 'appoints', 'looks', 'writes', 'pays'];

    /** @var list<string> */
    private array $faults = [];

    private bool $happened = false;

    /** @var Closure(string): bool whether a kind is walked with what happens now */
    private Closure $walks;

    /** Who of the people went, by what they do. */
    private ?string $gone = null;

    #[Test]
    public function whatever_waits_ends_whatever_happens_meanwhile(): void
    {
        $this->oneOfEverythingWaits();
        // Everybody was told of these decisions, and is not told of each of them after each event once more.
        DB::table('approvals')->update(['requested_at' => now()->subDay()]);
        $now = now();
        $known = implode('|', self::TOUCHES);
        $walked = 0;

        foreach ($this->waits as $name => [$table, $id]) {
            self::assertContains($this->stateOf($table, $id), self::WAITS[$table], "{$name} does not wait to begin with");
        }

        $events = $this->whatHappens();
        $every = (bool) getenv('EVERY_PAIR');
        // What happens anew is walked with everything until it is said here what it touches.
        self::assertSame([], array_diff(array_keys(self::TOUCHES), array_keys($events)));
        $events = array_filter($events, static fn (string $one): bool => $every || isset(self::TOUCHES[$one]) || preg_match(self::WALKED_BY_HAND, $one) !== 1, ARRAY_FILTER_USE_KEY);

        foreach (array_filter($events, static fn (string $one): bool => preg_match('~'.(getenv('ONLY') ?: '.').'~', $one) === 1, ARRAY_FILTER_USE_KEY) as $what => $happens) {
            [$people, $this->gone, $this->happened] = [$this->people, null, $what !== 'nothing'];
            $this->walks = $walks = static fn (string $kind): bool => $every || preg_match('~^('.$known.')$~', $kind) !== 1 || preg_match('~^('.(self::TOUCHES[$what] ?? '.').')~', $kind) === 1;

            $this->andBack('happens', $what, function () use ($what, $happens, $walks, $every, &$walked): void {
                // The exercises of a trial are long, and only what is walked with it needs them.
                $every || $walks('trial') || DB::table('jobs')->delete();
                $happens();
                $this->theClockComesBy();
                $this->thePagesAgree($what, $every || in_array($what, self::WITH_EVERY_LIST, true));
                $this->theRecordsAgree($what);

                foreach (array_filter($this->waits, $walks, ARRAY_FILTER_USE_KEY) as $kind => [$table, $id]) {
                    $before = $this->stateOf($table, $id);
                    $walked++;
                    $isLeftOut = array_filter(array_keys(self::LEFT_OUT), static fn (string $one): bool => preg_match($one, "{$what} / {$kind}") === 1) !== [];

                    foreach (! $isLeftOut && in_array($before, self::WAITS[$table], true) ? [true, false] : [] as $yes) {
                        $when = "{$what} / {$kind} / ".($yes ? 'yes' : 'no');
                        $this->andBack('answered', $when, fn () => $this->isAnswered($when, $table, $id, $yes, $before));
                    }
                }
            });

            $this->travelTo($now);
            $this->people = $people;
        }

        self::assertSame([], $this->faults, implode("\n", $this->faults));
        self::assertGreaterThan(0, $walked);
    }

    /** A state that comes with a new table or a new step has to be said to wait or not, and what an approval is for as well. */
    #[Test]
    public function every_state_of_the_workforce_is_known_to_wait_or_not(): void
    {
        $states = [];

        foreach (DB::select("select conrelid::regclass::text as of, pg_get_constraintdef(oid) as says from pg_constraint where contype = 'c' and conrelid::regclass::text like 'workforce\\_%'") as $one) {
            if (preg_match('/^CHECK \(\(\((state|stage)\)::text = ANY/', $one->says) === 1 && preg_match_all("/'([a-z_]+)'::/", $one->says, $found) > 0) {
                $states[$one->of] = $found[1];
            }
        }

        self::assertGreaterThan(20, count($states));

        foreach ($states as $table => $all) {
            self::assertEqualsCanonicalizing($all, [...self::WAITS[$table] ?? [], ...self::DOES_NOT_WAIT[$table] ?? []], $table);
        }

        self::assertEqualsCanonicalizing(ApprovalOperation::OF_THE_WORKFORCE, array_keys(self::BEHIND));
    }

    private function andBack(string $name, string $when, Closure $do): void
    {
        DB::statement("savepoint {$name}");
        $followed = $this->followed;

        try {
            $do();
        } catch (Throwable $broke) {
            // One page that breaks is one fault, and the others are walked all the same.
            $this->faults[] = $when.' broke: '.mb_substr($broke->getMessage(), 0, 600).' at '.basename($broke->getFile()).':'.$broke->getLine();
        } finally {
            DB::statement("rollback to savepoint {$name}");
            Cache::flush();
            $this->followed = $followed;
        }
    }

    private function stateOf(string $table, int $id): string
    {
        $row = DB::table($table)->find($id);

        return $row === null ? 'gone' : (string) ($row->stage ?? $row->state);
    }

    private function isAnswered(string $when, string $table, int $id, bool $yes, string $before): void
    {
        $why = $this->say($table, $id, $yes);

        // What a refusal names has an end, and once that came the same answer goes through.
        for ($more = 0; $more < 3 && $yes && $why !== null && $this->ends($why, $id); $more++) {
            $why = in_array($this->stateOf($table, $id), self::WAITS[$table], true) ? $this->say($table, $id, true) : null;
        }

        // What had to be done by a day that is over is taken back and given anew, and the refusal says so.
        str_contains((string) $why, '"due_is_over"') && $why = $this->say($table, $id, false);

        $why === null && $this->stateOf($table, $id) === $before && ! $this->waitsForItsHour($table, $id, $yes) && $why = 'nothing moved';
        $why === null ? $this->theRecordsAgree($when) : $this->faults[] = "{$when} ({$before}): {$why}";
    }

    /** The approvals, the tower with the list behind each of its numbers and the picture say what the records say. */
    private function thePagesAgree(string $when, bool $everyList): void
    {
        $this->theyAgree($when, $everyList, $this->owner);
        $pending = DB::table('approvals')->where('status', 'pending')->whereIn('operation', ApprovalOperation::OF_THE_WORKFORCE)->pluck('id')->all();
        self::assertEqualsCanonicalizing($pending, array_column($this->does($this->owner, 'GET', 'approvals?status=pending&of=workforce&per_page=100'), 'id'), $when);
        self::assertSame([], array_diff(array_column($this->does($this->owner, 'GET', 'approvals?for=me&per_page=100'), 'id'), $pending), $when);
    }

    /** What the records say of each other: nobody is asked for what is over, and what waits for a word has somebody who is asked. */
    private function theRecordsAgree(string $when): void
    {
        $say = function (string $what, iterable $rows) use ($when): void {
            foreach ($rows as $one) {
                $this->faults[] = "{$when}: {$what} ".json_encode($one);
            }
        };
        $pending = DB::table('approvals')->where('status', 'pending')->whereIn('operation', ApprovalOperation::OF_THE_WORKFORCE)->get(['operation', 'subject_id']);

        foreach (self::BEHIND as $operation => [$table, $state]) {
            $asked = $pending->where('operation', $operation)->pluck('subject_id')->map(intval(...))->all();
            $waiting = DB::table($table)->where($table === 'workforce_orders' ? 'stage' : 'state', $state)->pluck('id')->all();
            // Laid by, work keeps what it waits for.
            $keeps = $table === 'workforce_orders' ? DB::table($table)->where('awaits', 'approval')->whereNotIn('stage', ['completed', 'closed', 'cancelled'])->pluck('id')->all() : [];
            $say('is asked for and does not wait: '.$operation, array_diff($asked, $waiting, $keeps));
            // Whoever may start a plan or accept what came of it needs nobody for it.
            $table === 'workforce_projects' || $say('waits, and nobody is asked: '.$operation, array_diff($waiting, $asked));
        }

        $say('a look at what is over', DB::select("select r.id, d.state, o.stage from workforce_reviews r join workforce_deliverables d on d.id = r.deliverable_id join workforce_orders o on o.id = r.order_id
            where r.state = 'waiting' and r.kind = 'due' and (d.state <> 'in_review' or o.stage in ('completed', 'closed', 'cancelled'))"));
        $say('to be looked at, and by nobody', DB::select("select o.id from workforce_orders o where o.stage = 'in_review' and not exists (select 1 from workforce_reviews r where r.order_id = o.id and r.state = 'waiting')"));

        foreach (['workforce_grants' => ['asked', 'in_force'], 'workforce_deployment_versions' => ['testing', 'in_review'], 'workforce_runs' => ['queued', 'running', 'stopping'], 'workforce_trials' => ['asked', 'running']] as $table => $open) {
            $say('still open for an employee who was let go: '.$table, DB::table($table.' as one')->join('workforce_deployments as whose', 'whose.id', '=', 'one.deployment_id')->where('whose.state', 'retired')->whereIn('one.state', $open)->pluck('one.id'));
        }
    }

    /** What a refusal names is brought to its end by the owner, the way the pages offer it. */
    private function ends(string $why, int $id): bool
    {
        $says = static fn (string ...$one): bool => preg_match('/"('.implode('|', $one).')"/', $why) === 1;
        $hold = DB::table('workforce_holds')->whereNull('lifted_at')->where('scope', '<>', 'employee')->value('id');
        $aside = array_diff(DB::table('workforce_deployments')->where('state', 'suspended')->pluck('id')->all(), [$this->waits['employee put aside'][1]]);

        $rests = $says('it_is_held', 'employee_not_at_work', 'the_employee_is_not_at_work', 'nobody_joins_the_parts', 'person_is_not_here', 'nobody_answers_for_it', 'responsible_person_not_found');

        match (true) {
            $says('the_asker_is_not_there_any_more') => $this->does('decides', 'POST', "projects/{$id}/plans", ['request' => 'Monthly review of finance', 'known' => ['without' => ['cash', 'owed']], 'seen' => $this->does('decides', 'GET', 'projects/'.$id)['seen'], 'because' => 'So']),
            ($says('the_office_rests') || $rests) && $hold !== null => $this->does($this->owner, 'POST', "emergency/{$hold}/lift", ['why' => 'So']),
            $says('the_office_rests') => $this->does($this->owner, 'PUT', 'state', ['state' => 'on', 'reason' => 'So']),
            $rests && $this->namesOthers() => null,
            $rests && $aside !== [] => array_map($this->isBack(...), $aside),
            $this->gone !== null && $says('the_person_behind_it_is_gone', 'the_person_who_has_it_is_gone') => $this->does($this->owner, 'POST', 'people/'.$this->person($this->gone).'/hand-over', $this->handsOver()),
            default => $why = null,
        };
        $why === null || $this->theClockComesBy();

        return $why !== null;
    }

    private function person(string $does): int
    {
        return (int) DB::table('workforce_people')->where('user_id', $this->who($does)->id)->value('id');
    }

    /** @return array<string, mixed> */
    private function handsOver(): array
    {
        [$one, $other] = $this->stillHere();

        return ['to' => 'u'.$one, 'answers' => $one, 'reviews' => 'u'.$other, 'done' => 'So'];
    }

    /** @return list<int> */
    private function stillHere(): array
    {
        return array_values(array_map(fn (string $one): int => (int) $this->who($one)->id, array_diff(['decides', 'looks', 'governs'], [$this->gone])));
    }

    private function isBack(int $employee): void
    {
        $this->does($this->owner, 'POST', "deployments/{$employee}/moves", ['to' => 'limited', 'reason' => 'So', 'lock_version' => $this->does($this->owner, 'GET', 'deployments/'.$employee)['lock_version']]);
    }

    /** Whoever went is named with no employee any more; whether they were with any. */
    private function namesOthers(): bool
    {
        $changed = false;

        foreach ($this->gone === null ? [] : DB::table('workforce_deployments')->where('office_id', $this->here()->id)->whereNot('state', 'retired')->get() as $one) {
            if (! in_array($this->who($this->gone)->id, [$one->manager_user_id, $one->responsible_user_id, $one->reviewer_user_id], true)) {
                continue;
            }

            $this->does($this->owner, 'PUT', "deployments/{$one->id}/place", [
                'manager_user_id' => $this->who('governs')->id, 'responsible_user_id' => $this->who('governs')->id, 'reviewer_user_id' => $this->who($this->gone === 'looks' ? 'decides' : 'looks')->id, 'reason' => 'So', 'lock_version' => $one->lock_version,
            ]);
            $changed = true;
        }

        return $changed;
    }

    /**
     * Said by whoever may, asked one after another as they would open the page.
     *
     * @param  list<string>  $first
     * @param  Closure(array<string, mixed>): array<string, mixed>  $with  by what the page showed them
     * @return string|null why nobody can
     */
    private function asOneOf(array $first, string $how, string $page, string $where, Closure $with): ?string
    {
        $said = [];

        foreach ([...array_unique([...$first, ...self::ALL]), $this->owner] as $who) {
            $read = $page === '' ? null : $this->asks($who, 'GET', $page);

            if ($read !== null && $read->status() !== 200) {
                continue;
            }

            $answer = $this->asks($who, $how, $where, $with($read?->json('data') ?? []));

            if ($answer->status() < 300) {
                return null;
            }

            $said[] = json_encode($answer->json('problems') ?? $answer->json('errors') ?? $answer->json('message'));
        }

        return "{$how} {$where}: ".implode(' | ', array_unique($said));
    }

    /** @param  list<string>  $first */
    private function acts(array $first, string $page, string $act, array $with = [], string $how = 'POST'): ?string
    {
        return $this->asOneOf($first, $how, $page, "{$page}/{$act}", static fn (array $read): array => $with + ['lock_version' => $read['lock_version'] ?? null, 'seen' => $read['seen'] ?? null, 'confirm' => true, 'reason' => 'So', 'note' => 'So', 'why' => 'So']);
    }

    /** Its yes or its no, as the page of it takes them. */
    private function say(string $table, int $id, bool $yes): ?string
    {
        $state = $this->stateOf($table, $id);
        $part = substr($table, 10);

        return match ($table) {
            'workforce_orders' => $this->saysToWork($id, $state, $yes),
            'workforce_projects' => $this->saysToAProject($id, $state, $yes),
            'workforce_deployments', 'workforce_deployment_versions' => $this->saysToTerms($table, $id, $state, $yes),
            'workforce_grants', 'workforce_budgets' => $this->isDecided($table, $id, $yes),
            'workforce_lessons' => $this->isDecided($table, $id, $yes),
            'workforce_reviews' => $this->isLookedAt($id, $yes),
            'workforce_trials' => $yes ? $this->theHouseWorks() : null,
            'workforce_materials', 'workforce_exercises', 'workforce_curricula' => $this->acts($state === 'draft' && $part === 'materials' ? ['writes'] : ['governs'], "academy/{$part}/{$id}", 'act', ['act' => $yes ? ($state === 'draft' && $part === 'materials' ? 'read' : 'approve') : 'end', 'from' => '2026-06-08']),
            'workforce_feedback' => $this->acts(['writes'], 'academy/feedback/'.$id, 'review', ['accepts' => $yes, 'becomes' => 'nothing']),
            'workforce_knowledge' => $this->asOneOf(['appoints'], 'POST', '', "knowledge/{$id}/decision", static fn (): array => ['agrees' => $yes, 'note' => 'So']),
            'workforce_meetings' => $this->acts(['gives', 'decides'], 'meetings/'.$id, $state === 'open' ? 'end' : ($yes ? ($state === 'asked' ? 'agree' : 'open') : 'call-off')),
            'workforce_meeting_items' => $this->saysToAPoint($id, $yes),
            'workforce_schedules' => $yes && $state === 'on' ? null : $this->acts(['gives', 'decides'], 'schedules/'.$id, $yes ? ['proposed' => 'turn-on', 'stopped' => 'go-on'][$state] : 'end'),
            'workforce_layouts' => $yes ? $this->acts(['writes'], 'layout/draft', 'publish') : $this->asOneOf(['writes'], 'DELETE', 'layout/draft', 'layout/draft', static fn (array $read): array => ['seen' => $read['seen'] ?? null, 'lock_version' => $read['lock_version'] ?? null]),
        };
    }

    private function saysToWork(int $id, string $state, bool $yes): ?string
    {
        $order = DB::table('workforce_orders')->find($id);

        return match (true) {
            $state === 'needs_approval' => $this->isDecided('workforce_orders', $id, $yes),
            // Laid by, it takes the word it waits for, and goes on once it may.
            $state === 'paused' && $order->awaits === 'approval' => $this->isDecided('workforce_orders', $id, $yes) ?? ($yes ? $this->acts(['gives'], 'orders/'.$id, 'go-on') : null),
            $state === 'in_review' => $this->isLookedAt((int) DB::table('workforce_reviews')->where('order_id', $id)->where('state', 'waiting')->orderByDesc('id')->value('id'), $yes),
            ! $yes => $this->acts(['gives'], 'orders/'.$id, 'cancel'),
            $order->awaits === 'answer' => $this->acts(['gives', 'decides'], 'orders/'.$id, 'answer', ['answer' => 'The picture of the finances for May 2026']) ?? ($state === 'paused' ? $this->acts(['gives'], 'orders/'.$id, 'go-on') : null),
            $state === 'queued' && $order->deployment_id === null => $this->acts(['decides'], 'orders/'.$id, 'start'),
            in_array($state, ['queued', 'waiting', 'retry_scheduled'], true) => $order->stage_reason === null && $state !== 'queued' ? 'it does not say what it waits for' : null,
            $order->stage_reason === 'they_declined' => $this->acts(['gives'], 'orders/'.$id, 'reassign', ['to' => 'd'.$this->staff['also'], 'done' => 'Nothing']),
            default => $this->acts(['gives'], 'orders/'.$id, 'go-on'),
        };
    }

    /** What stands for its hour or for its turn stays where it is until that came. */
    private function waitsForItsHour(string $table, int $id, bool $yes): bool
    {
        $row = DB::table($table)->find($id);

        return match ($table) {
            'workforce_orders' => $yes && in_array($row->stage, ['queued', 'waiting', 'retry_scheduled'], true),
            'workforce_schedules' => $yes && $row->state === 'on',
            // A project that is under way goes on; one that asks something says what, and may be called off.
            'workforce_projects' => $yes && ($row->state === 'running' || $this->saysWhatItAsks($id)),
            'workforce_trials' => true,
            default => false,
        };
    }

    private function saysWhatItAsks(int $project): bool
    {
        $proposed = $this->does($this->owner, 'GET', 'projects/'.$project)['proposed'] ?? [];

        // What is asked, or why it cannot begin, with whoever would have to change it.
        return ($proposed['state'] ?? null) === 'asks' && array_filter([$proposed['question'] ?? [], $proposed['problems'] ?? [], $proposed['missing'] ?? []]) !== [];
    }

    private function isDecided(string $table, int $id, bool $yes): ?string
    {
        $operations = array_keys(array_filter(self::BEHIND, static fn (array $one): bool => $one[0] === $table));
        $one = DB::table('approvals')->where('status', 'pending')->whereIn('operation', $operations)->where('subject_id', $id)->value('id');

        return $one === null ? 'nobody is asked' : $this->asOneOf(['governs', 'appoints', 'decides'], 'POST', 'approvals/'.$one, "approvals/{$one}/".($yes ? 'approve' : 'refuse'), static fn (array $read): array => ['digest' => $read['digest'], 'note' => 'So']);
    }

    private function isLookedAt(int $review, bool $yes): ?string
    {
        return $this->asOneOf(['looks', 'decides'], 'POST', 'quality/reviews/'.$review, "quality/reviews/{$review}/give", static fn (array $read): array => [
            'verdict' => $yes ? 'accepted' : ($read['kind']['code'] === 'due' ? 'refused' : 'returned'), 'seen' => $read['lock_version'], 'digest' => $read['digest'],
            'findings' => $yes ? [] : [['issue' => 'wrong_figure', 'severity' => 'material', 'said' => 'No']],
        ]);
    }

    private function saysToAProject(int $id, string $state, bool $yes): ?string
    {
        if ($state === 'proposed') {
            return DB::table('approvals')->where('status', 'pending')->where('operation', ApprovalOperation::WORKFORCE_PLAN_START)->where('subject_id', $id)->exists() ? $this->isDecided('workforce_projects', $id, $yes)
                : $this->asOneOf(['decides'], 'POST', 'projects/'.$id, "projects/{$id}/".($yes ? 'accept' : 'refuse'), static fn (array $read): array => ['seen' => $read['seen'], 'number' => $read['proposed']['number'] ?? null, 'why' => 'So']);
        }

        if (! $yes || $state === 'planning') {
            return $this->acts(['gives', 'decides'], 'projects/'.$id, $yes ? 'plans' : 'cancel', $yes ? ['request' => 'Prepare a contract with a supplier for paper'] : []);
        }

        // One look after another. That it comes to its end is seen once, where nothing happened to it.
        for ($i = 0; $i < (! $this->happened ? 5 : 1) && $this->stateOf('workforce_projects', $id) !== 'completed'; $i++) {
            $asked = DB::table('workforce_orders')->where('project_id', $id)->where('stage', 'needs_approval')->pluck('id')->map(fn (int $one): ?string => $this->isDecided('workforce_orders', $one, true));
            $this->theClockComesBy();
            $looks = DB::table('workforce_reviews as r')->join('workforce_orders as o', 'o.id', '=', 'r.order_id')->where('o.project_id', $id)->where('r.state', 'waiting')->where('r.kind', 'due')->pluck('r.id')->map(fn (int $one): ?string => $this->isLookedAt($one, true));
            $this->theClockComesBy();

            if (($no = $asked->concat($looks)->filter()->first()) !== null) {
                return $no;
            }
        }

        $project = DB::table('workforce_projects')->find($id);

        return match ($project->state) {
            'completed', 'running' => null,
            'to_decide' => $this->acts(['decides'], 'projects/'.$id, 'decide', ['yes' => true]),
            default => "it is {$project->state}: ".json_encode([$project->why, ...DB::table('workforce_orders')->where('project_id', $id)->whereIn('stage', ['blocked', 'failed', 'paused'])->pluck('stage_reason')->all()]),
        };
    }

    private function saysToTerms(string $table, int $id, string $state, bool $yes): ?string
    {
        $isEmployee = $table === 'workforce_deployments';
        [$page, $employee] = $isEmployee ? ['deployments/'.$id, $id] : ['versions/'.$id, (int) DB::table($table)->where('id', $id)->value('deployment_id')];
        $version = $isEmployee ? (int) DB::table('workforce_deployment_versions')->where('deployment_id', $id)->max('id') : $id;

        if ($state === 'in_review') {
            return $this->isDecided('workforce_deployment_versions', $version, $yes);
        }

        if ($yes && $state === 'testing') {
            DB::table('workforce_trials')->where('version_id', $version)->whereNot('state', 'not_run')->exists() || $this->asOneOf(['writes', 'governs'], 'POST', '', "academy/employees/{$employee}/trials", static fn (): array => ['version_id' => $version]);
            $this->theHouseWorks();
        }

        return $this->acts($state === 'testing' || $state === 'draft' ? ['writes', 'governs'] : ['appoints', 'governs'], $page, 'moves', [
            'to' => $yes ? (['draft' => 'testing', 'testing' => 'in_review'][$state] ?? 'limited') : ($isEmployee ? 'retired' : 'refused'),
        ]);
    }

    private function saysToAPoint(int $id, bool $yes): ?string
    {
        $item = DB::table('workforce_meeting_items')->find($id);
        $act = $item->kind === 'action' ? ($yes ? 'give' : 'take-back') : 'decide';

        return $this->asOneOf(['decides', 'gives'], 'POST', 'meetings/'.$item->meeting_id, "meetings/{$item->meeting_id}/items/{$id}/{$act}", static function (array $read) use ($id, $yes): array {
            $points = [...$read['minutes']['decisions'], ...$read['minutes']['actions']];

            return ['yes' => $yes, 'note' => 'So', 'seen' => array_column($points, 'seen', 'id')[$id] ?? 0];
        });
    }

    /** Everything that can happen while they wait, by the addresses the pages call. @return array<string, Closure> */
    private function whatHappens(): array
    {
        return ['nothing' => static fn () => null] + $this->happensToWork() + $this->happensToStaff() + $this->happensToPeople() + $this->happensToTheOffice() + $this->happensToWhatItRestsOn();
    }

    /** @param  iterable<int|string, int>  $each  what it is done to: an event that reaches none of them is none */
    private function toEach(iterable $each, Closure $do): void
    {
        $said = [];

        foreach ($each as $id) {
            $answer = $do($id);
            $said[] = $answer->status() < 300 ? true : (string) $answer->getContent();
        }

        self::assertContains(true, $said, (string) json_encode($said));
    }

    /** @return array<string, Closure> */
    private function happensToWork(): array
    {
        // Done to what is walked with it alone: whatever goes on by it is worked through by the clock.
        $does = fn (string $act, array $with = []): Closure => fn () => $this->toEach(
            array_column(array_filter($this->waits, fn (array $one, string $name): bool => $one[0] === 'workforce_orders' && ($this->walks)($name), ARRAY_FILTER_USE_BOTH), 1),
            fn (int $id) => $this->asks('gives', 'POST', "orders/{$id}/{$act}", $with + ['why' => 'So', 'seen' => $this->does('gives', 'GET', 'orders/'.$id)['seen']]),
        );

        return [
            'work: another aim' => $does('redirect', ['purpose' => 'To know what was lost']),
            'work: called off' => $does('cancel'),
            'work: handed on' => $does('reassign', ['to' => 'd'.$this->staff['also'], 'done' => 'A look']),
            'work: opened again' => fn () => $this->act($this->done, 'reopen', ['why' => 'More']),
            'work: laid by' => $does('pause'),
        ];
    }

    /** @return array<string, Closure> */
    private function happensToStaff(): array
    {
        $everybody = DB::table('workforce_deployments')->where('office_id', $this->here()->id)->whereNot('state', 'retired')->where('id', '<>', $this->staff['also'])->orderBy('id')->pluck('id')->all();
        $all = $this->userWith([...self::reads(), P::WORKFORCE_STAFF, P::WORKFORCE_APPOINT, P::WORKFORCE_GOVERN], [$this->books['ours']->id]);
        $does = fn (string|User $who, string $how, string $act, Closure $with): Closure => fn () => $this->toEach(
            $everybody,
            fn (int $id) => $this->asks($who, $how, 'deployments/'.$id.$act, $with($id) + ['reason' => 'So', 'lock_version' => $this->does('governs', 'GET', 'deployments/'.$id)['lock_version']]),
        );
        $also = 'd'.$this->staff['also'];
        $promoted = $does($all, 'POST', '/promotion', static fn (): array => ['title_en' => 'Senior', 'title_ar' => 'أول', 'level' => 3]);
        $named = $does($all, 'PUT', '', static fn (int $id): array => ['name_en' => 'Name '.strtr((string) $id, '0123456789', 'ABCDEFGHIJ'), 'name_ar' => 'اسم '.['ا', 'ب', 'ت', 'ث', 'ج', 'ح', 'خ', 'د', 'ر', 'س'][$id % 10]]);

        return [
            'staff: moved' => $does($all, 'PUT', '/place', fn (): array => ['department_id' => $this->department('commerce'), 'manager_user_id' => $this->who('gives')->id, 'reviewer_user_id' => $this->who('decides')->id, 'responsible_user_id' => $this->who('looks')->id]),
            'staff: named otherwise' => $named,
            // Those of this world share a name, and nobody is promoted under a name that is taken.
            'staff: promoted' => function () use ($named, $promoted): void {
                $named();
                $promoted();
            },
            'staff: hand over' => $does($this->owner, 'POST', '/hand-over', fn (): array => ['to' => $also, 'done' => 'A look', 'reviews' => 'u'.$this->who('decides')->id]),
            'staff: paused' => $does('governs', 'POST', '/moves', static fn (): array => ['to' => 'suspended']),
            'staff: let go' => $does('governs', 'POST', '/moves', fn (): array => ['to' => 'retired', 'successor_deployment_id' => $this->staff['also']]),
        ];
    }

    /** @return array<string, Closure> */
    private function happensToPeople(): array
    {
        $account = fn (string $does, array $with): Closure => function () use ($does, $with): void {
            $this->gone = $does;
            $this->nothingIsRemembered();
            $answer = $this->callAs($this->owner, 'PATCH', '/api/v1/admin/users/'.$this->who($does)->id, $with);
            self::assertLessThan(300, $answer->status(), (string) $answer->getContent());
            $this->people['ours'][$does] = User::query()->withoutGlobalScopes()->findOrFail($this->who($does)->id);
            // Within the hour whoever has nobody to answer for them is put to rest.
            $this->artisan('premier:workforce-staff')->assertSuccessful();
        };
        $all = [];

        foreach (self::ALL as $does) {
            $all["{$does}: loses the rights"] = $account($does, ['permission_overrides' => array_map(static fn (string $one): array => ['key' => $one, 'granted' => false], self::DOES[$does][1])]);
            $all["{$does}: leaves the company"] = $account($does, ['company_ids' => []]);
            $all["{$does}: closes the account"] = $account($does, ['is_active' => false]);
        }

        foreach (['gives', 'looks', 'decides'] as $does) {
            // Nobody leaves with work on their name: it is handed over first.
            $all["{$does}: is past the last day"] = function () use ($does): void {
                $at = 'people/'.$this->person($does);
                $this->gone = $does;
                $this->does($this->owner, 'POST', $at.'/hand-over', $this->handsOver());
                // Nobody reviews what they did themselves, nor whom they manage: that goes to the owner.
                $this->does($this->owner, 'POST', $at.'/hand-over', ['reviews' => 'u'.$this->owner->id] + $this->handsOver());
                $this->does($this->owner, 'POST', $at.'/leave', ['lock_version' => $this->does($this->owner, 'GET', $at)['lock_version'], 'successor_user_id' => $does === 'looks' ? $this->owner->id : $this->who('governs')->id]);
                $this->travel(2)->days();
            };
        }

        return $all;
    }

    /** @return array<string, Closure> */
    private function happensToTheOffice(): array
    {
        $holds = function (string $scope, ?int $target, string $kind, bool $isLifted): void {
            $told = $this->does($this->owner, 'GET', 'emergency/foreseen?scope='.$scope.($target === null ? '' : '&target='.$target));
            $hold = $this->does($this->owner, 'POST', 'emergency', ['scope' => $scope, 'target' => $target, 'kind' => $kind, 'why' => 'So', 'confirmed' => array_map(static fn (array|string $one): string => $one['key'] ?? $one, $told['warnings'])])['id'];

            if ($isLifted) {
                $this->theClockComesBy();
                $this->theRecordsAgree("while held: {$scope} {$kind}");
                $this->does($this->owner, 'POST', "emergency/{$hold}/lift", ['why' => 'So']);
            }
        };
        $all = [];

        foreach (['office pause' => null, 'office stop' => null, 'department pause' => $this->department('finance'), 'employee pause' => $this->staff['works'], 'schedule pause' => $this->waits['hour set'][1], 'run pause' => $this->waits['work to look at'][1]] as $what => $target) {
            [$scope, $kind] = explode(' ', $what);
            $all["held: {$what}"] = static fn () => $holds($scope, $target, $kind, false);
            // Only an employee who passed all of the tests comes back without limits, by the page of the employee.
            $scope === 'employee' || $all["held: {$what}, and on again"] = static fn () => $holds($scope, $target, $kind, true);
        }

        $turns = fn (string ...$states): Closure => function () use ($states): void {
            foreach ($states as $state) {
                $this->does($this->owner, 'PUT', 'state', ['state' => $state, 'reason' => 'So']);
                $state === 'on' || $this->theClockComesBy();
            }
        };

        return $all + [
            'office: paused' => $turns('paused'),
            'office: paused, and on again' => $turns('paused', 'on'),
            'office: off, and on again' => $turns('off', 'on'),
            'center: off, and on again' => function (): void {
                foreach ([false, true] as $on) {
                    $this->nothingIsRemembered();
                    $this->callAs($this->owner, 'PUT', '/api/v1/workforce/center/switch', ['on' => $on, 'reason' => 'So'])->assertOk();
                    $on || $this->theClockComesBy();
                }
            },
            'department: closed' => fn () => $this->toEach([$this->department('finance'), $this->department('operations')], fn (int $id) => $this->asks($this->owner, 'POST', "departments/{$id}/close", [
                'lock_version' => DB::table('workforce_departments')->where('id', $id)->value('lock_version'), 'to_department_id' => $this->department('commerce'),
            ])),
        ];
    }

    /** @return array<string, Closure> */
    private function happensToWhatItRestsOn(): array
    {
        $rule = fn (string $says): Closure => fn () => $this->does('governs', 'POST', 'governance/policies', ['act' => 'read_figures', 'rule' => $says, 'because' => 'So']);
        $projects = fn (string $act, array $with): Closure => fn () => $this->toEach(
            array_column(array_filter($this->waits, static fn (array $one): bool => $one[0] === 'workforce_projects'), 1),
            fn (int $id) => $this->asks('decides', 'POST', "projects/{$id}/{$act}", $with + ['seen' => $this->does('decides', 'GET', 'projects/'.$id)['seen']]),
        );
        $isGiven = function (bool $andEnds): void {
            self::assertNull($this->isDecided('workforce_budgets', $id = $this->waits['money asked for'][1], true));

            if ($andEnds) {
                $this->theClockComesBy();
                $this->does('pays', 'POST', "costs/budgets/{$id}/end", ['why' => 'So']);
            }
        };

        return [
            'rule: ended' => fn () => $this->does('governs', 'POST', 'governance/policies/'.DB::table('workforce_policies')->value('id').'/end', ['why' => 'So']),
            'rule: forbids now' => $rule('forbid'),
            'rule: wants a yes of everybody' => $rule('approve'),
            'skill: off' => function (): void {
                foreach (['financial_analysis', 'profitability', 'public_research'] as $key) {
                    $this->nothingIsRemembered();
                    $this->callAs($this->owner, 'POST', "/api/v1/workforce/center/skills/{$key}/off", ['reason' => 'It counts twice'])->assertOk();
                }
            },
            'model and research: off' => fn () => $this->toEach([(int) DB::table('ai_providers')->where('key', 'scripted')->value('id')], fn (int $id) => $this->asks($this->owner, 'PUT', 'emergency/switches', ['what' => 'provider', 'id' => $id, 'on' => false, 'why' => 'So', 'confirmed' => []])),
            'money: given' => static fn () => $isGiven(false),
            'money: given, and ended' => static fn () => $isGiven(true),
            'project: called off' => $projects('cancel', ['why' => 'So']),
            'project: planned anew' => $projects('plans', ['known' => ['without' => ['owed']], 'because' => 'So']),
            'time: forty days go by' => function (): void {
                $this->travel(40)->days();

                foreach (['staff', 'knowledge', 'talk'] as $one) {
                    $this->artisan('premier:workforce-'.$one)->assertSuccessful();
                }
            },
        ];
    }
}
