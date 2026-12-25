<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Presence;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\Words;
use App\Domain\Strategy\Presence\PresenceTold;
use App\Domain\Strategy\Presence\Turns\KnocksAtOurSites;
use App\Domain\Strategy\Presence\Turns\ReadsPresenceDaily;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Jobs\Strategy\LookAtAPlace;
use App\Models\StrategyPresenceAdvice;
use App\Models\StrategyPresenceFinding;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\PresenceWorld;
use Tests\TestCase;

/** Who may open what of the digital presence, and what the shared pages of the center are told of it. */
final class PresenceDoorsTest extends TestCase
{
    use InventedWeb;
    use PresenceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        $this->travelTo('2027-06-14 06:00:00');
        $this->web($this->shop(['rosalie.example.test/products/rose' => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', '2.900')]]));
    }

    #[Test]
    public function what_was_found_for_one_company_is_not_there_for_another(): void
    {
        $this->present($this->ours);
        $this->lookAround();
        [$site, $finding, $advice] = $this->unattended($this->ours, fn (): array => [$this->placeOf('site')->id, StrategyPresenceFinding::query()->value('id'), StrategyPresenceAdvice::query()->value('id')]);

        foreach (["sites/{$site}", "sites/{$site}/pages", "channels/{$site}", "findings/{$finding}", "advice/{$advice}", "evidence?of=finding&id={$finding}"] as $where) {
            $this->say('GET', $where, company: $this->twoBooks)->assertNotFound();
        }

        $this->say('GET', 'findings', company: $this->twoBooks)->assertOk()->assertJsonPath('meta.total', 0);
        $this->say('GET', company: $this->theirs)->assertNotFound();
    }

    #[Test]
    public function each_thing_takes_the_permission_that_is_named_for_it(): void
    {
        $this->present($this->ours);
        $this->lookAround();
        [$site, $finding, $advice] = $this->unattended($this->ours, fn (): array => [$this->placeOf('site')->id, StrategyPresenceFinding::query()->value('id'), StrategyPresenceAdvice::query()->value('id')]);
        $doors = [
            [P::STRATEGY_MANAGE_WATCHLISTS, 'POST', "places/{$site}/look", [], 202], [P::STRATEGY_MANAGE_WATCHLISTS, 'POST', 'mentions', ['address' => 'https://paper.example.test/'], 202],
            [P::STRATEGY_EVALUATE_SOURCES, 'POST', "findings/{$finding}/decision", ['decision' => 'set_aside', 'because' => 'A sale of the day.'], 200], [P::STRATEGY_EVALUATE_SOURCES, 'PUT', "findings/{$finding}/law-link", ['link' => null], 200],
            [P::STRATEGY_PREPARE, 'POST', "advice/{$advice}/state", ['state' => 'taken'], 200], [P::STRATEGY_PREPARE, 'PUT', "advice/{$advice}/draft", ['text' => 'A draft', 'language' => 'en'], 200],
            [P::STRATEGY_PREPARE, 'POST', "advice/{$advice}/task", [], 201],
        ];
        Queue::fake();

        foreach ($doors as [$permission, $how, $where, $with, $answer]) {
            $this->say($how, $where, $with)->assertForbidden();
            $this->insider = $this->letInto($this->userWith([P::STRATEGY_VIEW, $permission], [$this->books['ours']->id]));
            $this->say($how, $where, $with)->assertStatus($answer);
            $this->insider = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]));
        }

