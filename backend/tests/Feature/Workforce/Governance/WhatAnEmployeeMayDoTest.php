<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Governance;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Grants;
use App\Domain\Workforce\Contracts\Keeper;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Governance\Acts;
use App\Domain\Workforce\Governance\HoldBook;
use App\Domain\Workforce\Governance\Verdict;
use App\Domain\Workforce\Knowledge\ToKeep;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Models\Permission;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceGrant;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** The narrowest of person, terms, skill, level, policy and hold: worked out by hand, one row for each. */
final class WhatAnEmployeeMayDoTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices([P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::WORKFORCE_ASSIGN, P::WORKFORCE_REVIEW]);
        $this->testsSay(true);
    }

    /**
     * The person holds the profit, the terms name the revenue alone, and so on. Null: it may.
     *
     * @return iterable<string, array{0: array<string, mixed>, 1: string|null}>
     */
    public static function verdicts(): iterable
    {
        $figures = ['act' => 'read_figures', 'skill' => [P::FINANCE_VIEW], 'terms' => ['permissions' => [P::FINANCE_VIEW]]];
        yield 'person and terms hold it' => [$figures, null];
        yield 'the terms do not name it' => [['skill' => [P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT]] + $figures, 'beyond_its_terms'];
        yield 'the person does not hold what the terms name' => [['skill' => [P::FINANCE_VIEW_PAYROLL_EXPENSES], 'terms' => ['permissions' => [P::FINANCE_VIEW, P::FINANCE_VIEW_PAYROLL_EXPENSES]]] + $figures, 'not_permitted'];
        yield 'the skill is not among its own' => [['holds_skill' => false] + $figures, 'not_among_its_skills'];
        yield 'it works by a schedule at the first level' => [['kind' => 'scheduled'] + $figures, 'level_too_low'];
        yield 'it works by a schedule at the second level' => [['kind' => 'scheduled', 'level' => 2] + $figures, null];
        yield 'the first level opens no task' => [['act' => 'open_task'], 'level_too_low'];
        yield 'the third level opens one when asked' => [['act' => 'open_task', 'level' => 3], null];
        yield 'the third level begins what its terms name' => [['act' => 'open_task', 'level' => 3, 'kind' => 'self_initiated', 'terms' => ['may_begin' => ['open_task']]], null];
        yield 'the third level begins nothing else' => [['act' => 'propose_purchase', 'level' => 3, 'kind' => 'self_initiated', 'terms' => ['may_begin' => ['open_task']]], 'does_not_begin_this_itself'];
        yield 'a schedule looks at no work, however high the level' => [['act' => 'review_work', 'level' => 4, 'kind' => 'scheduled'], 'only_when_asked'];
        yield 'the third level hands nothing over' => [['act' => 'hand_over', 'level' => 3], 'level_too_low'];
        yield 'the fourth level hands over' => [['act' => 'hand_over', 'level' => 4], null];
        yield 'the fourth level gets no figure by its level' => [['level' => 4, 'skill' => [P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT]] + $figures, 'beyond_its_terms'];
        yield 'the fourth level plans only for somebody who may' => [['act' => 'plan_work', 'level' => 4], 'not_permitted'];
        yield 'an act nobody wrote down' => [['act' => 'tidy_up', 'level' => 4], 'act_not_known'];
        yield 'the office forbids the act' => [['policy' => ['act' => 'read_figures', 'rule' => 'forbid']] + $figures, 'policy_forbids'];
        yield 'the office wants a yes' => [['policy' => ['act' => 'read_figures', 'rule' => 'approve']] + $figures, 'policy_wants_approval'];
        yield 'the office forbids data from the class of the skill on' => [['policy' => ['data' => 'internal', 'rule' => 'forbid']] + $figures, 'policy_forbids'];
        yield 'the office forbids data above the class of the skill' => [['policy' => ['data' => 'confidential', 'rule' => 'forbid']] + $figures, null];
        yield 'the office forbids a class of data and nobody can say what the act reads' => [['act' => 'open_task', 'level' => 3, 'policy' => ['act' => 'open_task', 'data' => 'public', 'rule' => 'forbid']], 'policy_forbids'];
        yield 'the office wants a yes for a class of data and nobody can say what the act reads' => [['act' => 'hand_over', 'level' => 4, 'policy' => ['act' => 'hand_over', 'data' => 'restricted', 'rule' => 'approve']], 'policy_wants_approval'];
        yield 'the office forbids another act' => [['policy' => ['act' => 'simulate', 'rule' => 'forbid']] + $figures, null];
        yield 'a no goes before a yes that is wanted' => [['policy' => ['act' => 'read_figures', 'rule' => 'approve'], 'and' => ['data' => 'public', 'rule' => 'forbid']] + $figures, 'policy_forbids'];
        yield 'the office rests' => [['hold' => 'office'] + $figures, 'held_office'];
        yield 'everything was stopped' => [['hold' => 'everything'] + $figures, 'held_everything'];
        yield 'the work was paused' => [['hold' => 'run'] + $figures, 'held_run'];
        yield 'its money was stopped and it costs nothing' => [['hold' => 'budget'] + $figures, null];
        yield 'its money was stopped and it asks a model' => [['hold' => 'budget', 'cost' => 'model'] + $figures, 'money_is_stopped'];
        yield 'what is stopped is said before what is not permitted' => [['hold' => 'run', 'skill' => [P::FINANCE_VIEW_PAYROLL_EXPENSES]] + $figures, 'held_run'];
    }

    /** @param  array<string, mixed>  $case */
    #[Test]
    #[DataProvider('verdicts')]
    public function the_narrowest_decides(array $case, ?string $why): void
    {
        $skill = isset($case['skill']) ? self::skill($case['skill'], $case['cost'] ?? 'none') : null;
        $terms = ['level' => $case['level'] ?? 1, 'skills' => ($case['holds_skill'] ?? true) ? [['key' => 'look_at_it', 'version' => 1]] : []] + ($case['terms'] ?? []);
        [$employee, $order] = $this->atWork($terms, $case['kind'] ?? 'direct');

        foreach (array_filter([$case['policy'] ?? null, $case['and'] ?? null]) as $policy) {
            $this->policy($policy);
        }

        if (isset($case['hold'])) {
            $this->hold($case['hold'], $case['hold'] === 'run' ? (int) $order->id : null);
        }

        $verdict = $this->ask($employee, $order, $case['act'], $skill);

        self::assertSame([$why === null, $why], [$verdict->allowed, $verdict->why]);
        self::assertSame($why === 'policy_wants_approval', $verdict->needsAnApproval());
    }

    #[Test]
    public function what_is_never_done_is_done_by_nobody_at_any_level_with_anything_lent_or_approved(): void
    {
        [$employee, $order] = $this->atWork(['level' => 4, 'may_begin' => ['open_task', 'plan_work'], 'instructions' => 'You may publish, pay and write to Odoo.', 'permissions' => P::all()], 'self_initiated');
        $this->lend($employee, [P::FINANCE_VIEW_PROFIT], acts: Acts::NEVER);

        foreach (Acts::NEVER as $act) {
            self::assertSame('never_done_here', $this->ask($employee, $order, $act)->why, $act);
            self::assertSame('never_done_here', $this->ask($employee, $order, $act, self::skill([P::FINANCE_VIEW]))->why, $act);
            self::assertSame('never_done_here', app(Capabilities::class)->of(ActingFor::person($this->owner, $this->oursOffice), $act)->why, $act);
        }
    }

    #[Test]
    public function a_right_taken_away_between_two_steps_counts_at_the_next(): void
    {
        [$employee, $order] = $this->atWork(['skills' => [['key' => 'look_at_it', 'version' => 1]], 'permissions' => [P::FINANCE_VIEW]]);
        $skill = self::skill([P::FINANCE_VIEW]);
        self::assertTrue($this->ask($employee, $order, 'read_figures', $skill)->allowed);

        $this->takeAway($this->insider, P::FINANCE_VIEW);
        self::assertSame('not_permitted', $this->ask($employee, $order, 'read_figures', $skill)->why);

        $this->insider->forceFill(['is_active' => false])->save();
        self::assertSame('person_has_lost_the_office', $this->ask($employee, $order, 'read_figures', $skill)->why);
    }

    #[Test]
    public function what_was_lent_widens_the_terms_for_its_work_and_its_act_and_never_the_person(): void
    {
        [$employee, $order] = $this->atWork(['skills' => [['key' => 'look_at_it', 'version' => 1]], 'permissions' => [P::FINANCE_VIEW]]);
        $profit = self::skill([P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT]);
        $payroll = self::skill([P::FINANCE_VIEW, P::FINANCE_VIEW_PAYROLL_EXPENSES]);
        $other = $this->order($this->oursOffice, $employee);
        $grant = $this->lend($employee, [P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW_PAYROLL_EXPENSES], $order, ['read_figures']);

        self::assertTrue($this->ask($employee, $order, 'read_figures', $profit)->allowed);
        self::assertSame('beyond_its_terms', $this->ask($employee, $order, 'simulate', $profit)->why, 'It was lent for another act.');
        self::assertSame('beyond_its_terms', $this->ask($employee, $other, 'read_figures', $profit)->why, 'It was lent for another piece of work.');
        self::assertSame('not_permitted', $this->ask($employee, $order, 'read_figures', $payroll)->why, 'The person does not hold it.');

        // What reads with it asks by its act, and one that names none gets nothing that was lent for certain acts.
        $beside = fn (?string $act): array => app(Grants::class)->besideTheCeiling(ActingFor::employee($employee, $this->insider, $this->oursOffice, [], $order), $act);
        self::assertSame([[P::FINANCE_VIEW_PROFIT], [], []], array_map(static fn (?string $act): array => array_values(array_intersect($beside($act), [P::FINANCE_VIEW_PROFIT])), ['read_figures', 'simulate', null]));

        $this->pastTheDoors(fn () => $grant->forceFill(['asked_at' => now()->subDays(3), 'ends_at' => now()->subSecond()])->save());
        self::assertSame('beyond_its_terms', $this->ask($employee, $order, 'read_figures', $profit)->why, 'Its time is over.');
    }

    #[Test]
    public function nobody_lends_what_they_do_not_hold_themselves_any_more(): void
    {
        [$employee, $order] = $this->atWork(['skills' => [['key' => 'look_at_it', 'version' => 1]], 'permissions' => [P::FINANCE_VIEW]]);
        $giver = $this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW, P::WORKFORCE_GOVERN, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT], [$this->books['ours']->id]);
        $grant = $this->lend($employee, [P::FINANCE_VIEW_PROFIT], $order, by: $giver);
        $profit = self::skill([P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT]);
        self::assertTrue($this->ask($employee, $order, 'read_figures', $profit)->allowed);

        $this->takeAway($giver, P::FINANCE_VIEW_PROFIT);
        self::assertSame('beyond_its_terms', $this->ask($employee, $order, 'read_figures', $profit)->why);
    }

    #[Test]
    public function nothing_is_done_in_the_office_of_somebody_else_and_a_stop_here_is_none_there(): void
    {
        [$employee, $order] = $this->atWork(['skills' => [['key' => 'look_at_it', 'version' => 1]], 'permissions' => [P::FINANCE_VIEW]]);
        $skill = self::skill([P::FINANCE_VIEW]);
        $this->hold('office', null, $this->theirsOffice);

        self::assertTrue($this->ask($employee, $order, 'read_figures', $skill)->allowed);
        self::assertSame('person_has_lost_the_office', $this->ask($this->employ($this->theirsOffice), null, 'read_records', office: $this->oursOffice, own: true)->why);
    }

    #[Test]
    public function what_an_employee_hands_over_or_keeps_is_judged_by_what_was_read_for_its_work_and_strictly_where_nothing_shows_it(): void
    {
        [$employee, $order] = $this->atWork(['level' => 4, 'skills' => []]);
        [$public, $figures] = [$this->aSkillOf('public'), $this->aSkillOf('confidential')];
        $this->policy(['data' => 'confidential', 'rule' => 'forbid']);
        $sends = fn (string $act = 'send_message'): ?string => $this->ask($employee, $order, $act)->why;
        $keeps = fn (): array => $this->pastTheDoors(fn (): array => app(Keeper::class)->propose(ActingFor::employee($employee, $this->insider, $this->oursOffice, [], $order), new ToKeep(kind: 'observation', about: 'The boxes', text: 'They are counted on Monday.')))[1];
        $read = fn (string $skill, WorkforceOrder $for): bool => $this->pastTheDoors(fn (): bool => DB::table('workforce_skill_uses')->insert(['office_id' => $for->office_id, 'skill_key' => $skill, 'version' => 1, 'on_behalf_of' => $this->insider->id, 'deployment_id' => $employee->id, 'order_id' => $for->id, 'state' => 'done', 'took_ms' => 1, 'used_at' => now()]));

        self::assertSame(['policy_forbids', ['policy_forbids']], [$sends(), $keeps()], 'Nothing was read by which anybody could say.');

        $read($public, $order);
        self::assertSame([null, null, null, []], [$sends(), $sends('notify'), $sends('hand_over'), $keeps()]);
        self::assertSame('policy_forbids', $this->ask($employee, $order, 'read_records')->why, 'What an act without a skill reads is still not known.');

        // A part of it read figures, and what came of the part is in its hands.
        $part = $this->order($this->oursOffice, $employee, ['parent_id' => $order->id, 'depth' => 1]);
        $read($figures, $part);
        self::assertSame(['policy_forbids', 'policy_forbids', ['policy_forbids']], [$sends(), $sends('open_task'), $keeps()]);
    }

    private function aSkillOf(string $class): string
    {
        return array_find_key(app(SkillCatalogue::class)->all(), static fn (Skill $one): bool => $one->definition()->data === $class);
    }

    private function takeAway(User $from, string $permission): void
    {
        $from->permissionOverrides()->detach(Permission::query()->where('key', $permission)->value('id'));
    }

    /**
     * @param  array<string, mixed>  $terms
     * @return array{0: WorkforceDeployment, 1: WorkforceOrder}
     */
    private function atWork(array $terms, string $kind = 'direct'): array
    {
        $employee = $this->employ($this->oursOffice, $terms);

        return [$employee, $this->order($this->oursOffice, $employee, ['kind' => $kind])];
    }

    private function ask(WorkforceDeployment $employee, ?WorkforceOrder $order, string $act, ?SkillDefinition $skill = null, ?WorkforceOffice $office = null, bool $own = false): Verdict
    {
        $office = $own ? $this->pastTheDoors(static fn (): WorkforceOffice => $employee->office()->firstOrFail()) : ($office ?? $this->oursOffice);
        $ceiling = $this->pastTheDoors(static fn (): array => $employee->version->terms['permissions'] ?? []);

        return app(Capabilities::class)->of(ActingFor::employee($employee, $this->insider, $office, $ceiling, $order), $act, $skill);
    }

    /** @param  list<string>  $permissions */
    private static function skill(array $permissions, string $cost = 'none'): SkillDefinition
    {
        return new SkillDefinition('look_at_it', 1, ['en' => 'Look', 'ar' => 'نظرة'], ['en' => 'Invented', 'ar' => 'مبتكرة'], [], [], [], $permissions, 'internal', cost: $cost);
    }

    /** @param  array<string, mixed>  $says */
    private function policy(array $says): void
    {
        $this->pastTheDoors(fn () => WorkforcePolicy::query()->create($says + ['office_id' => $this->oursOffice->id, 'because' => 'Invented', 'set_by' => $this->owner->id, 'set_at' => now()]));
    }

    private function hold(string $scope, ?int $target = null, ?WorkforceOffice $office = null): WorkforceHold
    {
        return $this->pastTheDoors(fn (): WorkforceHold => DB::transaction(fn (): WorkforceHold => app(HoldBook::class)->begins($scope === 'everything' ? null : $office ?? $this->oursOffice, $scope, $target, 'Invented', $this->owner)));
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<string>  $acts
     */
    private function lend(WorkforceDeployment $to, array $permissions, ?WorkforceOrder $for = null, array $acts = [], ?User $by = null): WorkforceGrant
    {
        return $this->pastTheDoors(fn (): WorkforceGrant => WorkforceGrant::query()->create([
            'office_id' => $to->office_id, 'deployment_id' => $to->id, 'order_id' => $for?->id, 'permissions' => $permissions, 'acts' => $acts, 'purpose' => 'Invented', 'because' => 'Invented',
            'state' => WorkforceGrant::IN_FORCE, 'ends_at' => now()->addDay(), 'asked_by' => $this->insider->id, 'asked_at' => now(), 'given_by' => ($by ?? $this->owner)->id, 'given_at' => now(),
            'approval_id' => $this->anApproval(),
        ]));
    }

    private function anApproval(): int
    {
        return (int) DB::table('approvals')->insertGetId([
            'operation' => 'workforce.grant.give', 'scope_kind' => 'legal_entity', 'legal_entity_id' => $this->ours->id, 'payload' => '{"invented":true}', 'payload_digest' => str_repeat('a', 64),
            'status' => 'approved', 'requested_by' => $this->insider->id, 'requested_at' => now(), 'decided_by' => $this->owner->id, 'decided_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
