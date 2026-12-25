<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Chat\ConversationsKept;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\LegalExecutiveRun;
use App\Models\StrategyDecision;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/** What somebody begins on an old conversation in the minute the night comes to it, on two connections. */
final class ConversationsAtNightAndPeopleAtOnceTest extends TestCase
{
    use StrategyWorld;
    use WorkersOfTheirOwn;

    /** Held by whoever has written and has not ended yet. */
    private const WRITTEN = 730_002;

    #[Test]
    public function what_is_begun_on_an_old_conversation_while_the_night_waits_for_it_keeps_it(): void
    {
        $this->openTheStrategy();
        $old = array_map(fn (int $_): AiConversation => AiConversation::query()->create(['user_id' => $this->owner->id, 'company_ids' => [], 'last_message_at' => '2020-01-01 08:00:00', 'created_at' => '2020-01-01 08:00:00']), range(1, 4));
        [$decided, $reviewed, $asked, $nothing] = array_map(static fn (AiConversation $one): int => (int) $one->id, $old);
        AiConversation::query()->toBase()->update(['created_at' => '2020-01-01 08:00:00']);
        app(ConversationsKept::class)->set(30, 'What is old is not read again', $this->owner);

        $came = $this->atOnce(self::class, [['people', (string) $this->ours->id, (string) $this->owner->id, (string) $decided, (string) $reviewed, (string) $asked], ['night']]);

        self::assertTrue($came[0]['waited_for'], 'The night came to them while they were being written in.');
        self::assertSame(['gone' => 1, 'could_not' => 0, 'left' => 0], $came[1]);
        self::assertSame([$decided, $reviewed, $asked], AiConversation::query()->orderBy('id')->pluck('id')->all());
        self::assertSame([$decided], StrategyDecision::query()->withoutGlobalScopes()->pluck('ai_conversation_id')->all());
        self::assertSame([$reviewed], LegalExecutiveRun::query()->withoutGlobalScopes()->pluck('ai_conversation_id')->all());
        self::assertSame(1, AiMessage::query()->where('ai_conversation_id', $asked)->count());
        self::assertNull(AiConversation::query()->find($nothing));
    }

    /** @return array<string, mixed> */
    public static function work(string $who, string $company = '0', string $person = '0', string ...$conversations): array
    {
        if ($who === 'night') {
            self::until(static fn (): bool => DB::table('pg_locks')->where('locktype', 'advisory')->where('objid', self::WRITTEN)->where('granted', true)->exists());

            return app(ConversationsKept::class)->takeAway();
        }

        [$decided, $reviewed, $asked] = array_map(intval(...), $conversations);
        $by = User::query()->findOrFail((int) $person);

        return app(LegalEntityContext::class)->runOnly((int) $company, static fn (): array => DB::transaction(static function () use ($company, $by, $decided, $reviewed, $asked): array {
            StrategyDecision::query()->create(['legal_entity_id' => (int) $company, 'language' => 'en', 'kind' => 'pricing', 'question' => 'Do we raise the price?', 'state' => StrategyDecision::DRAFT, 'asked_by' => $by->id, 'ai_conversation_id' => $decided]);
            (new LegalExecutiveRun)->forceFill([
                'legal_entity_id' => (int) $company, 'slot' => 'asked:1', 'cause' => 'asked', 'on_behalf_of' => $by->id, 'period_from' => '2026-07-01', 'period_to' => '2026-07-05', 'days_ahead' => 30,
                'state' => 'queued', 'ai_conversation_id' => $reviewed,
            ])->save();
            AiConversation::query()->findOrFail($asked)->messages()->create(['role' => AiMessage::USER, 'content' => 'And now?', 'company_ids' => [], 'created_at' => now()]);
            DB::select('select pg_advisory_xact_lock(?)', [self::WRITTEN]);

            return ['waited_for' => self::until(static fn (): bool => DB::table('pg_stat_activity')->where('datname', DB::getDatabaseName())->where('wait_event_type', 'Lock')->exists())];
        }));
    }

    /** @param  callable(): bool  $so */
    private static function until(callable $so): bool
    {
        for ($tries = 0; $tries < 400; $tries++) {
            if ($so()) {
                return true;
            }

            usleep(50_000);
        }

        return false;
    }
}
