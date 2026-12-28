<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Value;

use App\Domain\Fabric\Events\EventType;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseImprovementLink;
use App\Models\EnterpriseValue;
use App\Models\FabricEvent;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ImprovementsOfTheWorld;
use Tests\TestCase;

final class AnImprovementIsFollowedTest extends TestCase
{
    use ImprovementsOfTheWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLedger();
    }

    public function test_it_goes_from_what_was_seen_to_what_was_learned_and_each_word_stands_for_itself(): void
    {
        $id = $this->begin('Help desk seats', worth: '90')['id'];
        $this->on($id, 'look', ['person' => $this->other->id, 'what' => 'Who used it last month?', 'until' => '2026-05-20'])->assertOk()->assertJsonPath('data.links.0.kind', 'task');
        self::assertSame([$this->other->id], Task::query()->where('kind', 'enterprise.improvement_look')->pluck('assigned_to')->map(intval(...))->all());
        $this->on($id, 'found', ['found' => 'Six of ten seats were not used'])->assertOk()->assertJsonPath('data.stage', 'investigated');
        // Nothing of it is approved or carried out because somebody says so.
        $this->on($id, 'carried-out', ['on' => '2026-05-10', 'look_on' => '2026-05-16', 'says' => 'Done', 'worth' => $this->worth('80')])->assertStatus(409);
        $this->on($id, 'recommend', ['options' => [['name' => 'End six', 'says' => 'Keep four'], ['name' => 'End all', 'says' => 'Do without']], 'recommended' => 0, 'worth' => $this->worth('80', '100', '5')])->assertOk()->assertJsonPath('data.stage', 'recommended');
        $asked = $this->on($id, 'ask', ['where' => 'approvals'])->assertOk()->assertJsonPath('data.asked.where', 'approvals')->json('data');
        self::assertNotContains('recommend', $asked['may'], 'What somebody reads to say yes to does not change under them.');
        $this->on($id, 'found', ['found' => 'Something else'])->assertStatus(409);

        $request = $this->lastAsked();
        $this->answer($request, $this->insider)->assertStatus(422);
        $this->answer($request, $this->other)->assertOk();
        self::assertSame(['approved', $this->other->name], [$this->read($id)['stage'], $this->read($id)['approved_by']]);

        $this->on($id, 'hand', ['person' => $this->insider->id, 'as' => 'does'])->assertOk()->assertJsonPath('data.stage', 'assigned');
        $this->on($id, 'carried-out', ['on' => '2026-05-10', 'look_on' => '2026-05-16', 'says' => 'Ended six seats', 'worth' => $this->worth('70')])->assertOk()->assertJsonPath('data.stage', 'carried_out');
        $this->measured($id, '65');
        $this->verified($id, '60')->assertOk()->assertJsonPath('data.stage', 'verified')->assertJsonPath('data.outcome', 'won');
        $this->on($id, 'lesson', ['text' => 'Ask who uses a seat before it renews', 'language' => 'en'])->assertOk();
        $this->on($id, 'lesson/read', ['is_yes' => true])->assertStatus(403);
        $this->on($id, 'lesson/read', ['is_yes' => true], $this->other)->assertOk()->assertJsonPath('data.stage', 'learned');

        self::assertSame(['estimated' => '80.000000', 'approved' => '80.000000', 'carried_out' => '70.000000', 'measured' => '65.000000', 'verified' => '60.000000'], EnterpriseValue::query()->withoutGlobalScopes()->whereNull('ended_at')->orderBy('id')->pluck('amount_from', 'kind')->sortBy(static fn ($amount, string $kind): int => array_search($kind, EnterpriseValue::KINDS, true))->all());
        $told = $this->look('value', $this->ownBooks, ['end' => '2026-05-16']);
        self::assertSame(['estimated', 'approved', 'carried_out', 'measured', 'verified'], array_keys(self::tiles($told, 'words')), 'Five words and no sum of them.');
        self::assertSame('60 KWD', self::tiles($told, 'words')['verified']);
        self::assertSame([['Ask who uses a seat before it renews', 'Brought something']], array_values(self::rows($this->look('learned', $this->ownBooks), 'lessons', 'lesson', 'outcome')));
        self::assertSame(1, AuditLog::query()->where('action', 'enterprise.improvement.verified')->count());
        // What follows of it a company may choose. How much it is stands on its page and not in the event.
        self::assertSame([['improvement', (string) $id, []]], FabricEvent::query()->withoutGlobalScopes()->where('type', EventType::VALUE_VERIFIED)->get()->map(static fn (FabricEvent $one): array => [$one->about, $one->about_key, $one->facts])->all());

        // Whoever begins with the same cause here is told of it, and nobody elsewhere.
        self::assertSame(['Ask who uses a seat before it renews'], array_column($this->begin('Design tool')['before'], 'lesson'));
        self::assertSame([], $this->begin('Design tool', at: $this->ours)['before']);
    }

    /** Scenario G: seen by two, approved once, carried out by a person, and what it really came to is kept though it is a loss. */
    public function test_a_saving_that_two_saw_is_approved_once_and_its_loss_is_kept(): void
    {
        $id = $this->begin('Campaign tool', 'marketing', '120')['id'];
        self::assertSame($id, $this->begin('campaign tool', 'excellence', '150', by: $this->other)['id']);
        $this->carriedOut($id, '120');
        self::assertSame(1, Approval::query()->withoutGlobalScopes()->where('operation', 'enterprise.improvement.approve')->count());
        $this->measured($id, '20', cost: '50');
        $this->verified($id, '20', cost: '50')->assertOk()->assertJsonPath('data.outcome', 'lost');

        $told = $this->look('value', [$this->ownBooks, $this->ours]);
        self::assertSame(['20 KWD', '50 KWD', '-30 KWD'], self::rows($told, 'costs', 'amount', 'cost', 'net')['word-verified']);
        self::assertSame('~120 KWD', self::tiles($told, 'words')['estimated'], 'What was thought stays as it was thought.');
        self::assertSame(['20 KWD'], self::rows($told, 'companies', 'verified')['company-'.$this->ownBooks->id]);
        self::assertSame(['-'], self::rows($told, 'companies', 'verified')['company-'.$this->ours->id]);
    }

    /** Marketing, operations and treasury see the same: there is one improvement, and what each thought it is worth is read and not added. */
    public function test_what_three_saw_is_one(): void
    {
        $first = $this->begin('Mail tool', 'marketing', '40');
        $second = $this->begin('  MAIL   tool ', 'excellence', '50', by: $this->other);
        $third = $this->begin('mail tool', 'treasury', '45', by: $this->checker);

        self::assertSame([$first['id'], $first['id']], [$second['id'], $third['id']]);
        self::assertSame(['marketing', 'excellence', 'treasury'], $third['areas']);
        self::assertSame(1, EnterpriseImprovement::query()->withoutGlobalScopes()->count());
        self::assertSame('~40 KWD', self::tiles($this->look('value', $this->ownBooks), 'words')['estimated']);
        self::assertSame(['seen_again', 'seen_again', 'opened'], array_column($third['steps'], 'what'));
    }

    public function test_two_that_turn_out_to_be_one_are_joined_by_a_person(): void
    {
        $one = $this->begin('Mail tool', worth: '40')['id'];
        $other = $this->begin('Newsletter seats', worth: '50')['id'];
        $this->on($other, 'overlap', ['with' => $other, 'is' => 'one'])->assertStatus(422);
        $joined = $this->on($other, 'overlap', ['with' => $one, 'is' => 'one'])->assertOk()->json('data');

        self::assertSame([$one, []], [$joined['joined_to']['id'], $joined['may']]);
        self::assertSame('~40 KWD', self::tiles($this->look('value', $this->ownBooks), 'words')['estimated']);
        self::assertSame([], array_values(array_diff($this->read($other)['may'], [])));
    }

    /** Each shares half of its hundred with the others: between 150 and 200, never 300. */
    public function test_three_that_overlap_by_half_count_once(): void
    {
        [$a, $b, $c] = array_map(fn (string $about): int => $this->begin($about, worth: '100')['id'], ['Seats', 'Hours', 'Desks']);

        foreach ([[$b, $a], [$c, $a], [$c, $b]] as [$later, $earlier]) {
            $this->on($later, 'overlap', ['with' => $earlier, 'is' => 'shared', 'share' => '50', 'why' => 'The same people'])->assertOk();
        }

        $told = $this->look('value', $this->ownBooks);
        self::assertSame(['150', '200'], self::span($told, 'words', 'estimated'));
        self::assertSame('shared', $this->read($c)['overlaps'][0]['state']);

        $this->on($b, 'overlap', ['with' => $a, 'is' => 'apart', 'why' => 'Other people'])->assertOk();
        $this->on($c, 'overlap', ['with' => $a, 'is' => 'apart', 'why' => 'Other people'])->assertOk();
        self::assertSame('~250 KWD', self::tiles($this->look('value', $this->ownBooks), 'words')['estimated']);
    }

    public function test_nobody_verifies_what_they_led_carried_out_or_measured(): void
    {
        $id = $this->begin('Help desk seats', worth: '90')['id'];
        $this->on($id, 'hand', ['person' => $this->other->id, 'as' => 'leads'])->assertOk();
        $this->carriedOut($id, '80', yes: $this->checker);
        $worth = ['worth' => $this->worth('60', as: ['note' => 'x', 'beside' => 'y'])];
        $this->on($id, 'verify', $worth, $this->checker)->assertStatus(422)->assertJsonPath('problems', ['not_measured']);
        $this->measured($id, '60');

        $this->on($id, 'verify', $worth)->assertForbidden();
        $this->on($id, 'verify', $worth, $this->other)->assertForbidden();
        self::assertNotContains('verify', $this->read($id, by: $this->other)['may']);
        self::assertContains('verify', $this->read($id, by: $this->checker)['may']);

        // Whoever says by hand what it brought does not confirm it either.
        $this->on($id, 'measure', ['by' => 'person', 'from_day' => '2026-05-10', 'until_day' => '2026-05-15', 'worth' => $this->worth('61', as: ['note' => 'x', 'beside' => 'y'])], $this->checker)->assertOk();
        $this->on($id, 'verify', $worth, $this->checker)->assertForbidden();
        self::assertSame(0, EnterpriseValue::query()->withoutGlobalScopes()->where('kind', 'verified')->count());
    }

    /** To hand it over takes nobody's part in it away. */
    public function test_whoever_ever_led_it_or_was_given_the_work_does_not_verify_it(): void
    {
        $id = $this->begin('Seats', worth: '90', by: $this->other)['id'];
        $this->on($id, 'recommend', ['options' => [['name' => 'End it', 'says' => 'Do without']], 'recommended' => 0, 'worth' => $this->worth('90')], $this->other)->assertOk();
        $this->on($id, 'ask', ['where' => 'approvals'], $this->other)->assertOk();
        $this->answer($this->lastAsked(), $this->insider)->assertOk();
        $third = $this->colleague(['enterprise.view_operations', 'enterprise.view_treasury', 'enterprise.improve', 'enterprise.verify_value']);
        $this->on($id, 'hand', ['person' => $third->id, 'as' => 'does'])->assertOk();
        $this->on($id, 'hand', ['person' => $this->insider->id, 'as' => 'does'])->assertOk();
        $this->on($id, 'carried-out', ['on' => '2026-05-10', 'look_on' => '2026-05-16', 'says' => 'Done', 'worth' => $this->worth('90')])->assertOk();
        $this->measured($id, '90');
        $this->on($id, 'hand', ['person' => $this->insider->id, 'as' => 'leads'], $this->other)->assertOk();

        foreach ([$this->other, $third] as $one) {
            $this->on($id, 'verify', ['worth' => $this->worth('90', as: ['note' => 'x', 'beside' => 'y'])], $one)->assertForbidden();
            self::assertNotContains('verify', $this->read($id, by: $one)['may']);
        }

        $this->verified($id, '90')->assertOk();
    }

    /** Somebody else pressing the button makes it nobody else's. */
    public function test_whoever_leads_it_or_wrote_its_estimate_does_not_approve_it(): void
    {
        $id = $this->begin('Seats', worth: '90')['id'];
        $this->on($id, 'recommend', ['options' => [['name' => 'End it', 'says' => 'Do without']], 'recommended' => 0, 'worth' => $this->worth('90')], $this->checker)->assertOk();
        $this->on($id, 'ask', ['where' => 'approvals'], $this->other)->assertOk();

        foreach ([$this->insider, $this->checker, $this->other] as $one) {
            $this->answer($this->lastAsked(), $one)->assertStatus(422);
        }

        // Handed over while it waits, it was still led by them when it was asked.
        $this->on($id, 'hand', ['person' => $this->other->id, 'as' => 'leads'])->assertOk();
        $this->answer($this->lastAsked(), $this->insider)->assertStatus(422);
        $this->answer($this->lastAsked(), $this->colleague(['enterprise.view_operations', 'enterprise.view_treasury', 'enterprise.improve']))->assertOk();
        self::assertSame('approved', $this->read($id)['stage']);
    }

    public function test_a_loss_stands_as_large_as_what_was_won(): void
    {
        foreach (['Own courier' => '-70', 'Cheaper boxes' => '0', 'Mail tool' => '30'] as $about => $came) {
            $id = $this->begin($about, worth: '100')['id'];
            $this->carriedOut($id, '100');
            $this->measured($id, $came);
            $this->verified($id, $came)->assertOk();
        }

        $told = $this->look('value', $this->ownBooks);
        self::assertSame('-40 KWD', self::tiles($told, 'words')['verified']);
        self::assertSame([['A loss', '-70 KWD'], ['Brought nothing', '0 KWD'], ['Brought something', '30 KWD']], array_values(self::rows($told, 'results', 'outcome', 'verified')));
    }

    /** What it cost is not known, so nothing is told after costs, and nobody takes it for nought. */
    public function test_a_cost_nobody_knows_is_not_nought(): void
    {
        $id = $this->begin('Mail tool', worth: '100')['id'];
        $this->carriedOut($id, '100');
        $this->measured($id, '30', cost: null);
        $this->verified($id, '30', cost: null)->assertOk();
        $told = $this->look('value', $this->ownBooks);

        self::assertSame(['30 KWD', '-', '-'], self::rows($told, 'costs', 'amount', 'cost', 'net')['word-verified']);
        self::assertSame(['~100 KWD', '0 KWD', '~100 KWD'], self::rows($told, 'costs', 'amount', 'cost', 'net')['word-approved']);
    }

    public function test_the_companies_of_a_group_add_up_to_its_sum(): void
    {
        $third = $this->thirdOfOurs();
        $this->begin('Seats', worth: '100');
        $this->begin('Seats', worth: '30', at: $this->ours);
        $this->begin('Desks', worth: '7', at: $third);
        $told = $this->look('value', [$this->ownBooks, $this->ours, $third]);

        self::assertSame('~137 KWD', self::tiles($told, 'words')['estimated']);
        self::assertEqualsCanonicalizing(['~100 KWD', '~30 KWD', '~7 KWD'], array_column(self::rows($told, 'companies', 'estimated'), 0));
    }

    public function test_one_that_rests_on_what_a_reader_may_not_see_is_not_there_for_them(): void
    {
        $case = $this->shortPayout();
        $made = $this->act('leaks/follow', ['kind' => 'case', 'id' => $case->id, 'area' => 'treasury'])->assertCreated()->json('data');
        $clerk = $this->colleague(array_values(array_diff([...self::SEES_WORK, 'enterprise.improve'], ['enterprise.view_treasury'])));

        $this->actingAs($clerk)->getJson("/api/v1/enterprise/companies/{$this->ownBooks->id}/improvements/{$made['id']}")->assertNotFound();
        $told = $this->look('improvements', $this->ownBooks, by: $clerk);
        self::assertSame([], self::rows($told, 'improvements', 'title'));
        self::assertStringContainsString('no right to see: 1', json_encode($told['gaps']));
        self::assertNotSame([], self::rows($this->look('improvements', $this->ownBooks), 'improvements', 'title'));
    }

    public function test_nobody_of_another_company_reaches_one(): void
    {
        $id = $this->begin('Help desk seats', worth: '90')['id'];
        $this->actingAs($this->stranger)->getJson("/api/v1/enterprise/companies/{$this->ownBooks->id}/improvements/{$id}")->assertNotFound();
        $this->actingAs($this->stranger)->getJson("/api/v1/enterprise/companies/{$this->theirs->id}/improvements/{$id}")->assertNotFound();
        $this->act("improvements/{$id}/found", ['lock_version' => 1, 'found' => 'x'], at: $this->ours)->assertNotFound();
        $this->act("improvements/{$id}/found", [], at: $this->ours)->assertNotFound();
        self::assertSame([], self::rows($this->look('improvements', $this->ours), 'improvements', 'title'));
    }

    /** Read twice at one moment and written twice: the second is told that it moved. */
    public function test_two_at_once_do_not_write_over_each_other(): void
    {
        $its = $this->begin('Help desk seats');
        $this->act("improvements/{$its['id']}/found", ['lock_version' => $its['lock_version'], 'found' => 'One'])->assertOk();
        $this->act("improvements/{$its['id']}/found", ['lock_version' => $its['lock_version'], 'found' => 'Other'], $this->other)->assertStatus(409);
        self::assertSame('One', $this->read($its['id'])['found']);
        self::assertSame(0, EnterpriseImprovementLink::query()->withoutGlobalScopes()->count());
    }

    public function test_what_the_center_saw_is_a_question_until_somebody_begins_with_it(): void
    {
        $shop = $this->giveSource($this->accountOf($this->ownBooks), $this->ownBooks);
        $this->takeIn($shop, 'resources', [['key' => 'r1', 'kind' => 'seat_plan', 'name' => 'Desk Tool', 'state' => 'on', 'seats' => 10, 'seats_used' => 2, 'price_month' => '50', 'currency' => 'USD']]);
        $seen = fn (): array => array_values(array_filter($this->look('improvements', $this->ownBooks)['blocks']['ideas']['rows'] ?? [], static fn (array $one): bool => str_contains((string) json_encode($one), 'Desk Tool')));
        $idea = $seen()[0];
        parse_str((string) parse_url($idea['link'], PHP_URL_QUERY), $with);

        self::assertSame([(string) $this->ownBooks->id, 'paid_without_use', 'technology'], [$with['entity'], $with['cause'], $with['area']]);
        self::assertSame(0, EnterpriseImprovement::query()->count(), 'Nothing begins because the center saw it.');

        $this->act('improvements', ['kind' => 'saving', 'cause' => $with['cause'], 'about' => $with['about'], 'area' => $with['area'], 'title' => $with['title'], 'from_day' => '2026-05-01', 'until_day' => '2026-05-31'])->assertCreated();
        self::assertSame([], $seen());
        // Who may not begin one is not asked to.
        self::assertArrayNotHasKey('ideas', $this->look('improvements', $this->ownBooks, by: $this->colleague([...self::SEES_WORK]))['blocks']);
    }
}
