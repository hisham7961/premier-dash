<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Know;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\Facts\FactDraft;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyProfileFact;
use App\Models\StrategyProfileVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksForAFigure;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** Statements are said, disputed, corrected and confirmed, and become a version that nothing changes and others hear of. */
final class ProfileOfACompanyTest extends TestCase
{
    use LooksForAFigure;
    use RefreshDatabase;
    use StrategyWorld;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2027-06-15 09:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_PROFILE, P::STRATEGY_VIEW_FINANCE]);
        $this->reader = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);
    }

    private function at(LegalEntity $company, string $rest = ''): string
    {
        return "/api/v1/strategy/companies/{$company->id}/{$rest}";
    }

    /** @param  array<string, mixed>  $body */
    private function say(array $body, ?LegalEntity $company = null): int
    {
        return (int) $this->callAs($this->insider, 'POST', $this->at($company ?? $this->ours, 'facts'), $body)->assertCreated()->json('data.id');
    }

    private function makeAVersion(?string $note = null): int
    {
        $seal = $this->callAs($this->insider, 'GET', $this->at($this->ours, 'profile/draft'))->assertOk()->json('data.seal');

        return (int) $this->callAs($this->insider, 'POST', $this->at($this->ours, 'profile/versions'), ['seal' => $seal, 'note' => $note])->assertCreated()->json('data.version');
    }

    private function propose(string $origin, string $section, string $key, mixed $value, string $basis = 'invented'): StrategyProfileFact
    {
        return $this->unattended($this->ours, fn (): StrategyProfileFact => app(FactBook::class)->propose($this->ours, new FactDraft(
            $section, $key, $value, $origin, $basis, '2027-06-14', [new EvidenceDraft(EvidenceKind::ESTIMATE, ['method' => 'invented', 'inputs' => ['basis' => $basis]], Standing::INFERRED)],
        ))[0]);
    }

    private function known(): Knowledge
    {
        return $this->unattended($this->ours, fn (): Knowledge => app(CompanyKnowledge::class)->of($this->ours));
    }

    #[Test]
    public function what_was_said_becomes_a_version_that_others_are_told_of(): void
    {
        $heard = new class implements HearsOfAChange
        {
            /** @var list<Change> */
            public array $changes = [];

            public function changed(LegalEntity $company, Change $change): void
            {
                $this->changes[] = $change;
            }
        };
        $this->app->instance('test.hears', $heard);
        $this->app->tag(['test.hears'], HearsOfAChange::class);

        $this->say(['section' => 'markets', 'value' => ['country' => 'KW', 'state' => 'present']]);
        $this->say(['section' => 'goals', 'value' => ['name' => 'Open a second shop', 'by' => '2028-01-01', 'priority' => 1]]);
        self::assertFalse($this->known()->isWritten());

        self::assertSame(1, $this->makeAVersion('The first'));
        $known = $this->known();
        self::assertSame(['KW'], array_map(static fn ($one): string => $one->value['country'], $known->markets('present')));
        self::assertSame('owner_stated', $known->goals()[0]->standing);
        self::assertNotSame([], $known->goals()[0]->evidenceIds);

        $profile = array_values(array_filter($heard->changes, static fn (Change $one): bool => $one->kind === Change::PROFILE));
        self::assertCount(1, $profile);
        self::assertSame(['markets', 'goals'], $profile[0]->about);

        // The same again is no version. Something else is the next one, and the first says what it said.
        $seal = $this->callAs($this->insider, 'GET', $this->at($this->ours, 'profile/draft'))->assertJsonPath('data.changes', [])->json('data.seal');
        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'profile/versions'), ['seal' => $seal])->assertUnprocessable()->assertJsonPath('problems', ['nothing_changes']);

        $this->say(['section' => 'markets', 'value' => ['country' => 'AE', 'state' => 'planned']]);
        self::assertSame(2, $this->makeAVersion());
        $this->callAs($this->reader, 'GET', $this->at($this->ours, 'profile/versions/2'))->assertOk()
            ->assertJsonPath('data.against', 1)->assertJsonPath('data.changes.0.what', 'added')->assertJsonPath('data.changes.0.key', 'market:AE')->assertJsonCount(1, 'data.changes');
        $this->callAs($this->reader, 'GET', $this->at($this->ours, 'profile/versions/1'))->assertOk()->assertJsonCount(1, 'data.sections.markets');
        $this->callAs($this->reader, 'GET', $this->at($this->ours, 'profile/versions/7'))->assertNotFound();
    }

    #[Test]
    public function a_seal_of_what_was_seen_before_makes_no_version(): void
    {
        $this->say(['section' => 'markets', 'value' => ['country' => 'KW', 'state' => 'present']]);
        $seal = $this->callAs($this->insider, 'GET', $this->at($this->ours, 'profile/draft'))->json('data.seal');
        $this->say(['section' => 'markets', 'value' => ['country' => 'OM', 'state' => 'planned']]);

        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'profile/versions'), ['seal' => $seal])->assertUnprocessable()->assertJsonPath('problems', ['changed_meanwhile']);
        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'profile/versions'), ['seal' => 'anything'])->assertUnprocessable()->assertJsonValidationErrors('seal');
    }

    #[Test]
    public function what_a_page_says_stands_beside_what_the_books_say_until_somebody_decides(): void
    {
        $books = $this->propose(Origin::BOOKS, 'markets', 'market:KW', ['country' => 'KW', 'state' => 'present', 'name' => 'Kuwait', 'name_ar' => 'الكويت'], 'orders');
        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'facts/decisions'), ['decisions' => [['id' => $books->id, 'is_so' => true]]])->assertOk()->assertJsonPath('data.done', [$books->id]);

        $page = $this->propose(Origin::PUBLIC, 'markets', 'market:KW', ['country' => 'KW', 'state' => 'planned', 'name' => 'Kuwait', 'name_ar' => 'الكويت'], 'page');
        self::assertSame('confirmed', $books->fresh()->state);
        $this->callAs($this->reader, 'GET', $this->at($this->ours, 'facts?state=conflicts'))->assertOk()->assertJsonPath('meta.conflicts', 1)->assertJsonCount(2, 'data')->assertJsonPath('data.0.is_disputed', true);

        $this->makeAVersion();
        $statement = $this->known()->markets()[0];
        self::assertSame(['conflicting', 'present', 2], [$statement->standing, $statement->value['state'], count($statement->evidenceIds)]);

        // A person says the page is wrong. What the books say holds, and is no longer in doubt.
        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'facts/decisions'), ['decisions' => [['id' => $page->id, 'is_so' => false]], 'because' => 'An old page'])->assertOk();
        $this->makeAVersion();
        self::assertSame('verified_internal', $this->known()->markets()[0]->standing);

        // The same page is no news. Another page that says so is.
        self::assertSame(FactBook::TURNED_DOWN, $this->unattended($this->ours, fn (): string => app(FactBook::class)->propose($this->ours, new FactDraft('markets', 'market:KW', $page->value, Origin::PUBLIC, 'page', '2027-06-15'))[1]));
        self::assertSame(FactBook::NEW, $this->unattended($this->ours, fn (): string => app(FactBook::class)->propose($this->ours, new FactDraft('markets', 'market:KW', $page->value, Origin::PUBLIC, 'another page', '2027-06-15'))[1]));
    }

    #[Test]
    public function a_correction_names_what_it_replaces_and_keeps_the_history(): void
    {
        $first = $this->say(['section' => 'positioning', 'value' => ['kind' => 'price_level', 'level' => 'low']]);
        $body = ['section' => 'positioning', 'value' => ['kind' => 'price_level', 'level' => 'high']];
        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'facts'), $body)->assertUnprocessable()->assertJsonPath('problems', ['something_holds_there'])
            ->assertJsonPath('details.0.code', 'something_holds_there');

        $second = $this->say($body + ['instead_of' => $first]);
        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'facts'), ['value' => ['kind' => 'price_level', 'level' => 'middle'], 'instead_of' => $first] + $body)->assertUnprocessable()->assertJsonPath('problems', ['changed_meanwhile']);

        $this->callAs($this->reader, 'GET', $this->at($this->ours, "facts/{$second}"))->assertOk()->assertJsonPath('data.history.0.id', $first)->assertJsonPath('data.history.0.state', 'superseded')
            ->assertJsonPath('data.history.0.superseded_by_id', $second)->assertJsonPath('data.evidence.rows.0.kind', 'statement');
        self::assertSame(2, DB::table('strategy_profile_facts')->where('key', 'position:price_level')->count());
    }

    #[Test]
    public function what_was_said_is_not_changed_in_the_database_either(): void
    {
        $id = $this->say(['section' => 'segments', 'value' => ['kind' => 'consumer', 'name' => 'Families']]);

        $this->expectExceptionMessageMatches('/strategy_profile_facts|23\d{3}|P0001/');
        DB::table('strategy_profile_facts')->where('id', $id)->update(['value' => json_encode(['kind' => 'consumer', 'name' => 'Others'])]);
    }

    #[Test]
    public function limits_are_read_only_by_whoever_may_read_finance(): void
    {
        $id = $this->say(['section' => 'limits', 'value' => ['kind' => 'budget', 'amount' => '7500', 'currency' => 'KWD']]);
        $this->say(['section' => 'markets', 'value' => ['country' => 'KW', 'state' => 'present']]);
        $this->callAs($this->reader, 'GET', $this->at($this->ours, "facts/{$id}"))->assertNotFound();

        // Whoever may not see a change makes no version with it in.
        $keeper = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_MANAGE_PROFILE], [$this->books['ours']->id]);
        $draft = $this->callAs($keeper, 'GET', $this->at($this->ours, 'profile/draft'))->assertOk()->assertJsonPath('data.hidden', 1)->assertJsonPath('data.may_make', false);
        self::assertFigureNowhere('7500', $draft->json());
        $this->callAs($keeper, 'POST', $this->at($this->ours, 'profile/versions'), ['seal' => $draft->json('data.seal')])->assertUnprocessable()->assertJsonPath('problems', ['holds_what_you_may_not_see']);

        $this->makeAVersion();
        $seen = $this->callAs($this->reader, 'GET', $this->at($this->ours, 'profile'))->assertOk()->assertJsonPath('data.withheld', ['limits']);
        self::assertFigureNowhere('7500', $seen->json());
        $this->callAs($this->insider, 'GET', $this->at($this->ours, 'profile'))->assertOk()->assertJsonPath('data.sections.limits.0.value.amount', '7500');
    }

    #[Test]
    public function only_what_may_be_named_outside_can_be_marked_so(): void
    {
        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'facts'), ['section' => 'goals', 'value' => ['name' => 'Grow'], 'is_public' => true])->assertUnprocessable()->assertJsonPath('problems', ['never_outside']);
        $id = $this->say(['section' => 'positioning', 'value' => ['kind' => 'statement', 'text' => 'Gentle care for dry skin']]);
        $this->callAs($this->insider, 'PUT', $this->at($this->ours, "facts/{$id}/public"), ['is_public' => true])->assertOk()->assertJsonPath('data.is_public', true);
        $this->callAs($this->insider, 'POST', $this->at($this->ours, "facts/{$id}/withdraw"), ['because' => 'No longer'])->assertOk()->assertJsonPath('data.state', 'withdrawn')->assertJsonPath('data.is_public', false);
        $this->callAs($this->insider, 'PUT', $this->at($this->ours, "facts/{$id}/public"), ['is_public' => true])->assertUnprocessable()->assertJsonPath('problems', ['does_not_hold']);
    }

    #[Test]
    public function a_value_is_read_before_it_is_kept(): void
    {
        foreach ([
            'no_such_statement' => ['section' => 'identity', 'key' => 'password', 'value' => 'x'],
            'country_unknown' => ['section' => 'markets', 'value' => ['country' => 'ZZ', 'state' => 'present']],
            'amount_needs_a_currency' => ['section' => 'limits', 'value' => ['kind' => 'budget', 'amount' => '10']],
            'amount_not_read' => ['section' => 'limits', 'value' => ['kind' => 'budget', 'amount' => '1e5', 'currency' => 'KWD']],
            'text_missing' => ['section' => 'operations', 'value' => ['kind' => 'logistics']],
            'kind_unknown' => ['section' => 'segments', 'value' => ['name' => 'Friends', 'kind' => 'friends']],
            'paper_not_found' => ['section' => 'segments', 'value' => ['name' => 'Friends', 'kind' => 'other'], 'rests_on' => 999999],
        ] as $problem => $body) {
            $said = $this->callAs($this->insider, 'POST', $this->at($this->ours, 'facts'), $body)->assertUnprocessable()->assertJsonPath('problems', [$problem]);
            self::assertNotSame('', (string) $said->json('details.0.ar'), $problem);
        }

        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'facts'), ['section' => 'brands', 'value' => ['name' => 'x']])->assertUnprocessable()->assertJsonValidationErrors('section');
        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'facts'), ['section' => 'goals'])->assertUnprocessable()->assertJsonValidationErrors('value');
    }

    #[Test]
    public function another_company_is_not_there_whatever_is_sent(): void
    {
        $theirs = $this->unattended($this->theirs, fn (): StrategyProfileFact => app(FactBook::class)->propose($this->theirs, new FactDraft('markets', 'market:KW', ['country' => 'KW', 'state' => 'present'], Origin::BOOKS, 'orders', '2027-06-14'))[0]);
        $ours = $this->propose(Origin::BOOKS, 'markets', 'market:KW', ['country' => 'KW', 'state' => 'present']);

        $this->callAs($this->insider, 'GET', $this->at($this->theirs, 'profile'))->assertNotFound();
        $this->callAs($this->insider, 'POST', $this->at($this->theirs, 'facts'), [])->assertNotFound();
        $this->callAs($this->insider, 'GET', $this->at($this->ours, "facts/{$theirs->id}"))->assertNotFound();
        $this->callAs($this->insider, 'PUT', $this->at($this->ours, "facts/{$theirs->id}/public"), [])->assertNotFound();
        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'facts/decisions'), ['decisions' => [['id' => $theirs->id, 'is_so' => true], ['id' => $ours->id, 'is_so' => true]]])->assertNotFound();
        self::assertSame(['proposed', 'proposed'], [$ours->fresh()->state, $this->unattended($this->theirs, static fn (): string => $theirs->fresh()->state)]);
    }

    #[Test]
    public function reading_is_not_deciding(): void
    {
        $fact = $this->propose(Origin::BOOKS, 'markets', 'market:KW', ['country' => 'KW', 'state' => 'present']);

        foreach ([['POST', 'facts'], ['POST', 'facts/decisions'], ['POST', "facts/{$fact->id}/withdraw"], ['PUT', "facts/{$fact->id}/public"], ['POST', "facts/{$fact->id}/ask"], ['POST', 'profile/versions'], ['POST', 'profile/look']] as [$method, $address]) {
            $this->callAs($this->reader, $method, $this->at($this->ours, $address), [])->assertForbidden();
        }

        $this->callAs($this->userWith([], [$this->books['ours']->id]), 'GET', $this->at($this->ours, 'facts'))->assertForbidden();
        $this->callAs($this->reader, 'GET', $this->at($this->ours, 'profile/choices'))->assertOk()->assertJsonPath('data.states.0.value', 'proposed')->assertJsonPath('data.states.0.name_ar', 'ينتظر التأكيد');
    }

    #[Test]
    public function questions_begin_with_what_is_needed_and_go_on_where_somebody_stopped(): void
    {
        $this->propose(Origin::BOOKS, 'markets', 'market:KW', ['country' => 'KW', 'state' => 'present']);
        $ask = fn (): array => collect($this->callAs($this->insider, 'GET', $this->at($this->ours, 'profile/questions?purpose=planning'))->assertOk()->json('data.questions'))
            ->keyBy(static fn (array $one): string => $one['section'].'|'.$one['key'])->all();
        $before = $ask();
        self::assertSame('to_confirm', $before['markets|']['state']);
        self::assertSame('to_answer', $before['goals|']['state']);
        self::assertSame('first', array_values($before)[0]['needed']);

        // "Nobody knows" is an answer, and is over as soon as somebody does.
        $this->say(['section' => 'goals', 'is_unknown' => true, 'key' => $before['goals|']['unknown_key']]);
        self::assertSame('not_known', $ask()['goals|']['state']);
        $this->say(['section' => 'goals', 'value' => ['name' => 'Open a second shop']]);
        self::assertSame('done', $ask()['goals|']['state']);
        self::assertSame(1, DB::table('strategy_profile_facts')->where('section', 'goals')->where('state', 'confirmed')->count());

        $this->callAs($this->insider, 'GET', $this->at($this->ours, 'profile/questions?purpose=anything'))->assertUnprocessable();
    }

    #[Test]
    public function a_company_that_is_only_planned_is_described_like_any_other(): void
    {
        $this->say(['section' => 'identity', 'key' => 'country', 'value' => 'AE'], $this->planned);
        $this->callAs($this->insider, 'POST', $this->at($this->planned, 'profile/look'))->assertOk()->assertJsonStructure(['data' => ['new', 'known', 'turned_down', 'could_not']]);
        $this->callAs($this->insider, 'GET', $this->at($this->planned, 'profile'))->assertOk()->assertJsonPath('data.company.is_planned', true)->assertJsonPath('data.version', null)->assertJsonPath('data.how.percent', 0);
        self::assertSame(0, DB::table('strategy_profile_versions')->count());
        self::assertNull(StrategyProfileVersion::query()->withoutLegalEntityScope()->first());
    }

    #[Test]
    public function finding_out_what_is_right_can_be_given_to_somebody(): void
    {
        $fact = $this->propose(Origin::BOOKS, 'markets', 'market:KW', ['country' => 'KW', 'state' => 'present']);
        $this->callAs($this->insider, 'POST', $this->at($this->ours, "facts/{$fact->id}/ask"), ['text' => 'Ask the shop', 'to' => $this->insider->id, 'target_on' => '2027-07-01'])->assertCreated()
            ->assertJsonPath('data.tasks.0.kind', 'strategy.know.correct')->assertJsonPath('data.tasks.0.is_mine', true);
        $this->callAs($this->insider, 'POST', $this->at($this->ours, "facts/{$fact->id}/ask"), ['text' => 'Ask the shop', 'to' => $this->reader->id])->assertUnprocessable();
    }

    #[Test]
    public function what_a_statement_of_the_profile_rests_on_is_read_by_whoever_may_read_the_statement(): void
    {
        $this->say(['section' => 'markets', 'value' => ['country' => 'KW', 'state' => 'present']]);
        $this->say(['section' => 'limits', 'value' => ['kind' => 'budget', 'amount' => '5000', 'currency' => 'KWD']]);
        $this->makeAVersion();
        $reader = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $of = $this->at($this->ours, 'profile/evidence');

        $this->callAs($reader, 'GET', $of.'?section=markets&key=market:KW')->assertOk()->assertJsonCount(1, 'data.rows')->assertJsonPath('data.rows.0.kind', 'statement')->assertJsonPath('data.withheld', false);
        $this->callAs($reader, 'GET', $of.'?section=markets&key=market:KW&version=1')->assertOk()->assertJsonCount(1, 'data.rows');
        $this->callAs($reader, 'GET', $of.'?section=limits&key=limit:budget')->assertNotFound();
        $this->callAs($reader, 'GET', $of.'?section=markets&key=market:SA')->assertNotFound();
        $this->callAs($reader, 'GET', $of.'?section=markets&key=market:KW&version=2')->assertNotFound();
    }

    #[Test]
    public function the_lists_of_names_say_what_the_reader_may_do_here(): void
    {
        $reader = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $of = $this->at($this->ours, 'profile/choices');

        $this->callAs($reader, 'GET', $of)->assertOk()->assertJsonPath('data.may', ['profile' => false, 'assets' => false]);
        $this->callAs($this->insider, 'GET', $of)->assertOk()->assertJsonPath('data.may.profile', true)->assertJsonPath('data.purposes.0', ['value' => 'research', 'name' => 'Research on the web', 'name_ar' => 'البحث في الويب']);
    }
}
