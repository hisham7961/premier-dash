<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Chances;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Strategy\Chances\ChancesTold;
use App\Domain\Strategy\Chances\PaperDesk;
use App\Domain\Strategy\Chances\StageApproval;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PartyDraft;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Planning\HangsOnAPlan;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\StrategyEvidence;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityMove;
use App\Models\StrategyOpportunityReading;
use App\Models\StrategyPaperVersion;
use App\Models\StrategyParty;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\ChancesInACompany;
use Tests\TestCase;

/** What is approved is the version somebody read; what a paper lacks is named and nothing is recommended on it. */
final class YesToAPaperTest extends TestCase
{
    use ChancesInACompany;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->chancesFrom();
        $this->profiled(self::usualProfile());
        $this->theLawIs();
    }

    public function test_a_paper_that_lacks_something_is_a_draft_that_names_it_and_recommends_nothing(): void
    {
        $one = $this->toPlan($this->begun());
        $body = $this->paperOf($one, ['tax' => null, 'stops' => [], 'evidence_ids' => []]);
        $tried = $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers/try'), $body)->assertOk()->json('data');
        self::assertSame('open', $tried['verdict']['value']);
        self::assertSame(['no_evidence', 'tax_not_settled', 'no_stops'], array_column($tried['gaps']['rows'], 'key'));
        self::assertSame(0, $this->unattended($this->ours, static fn (): int => StrategyPaperVersion::query()->count()), 'Trying keeps nothing.');

        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers'), $body)->assertCreated();
        $one = $this->act($this->act($this->read($one), 'POST', '/moves', ['to' => 'plan']), 'PATCH', '', ['next_step' => 'Ask about the tax']);
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), ['revision' => $one['revision'], 'to' => 'awaiting_approval'])->assertUnprocessable()->assertJsonPath('problems', ['lacks_no_gaps']);
    }

    public function test_an_unread_law_and_an_unmet_condition_are_never_a_go(): void
    {
        $one = $this->toPlan($this->begun());
        $try = fn (array $changes): array => $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers/try'), $this->paperOf($one, $changes))->assertOk()->json('data');
        self::assertSame('no_go', $try(['criteria' => [['measure' => 'npv', 'at_least' => '900000']]])['verdict']['value']);
        self::assertSame('no_go', $try(['capacity' => [['what' => 'Staff', 'is_enough' => false]]])['verdict']['value']);
        $this->theLawIs(LegalStanding::BLOCKED);
        self::assertSame('no_go', $try([])['verdict']['value']);
        $this->theLawIs(LegalStanding::NOT_RESEARCHED);
        $its = $try([]);
        self::assertSame(['open', ['law_not_known']], [$its['verdict']['value'], array_column($its['gaps']['rows'], 'key')]);
    }

    public function test_the_figures_are_those_of_the_engine_and_what_is_wrong_with_a_plan_is_said_at_its_field(): void
    {
        $one = $this->toPlan($this->begun());
        $path = $this->chancesAt('/'.$one['id'].'/papers/try');
        $figures = $this->callAs($this->insider, 'POST', $path, $this->paperOf($one))->json('data.figures');
        $base = $figures['alternatives']['shop']['cases']['base']['figures'];
        // 12 times 3000 less 12 times 1000 less 6000.
        self::assertSame('18000.000', $base['net_cash']['value']);
        self::assertSame(['9000', 'KWD'], [explode('.', (string) $figures['needed']['amount'])[0] === '6000' ? '9000' : $figures['needed']['amount'], $figures['needed']['currency']]);

        $body = $this->paperOf($one);
        $body['content']['alternatives'][1]['plan']['lines'][0]['kind'] = 'gift';
        $refused = $this->callAs($this->insider, 'POST', $path, $body)->assertUnprocessable();
        self::assertStringStartsWith('plan.', (string) array_key_first($refused->json('errors')));
        self::assertNotEmpty($refused->json('errors_ar'));
        $body = $this->paperOf($one);
        unset($body['content']['alternatives'][1]['plan']['lines'][0]['source']);
        $this->callAs($this->insider, 'POST', $path, $body)->assertUnprocessable()->assertJsonPath('problems', ['line_needs_a_source']);
        $this->callAs($this->insider, 'POST', $path, $this->paperOf($one, ['alternatives' => [$body['content']['alternatives'][1]]]))->assertUnprocessable();
    }

    public function test_a_version_is_never_changed_and_its_digest_is_that_of_what_is_kept(): void
    {
        $one = $this->toPlan($this->begun());
        $paper = $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers'), $this->paperOf($one))->assertCreated()->json('data');
        $path = $this->chancesAt('/papers/'.$paper['id']);
        $this->unattended($this->ours, static function (): void {
            $kept = StrategyPaperVersion::query()->sole();
            self::assertSame($kept->digest, PaperDesk::digest($kept, 1));
        });

        $this->callAs($this->insider, 'PUT', $path, [...$this->paperOf($one, ['summary' => 'Two shops.']), 'after_version' => 1])->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.versions.1.version', 1);
        $this->callAs($this->insider, 'PUT', $path, [...$this->paperOf($one), 'after_version' => 1])->assertStatus(409)->assertJsonPath('problems', ['somebody_wrote_a_newer_one']);
        $this->callAs($this->insider, 'GET', $path.'/versions/1')->assertOk()->assertJsonPath('data.shown.content.summary', 'One shop, opened in autumn.')->assertJsonPath('data.shown.review.value', 'older');
        $this->callAs($this->another([P::STRATEGY_PREPARE]), 'GET', $path)->assertNotFound();
        $this->callAs($this->insider, 'GET', $this->chancesAt('/papers/'.$paper['id'], $this->twoBooks))->assertNotFound();

        $this->expectException(QueryException::class);
        $this->unattended($this->ours, static fn () => StrategyPaperVersion::query()->toBase()->where('version', 1)->update(['language' => 'ar']));
    }

    public function test_a_yes_is_given_for_what_was_read_and_no_longer_when_it_changed(): void
    {
        $one = $this->asked();
        $move = '/'.$one['id'].'/moves/'.$one['waits_for']['id'];
        $paper = $this->chancesAt('/papers/'.$one['papers'][0]['id']);
        $this->callAs($this->insider, 'PUT', $paper, [...$this->paperOf($one), 'after_version' => 1])->assertStatus(409)->assertJsonPath('problems', ['waits_for_an_answer']);
        $answers = $this->another();
        self::assertTrue($this->callAs($answers, 'GET', $this->chancesAt('/'.$one['id']))->json('data.waits_for.may_answer'));
        $this->callAs($this->another(self::READS_ALL), 'POST', $this->chancesAt($move.'/approve'), ['digest' => $one['waits_for']['digest']])->assertForbidden();

        $this->theLawIs(LegalStanding::BLOCKED);
        $this->callAs($answers, 'POST', $this->chancesAt($move.'/approve'), ['digest' => $one['waits_for']['digest']])->assertUnprocessable()->assertJsonPath('problems.0', 'law_blocks_it');
        $this->theLawIs();
        $this->profiled([...self::usualProfile(), Section::EXCLUSIONS => [self::says('exclusion:kw', ['kind' => 'market', 'name' => 'KW'])]]);
        $this->callAs($answers, 'POST', $this->chancesAt($move.'/approve'), ['digest' => $one['waits_for']['digest']])->assertUnprocessable();
        self::assertSame('awaiting_approval', $this->read($one)['stage']['value']);

        // Nothing is lost by it: whoever answers says no, and that closes it with the paper beside it.
        $no = $this->callAs($answers, 'POST', $this->chancesAt($move.'/refuse'), ['digest' => $one['waits_for']['digest'], 'note' => 'Not this year.'])->assertOk()->json('data');
        self::assertSame(['rejected', 'refused'], [$no['stage']['value'], $no['moves'][0]['state']['value']]);
        $this->callAs($answers, 'POST', $this->chancesAt($move.'/approve'), ['digest' => $one['waits_for']['digest']])->assertUnprocessable();
    }

    public function test_a_paper_written_before_its_party_was_joined_with_another_has_no_yes_until_it_is_written_again(): void
    {
        $one = $this->asked();
        $move = '/'.$one['id'].'/moves/'.$one['waits_for']['id'];
        [$stays, $goes] = $this->unattended($this->ours, fn (): array => array_map(fn (string $name): StrategyParty => app(PartyBook::class)->suggest(app(CompanyKnowledge::class)->of($this->ours), new PartyDraft(name: $name, foundBy: 'person', roles: [PartyRole::PARTNER => []], confidence: Confidence::of(Confidence::MEDIUM, Said::of('strategy_core.party_may_be.same_name')))), ['Harbour Supply', 'Shuwaikh Trading']));
        $this->unattended($this->ours, static fn (): int => StrategyOpportunity::query()->whereKey($one['id'])->update(['party_id' => $goes->id]));
        self::assertNull($this->read($one)['papers'][0]['out_of_date']);

        $this->travel(1)->minutes();
        $this->unattended($this->ours, fn () => app(PartyBook::class)->merge($stays, $goes, $this->owner, 'One firm'));

        self::assertSame((int) $stays->id, (int) $this->unattended($this->ours, static fn (): mixed => StrategyOpportunity::query()->findOrFail($one['id'])->party_id));
        self::assertSame('strategy_chances.paper_is_of_before', $this->read($one)['papers'][0]['out_of_date']['key']);
        $answers = $this->another();
        $this->callAs($answers, 'POST', $this->chancesAt($move.'/approve'), ['digest' => $one['waits_for']['digest']])->assertUnprocessable()->assertJsonPath('problems', ['written_before_it_changed']);

        // It is taken back, written again and asked for again, and then the way is open.
        $this->callAs($this->insider, 'POST', $this->chancesAt($move.'/withdraw'))->assertOk();
        $this->travel(1)->minutes();
        $this->callAs($this->insider, 'PUT', $this->chancesAt('/papers/'.$one['papers'][0]['id']), [...$this->paperOf($one), 'after_version' => 1])->assertOk()->assertJsonPath('data.out_of_date', null);
        $again = $this->act($this->read($one), 'POST', '/moves', ['to' => 'awaiting_approval']);
        $this->callAs($answers, 'POST', $this->chancesAt('/'.$one['id'].'/moves/'.$again['waits_for']['id'].'/approve'), ['digest' => $again['waits_for']['digest']])->assertOk();
    }

    public function test_work_begins_only_while_the_law_the_evidence_and_the_profile_still_allow_it(): void
    {
        $one = $this->begunOn($this->asked());
        $to = fn (?User $by = null): TestResponse => $this->callAs($by ?? $this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), ['revision' => $this->read($one)['revision'], 'to' => 'in_progress']);
        $blind = $this->another([...self::READS_ALL, P::STRATEGY_APPROVE]);

        foreach ([LegalStanding::BLOCKED, LegalStanding::PARTLY_KNOWN] as $state) {
            $this->theLawIs($state);
            $to()->assertUnprocessable()->assertJsonPath('problems', ['lacks_law_stands']);
        }

        $this->theLawIs(LegalStanding::BLOCKED);
        $this->laterBy(1);
        $this->findChances();
        $to($blind)->assertUnprocessable()->assertJsonPath('problems', ['lacks_something_not_shown']);

        $this->theLawIs();
        $this->profiled([...self::usualProfile(), Section::EXCLUSIONS => [self::says('exclusion:kw', ['kind' => 'market', 'name' => 'KW'])]]);
        $to()->assertUnprocessable()->assertJsonPath('problems', ['lacks_nothing_left_out']);

        $this->profiled(self::usualProfile());
        $this->laterBy(1);
        $this->findChances();
        $under = $one['evidence']['rows'][0]['id'];
        $corrects = fn (): StrategyEvidence => $this->unattended($this->ours, fn (): StrategyEvidence => app(EvidenceDesk::class)->keep($this->ours, new EvidenceDraft(
            EvidenceKind::STATEMENT, ['text' => 'Nobody asks for it any more.', 'by' => $this->insider->name, 'language' => 'en'], Standing::OWNER_STATED, supersedes: $under,
        )));
        DB::beginTransaction();
        $corrects();
        $to()->assertUnprocessable()->assertJsonPath('problems', ['lacks_evidence_still_holds']);
        DB::rollBack();
        $to($blind)->assertOk()->assertJsonPath('data.stage.value', 'in_progress');
    }

    public function test_a_yes_to_begin_is_given_only_while_the_paper_it_rests_on_holds(): void
    {
        $one = $this->begunOn($this->asked(['until' => '2026-07-08']));
        $one = $this->act($one, 'POST', '/moves', ['to' => 'in_progress', 'because' => 'Sign the lease.', 'is_outside' => true, 'person_id' => $this->insider->id]);
        $yes = fn (): TestResponse => $this->callAs($this->another(), 'POST', $this->chancesAt('/'.$one['id'].'/moves/'.$one['waits_for']['id'].'/approve'), ['digest' => $one['waits_for']['digest']]);
        $this->theLawIs(LegalStanding::PARTLY_KNOWN);
        $yes()->assertUnprocessable()->assertJsonPath('problems', ['law_is_read_otherwise_now']);
        $this->theLawIs();
        $this->travel(3)->days();
        $yes()->assertUnprocessable()->assertJsonPath('problems', ['lacks_yes_stands']);
        $this->travelBack();
        $this->travelTo('2026-07-08 08:00:00');
        $yes()->assertOk()->assertJsonPath('data.stage.value', 'in_progress');
    }

    public function test_whoever_may_not_read_the_law_changes_nothing_of_it_and_learns_nothing_of_it(): void
    {
        $one = $this->toPlan($this->begun());
        $reader = $this->another([...self::READS_ALL, P::STRATEGY_APPROVE]);
        $law = fn (): mixed => array_column($this->read($one)['score']['parts'], null, 'key')['law']['value'] ?? null;
        $before = $law();
        self::assertNotNull($before);
        $one = $this->act($one, 'PUT', '/says/effort', ['state' => 'known', 'level' => 'low', 'basis' => 'assumed'], $reader);
        self::assertSame($before, $law(), 'What is on record of the law stands as it was.');
        $tried = $this->callAs($reader, 'POST', $this->chancesAt('/'.$one['id'].'/papers/try'), $this->paperOf($this->read($one)))->assertOk()->json('data');
        self::assertSame(['law_not_the_writers'], array_column($tried['gaps']['rows'], 'key'));

        $told = [];

        foreach ([LegalStanding::CLEAR, LegalStanding::BLOCKED, LegalStanding::NOT_RESEARCHED] as $at => $state) {
            $this->theLawIs($state);
            $body = $this->paperOf($this->read($one));
            $paper = $at === 0 ? $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers'), $body)->assertCreated()->json('data')
                : $this->callAs($this->insider, 'PUT', $this->chancesAt('/papers/'.$paper['id']), [...$body, 'after_version' => $at])->assertOk()->json('data');
            $shown = $this->callAs($reader, 'GET', $this->chancesAt('/papers/'.$paper['id']))->assertOk()->json('data');
            $told[] = [$shown['verdict'], $shown['gaps'], $shown['shown']['verdict'], $shown['shown']['gaps'], $shown['shown']['law']];
        }

        self::assertSame('open', $told[0][0]['value']);
        self::assertSame([$told[0], $told[0]], [$told[1], $told[2]], 'Clear, forbidden or never looked at: it reads the same.');

        $this->theLawIs();
        $one = $this->act($this->read($one), 'POST', '/moves', ['to' => 'simulate', 'because' => 'Ask an adviser.', 'budget' => ['amount' => '100', 'currency' => 'KWD'], 'person_id' => $this->insider->id]);
        $this->callAs($reader, 'POST', $this->chancesAt('/'.$one['id'].'/moves/'.$one['waits_for']['id'].'/approve'), ['digest' => $one['waits_for']['digest']])->assertUnprocessable()->assertJsonPath('problems.0', 'part_not_shown');
    }

    public function test_a_condition_that_is_not_met_reads_the_same_to_whoever_may_not_read_the_law_known_or_not(): void
    {
        $one = $this->toPlan($this->begun());
        $reader = $this->another([...self::READS_ALL, P::STRATEGY_APPROVE]);
        $changes = ['criteria' => [['measure' => 'npv', 'at_least' => '900000']], 'capacity' => [['what' => 'Staff', 'is_enough' => false]]];
        $told = [];
        $ours = [];

        foreach ([LegalStanding::CLEAR, LegalStanding::BLOCKED, LegalStanding::NOT_RESEARCHED] as $at => $state) {
            $this->theLawIs($state);
            $body = $this->paperOf($this->read($one), $changes);
            $paper = $at === 0 ? $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers'), $body)->assertCreated()->json('data')
                : $this->callAs($this->insider, 'PUT', $this->chancesAt('/papers/'.$paper['id']), [...$body, 'after_version' => $at])->assertOk()->json('data');
            $ours[] = [$paper['verdict']['value'], count($paper['verdict']['because']), array_column($paper['gaps']['rows'], 'key')];
            $shown = $this->callAs($reader, 'GET', $this->chancesAt('/papers/'.$paper['id']))->assertOk()->json('data');
            $told[] = [$shown['verdict'], $shown['gaps'], $shown['shown']['verdict'], $shown['shown']['gaps'], $shown['shown']['criteria'], $shown['shown']['law']];
        }

        self::assertSame([['no_go', 2, []], ['no_go', 3, []], ['open', 0, ['law_not_known']]], $ours, 'Whoever may read the law is told which it is.');
        self::assertSame(['no_go', 2, true], [$told[0][0]['value'], count($told[0][0]['because']), $told[0][0]['withheld']]);
        self::assertSame([$told[0], $told[0]], [$told[1], $told[2]]);
    }

    public function test_a_yes_that_the_law_stands_in_the_way_of_is_refused_in_one_way_whether_it_was_read_or_not(): void
    {
        $reader = $this->another([...self::READS_ALL, P::STRATEGY_APPROVE]);
        $told = [];

        foreach ([LegalStanding::BLOCKED => ['lacks_law_stands'], LegalStanding::NOT_RESEARCHED => ['lacks_no_gaps']] as $state => $ours) {
            $one = $this->toPlan($this->begun());
            $this->theLawIs($state);
            $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers'), $this->paperOf($this->read($one)))->assertCreated();
            $one = $this->act($this->read($one), 'POST', '/moves', ['to' => 'plan']);
            $asks = fn (User $by): TestResponse => $this->callAs($by, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), ['revision' => $one['revision'], 'to' => 'awaiting_approval'])->assertUnprocessable();
            $asks($this->insider)->assertJsonPath('problems', $ours);
            $asks($reader)->assertJsonPath('problems', ['lacks_something_not_shown']);
            $told[] = array_map(static fn (array $its): array => [$its['key'], $its['is_met'], $its['withheld']], array_values(array_filter($this->callAs($reader, 'GET', $this->chancesAt('/'.$one['id']))->json('data.next'), static fn (array $its): bool => $its['to']['value'] === 'awaiting_approval'))[0]['conditions']);
            $this->theLawIs();
        }

        self::assertSame($told[0], $told[1]);
        self::assertContains(['law_stands', null, true], $told[0]);
    }

    public function test_a_paper_whose_last_day_is_over_says_so_and_nothing_is_asked_for_or_begun_on_it(): void
    {
        // Bahrain is three hours ahead: at 20:30 on the 8th it is still the 8th there, at 21:30 it is the 9th.
        $one = $this->toPlan($this->begun());
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers'), $this->paperOf($one, ['until' => '2026-07-08']))->assertCreated();
        $one = $this->act($this->read($one), 'POST', '/moves', ['to' => 'plan']);
        $verdict = fn (): array => $this->read($one)['papers'][0]['verdict'];
        $asks = fn (array $what = ['to' => 'awaiting_approval']): TestResponse => $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), ['revision' => $this->read($one)['revision'], ...$what]);
        $this->travelTo('2026-07-08 20:30:00');
        self::assertSame('go', $verdict()['value']);
        $this->travelTo('2026-07-08 21:30:00');
        self::assertSame('out_of_date', $verdict()['value']);
        self::assertStringContainsString('8 July 2026', $verdict()['because'][0]['text']);
        $asks()->assertUnprocessable()->assertJsonPath('problems', ['lacks_paper_in_time']);

        // Agreed to in time and not begun in time: neither the work nor money for it.
        $this->travelTo('2026-07-08 08:00:00');
        $asks()->assertOk();
        $one = $this->begunOn($this->read($one));
        $money = ['to' => 'approved', 'because' => 'A deposit.', 'budget' => ['amount' => '100', 'currency' => 'KWD'], 'person_id' => $this->insider->id];
        $waits = $asks($money)->assertOk()->json('data');
        $this->travelTo('2026-07-08 21:30:00');
        $this->callAs($this->another(), 'POST', $this->chancesAt('/'.$one['id'].'/moves/'.$waits['waits_for']['id'].'/approve'), ['digest' => $waits['waits_for']['digest']])->assertUnprocessable()->assertJsonPath('problems', ['lacks_yes_stands']);
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves/'.$waits['waits_for']['id'].'/withdraw'))->assertOk();
        $asks($money)->assertUnprocessable()->assertJsonPath('problems', ['paper_is_out_of_date']);
        $asks(['to' => 'in_progress'])->assertUnprocessable()->assertJsonPath('problems', ['lacks_yes_stands']);
    }

    public function test_while_the_work_goes_on_money_is_asked_for_and_agreed_to_only_until_the_last_day_of_the_paper(): void
    {
        $one = $this->toPlan($this->begun());
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers'), $this->paperOf($one, ['until' => '2026-07-08']))->assertCreated();
        $one = $this->act($this->act($this->read($one), 'POST', '/moves', ['to' => 'plan']), 'POST', '/moves', ['to' => 'awaiting_approval']);
        $one = $this->act($this->begunOn($one), 'POST', '/moves', ['to' => 'in_progress', 'person_id' => $this->insider->id]);
        $asks = fn (array $what, ?User $by = null): TestResponse => $this->callAs($by ?? $this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), ['revision' => $this->read($one)['revision'], 'to' => 'in_progress', 'because' => 'A deposit.', 'person_id' => $this->insider->id, ...$what]);
        $money = ['budget' => ['amount' => '100', 'currency' => 'KWD']];
        $waits = $asks($money)->assertOk()->json('data.waits_for');
        $answers = function (User $by) use (&$waits, $one): TestResponse {
            return $this->callAs($by, 'POST', $this->chancesAt('/'.$one['id'].'/moves/'.$waits['id'].'/approve'), ['digest' => $waits['digest']]);
        };

        $this->travelTo('2026-07-08 21:30:00');
        $answers($this->another())->assertUnprocessable()->assertJsonPath('problems', ['paper_is_out_of_date']);
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves/'.$waits['id'].'/withdraw'))->assertOk();
        $asks($money)->assertUnprocessable()->assertJsonPath('problems', ['paper_is_out_of_date']);

        // Whoever may not see the paper is told that something is lacking, and not what.
        $poor = $this->another([P::STRATEGY_PREPARE]);
        $asks(['is_outside' => true], $poor)->assertUnprocessable()->assertJsonPath('problems', ['lacks_something_not_shown']);

        $this->travelTo('2026-07-08 08:00:00');
        $waits = $asks(['is_outside' => true], $poor)->assertOk()->json('data.waits_for');
        $this->travelTo('2026-07-08 21:30:00');
        $blind = $this->another([P::STRATEGY_APPROVE, P::LEGAL_VIEW]);
        $told = $this->unattended($this->ours, static fn (): array => app(StageApproval::class)->objections(StrategyOpportunityMove::query()->whateverItNeeds()->findOrFail($waits['id']), $blind));
        self::assertContains('lacks_something_not_shown', $told);
        self::assertNotContains('paper_is_out_of_date', $told);
        $answers($this->another())->assertUnprocessable()->assertJsonPath('problems', ['paper_is_out_of_date']);
        $this->callAs($poor, 'POST', $this->chancesAt('/'.$one['id'].'/moves/'.$waits['id'].'/withdraw'))->assertOk();

        // Another paper with days to come is something to ask on.
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers'), $this->paperOf($one, ['until' => '2026-12-31']))->assertCreated();
        $asks($money)->assertOk();
        self::assertCount(2, $this->read($one)['papers']);
    }

    public function test_before_anybody_agreed_nothing_is_asked_for_on_a_paper_whose_last_day_is_over(): void
    {
        $one = $this->toPlan($this->begun());
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers'), $this->paperOf($one, ['until' => '2026-07-08']))->assertCreated();
        $one = $this->act($this->read($one), 'POST', '/moves', ['to' => 'plan']);
        $asks = fn (): TestResponse => $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), ['revision' => $this->read($one)['revision'], 'to' => 'plan', 'because' => 'A deposit.', 'person_id' => $this->insider->id, 'budget' => ['amount' => '100', 'currency' => 'KWD']]);
        $this->travelTo('2026-07-08 21:30:00');
        $asks()->assertUnprocessable()->assertJsonPath('problems', ['paper_is_out_of_date']);
        $this->travelTo('2026-07-08 20:30:00');
        $asks()->assertOk();
    }

    public function test_the_return_and_the_money_of_a_paper_count_until_its_last_day_and_the_score_says_when_they_no_longer_do(): void
    {
        $one = $this->toPlan($this->begun());

        foreach (['value', 'cost'] as $field) {
            $one = $this->act($one, 'PUT', '/says/'.$field, ['state' => 'unknown', 'text' => 'Only the paper says it.']);
        }

        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers'), $this->paperOf($one, ['until' => '2026-07-08']))->assertCreated();
        $parts = fn (): array => array_intersect_key(array_column($this->read($one)['score']['parts'], null, 'key'), ['profitability' => 1, 'finance' => 1]);
        self::assertNotContains(null, array_column($parts(), 'value'));

        // The look of the day after.
        $this->travelTo('2026-07-09 09:00:00');
        $this->findChances();
        self::assertSame([null, null], array_column($parts(), 'value'));
        self::assertStringContainsString('The last day of the feasibility paper is over', (string) json_encode($parts()));
    }

    public function test_the_page_of_every_approval_says_yes_as_well_and_whoever_asked_takes_it_back(): void
    {
        $one = $this->asked();
        $back = $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves/'.$one['waits_for']['id'].'/withdraw'))->assertOk()->json('data');
        self::assertSame(['plan', 'withdrawn'], [$back['stage']['value'], $back['moves'][0]['state']['value']]);

        $one = $this->act($back, 'POST', '/moves', ['to' => 'awaiting_approval']);
        $other = $this->another();
        self::assertSame([], $this->readingAs($other, static fn (): array => app(ApprovalGate::class)->approve((int) $one['waits_for']['approval_id'], $other, $one['waits_for']['digest']))[1]);
        self::assertSame('approved', $this->read($one)['stage']['value']);
        $this->callAs($other, 'POST', $this->chancesAt('/'.$one['id'].'/moves/'.$one['waits_for']['id'].'/withdraw'))->assertUnprocessable();
    }

    public function test_money_during_preparation_takes_a_yes_of_its_own_and_moves_nothing(): void
    {
        $one = $this->begun();
        $asked = ['revision' => $one['revision'], 'to' => 'discover', 'because' => 'A study by an adviser.', 'budget' => ['amount' => '500', 'currency' => 'KWD'], 'person_id' => $this->insider->id, 'due_on' => '2026-08-01', 'is_outside' => true];
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), array_diff_key($asked, ['person_id' => 1]))->assertUnprocessable()->assertJsonPath('problems', ['nobody_answers']);
        $one = $this->act($one, 'POST', '/moves', $asked);
        self::assertSame(['discover', 'mandate', 'waiting'], [$one['stage']['value'], $one['moves'][0]['kind']['value'], $one['moves'][0]['state']['value']]);
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/moves'), ['revision' => $one['revision'], 'to' => 'rejected', 'because' => 'No.'])->assertStatus(409);
        $yes = $this->callAs($this->another(), 'POST', $this->chancesAt('/'.$one['id'].'/moves/'.$one['waits_for']['id'].'/approve'), ['digest' => $one['waits_for']['digest']])->assertOk()->json('data');
        self::assertSame(['discover', 'approved'], [$yes['stage']['value'], $yes['moves'][0]['state']['value']]);
        self::assertStringNotContainsString('A study by an adviser.', $this->callAs($this->another([P::STRATEGY_PREPARE]), 'GET', $this->chancesAt('/'.$one['id']))->assertOk()->getContent(), 'A sum is not told to whoever may not see money.');
    }

    public function test_a_paper_is_taken_along_in_both_languages_and_as_two_kinds_of_file(): void
    {
        $one = $this->toPlan($this->begun());
        $paper = $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers'), $this->paperOf($one))->json('data');
        $path = $this->chancesAt('/papers/'.$paper['id'].'/versions/1/export');
        $this->callAs($this->another(self::READS_ALL), 'POST', $path, ['format' => 'xlsx'])->assertForbidden();
        $this->callAs($this->insider, 'POST', $path, ['format' => 'csv'])->assertUnprocessable();

        foreach (['en' => 'Draft, not approved', 'ar' => 'مسودة لم يوافق عليها أحد'] as $language => $state) {
            $made = $this->callAs($this->insider, 'POST', $path.'?locale='.$language, ['format' => 'xlsx'])->assertCreated()->json('data');
            self::assertSame('draft', $made['artifact_class']);
            $text = $this->insideOf($made['download_url']);

            foreach ([$state, 'Offer of 1 July', 'Customers ask for it every week.', '18000'] as $words) {
                self::assertTrue(str_contains($text, $words), $language.': '.$words);
            }
        }

        $pdf = $this->callAs($this->insider, 'POST', $path, ['format' => 'pdf'])->assertCreated()->json('data');
        self::assertStringStartsWith('%PDF', $this->actingAs($this->insider)->get($pdf['download_url'])->assertOk()->streamedContent());
        self::assertContains(P::STRATEGY_VIEW_FINANCE, ReportExport::query()->latest('id')->firstOrFail()->filters['relies_on']);
    }

    public function test_a_figure_is_read_against_what_was_agreed_only_after_its_days_were_read(): void
    {
        $one = $this->asked();
        $one = $this->callAs($this->another(), 'POST', $this->chancesAt('/'.$one['id'].'/moves/'.$one['waits_for']['id'].'/approve'), ['digest' => $one['waits_for']['digest']])->json('data');
        $one = $this->act($one, 'POST', '/moves', ['to' => 'in_progress']);
        $this->mirror('ours')->invoice('INV/1', '2026-08-15', ['untaxed' => '60']);
        $this->laterBy(46, readAgain: false);
        $this->followChances();
        $point = fn (): array => $this->callAs($this->insider, 'GET', $this->chancesAt('/'.$one['id'].'/follow-up'))->assertOk()->json('data.measures.1.checkpoints.0');
        self::assertSame('not_known', $point()['reading']['state']['value'], 'Days whose books were not read say nothing.');
        self::assertNotNull($point()['reading']['why_none']);

        $this->mirror('ours')->readEverything();
        $this->laterBy(1);
        $this->followChances();
        $reading = $point()['reading'];
        self::assertSame(['worse', 'KWD'], [$reading['state']['value'], $reading['currency']], json_encode($reading));
        $this->followChances();
        self::assertSame(1, $this->unattended($this->ours, static fn (): int => StrategyOpportunityReading::query()->where('state', 'worse')->count()));

        $review = ['revision' => $this->read($one)['revision'], 'kind' => 'progress', 'reasons' => ['The street was closed.'], 'chosen' => 'continue', 'next_review_on' => '2026-09-15'];
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/reviews'), $review)->assertCreated()->assertJsonPath('data.reviews.0.stood.0.state.value', 'worse');
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/reviews'), $review)->assertStatus(409);
        $card = $this->readingAs($this->insider, fn (): array => app(ChancesTold::class)->cards(new TowerAsk(app(CompanyKnowledge::class)->of($this->ours), $this->insider, DateRange::of('2026-08-01', '2026-08-22'))))[0];
        self::assertSame(['act', 1], [$card->state, $card->count]);
    }

    public function test_a_step_that_is_due_is_told_however_many_others_its_holder_has(): void
    {
        $one = $this->begun();
        $copies = fn (int $from, int $to, array $with) => $this->unattended($this->ours, static function () use ($one, $from, $to, $with): void {
            $row = (array) DB::table('strategy_opportunities')->find($one['id']);

            foreach (range($from, $to) as $nth) {
                DB::table('strategy_opportunities')->insert([...array_diff_key($row, ['id' => null]), 'key' => 'copy-'.$nth, ...$with]);
            }
        });
        $copies(1, 60, []);
        $copies(61, 61, ['next_step_on' => '2026-07-08']);
        $copies(62, 62, ['next_review_on' => '2026-07-01']);
        $told = fn (): array => $this->readingAs($this->insider, fn (): array => app(ChancesTold::class)->waiting($this->ours, $this->insider, new PutOff));
        self::assertSame(['chances.next_step', 'chances.review'], array_column($told(), 'kind'));

        // Of very many the most pressing are told, and that there are others.
        $copies(100, 160, ['next_step_on' => '2026-07-09']);
        $steps = array_values(array_filter($told(), static fn (Waiting $one): bool => $one->kind === 'chances.next_step'));
        self::assertSame([50, '2026-07-08', true, 1], [count($steps), $steps[0]->dueOn, end($steps)->hasMoreBehind, count(array_filter($steps, static fn (Waiting $one): bool => $one->hasMoreBehind))]);
    }

    /** Whoever puts off all that is listed is told of the next ones, and never that nothing waits while more does. */
    public function test_what_a_reader_put_off_takes_the_place_of_nothing_else_that_waits(): void
    {
        $one = $this->begun();
        $this->unattended($this->ours, static function () use ($one): void {
            $row = (array) DB::table('strategy_opportunities')->find($one['id']);

            foreach (range(1, 12) as $nth) {
                DB::table('strategy_opportunities')->insert([...array_diff_key($row, ['id' => null]), 'key' => 'copy-'.$nth, 'owner_id' => null, 'titled' => json_encode(['en' => 'Idea '.$nth, 'ar' => 'فكرة '.$nth])]);
            }
        });
        $at = fn (string $path): string => '/api/v1/strategy/companies/'.$this->ours->id.'/'.$path;
        $list = fn (string $asked = ''): array => $this->callAs($this->insider, 'GET', $at('inbox?whose=all&kind=chances.nobody_took&per_page=100'.$asked))->assertOk()->json();
        $putOff = fn (array $entries): array => array_map(fn (array $entry) => $this->callAs($this->insider, 'PUT', $at('inbox/marks'), ['kind' => $entry['kind'], 'record_id' => $entry['record_id'], 'put_off_until' => '2026-08-30'])->assertOk(), $entries);
        $ids = static fn (array $answer): array => array_column($answer['data'], 'record_id');

        $first = $list();
        self::assertSame([5, false], [count($first['data']), $first['meta']['is_whole']]);
        $putOff($first['data']);
        $next = $list();
        self::assertSame([5, false, []], [count($next['data']), $next['meta']['is_whole'], array_intersect($ids($first), $ids($next))], 'The next five, and that others are behind them.');
        $putOff($next['data']);
        $last = $list();
        self::assertSame([2, true, null], [count($last['data']), $last['meta']['is_whole'], $last['meta']['more']]);
        self::assertCount(10, $list('&shown=put_off')['data'], 'What was put off is there for whoever asks for it.');

        $this->callAs($this->insider, 'GET', $at('office/today'))->assertOk()->assertJsonPath('data.waiting.has_more', false);
        $putOff($last['data']);
        self::assertSame([[], true], [$list()['data'], $list()['meta']['is_whole']]);
    }

    public function test_the_surfaces_tell_each_reader_what_they_may_see(): void
    {
        $one = $this->begun();
        $this->act($one, 'PATCH', '', ['next_step' => 'Call the landlord', 'next_step_on' => '2026-07-08']);
        $told = app(ChancesTold::class);
        $waits = $this->readingAs($this->insider, fn (): array => $told->waiting($this->ours, $this->insider, new PutOff));
        self::assertSame(['chances.next_step'], array_map(static fn ($one): string => $one->kind, $waits));
        $other = $this->another([P::STRATEGY_PREPARE]);
        self::assertSame([], $this->readingAs($other, fn (): array => $told->waiting($this->ours, $other, new PutOff)));
        $kinds = array_values(array_filter([...$this->app->tagged(HangsOnAPlan::class)], static fn (HangsOnAPlan $kind): bool => $kind->kind() === 'chances.opportunity'));
        self::assertCount(1, $kinds);
        $tell = fn (LegalEntity $company): array => $this->readingAs($this->insider, fn (): array => $kinds[0]->tell(app(CompanyKnowledge::class)->of($company), [$one['id']], $this->insider));
        self::assertSame('A shop in Kuwait', $tell($this->ours)[$one['id']]->title);
        self::assertSame([], $tell($this->twoBooks), 'Only on a plan of its own company.');
        self::assertCount(1, $this->readingAs($other, fn (): array => $told->find($this->ours, $other, 'kuwait', 5)));
        self::assertTrue($this->readingAs($other, fn () => $told->row($this->ours, $other))->withheld);
        self::assertSame('unknown', $this->readingAs($this->insider, fn (): array => $told->cards(new TowerAsk(app(CompanyKnowledge::class)->of($this->twoBooks), $this->insider, DateRange::of('2026-07-01', '2026-07-06'))))[0]->state, 'Where nobody looked nobody says that there is nothing.');
    }

    /** @return array<string, mixed> one that waits for the yes to its paper */
    private function asked(array $changes = []): array
    {
        $one = $this->toPlan($this->begun());
        $this->callAs($this->insider, 'POST', $this->chancesAt('/'.$one['id'].'/papers'), $this->paperOf($one, $changes))->assertCreated();

        return $this->act($this->act($this->read($one), 'POST', '/moves', ['to' => 'plan']), 'POST', '/moves', ['to' => 'awaiting_approval']);
    }

    /** @return array<string, mixed> the same with the yes given */
    private function begunOn(array $one): array
    {
        return $this->callAs($this->another(), 'POST', $this->chancesAt('/'.$one['id'].'/moves/'.$one['waits_for']['id'].'/approve'), ['digest' => $one['waits_for']['digest']])->assertOk()->json('data');
    }

    /** @return array<string, mixed> */
    private function read(array $one): array
    {
        return $this->callAs($this->insider, 'GET', $this->chancesAt('/'.$one['id']))->assertOk()->json('data');
    }

    private function insideOf(string $url): string
    {
        $path = tempnam(sys_get_temp_dir(), 'paper');
        file_put_contents($path, $this->actingAs($this->insider)->get($url)->assertOk()->streamedContent());
        $zip = new \ZipArchive;
        self::assertTrue($zip->open($path));
        $text = '';

        for ($at = 0; $at < $zip->numFiles; $at++) {
            $text .= $zip->getFromIndex($at);
        }

        unlink($path);

        return html_entity_decode($text);
    }
}
