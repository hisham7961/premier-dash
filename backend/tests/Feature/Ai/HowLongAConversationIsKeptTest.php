<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Chat\ConversationsKept;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Severity;
use App\Models\AiAttachment;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiSpend;
use App\Models\AuditLog;
use App\Models\LegalExecutiveRun;
use App\Models\StrategyDecision;
use App\Models\StrategyMeeting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\OfficeWorld;
use Tests\Support\SpeaksAsTold;
use Tests\TestCase;

/**
 * Conversations stay without an end until somebody sets one, and then go whole on their day.
 *
 * It is ten in the morning in Kuwait on 15 July 2026. A period of 30 days therefore keeps whatever was said from
 * the 15th of June on, which begins there at 21:00 UTC on the 14th.
 */
final class HowLongAConversationIsKeptTest extends TestCase
{
    use OfficeWorld;
    use RefreshDatabase;

    private const WAY = '/api/v1/ai/conversations-kept';

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardFrom(permissions: [...self::READS_ALL, P::AI_USE, P::STRATEGY_USE_AI]);
        $this->speaking([SpeaksAsTold::class], static fn (): BriefPart => self::section(self::fact('A rival opened next door', Severity::HIGH, link: '/strategy/competitors/3')));
        CarbonImmutable::setTestNow('2026-07-15 07:00:00');
        Storage::fake('local');
    }

    /** @param  string  $last  when its last word was said, in UTC */
    private function talk(string $last, ?User $whose = null): AiConversation
    {
        $one = AiConversation::query()->create(['user_id' => ($whose ?? $this->insider)->id, 'title' => 'What does Gulf Medical owe us', 'company_ids' => [$this->books['ours']->id], 'last_message_at' => $last]);
        $one->forceFill(['created_at' => '2026-01-01 08:00:00'])->save();

        foreach ([AiMessage::USER, AiMessage::ASSISTANT] as $role) {
            $one->messages()->create(['role' => $role, 'content' => 'What does Gulf Medical owe us', 'company_ids' => [$this->books['ours']->id]])->forceFill(['created_at' => $last])->save();
        }

        return $one;
    }

    private function keep(?int $days): void
    {
        $this->callAs($this->owner, 'PUT', self::WAY, ['days' => $days, 'because' => 'What is old is not read again'])->assertOk()->assertJsonPath('data.days', $days);
    }

    private function at(string $path): string
    {
        return '/api/v1/strategy/companies/'.$this->ours->id.'/'.$path;
    }

    /** @return list<int> */
    private function left(): array
    {
        return AiConversation::query()->orderBy('id')->pluck('id')->all();
    }

    private function manyOld(int $many): void
    {
        $said = '2026-05-01 08:00:00';
        DB::table('ai_conversations')->insert(array_fill(0, $many, ['user_id' => $this->insider->id, 'company_ids' => '[]', 'last_message_at' => $said, 'created_at' => $said, 'updated_at' => $said]));
    }

    #[Test]
    public function without_a_period_nothing_ends_however_old_it_is(): void
    {
        $old = $this->talk('2020-01-01 08:00:00');

        $this->callAs($this->owner, 'GET', self::WAY)->assertOk()->assertJsonPath('data.days', null)->assertJsonPath('data.outlook.would_go', 0);
        $this->artisan('premier:prune-conversations')->assertSuccessful();
        self::assertSame([$old->id], $this->left());
        $this->callAs($this->insider, 'GET', '/api/v1/ai/conversations')->assertOk()->assertJsonPath('meta.kept_days', null)->assertJsonPath('data.0.goes_on', null);
    }

    #[Test]
    public function before_it_is_set_the_page_says_how_many_would_go_and_nothing_about_them(): void
    {
        $this->talk('2026-06-14 20:59:59');
        $this->talk('2026-06-14 21:00:00');
        $this->talk('2026-07-14 08:00:00', $this->owner);

        $told = $this->callAs($this->owner, 'GET', self::WAY.'/outlook?days=30')->assertOk();
        $told->assertExactJson(['data' => ['days' => null, 'least' => 30, 'most' => 3650, 'outlook' => ['days' => 30, 'before' => '2026-06-16', 'would_go' => 2, 'still_needed' => 0, 'first_night' => '2026-07-16', 'a_night' => 5000]]]);
        self::assertCount(3, $this->left());
        self::assertNull(app(ConversationsKept::class)->days());

        // The night that was named takes what was counted.
        $this->keep(30);
        CarbonImmutable::setTestNow('2026-07-15 23:40:00');
        self::assertSame(['gone' => 2, 'could_not' => 0, 'left' => 0], app(ConversationsKept::class)->takeAway());
    }

    #[Test]
    public function fewer_than_thirty_days_are_refused_wherever_they_are_asked_for(): void
    {
        $this->callAs($this->owner, 'GET', self::WAY.'/outlook?days=29')->assertUnprocessable()->assertJsonPath('problems', ['too_short']);
        $this->callAs($this->owner, 'PUT', self::WAY, ['days' => 29, 'because' => 'Shorter is better'])->assertUnprocessable()->assertJsonPath('problems', ['too_short']);
        self::assertNull(app(ConversationsKept::class)->days());
    }

    #[Test]
    public function it_is_set_by_whoever_administers_the_assistant_with_password_and_reason_and_stands_on_the_trail(): void
    {
        $set = ['days' => 90, 'because' => 'Agreed with the lawyer'];
        $this->callAs($this->insider, 'PUT', self::WAY, $set)->assertForbidden();
        $this->callAs($this->insider, 'GET', self::WAY)->assertForbidden();
        self::assertNotSame(200, $this->callAs($this->owner, 'PUT', self::WAY, $set, freshPassword: false)->getStatusCode());
        $this->callAs($this->owner, 'PUT', self::WAY, ['days' => 90])->assertUnprocessable();
        self::assertNull(app(ConversationsKept::class)->days());

        $this->callAs($this->owner, 'PUT', self::WAY, $set)->assertOk();
        $entry = AuditLog::query()->where('action', ConversationsKept::CHANGED)->sole();
        self::assertSame([$this->owner->id, null, 90, 'Agreed with the lawyer'], [$entry->user_id, $entry->changes['days']['from'], $entry->changes['days']['to'], $entry->context['because']]);
        $this->callAs($this->owner, 'PUT', self::WAY, $set)->assertUnprocessable()->assertJsonPath('problems', ['nothing_changes']);
    }

    #[Test]
    public function what_is_past_its_day_goes_whole_and_the_ledger_and_the_trail_stay(): void
    {
        $gone = $this->talk('2026-06-14 20:59:59');
        $stays = $this->talk('2026-06-14 21:00:00');
        $file = AiAttachment::query()->create([
            'ai_conversation_id' => $gone->id, 'user_id' => $this->insider->id, 'original_name' => 'list.csv', 'extension' => 'csv', 'kind' => 'table', 'path' => 'ai/list.csv', 'mime' => 'text/csv', 'bytes' => 3,
            'sha256' => str_repeat('a', 64), 'state' => AiAttachment::EXTRACTED, 'company_ids' => [$this->books['ours']->id], 'created_at' => '2026-05-01 08:00:00',
        ]);
        Storage::disk('local')->put('ai/list.csv', 'abc');
        $gone->messages()->first()->sources()->create(['kind' => 'customer', 'label' => 'Gulf Medical']);
        AiSpend::query()->create(['user_id' => $this->insider->id, 'state' => 'settled', 'estimated_cost' => '0.010000', 'actual_cost' => '0.010000', 'cost_known' => true, 'purpose' => 'chat', 'reserved_at' => now()]);
        $this->keep(30);

        $this->artisan('premier:prune-conversations', ['--dry-run' => true])->expectsOutputToContain('1 conversation(s) past 30 days')->assertSuccessful();
        self::assertCount(2, $this->left());
        $this->artisan('premier:prune-conversations')->assertSuccessful();

        self::assertSame([$stays->id], $this->left());
        self::assertSame([2, 0, 0], [AiMessage::query()->count(), DB::table('ai_message_sources')->count(), AiAttachment::query()->whereKey($file->id)->count()]);
        Storage::disk('local')->assertMissing('ai/list.csv');
        self::assertSame(1, AiSpend::query()->count());
        self::assertSame(['days' => 30, 'gone' => 1, 'could_not' => 0], AuditLog::query()->where('action', ConversationsKept::TAKEN)->sole()->context);
        self::assertStringNotContainsString('Gulf Medical', (string) AuditLog::query()->get()->toJson());

        // Run again it finds nothing, and says nothing.
        $this->artisan('premier:prune-conversations')->assertSuccessful();
        self::assertSame(1, AuditLog::query()->where('action', ConversationsKept::TAKEN)->count());
    }

    #[Test]
    public function a_night_takes_so_many_and_the_next_one_goes_on(): void
    {
        [$first, $second, $third] = [$this->talk('2026-01-01 08:00:00'), $this->talk('2026-01-02 08:00:00'), $this->talk('2026-01-03 08:00:00')];
        $this->keep(30);
        $kept = app(ConversationsKept::class);

        self::assertSame(['gone' => 2, 'could_not' => 0, 'left' => 1], $kept->takeAway(2));
        self::assertSame([$third->id], $this->left());
        self::assertSame(['gone' => 1, 'could_not' => 0, 'left' => 0], $kept->takeAway(2));
    }

    #[Test]
    public function a_period_that_is_lifted_or_made_longer_while_the_night_runs_holds_from_the_next_piece_on(): void
    {
        foreach ([null, 365] as $to) {
            $this->manyOld(201);
            $this->keep(30);
            $heard = false;
            AuditLog::created(function (AuditLog $entry) use (&$heard, $to): void {
                if (! $heard && $entry->action === ConversationsKept::TAKEN) {
                    $heard = true;
                    app(ConversationsKept::class)->set($to, 'Not after all', $this->owner);
                }
            });

            self::assertSame(['gone' => 200, 'could_not' => 0, 'left' => 0], app(ConversationsKept::class)->takeAway());
            self::assertCount(1, $this->left());
            AiConversation::query()->toBase()->delete();
        }
    }

    #[Test]
    public function every_piece_a_night_took_is_on_the_trail_also_when_the_night_does_not_come_to_its_end(): void
    {
        $this->manyOld(205);
        $this->keep(30);
        $taken = 0;
        $stops = true;
        // The third conversation of the second piece: the two before it come back with it.
        DB::listen(static function (QueryExecuted $asked) use (&$taken, &$stops): void {
            if ($stops && str_starts_with($asked->sql, 'delete from "ai_conversations"') && ++$taken === 203) {
                $stops = false;
                throw new DeadlockException('The worker was stopped.');
            }
        });
        $told = static fn (): array => AuditLog::query()->where('action', ConversationsKept::TAKEN)->orderBy('id')->get()->map(static fn (AuditLog $one): int => $one->context['gone'])->all();

        try {
            app(ConversationsKept::class)->takeAway();
            self::fail('It came to its end.');
        } catch (DeadlockException) {
            self::assertSame([5, [200]], [count($this->left()), $told()]);
        }

        app(ConversationsKept::class)->takeAway();
        self::assertSame([0, [200, 5]], [count($this->left()), $told()]);
    }

    #[Test]
    public function whoever_has_one_that_is_long_past_the_period_reads_the_night_that_comes(): void
    {
        $this->talk('2026-01-01 08:00:00');
        $this->keep(30);
        $day = fn (): ?string => $this->callAs($this->insider, 'GET', '/api/v1/ai/conversations')->json('data.0.goes_on');

        self::assertSame('2026-07-16', $day());
        // One in the morning, before the night has begun its work.
        CarbonImmutable::setTestNow('2026-07-15 22:00:00');
        self::assertSame('2026-07-16', $day());
    }

    #[Test]
    public function a_question_or_a_file_of_today_keeps_the_conversation_it_was_put_into(): void
    {
        $asked = $this->talk('2026-01-01 08:00:00');
        $asked->messages()->create(['role' => AiMessage::USER, 'content' => 'And now?', 'company_ids' => [], 'created_at' => now()]);
        $this->keep(30);

        self::assertSame(['gone' => 0, 'could_not' => 0, 'left' => 0], app(ConversationsKept::class)->takeAway());
    }

    #[Test]
    public function what_still_runs_keeps_its_conversation_and_says_afterwards_that_it_is_gone(): void
    {
        CarbonImmutable::setTestNow('2026-07-05 07:00:00');
        $this->briefOf('2026-07-04');
        $meeting = $this->callAs($this->insider, 'POST', $this->officeAt('/meetings'))->assertCreated()->json('data.id');
        [$inMeeting, $inReview, $inDecision] = [$this->talk('2026-07-05 07:00:00'), $this->talk('2026-07-05 07:00:00'), $this->talk('2026-07-05 07:00:00')];
        $inMeeting->messages()->update(['asked_about' => ['kind' => 'strategy_company', 'id' => (string) $this->ours->id]]);
        $this->callAs($this->insider, 'PUT', $this->officeAt("/meetings/{$meeting}/conversation"), ['conversation_id' => $inMeeting->id])->assertOk();
        $review = new LegalExecutiveRun;
        $review->forceFill(['legal_entity_id' => $this->ours->id, 'slot' => 'asked:1', 'cause' => 'asked', 'on_behalf_of' => $this->insider->id, 'period_from' => '2026-07-01', 'period_to' => '2026-07-05', 'days_ahead' => 30, 'state' => 'queued', 'ai_conversation_id' => $inReview->id])->save();

        $offer = ['kind' => 'pricing', 'language' => 'en', 'question' => 'Do we raise the price of the serum?'];
        $foreign = $this->talk('2026-07-05 07:00:00', $this->owner);
        $this->callAs($this->insider, 'POST', $this->at('decisions'), [...$offer, 'conversation_id' => $foreign->id])->assertNotFound();
        $foreign->delete();
        $decision = $this->callAs($this->insider, 'POST', $this->at('decisions'), [...$offer, 'conversation_id' => $inDecision->id])->assertCreated();
        self::assertStringContainsString('conversation='.$inDecision->id, (string) $decision->json('data.conversation.link'));
        $this->callAs($this->owner, 'GET', $this->at('decisions/'.$decision->json('data.id')))->assertOk()->assertJsonPath('data.conversation', null);

        $this->keep(30);
        CarbonImmutable::setTestNow('2026-09-01 07:00:00');
        $this->callAs($this->owner, 'GET', self::WAY)->assertJsonPath('data.outlook.would_go', 0)->assertJsonPath('data.outlook.still_needed', 3);
        self::assertSame(0, app(ConversationsKept::class)->takeAway()['gone']);
        $listed = $this->callAs($this->insider, 'GET', '/api/v1/ai/conversations')->assertJsonPath('meta.kept_days', 30)->json('data');
        // Said on 5 July, kept for thirty whole days after it, gone on the 5th of August.
        self::assertSame([['decision', '2026-08-05'], ['review', '2026-08-05'], ['meeting', '2026-08-05']], array_map(static fn (array $one): array => [$one['needed_for'], $one['goes_on']], $listed));

        StrategyDecision::query()->withoutGlobalScopes()->whereKey($decision->json('data.id'))->update(['state' => StrategyDecision::REJECTED]);
        $review->forceFill(['state' => 'failed', 'why' => 'stopped', 'finished_at' => now()])->save();
        $this->callAs($this->insider, 'POST', $this->officeAt("/meetings/{$meeting}/end"))->assertOk();
        self::assertSame(3, app(ConversationsKept::class)->takeAway()['gone']);
        self::assertSame(3, AuditLog::query()->where('action', 'ai.conversation_gone')->count());

        $this->callAs($this->insider, 'GET', $this->at('decisions/'.$decision->json('data.id')))->assertOk()->assertJsonPath('data.conversation.link', null)->assertJsonPath('data.conversation.gone_at', '2026-09-01T07:00:00+00:00');
        $this->callAs($this->insider, 'GET', $this->officeAt("/meetings/{$meeting}"))->assertOk()->assertJsonPath('data.conversation_id', null)->assertJsonPath('data.conversation_gone_at', '2026-09-01T07:00:00+00:00');
        self::assertNotNull(LegalExecutiveRun::query()->withoutGlobalScopes()->find($review->id)?->conversation_gone_at);
        $this->callAs($this->insider, 'GET', '/api/v1/ai/conversations/'.$inMeeting->id)->assertNotFound();
        self::assertNull(StrategyMeeting::query()->withoutGlobalScopes()->find($meeting)?->ai_conversation_id);
    }
}
