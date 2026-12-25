<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Officer;

use App\Domain\Access\Permissions as P;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Guard\RemedyDesk;
use App\Domain\Strategy\Officer\Duties;
use App\Domain\Strategy\Officer\Material;
use App\Domain\Strategy\Officer\OfficerTells;
use App\Domain\Strategy\Officer\RemindsOfWhatWaits;
use App\Domain\Strategy\Officer\Rounds;
use App\Domain\Strategy\Officer\Terms;
use App\Domain\Strategy\Officer\TermsInWords;
use App\Domain\Strategy\Officer\Why;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Models\Notification;
use App\Models\StrategyIncident;
use App\Models\StrategyOfficerMandate;
use App\Models\StrategyOfficerStep;
use App\Models\StrategyParty;
use App\Models\StrategyRemedy;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\OfficerWorld;
use Tests\Support\StrategyRecords\Guard;
use Tests\TestCase;

/** What the officer may do is approved by a second person, and holds as it stands at the moment it is used. */
final class MandateOfTheOfficerTest extends TestCase
{
    use OfficerWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOfficer();
    }

    #[Test]
    public function what_needs_a_person_is_a_closed_list_and_no_mandate_can_let_the_officer_do_it(): void
    {
        $this->assertSame([
            'change_of_the_strategy', 'allocation', 'campaign', 'price', 'budget', 'contract', 'hiring', 'investment', 'supplier_order', 'word_to_customers', 'regulated_act', 'disclosure', 'transaction',
        ], Material::ALL);
        $this->assertSame([], array_intersect([...Material::ALL, ...Material::NEVER], Duties::ALL));
        $this->assertSame([], array_diff(array_keys(Material::DECIDED_BY), Material::ALL));

        foreach ([...Material::ALL, ...Material::NEVER] as $deed) {
            $this->callAs($this->insider, 'POST', $this->officer('mandates'), [...$this->terms(['duties' => [$deed => 'alone']]), 'responsible_id' => $this->insider->id, 'because' => 'Let it'])
                ->assertUnprocessable()->assertJsonValidationErrors('duties');
        }

        // What an old mandate says of a duty nobody knew then is asked first, and what it says of a deed is not heard.
        $kept = Terms::fromKept(['duties' => ['briefs' => 'alone', 'pay' => 'alone']]);
        $this->assertSame(['alone', 'asks', 'off'], [$kept->modeOf('briefs'), $kept->modeOf('monitoring'), $kept->modeOf('pay')]);
    }

    #[Test]
    public function every_piece_of_unattended_work_has_its_duty_and_its_name_in_both_languages(): void
    {
        $this->app->when(Turns::class)->needs(Container::class)->give(fn () => $this->app);

        foreach ($this->app->tagged(TakesATurn::class) as $piece) {
            $this->assertTrue(Duties::knows($piece->name()), $piece->name().' has no duty, so no mandate can speak of it.');
            $name = TermsInWords::part($piece->name());
            $this->assertStringStartsWith('strategy_cso.parts.', $name->key, $piece->name().' has no name.');
            $this->assertNotSame($name->in('en'), $name->in('ar'));
        }
    }

    #[Test]
    public function a_mandate_is_asked_for_by_one_person_and_approved_by_another_with_a_password(): void
    {
        $reader = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE], [$this->books['ours']->id]));
        $new = [...$this->terms(['duties' => ['public_research' => 'asks', 'local_tasks' => 'off']]), 'responsible_id' => $this->insider->id, 'because' => 'We begin carefully', 'until' => '2027-12-31'];

        $this->callAs($reader, 'POST', $this->officer('mandates'), $new)->assertForbidden();
        $this->callAs($this->insider, 'POST', $this->officer('mandates'), $new, freshPassword: false)->assertForbidden();
        $this->callAs($this->insider, 'POST', $this->officer('mandates'), ['responsible_id' => $reader->id] + $new)->assertUnprocessable()->assertJsonPath('problems', ['responsible_may_not']);
        $this->callAs($this->insider, 'POST', $this->officer('mandates'), ['hears' => [987654]] + $new)->assertUnprocessable()->assertJsonPath('problems', ['somebody_may_not_hear']);
        $asked = $this->callAs($this->insider, 'POST', $this->officer('mandates'), $new)->assertCreated()->json('data');
        $approve = $this->officer('mandates/'.$asked['id'].'/approve');

        $this->assertContains('Asks before each time: Public research', $asked['in_words']['text']);
        $this->callAs($this->insider, 'POST', $approve, ['digest' => $asked['approval']['digest']])->assertUnprocessable()->assertJsonPath('problems', ['asked_by_the_same']);
        $this->callAs($this->second, 'POST', $approve, ['digest' => $asked['approval']['digest']], freshPassword: false)->assertForbidden();
        $this->callAs($this->second, 'POST', $approve, ['digest' => str_repeat('0', 64)])->assertUnprocessable();
        $this->callAs($this->second, 'POST', $approve, ['digest' => $asked['approval']['digest']])->assertOk()->assertJsonPath('data.state.key', 'in_force');
        $this->callAs($this->second, 'POST', $approve, ['digest' => $asked['approval']['digest']])->assertUnprocessable()->assertJsonPath('problems', ['not_waiting']);

        $seen = $this->callAs($reader, 'GET', $this->officer())->assertOk()->json('data');
        $this->assertSame([false, 1, false], [$seen['is_usual'], $seen['mandate']['version'], $seen['may']['administer']]);
        $this->assertContains('public_research', array_column(array_filter($seen['lists']['prepares'], static fn (array $one): bool => $one['asks_first'] ?? false), 'key'));
        $this->assertContains('price', array_column($seen['lists']['prepares'], 'key'));
        $this->assertSame([], array_diff(['pay', 'contact', 'contract', 'local_tasks'], array_column($seen['lists']['never'], 'key')));

        // What was approved is never written again.
        $this->expectException(QueryException::class);
        DB::table('strategy_officer_mandates')->where('legal_entity_id', $this->ours->id)->where('id', $asked['id'])->update(['terms' => '{}']);
    }

    #[Test]
    public function a_mandate_that_waits_for_a_yes_is_listed_and_opened_among_the_requests(): void
    {
        $asked = $this->callAs($this->insider, 'POST', $this->officer('mandates'), [...$this->terms(), 'responsible_id' => $this->insider->id, 'because' => 'We agreed on it.'])->assertCreated()->json('data');
        $requests = '/api/v1/strategy/companies/'.$this->ours->id.'/requests';

        $this->assertContains($asked['approval']['id'], array_column($this->callAs($this->second, 'GET', $requests)->assertOk()->json('data'), 'id'));
        $this->callAs($this->second, 'GET', $requests.'/'.$asked['approval']['id'])->assertOk()->assertJsonPath('data.id', $asked['approval']['id']);
    }

    #[Test]
    public function a_new_mandate_takes_the_place_of_the_old_one_and_one_that_waits_is_let_go(): void
    {
        $first = $this->mandate();
        $ask = fn (string $duty) => $this->callAs($this->insider, 'POST', $this->officer('mandates'), [...$this->terms(['duties' => [$duty => 'off']]), 'responsible_id' => $this->insider->id, 'because' => 'Less'])->assertCreated()->json('data');
        $second = $ask('briefs');
        $third = $ask('drafts');
        $this->callAs($this->second, 'POST', $this->officer('mandates/'.$second['id'].'/approve'), ['digest' => $second['approval']['digest']])->assertUnprocessable();
        $this->callAs($this->second, 'POST', $this->officer('mandates/'.$third['id'].'/refuse'), ['digest' => $third['approval']['digest']])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->callAs($this->second, 'POST', $this->officer('mandates/'.$third['id'].'/refuse'), ['digest' => $third['approval']['digest'], 'note' => 'No'])->assertOk()->assertJsonPath('data.state.key', 'refused')->assertJsonPath('data.refused_because', 'No');
        $fourth = $this->mandate(['duties' => ['briefs' => 'off']]);

        $this->assertSame([[$first->id, 'replaced'], [$second['id'], 'withdrawn'], [$third['id'], 'refused'], [$fourth->id, 'in_force']], $this->unattended($this->ours, fn (): array => StrategyOfficerMandate::query()->orderBy('version')->get()
            ->map(static fn (StrategyOfficerMandate $one): array => [$one->id, $one->state])->all()));
    }

    #[Test]
    public function a_duty_that_is_left_off_is_not_done_also_where_it_already_waits(): void
    {
        $this->piece('strategy.guard.look', function (): TurnTold {
            // While this is done the mandate changes, and the next piece waits already.
            $this->mandate(['duties' => ['opportunity_discovery' => 'off']]);

            return new TurnTold('done');
        });
        $this->piece('strategy.chances.look');
        $this->tick();
        $this->tick();
        $this->assertSame([['strategy.guard.look'], 'left_out'], [$this->worked, $this->states()['strategy.chances.look']]);

        $this->mandate();
        $this->tick();
        $this->assertSame('done', $this->states()['strategy.chances.look']);
    }

    #[Test]
    public function what_is_asked_first_waits_for_a_yes_while_the_rest_goes_on_and_a_yes_ends_with_the_right_to_it(): void
    {
        $this->mandate(['duties' => ['opportunity_discovery' => 'asks', 'briefs' => 'asks']]);
        $this->piece('strategy.chances.look');
        $this->piece('strategy.office.briefs');
        $this->piece('strategy.guard.look');
        $this->tick();
        $this->assertSame([['strategy.guard.look'], 'waits_for_a_yes'], [$this->worked, $this->states()['strategy.chances.look']]);

        [$look, $briefs] = [$this->step('strategy.chances.look'), $this->step('strategy.office.briefs')];
        $reader = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]));
        $this->callAs($reader, 'POST', $this->officer("steps/{$look->id}/answer"), ['yes' => true])->assertForbidden();
        $this->callAs($this->insider, 'POST', $this->officer("steps/{$briefs->id}/answer"), ['yes' => false])->assertOk()->assertJsonPath('data.why.key', 'strategy_cso.why.'.Why::SOMEBODY_SAID_NO);

        // Somebody said yes, and before it was begun the right to say so was taken away.
        $helper = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE], [$this->books['ours']->id]));
        $this->assertSame([], $this->readingAs($helper, fn (): array => app(Rounds::class)->answer($look, true, $helper)));
        $helper->forceFill(['is_active' => false])->save();
        $this->tick();
        $this->assertSame([['strategy.guard.look'], 'waits_for_a_yes', Why::THE_YES_IS_GONE], [$this->worked, $this->step('strategy.chances.look')->state, $this->step('strategy.chances.look')->why]);

        $this->callAs($this->insider, 'POST', $this->officer("steps/{$look->id}/answer"), ['yes' => true])->assertOk();
        $this->callAs($this->insider, 'POST', $this->officer("steps/{$look->id}/answer"), ['yes' => true])->assertStatus(409);
        $this->tick();
        $this->assertSame(['strategy.guard.look', 'strategy.chances.look'], $this->worked);
        $this->assertSame('left_out', $this->states()['strategy.office.briefs']);
    }

    #[Test]
    public function a_mandate_whose_day_has_passed_lets_nothing_be_done_and_does_not_fall_back_to_a_wider_one(): void
    {
        $this->mandate(with: ['until' => '2027-06-01']);
        $this->piece('strategy.guard.look', slot: static fn ($now): string => $now->toDateString());
        $this->tick();
        $this->travel(1)->days();
        $this->tick();
        $this->assertCount(1, $this->worked);
        $this->callAs($this->insider, 'GET', $this->officer())->assertJsonPath('data.state', 'mandate_ended')->assertJsonPath('data.lists.alone', []);
    }

    #[Test]
    public function stopping_ends_the_day_and_the_mandate_and_only_an_approved_one_begins_again(): void
    {
        $this->mandate();
        $this->piece('strategy.guard.look', function (): TurnTold {
            if (count($this->worked) === 1) {
                $this->callAs($this->insider, 'POST', $this->officer('stop'), ['because' => 'Something is wrong'])->assertOk()->assertJsonPath('data.state', 'stopped')->assertJsonPath('data.today.state', 'stopped');
            }

            return new TurnTold('done');
        });
        $this->piece('strategy.chances.look');
        $this->tick();
        $this->tick();

        // What was being done says itself that it was done; what waited is left out.
        $this->assertSame(['strategy.guard.look' => 'done', 'strategy.chances.look' => 'left_out'], $this->states());
        $this->assertSame(['laid_down'], $this->unattended($this->ours, fn (): array => StrategyOfficerMandate::query()->pluck('state')->all()));
        // Nor does the usual mandate take the place of the one that ended.
        $this->callAs($this->insider, 'GET', $this->officer())->assertOk()->assertJsonPath('data.lists.alone', []);
        $this->callAs($this->insider, 'POST', $this->officer('resume'))->assertUnprocessable()->assertJsonPath('problems', ['it_is_stopped']);
        $this->callAs($this->insider, 'POST', $this->officer('pause'))->assertUnprocessable()->assertJsonPath('problems', ['it_is_stopped']);

        $this->mandate(with: ['because' => 'It is repaired']);
        $this->tick();
        $this->assertSame(['strategy.guard.look' => 'done', 'strategy.chances.look' => 'done'], $this->states());
        $this->assertCount(2, $this->worked);
    }

    #[Test]
    public function nobody_reaches_the_officer_of_a_company_that_is_not_theirs(): void
    {
        $this->turnFor($this->theirs, true);
        $stranger = '/api/v1/strategy/companies/'.$this->theirs->id.'/officer';
        $mandate = $this->mandate();

        foreach ([['GET', ''], ['GET', '/runs'], ['GET', '/mandates'], ['POST', '/pause'], ['POST', '/stop']] as [$method, $path]) {
            $this->callAs($this->insider, $method, $stranger.$path)->assertNotFound();
        }

        $this->turnFor($this->ownBooks, true);
        $this->callAs($this->insider, 'GET', '/api/v1/strategy/companies/'.$this->ownBooks->id.'/officer/mandates/'.$mandate->id)->assertNotFound();
    }

    #[Test]
    public function a_task_is_opened_unasked_for_only_where_the_mandate_lets_it_and_so_often_in_a_day(): void
    {
        $kind = $this->unattended($this->ours, fn () => app(KindsOfWork::class)->all());
        $this->assertArrayHasKey(RemedyDesk::KIND, $kind);
        $open = fn (): array => $this->unattended($this->ours, fn (): array => app(StrategyTasks::class)->open($this->remedy(), RemedyDesk::KIND, new TaskAsk('Look at it'), null));

        $this->mandate(['limits' => ['tasks_a_day' => 2]]);
        $this->assertSame([[], [], ['enough_tasks_for_today']], [$open()[1], $open()[1], $open()[1]]);
        $this->travel(1)->days();
        $this->assertSame([], $open()[1]);
        $this->mandate(['duties' => ['local_tasks' => 'asks']]);
        $this->assertSame(['the_mandate_leaves_it_to_a_person'], $open()[1]);
    }

    #[Test]
    public function who_hears_is_reminded_once_outside_the_quiet_hours_and_only_of_what_they_may_answer(): void
    {
        $hears = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE], [$this->books['ours']->id]));
        $only = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]));
        $this->mandate(['duties' => ['opportunity_discovery' => 'asks'], 'hears' => [$hears->id, $only->id], 'quiet' => ['from' => '21:00', 'to' => '07:00'], 'limits' => ['remind_after_days' => 2]]);
        $this->piece('strategy.chances.look', slot: '2027-06-01');
        $this->tick();
        $reminds = app(RemindsOfWhatWaits::class);
        $told = fn (): array => Notification::query()->withoutGlobalScopes()->where('type', NotificationTypes::STRATEGY_REMINDER)->orderBy('id')->pluck('user_id')->all();
        $take = fn (string $at) => $this->travelTo($at) || $this->unattended($this->ours, function () use ($reminds): void {
            $now = CarbonImmutable::now('Asia/Kuwait');
            $slot = $reminds->dueSlot($this->ours, $now);
            $slot === null || $reminds->take(new Turn($this->ours, $slot, now()->addMinutes(5)->toImmutable()));
        });

        $take('2027-06-02 09:00:00');
        $this->assertSame([], $told());
        // Six in the morning where the company is.
        $take('2027-06-03 03:00:00');
        $this->assertSame([], $told());
        $take('2027-06-03 05:00:00');
        $take('2027-06-03 06:00:00');
        $take('2027-06-04 05:00:00');
        $this->assertSame([$hears->id], $told());
        $take('2027-06-05 05:00:00');
        $this->assertSame([$hears->id, $hears->id], $told());

        // A name on the mandate opens nothing for somebody who was let go.
        UserLegalEntityAccess::query()->where('user_id', $hears->id)->delete();
        $hears->companies()->detach();
        $take('2027-06-09 05:00:00');
        $this->assertCount(2, $told());
    }

    /** A list that was cut is not a number of all that waits. */
    #[Test]
    public function a_reminder_says_more_than_where_others_wait_behind_what_was_counted(): void
    {
        $hears = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_EVALUATE_SOURCES], [$this->books['ours']->id]));
        $this->mandate(['hears' => [$hears->id], 'limits' => ['remind_after_days' => 2]]);
        $suggest = fn (int $from, int $to) => $this->unattended($this->ours, function () use ($from, $to): void {
            foreach (range($from, $to) as $nth) {
                $party = StrategyParty::query()->create(['legal_entity_id' => $this->ours->id, 'name' => 'Rival '.$nth, 'domain' => 'rival-'.$nth.'.example', 'found_by' => 'rivals', 'confidence' => ['level' => 'low', 'because' => []]]);
                DB::table('strategy_party_roles')->insert(['legal_entity_id' => $this->ours->id, 'strategy_party_id' => $party->id, 'role' => 'competitor', 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $remind = function (): array {
            $this->travel(4)->days();
            $this->unattended($this->ours, fn () => app(RemindsOfWhatWaits::class)->take(new Turn($this->ours, 'x', now()->addMinutes(5)->toImmutable())));

            return Notification::query()->withoutGlobalScopes()->where('type', NotificationTypes::STRATEGY_REMINDER)->latest('id')->firstOrFail()->only(['title', 'title_ar']);
        };
        $suggest(1, 20);
        $this->assertSame(['title' => '20 matters wait for you', 'title_ar' => '20 أمرًا تنتظرك'], $remind());
        $suggest(21, 35);
        $this->assertSame(['title' => 'More than 20 matters wait for you', 'title_ar' => 'ينتظرك أكثر من 20 أمرًا'], $remind());
    }

    #[Test]
    public function what_waits_for_an_answer_and_a_mandate_nobody_answers_for_stand_where_everybody_looks(): void
    {
        $this->mandate(with: ['until' => '2027-06-05']);
        $waits = fn (): array => array_column(json_decode(json_encode($this->readingAs($this->second, fn (): array => app(OfficerTells::class)->waiting($this->ours, $this->second, new PutOff)), JSON_THROW_ON_ERROR), true), 'kind');
        $this->assertSame(['cso.mandate_ends'], $waits());
        $this->insider->forceFill(['is_active' => false])->save();
        $this->assertSame(['cso.mandate_ends', 'cso.nobody_answers'], $waits());
    }

    #[Test]
    public function an_answer_to_a_piece_is_asked_for_only_while_the_officer_would_take_it_up(): void
    {
        $this->mandate(['duties' => ['monitoring' => 'asks']], with: ['until' => '2027-06-01']);
        $this->piece('strategy.guard.look', slot: '2027-06-01');
        $this->tick();
        $step = $this->step('strategy.guard.look');
        $this->assertSame(StrategyOfficerStep::WAITS_FOR_A_YES, $step->state);
        // Whether it is asked for on the page, and whether it stands among what waits for this reader.
        $asked = fn (): array => [
            $this->callAs($this->insider, 'GET', $this->officer())->json('data.may.answer_steps'),
            collect($this->readingAs($this->insider, fn (): array => app(OfficerTells::class)->waiting($this->ours, $this->insider, new PutOff)))->firstWhere('kind', 'cso.step')->isTheirs,
        ];
        $this->assertSame([true, true], $asked());

        $this->callAs($this->insider, 'POST', $this->officer('pause'))->assertOk()->assertJsonPath('data.may.answer_steps', false);
        $this->assertSame([false, false], $asked());
        foreach ([true, false] as $yes) {
            $this->callAs($this->insider, 'POST', $this->officer('steps/'.$step->id.'/answer'), ['yes' => $yes])->assertUnprocessable()->assertJsonPath('problems', ['it_rests']);
        }
        $this->callAs($this->insider, 'POST', $this->officer('resume'))->assertOk()->assertJsonPath('data.may.answer_steps', true);

        $this->travel(1)->days();
        $this->assertSame([false, false], $asked());
    }

    #[Test]
    public function a_mandate_says_that_its_last_day_is_over_also_while_the_officer_is_paused(): void
    {
        $its = $this->mandate(with: ['until' => '2027-06-01']);
        $passed = fn (): array => [$this->callAs($this->insider, 'GET', $this->officer('mandates/'.$its->id))->json('data.day_passed'), $this->callAs($this->insider, 'GET', $this->officer())->json('data.mandate.day_passed')];
        $this->assertSame([false, false], $passed());
        $this->callAs($this->insider, 'POST', $this->officer('pause'))->assertOk();
        $this->travel(1)->days();
        $this->assertSame([true, true], $passed());
    }

    private function remedy(): StrategyRemedy
    {
        $its = ['legal_entity_id' => $this->ours->id];
        $said = ['key' => 'strategy_guard.not_a_cause', 'with' => []];
        StrategyIncident::query()->exists() || (new Guard)->makeFor($this->ours, $this->owner);
        $incident = StrategyIncident::query()->withoutGlobalScopes()->where($its)->firstOrFail()->replicate(['key'])->forceFill(['key' => hash('sha256', uniqid('', true))]);
        $incident->save();
        StrategyRemedy::query()->create([...$its, 'incident_id' => $incident->id, 'way' => 'do_nothing', 'rank' => 1, 'weight' => 'nothing', 'risk' => 'low', 'effort' => 'low', 'role' => 'owner', 'titled' => $said, 'told' => $said, 'expected' => $said, 'measure_days' => 30, 'digest' => str_repeat('a', 64)]);

        return StrategyRemedy::query()->withoutGlobalScopes()->where('legal_entity_id', $this->ours->id)->orderByDesc('id')->first();
    }

    #[Test]
    public function a_piece_at_work_ends_when_the_mandate_begins_to_ask_and_goes_on_only_with_a_yes_that_still_holds(): void
    {
        $goesOn = [];
        $this->piece('strategy.guard.look', function (Turn $turn) use (&$goesOn): TurnTold {
            count($this->worked) === 1 && $this->mandate(['duties' => ['monitoring' => 'asks']]);
            $goesOn[] = $this->unattended($this->ours, static fn (): bool => $turn->hasTimeLeft());

            if (count($this->worked) === 2) {
                $this->second->forceFill(['is_active' => false])->save();
                $goesOn[] = $this->unattended($this->ours, static fn (): bool => $turn->hasTimeLeft());
            }

            return new TurnTold(end($goesOn) ? TurnTold::DONE : TurnTold::PARTLY);
        }, slot: '2027-06-01');
        $this->tick();
        $this->assertSame([[false], StrategyOfficerStep::WAITS_FOR_A_YES], [$goesOn, $this->step('strategy.guard.look')->state]);

        $this->callAs($this->second, 'POST', $this->officer('steps/'.$this->step('strategy.guard.look')->id.'/answer'), ['yes' => true])->assertOk();
        $this->travel(11)->minutes();
        $this->tick();
        $this->assertSame([[false, true, false], StrategyOfficerStep::WAITS_FOR_A_YES, Why::THE_YES_IS_GONE], [$goesOn, $this->step('strategy.guard.look')->state, $this->step('strategy.guard.look')->why]);
    }

    private function step(string $part): StrategyOfficerStep
    {
        return $this->unattended($this->ours, static fn (): StrategyOfficerStep => StrategyOfficerStep::query()->where('part', $part)->sole());
    }
}