        Queue::assertPushed(LookAtAPlace::class, fn (LookAtAPlace $job): bool => $job->placeId === $site);
        $this->say('GET', "findings/{$finding}")->assertOk()->assertJsonPath('data.state.value', 'set_aside')->assertJsonPath('data.because', 'A sale of the day.');
        // What somebody set aside is seen again tomorrow and does not come back.
        $this->travelTo('2027-06-22 06:00:00');
        $this->lookAround();
        $this->say('GET', "findings/{$finding}")->assertOk()->assertJsonPath('data.state.value', 'set_aside');
    }

    #[Test]
    public function a_draft_stays_a_draft_whoever_writes_it_and_no_address_publishes_one(): void
    {
        $this->insider = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE, P::STRATEGY_USE_AI], [$this->books['ours']->id]));
        $this->app->instance(PutsIntoWords::class, new class implements PutsIntoWords
        {
            public function about(object $finished, User $reader, string $language): ?Words
            {
                return $language === 'en' ? null : new Words('نص قصير', $language, 'invented', 'nobody', now()->toDateTimeImmutable());
            }
        });
        $this->present($this->ours);
        $this->lookAround();
        $id = $this->say('GET', 'advice')->assertOk()->json('data.0.id');
        $this->say('PUT', "advice/{$id}/draft", ['text' => 'It cures eczema.', 'language' => 'en'])->assertOk()->assertJsonPath('data.draft.by.value', 'person')->assertJsonPath('data.draft.is_published', false)->assertJsonPath('data.asks_the_law', true);
        $this->say('POST', "advice/{$id}/draft/wording", ['language' => 'en'])->assertStatus(422)->assertJsonPath('problems.0', 'nobody_to_word_it');
        $this->say('GET', "advice/{$id}")->assertOk()->assertJsonPath('data.draft.text', 'It cures eczema.');

        $this->say('POST', "advice/{$id}/draft/wording", ['language' => 'ar'])->assertOk()->assertJsonPath('data.draft.by.value', 'model')->assertJsonPath('data.draft.language', 'ar');
        $this->say('POST', "advice/{$id}/state", ['state' => 'done'])->assertStatus(409);

        $names = array_filter(array_keys(Route::getRoutes()->getRoutesByName()), static fn (string $one): bool => str_contains($one, 'strategy.companies.presence.'));
        $this->assertNotEmpty($names);
        $this->assertSame([], array_values(preg_grep('/publish|post$|send|reply|follow|like|schedule/', $names)));
    }

    #[Test]
    public function the_shared_pages_are_told_what_is_known_and_what_is_not(): void
    {
        $told = app(PresenceTold::class);
        $ask = fn (): TowerAsk => new TowerAsk($this->knowing(), $this->insider, DateRange::of('2027-06-01', '2027-06-30'));
        $this->assertSame(['unknown', 'unknown'], $this->readingAs($this->insider, fn (): array => array_column($told->cards($ask()), 'state')));

        $this->present($this->ours);
        $this->lookAround();
        [$cards, $waiting, $found, $row] = $this->readingAs($this->insider, fn (): array => [$told->cards($ask()), $told->waiting($this->ours, $this->insider, new PutOff), $told->find($this->ours, $this->insider, 'rosalie.example', 5), $told->row($this->ours, $this->insider)]);
        $this->assertSame(['watch', 1, '2027-06-14'], [$cards[0]->state, $cards[0]->count, $cards[0]->asOf]);
        $this->assertContains('presence.finding', array_column($waiting, 'kind'));
        $this->assertFalse($waiting[0]->isTheirs);
        // Beside what waits elsewhere it says which of the sites is meant.
        $this->assertStringStartsWith('rosalie.example.test: ', $waiting[0]->title->in('en'));
        $this->assertSame(['our_site'], array_column($found, 'kind'));
        $this->assertSame(['presence.score', 'presence.open'], array_column($row->facts, 'key'));
        $this->assertSame('1', $row->facts[1]->value);
        $part = fn (string $from, string $to): mixed => $this->readingAs($this->insider, fn (): mixed => $told->part(new BriefAsk($this->knowing(), DateRange::of($from, $to), $this->insider)));
        $this->assertSame(['high'], array_values(array_unique(array_column($part('2027-06-14', '2027-06-14')->facts, 'severity'))));
        // Of days in which nobody looked nothing is said, and not that nothing happened.
        $this->assertNull($part('2027-06-15', '2027-06-16'));
    }

    #[Test]
    public function the_turns_of_the_day_look_and_tell_what_they_did(): void
    {
        $this->present($this->ours);
        $now = CarbonImmutable::parse('2027-06-14 09:30:00');
        $knocks = app(KnocksAtOurSites::class);
        $reads = app(ReadsPresenceDaily::class);
        $this->unattended($this->ours, function () use ($knocks, $reads, $now): void {
            $this->assertNull($knocks->dueSlot($this->ours, $now));
            $this->assertNull($reads->dueSlot($this->ours, $now->setTime(1, 0)));
            $read = $reads->take(new Turn($this->ours, (string) $reads->dueSlot($this->ours, $now), $now->addMinutes(5)->toDateTimeImmutable()));
            $this->assertSame(['done', 1, 8], [$read->state, $read->counts['sites'], $read->counts['pages']]);
            $this->assertSame('2027-06-14T06', $knocks->dueSlot($this->ours, $now));
            $knocked = $knocks->take(new Turn($this->ours, '2027-06-14T06', $now->addMinutes(5)->toDateTimeImmutable()));
            $this->assertSame(['done', 1, 0], [$knocked->state, $knocked->counts['asked'], $knocked->counts['silent']]);
        });
        $this->say('GET')->assertOk()->assertJsonPath('data.open_findings.high', 1);
    }

    private function knowing(): Knowledge
    {
        return app(CompanyKnowledge::class)->of($this->ours);
    }
}
