<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Talk;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Chat\AskedAbout;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Permission;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceMeetingItem;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TalkInAnOffice;
use Tests\TestCase;

/** An employee, an assistant and a meeting in the one conversation of the platform, where no model is set up at all. */
final class InTheOneConversationTest extends TestCase
{
    use RefreshDatabase;
    use TalkInAnOffice;

    private WorkforceDeployment $layla;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTalk();
        $this->layla = $this->employ($this->oursOffice);
    }

    #[Test]
    public function an_employee_tells_of_its_own_work_out_of_its_records(): void
    {
        $this->take($this->given($this->layla, ['title' => 'Bring the figures']));
        $done = $this->given($this->layla, ['title' => 'Margin of gloves']);
        $this->cameOut($done);
        $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($done->id)->update(['stage' => 'completed', 'stage_at' => now()]));

        $doing = $this->ask($this->insider, 'What are you working on?');
        self::assertStringContainsString('Bring the figures', self::saidIn($doing));
        self::assertStringNotContainsString('Margin of gloves', self::saidIn($doing));
        self::assertStringContainsString('Bring the figures', self::saidIn($this->ask($this->insider, 'ماذا تعمل الآن؟')));
        self::assertStringContainsString('The margin fell by 4 points.', self::saidIn($this->ask($this->insider, 'What came out as a result?')));
        self::assertStringContainsString('sources 0', self::saidIn($this->ask($this->insider, 'What evidence do you have?')));
        self::assertStringContainsString('I am an AI employee and not a person.', self::saidIn($this->ask($this->insider, 'Who are you?')));
        self::assertSame(0, AiMessage::query()->whereNotNull('ai_model_id')->count());
    }

    #[Test]
    public function what_it_cannot_answer_it_offers_to_take_as_work_and_one_offer_is_one_piece_of_work(): void
    {
        $answer = $this->ask($this->insider, 'Compare our two glove suppliers');
        $offer = array_values(array_filter($answer->json('data.message.blocks'), static fn (array $one): bool => $one['type'] === 'offer'))[0];
        self::assertSame(["/workforce/offices/{$this->oursOffice->id}/employees/{$this->layla->id}/work", true], [$offer['path'], $offer['can_make']]);
        self::assertSame(0, $this->pastTheDoors(static fn (): int => WorkforceOrder::query()->count()));

        $body = $offer['parameters'] + ['offered_in' => $answer->json('data.message.id')];
        $first = $this->callAs($this->insider, 'POST', '/api/v1'.$offer['path'], $body)->assertCreated()->json('data.id');
        $this->callAs($this->insider, 'POST', '/api/v1'.$offer['path'], $body)->assertOk()->assertJsonPath('data.id', $first);

        // Whoever may not give work is told so before they press, and by the address as well.
        $reader = $this->colleague([P::WORKFORCE_USE_AI, P::AI_USE]);
        $offer = array_values(array_filter($this->ask($reader, 'Compare our two glove suppliers')->json('data.message.blocks'), static fn (array $one): bool => $one['type'] === 'offer'))[0];
        self::assertFalse($offer['can_make']);
        $this->callAs($reader, 'POST', '/api/v1'.$offer['path'], $offer['parameters'])->assertForbidden();
        $this->callAs($this->colleague(), 'POST', '/api/v1'.$offer['path'], $offer['parameters'])->assertForbidden();
    }

    #[Test]
    public function what_a_result_takes_to_be_read_is_asked_when_it_is_told_and_again_when_the_turn_is_opened(): void
    {
        $done = $this->given($this->layla, ['title' => 'Margin of gloves']);
        $this->cameOut($done, needs: [P::LEGAL_VIEW, P::WORKFORCE_VIEW_COSTS]);
        $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($done->id)->update(['stage' => 'completed', 'stage_at' => now()]));

        $reader = $this->colleague([P::WORKFORCE_USE_AI, P::AI_USE]);
        self::assertStringNotContainsString('fell by 4', self::saidIn($this->ask($reader, 'What came out as a result?')));

        $told = $this->ask($this->insider, 'What came out as a result?');
        $turn = AiMessage::query()->findOrFail($told->json('data.message.id'));
        self::assertEqualsCanonicalizing([P::WORKFORCE_VIEW, P::WORKFORCE_USE_AI, P::LEGAL_VIEW, P::WORKFORCE_VIEW_COSTS], $turn->required_permissions);
        self::assertSame([(int) $this->ours->id], $turn->legal_entity_ids);
        self::assertStringContainsString('do not have the permission to see costs', self::saidIn($this->ask($reader, 'What did your work cost?')));
    }

    #[Test]
    public function an_answer_that_names_what_its_reader_saw_as_an_approver_or_out_of_the_trail_closes_with_that_right(): void
    {
        $meeting = $this->meet(['people' => [(int) $this->owner->id]]);
        $order = $this->take($this->given($this->layla, ['title' => 'Terms of the harbour']));
        $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($order->id)->update(['meeting_id' => $meeting->id]));

        $stranger = $this->colleague([P::WORKFORCE_USE_AI, P::AI_USE]);
        self::assertStringNotContainsString('Terms of the harbour', self::saidIn($this->ask($stranger, 'What are you working on?')));
        // Whoever called the meeting has a part in it, and rests on no right of others.
        $own = AiMessage::query()->findOrFail($this->ask($this->insider, 'What are you working on?')->json('data.message.id'));
        self::assertSame([], array_intersect([P::WORKFORCE_VIEW_AUDIT, P::WORKFORCE_GOVERN], $own->required_permissions));

        foreach ([P::WORKFORCE_VIEW_AUDIT, P::WORKFORCE_GOVERN] as $right) {
            $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($order->id)->update($right === P::WORKFORCE_GOVERN ? ['stage' => 'needs_approval', 'awaits' => 'approval', 'stage_reason' => 'needs_an_approval'] : []));
            $reader = $this->colleague([P::WORKFORCE_USE_AI, P::AI_USE, $right]);
            $answer = $this->ask($reader, $right === P::WORKFORCE_GOVERN ? 'What is holding you up?' : 'What are you working on?');
            self::assertStringContainsString('Terms of the harbour', self::saidIn($answer));
            $turn = AiMessage::query()->findOrFail($answer->json('data.message.id'));
            self::assertContains($right, $turn->required_permissions);
            $read = fn (): string => (string) json_encode($this->callAs(User::query()->findOrFail($reader->id), 'GET', '/api/v1/ai/conversations/'.$turn->ai_conversation_id)->assertOk()->json('data'));
            self::assertStringContainsString('Terms of the harbour', $read());

            $reader->permissionOverrides()->detach(Permission::query()->where('key', $right)->value('id'));
            self::assertStringNotContainsString('Terms of the harbour', $read(), $right);
        }

        // A talk about a meeting somebody opened out of the trail alone.
        $auditor = $this->colleague([P::WORKFORCE_USE_AI, P::AI_USE, P::WORKFORCE_VIEW_AUDIT]);
        $told = $this->askAbout($auditor, AskedAbout::MEETING, (int) $meeting->id, 'Who pays the freight?')->assertCreated();
        self::assertContains(P::WORKFORCE_VIEW_AUDIT, AiMessage::query()->findOrFail($told->json('data.message.id'))->required_permissions);
    }

    #[Test]
    public function whoever_may_not_speak_with_somebody_is_told_the_same_as_for_one_that_is_not_there(): void
    {
        $theirs = $this->employ($this->theirsOffice);
        $of = fn (User $who, int $id): array => $this->askAbout($who, AskedAbout::EMPLOYEE, $id, 'What are you doing?')->assertUnprocessable()->json('errors');
        $none = $of($this->insider, 999999);

        self::assertSame($none, $of($this->insider, (int) $theirs->id));
        self::assertSame($none, $of($this->colleague([P::AI_USE]), (int) $this->layla->id));
        $this->turnTheWorkforce(false);
        self::assertSame($none, $of($this->insider, (int) $this->layla->id));
        self::assertSame(0, AiConversation::query()->count());
    }

    #[Test]
    public function what_a_person_writes_in_a_meeting_is_laid_before_it_only_when_they_are_in_it(): void
    {
        $second = $this->colleague([P::WORKFORCE_USE_AI, P::AI_USE]);
        $meeting = $this->meet(['people' => [(int) $second->id], 'keepsWords' => true]);
        $url = "/api/v1/workforce/offices/{$this->oursOffice->id}/meetings/{$meeting->id}";
        $items = fn (): array => $this->pastTheDoors(static fn (): array => WorkforceMeetingItem::query()->orderBy('id')->get(['kind', 'words', 'by_user_id'])->map(static fn ($one): array => [$one->kind, $one->words, $one->by_user_id])->all());

        self::assertStringContainsString('You have not joined this meeting', self::saidIn($this->askAbout($second, AskedAbout::MEETING, (int) $meeting->id, 'I think it is the freight')->assertCreated()));
        self::assertSame([], $items());

        $this->callAs($second, 'POST', "$url/join", ['agrees_to_keep' => true])->assertOk();
        $this->askAbout($second, AskedAbout::MEETING, (int) $meeting->id, 'I think it is the freight')->assertCreated();
        self::assertStringContainsString('No AI employee has given its part yet.', self::saidIn($this->askAbout($second, AskedAbout::MEETING, (int) $meeting->id, 'Who pays the freight?')));
        self::assertSame([['said', 'I think it is the freight', (int) $second->id], ['question', 'Who pays the freight?', (int) $second->id]], $items());

        $this->askAbout($this->colleague([P::WORKFORCE_USE_AI, P::AI_USE]), AskedAbout::MEETING, (int) $meeting->id, 'Let me in')->assertUnprocessable();
    }

    #[Test]
    public function the_page_beside_the_talk_tells_the_same_and_who_may_give_work(): void
    {
        $this->take($this->given($this->layla, ['title' => 'Bring the figures']));
        $url = "/api/v1/workforce/offices/{$this->oursOffice->id}/employees/{$this->layla->id}/talk";
        $this->callAs($this->insider, 'GET', $url)->assertOk()->assertJsonPath('data.context', ['kind' => 'workforce_employee', 'id' => (string) $this->layla->id])->assertJsonPath('data.doing.0.title', 'Bring the figures')->assertJsonPath('data.may', ['give_work']);
        $this->callAs($this->colleague([P::WORKFORCE_USE_AI]), 'GET', $url)->assertOk()->assertJsonPath('data.may', [])->assertJsonPath('data.cost', null)->assertJsonPath('data.why_not.code', 'not_yours_to_give');
    }

    #[Test]
    public function one_persona_in_two_offices_tells_each_of_its_own_and_a_company_that_is_lost_takes_its_turns_with_it(): void
    {
        $persona = $this->pastTheDoors(fn (): WorkforceEmployee => WorkforceEmployee::query()->create(['kind' => WorkforceEmployee::SHARED, 'name_en' => 'Nora', 'name_ar' => 'نورة', 'title_en' => 'Analyst', 'title_ar' => 'محللة', 'look' => [], 'created_by' => $this->owner->id]));
        $sides = [];
        $behind = CompanyAuthority::companiesBehind($this->twoBooksOffice->companyIds()[0]);
        $this->insider->companies()->attach($behind);

        foreach ([['oursOffice', 'Alderbrook'], ['twoBooksOffice', 'Birchwood']] as [$office, $mark]) {
            $who = $this->employ($this->{$office}, employee: $persona);
            $done = $this->giveWork($who, ['title' => 'Margin of '.$mark], $this->owner, $this->{$office})->order;
            $this->cameOut($done, $mark.' fell by 4 points.');
            $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($done->id)->update(['stage' => 'completed', 'stage_at' => now()]));
            $sides[$mark] = $who;
        }

        // One person of both offices asks the same of the same persona, in one conversation.
        $first = $this->askAbout($this->insider, AskedAbout::EMPLOYEE, (int) $sides['Alderbrook']->id, 'What came out as a result?')->assertCreated();
        $talk = (int) $first->json('data.conversation.id');
        $second = $this->askAbout($this->insider, AskedAbout::EMPLOYEE, (int) $sides['Birchwood']->id, 'What came out as a result?', ['conversation_id' => $talk])->assertCreated();
        self::assertSame($talk, (int) $second->json('data.conversation.id'));
        self::assertSame([true, false], [str_contains(self::saidIn($first), 'Alderbrook fell'), str_contains(self::saidIn($first), 'Birchwood')]);
        self::assertSame([false, true], [str_contains(self::saidIn($second), 'Alderbrook'), str_contains(self::saidIn($second), 'Birchwood fell')]);

        // The second company is taken away. Its half of the talk goes with it, and the other half stays.
        $this->insider->companies()->detach($behind);
        $this->app->forgetScopedInstances();
        $kept = (string) $this->callAs(User::query()->findOrFail($this->insider->id), 'GET', '/api/v1/ai/conversations/'.$talk)->assertOk()->getContent();
        self::assertStringContainsString('Alderbrook fell', $kept);
        self::assertStringNotContainsString('Birchwood', $kept);
        $this->askAbout(User::query()->findOrFail($this->insider->id), AskedAbout::EMPLOYEE, (int) $sides['Birchwood']->id, 'What came out as a result?', ['conversation_id' => $talk])->assertUnprocessable();
    }

    private function ask(User $person, string $question): TestResponse
    {
        return $this->askAbout($person, AskedAbout::EMPLOYEE, (int) $this->layla->id, $question)->assertCreated();
    }
}
