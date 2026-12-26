<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Talk;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Governance\Resolver;
use App\Domain\Workforce\Missing\EmptyPurse;
use App\Domain\Workforce\Missing\NoPulse;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Talk\AsksForAMeeting;
use App\Domain\Workforce\Talk\ListensToARecording;
use App\Domain\Workforce\Talk\MessagesAColleague;
use App\Domain\Workforce\Talk\NotifiesItsPerson;
use App\Domain\Workforce\Talk\SpeaksAloud;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceMessage;
use App\Models\WorkforceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TalkInAnOffice;
use Tests\TestCase;

/** The skills of this piece: writing to a colleague, telling its person, and the two no office has a voice for. */
final class SkillsOfTalkTest extends TestCase
{
    use RefreshDatabase;
    use TalkInAnOffice;

    private WorkforceDeployment $layla;

    private WorkforceDeployment $omar;

    private WorkforceOrder $work;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTalk();
        $this->layla = $this->employ($this->oursOffice);
        $this->omar = $this->employ($this->oursOffice, as: ['name_en' => 'Omar', 'name_ar' => 'عمر']);
        $this->work = $this->take($this->given($this->layla));
    }

    #[Test]
    public function what_it_asks_a_colleague_is_work_and_what_it_tells_is_a_note_and_both_happen_once(): void
    {
        $note = $this->use(MessagesAColleague::class, ['to' => (int) $this->omar->id, 'words' => 'The list is ready.']);
        $asked = $this->use(MessagesAColleague::class, ['to' => (int) $this->omar->id, 'words' => 'What did they cost?']);
        $again = $this->use(MessagesAColleague::class, ['to' => (int) $this->omar->id, 'words' => 'What did they cost?']);

        self::assertSame([true, true, $asked->made], [$note->isDone(), $asked->isDone(), $again->made]);
        self::assertSame([['note', null], ['request', (int) $this->omar->id]], $this->pastTheDoors(static fn (): array => WorkforceMessage::query()->whateverItNeeds()->with('askedOrder')->orderBy('id')->get()->map(static fn (WorkforceMessage $one): array => [$one->kind, $one->askedOrder?->deployment_id])->all()));
        self::assertSame('receiver_not_found', $this->use(MessagesAColleague::class, ['to' => 999999, 'words' => 'Hello'])->why);
    }

    #[Test]
    public function its_person_is_told_inside_the_platform(): void
    {
        $told = $this->use(NotifiesItsPerson::class, ['words' => 'The list is ready.']);
        self::assertSame('The person was told inside the platform.', $told->words['en']);
        $this->callAs($this->insider, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/messages")->assertOk()->assertJsonPath('data.0.from.being', 'ai')->assertJsonPath('data.0.words', 'The list is ready.');
    }

    #[Test]
    public function whoever_may_only_tell_its_person_something_writes_to_nobody_else(): void
    {
        $noura = $this->employ($this->oursOffice, ['level' => 2, 'permissions' => [P::WORKFORCE_VIEW]], ['name_en' => 'Noura', 'name_ar' => 'نورة']);
        $work = $this->take($this->given($noura));
        // Here the ceiling itself decides, and not the one that says yes to everything in the other tests.
        $this->app->bind(Capabilities::class, Resolver::class);

        self::assertTrue($this->use(NotifiesItsPerson::class, ['words' => 'The list is ready.'], $noura, $work)->isDone());
        self::assertSame('level_too_low', $this->use(MessagesAColleague::class, ['to' => (int) $this->omar->id, 'words' => 'The list is ready.'], $noura, $work)->why);
        self::assertSame(1, $this->pastTheDoors(static fn (): int => WorkforceMessage::query()->whateverItNeeds()->where('from_deployment_id', $noura->id)->count()));
    }

    #[Test]
    public function it_asks_its_person_for_a_meeting_and_invites_nobody(): void
    {
        $asked = $this->use(AsksForAMeeting::class, ['about' => 'Gloves', 'why' => 'To choose a supplier']);
        self::assertTrue($asked->isDone());
        self::assertSame($asked->made, $this->use(AsksForAMeeting::class, ['about' => 'Gloves again', 'why' => 'To choose'])->made);

        $url = "/api/v1/workforce/offices/{$this->oursOffice->id}/meetings/{$asked->made[0]['id']}";
        $this->callAs($this->insider, 'GET', $url)->assertOk()->assertJsonPath('data.state', 'asked')->assertJsonPath('data.asked_by.being', 'ai')->assertJsonPath('data.may', ['agree', 'decline'])->assertJsonCount(1, 'data.minutes.people');
        $this->callAs($this->insider, 'POST', "$url/decline", ['seen' => 1, 'why' => 'A message is enough'])->assertOk()->assertJsonPath('data.state', 'declined');

        // A no is told to it as a no. Another matter in the same work can be asked for.
        self::assertSame('the_person_said_no', $this->use(AsksForAMeeting::class, ['about' => 'Gloves', 'why' => 'To choose a supplier'])->why);
        $other = $this->use(AsksForAMeeting::class, ['about' => 'The rent', 'why' => 'It ends in March']);
        self::assertTrue($other->isDone());
        self::assertSame(['The rent', 'asked'], $this->pastTheDoors(static fn (): array => array_values(WorkforceMeeting::query()->findOrFail($other->made[0]['id'])->only(['subject', 'state']))));
    }

    #[Test]
    public function where_there_is_no_voice_the_office_says_so_in_words(): void
    {
        foreach ([ListensToARecording::class => 'recordings_are_not_kept', SpeaksAloud::class => 'no_voice_speaks_here'] as $skill => $why) {
            $standing = app($skill)->standing($this->oursOffice);
            self::assertSame([false, $why], [$standing->ready, $standing->why]);
            self::assertNotSame("workforce_talk.why.$why", __("workforce_talk.why.$why", locale: 'ar'));
        }
    }

    #[Test]
    public function words_go_when_those_of_a_conversation_would_and_never_from_work_that_is_open(): void
    {
        AiSettings::put('ai.conversations_kept_days', 30);
        $done = $this->given($this->omar, ['title' => 'Over']);
        [$open, $over] = [$this->written($this->insider, 'Of open work', ['about' => ['order', (int) $this->work->id]]), $this->written($this->insider, 'Of work that is over', ['about' => ['order', (int) $done->id]])];
        $this->pastTheDoors(static fn () => WorkforceOrder::query()->whereKey($done->id)->update(['stage' => 'completed']));

        $this->travel(29)->days();
        $this->artisan('premier:workforce-talk')->assertSuccessful();
        $words = fn (): array => $this->pastTheDoors(static fn (): array => WorkforceMessage::query()->whereKey([$open->id, $over->id])->orderBy('id')->pluck('words')->all());
        self::assertSame(['Of open work', 'Of work that is over'], $words());
        $this->travel(2)->days();
        $this->artisan('premier:workforce-talk')->assertSuccessful();
        self::assertSame(['Of open work', null], $words());
    }

    /** @param  array<string, mixed>  $input */
    private function use(string $skill, array $input, ?WorkforceDeployment $by = null, ?WorkforceOrder $for = null): SkillResult
    {
        return $this->inOffice($this->oursOffice, $this->insider, fn (): SkillResult => app($skill)->run(new SkillCall($this->as($by ?? $this->layla, $for ?? $this->work), $input, new NoPulse, new EmptyPurse)));
    }
}
