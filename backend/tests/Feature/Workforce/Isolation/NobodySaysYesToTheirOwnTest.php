<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Isolation;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Workforce\People\WorkOfAColleagueTest;
use Tests\Feature\Workforce\Plans\WhichResultWasDecidedTest;
use Tests\Feature\Workforce\Quality\IndependenceTest;
use Tests\Feature\Workforce\Staff\StaffMovesTest;
use Tests\Support\FillsEveryOffice;
use Tests\Support\PaysForTheWorkforce;
use Tests\Support\TurnsTheEnterprise;
use Tests\TestCase;

/** Every way that says yes to something in an office, tried by whoever asked for it or wrote it, who holds every right there is. */
final class NobodySaysYesToTheirOwnTest extends TestCase
{
    use FillsEveryOffice;
    use PaysForTheWorkforce;
    use RefreshDatabase;
    use TurnsTheEnterprise;

    /** What such an address is called. A new one is tried below or stands in the other list with its reason. */
    private const SAYS_YES = '~/(approve|accept|act|decide|decision|review|give|now|moves|publish|reviews)$~';

    /** Tried with the piece it is of, where such a thing can be brought as far as its yes. */
    private const TRIED_BY = [
        'versions/{version}/approve' => [StaffMovesTest::class, 'whoever_wrote_in_a_version_does_not_approve_it_not_even_the_owner'],
        'quality/reviews/{review}/give' => [IndependenceTest::class, 'a_person_reviews_neither_what_they_did_themselves_nor_what_they_may_not_see'],
        'orders/{order}/accept' => [WorkOfAColleagueTest::class, 'what_somebody_gave_themselves_is_not_accepted_or_declined'],
        'projects/{project}/decide' => [WhichResultWasDecidedTest::class, 'test_a_legal_result_the_gate_did_not_take_is_accepted_by_nobody_who_asked_for_it_and_laid_there_as_soon_as_it_can_be'],
    ];

    private const NOT_A_YES = [
        'projects/{project}/accept' => 'whoever may give work begins what they asked for; anybody else asks for the yes, which is one of the operations below',
        'layout/draft/publish' => 'the picture of an office gives nobody anything',
        'versions/{version}/moves' => 'on the way to a yes: a test, and somebody else asked to look',
        'deployments/{deployment}/moves' => 'to work, to rest and away again, with what was approved before',
        'center/skills/reviews' => 'the skills of the installation, which nobody in an office wrote',
        'academy/feedback/{feedback}/review' => 'whether a remark is taken up; what is learned from it waits for a yes of its own',
        'academy/lessons/{lesson}/act' => 'what it was, and that a yes is asked for; that yes is one of the operations below',
    ];

    private const BUDGET = ['scope' => 'office', 'currency' => 'USD', 'month_money' => '50', 'paid_sources' => ['invented'], 'limits' => [], 'when_near' => 'go_on', 'because' => 'Invented'];

    private User $asked;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheOffices();
        $this->turnTheEnterprise(true);
        $this->turnTheEnterprise(true, $this->ours);
        $this->asked = $this->holds('ours', 'gulf', 'riyadh');
        $this->other = $this->holds('ours', 'gulf', 'riyadh');
        $this->fillOffice($this->oursOffice, 100_000, $this->asked);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> what is said at each, and what keeps whoever stands behind it from saying it */
    private function yes(): array
    {
        $settled = ['lock_version' => 1, 'confirm' => true, 'act' => 'approve', 'from' => '2027-06-15'];

        return [
            'academy/materials/{material}/act' => [$settled, 'somebody_else_approves_it'],
            'academy/curricula/{curriculum}/act' => [$settled, 'somebody_else_approves_it'],
            'academy/exercises/{exercise}/act' => [$settled, 'somebody_else_approves_it'],
            'knowledge/{knowledge}/decision' => [['agrees' => true, 'has_read_it' => true], 'not_ones_own'],
        ];
    }

    #[Test]
    public function every_address_that_says_yes_is_tried_here_or_named_with_its_reason(): void
    {
        $there = [];

        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/workforce/') && in_array('POST', $route->methods(), true) && preg_match(self::SAYS_YES, $route->uri()) === 1) {
                $there[] = str_replace(['api/v1/workforce/', 'offices/{office}/'], '', $route->uri());
            }
        }

        $known = [...array_keys($this->yes()), ...array_keys(self::TRIED_BY), ...array_keys(self::NOT_A_YES), 'approvals/{approval}/approve', 'costs/budgets/{budget}/approve', 'costs/budgets/now', 'center/public-knowledge/{public}/decision'];
        $this->assertEqualsCanonicalizing($known, $there);

        foreach (self::TRIED_BY as [$class, $test]) {
            $this->assertTrue(method_exists($class, $test), $test);
        }
    }

    #[Test]
    public function whoever_asked_for_it_or_wrote_it_is_refused_at_every_address_that_says_yes(): void
    {
        $said = [];

        foreach ($this->yes() as $uri => [$body, $why]) {
            $at = '/api/v1/workforce/offices/'.$this->oursOffice->id.'/'.(string) preg_replace('/\{\w+}/', '100001', $uri);

            foreach (['asked' => $this->asked, 'other' => $this->other] as $who => $person) {
                DB::beginTransaction();
                $this->signIn($person);
                $answer = $this->ask('POST', $at, $body);
                DB::rollBack();
                $said[$uri][$who] = [$answer->status(), $answer->json('problems') ?? $answer->json('error')];
            }
        }

        $this->assertSame(array_map(static fn (array $one): array => ['asked' => [422, [$one[1]]], 'other' => [200, null]], $this->yes()), $said);
    }

    #[Test]
    public function every_operation_of_the_center_waits_for_somebody_who_did_not_ask_for_it(): void
    {
        $operations = [];

        foreach ($this->pastTheDoors(static fn (): array => Approval::query()->withoutGlobalScopes()->orderBy('id')->get()->all()) as $one) {
            $operations[] = $one->operation;
            $yes = function (User $by, string $digest) use ($one): array {
                DB::beginTransaction();
                $this->signIn($by);
                $answer = $this->ask('POST', '/api/v1/workforce/offices/'.$this->oursOffice->id.'/approvals/'.$one->id.'/approve', ['digest' => $digest]);
                $state = DB::table('approvals')->where('id', $one->id)->value('status');
                DB::rollBack();

                return [$answer->status(), $answer->json('problems'), $state];
            };

            // What a budget keeps apart it reads from the budget itself: it is tried with a real one below.
            $isABudget = $one->operation === ApprovalOperation::WORKFORCE_BUDGET_RAISE;
            $isABudget || $this->assertSame([422, ['needs_a_second_person'], Approval::PENDING], $yes($this->asked, $one->payload_digest), $one->operation);
            DB::table('approvals')->where('id', $one->id)->update(['requested_by' => $this->owner->id]);
            // The owner who asked is a person who asked. What the business spends of its own is theirs to decide alone.
            $isABudget || $this->assertSame([422, ['needs_a_second_person'], Approval::PENDING], $yes($this->owner, $one->payload_digest), $one->operation);
            // What somebody read an hour ago and what stands there now are two things.
            $this->assertSame([409, ['digest_mismatch'], Approval::PENDING], $yes($this->other, str_repeat('b', 64)), $one->operation);
        }

        $this->assertEqualsCanonicalizing(ApprovalOperation::OF_THE_WORKFORCE, $operations);
    }

    /** The approvals of the whole platform are of one kind, and other parts have addresses of their own for them. */
    #[Test]
    public function at_the_address_of_another_part_it_is_no_other_yes_and_not_there_for_whoever_the_center_is_closed_to(): void
    {
        $without = $this->userWith(array_values(array_filter(Permissions::all(), static fn (string $one): bool => ! str_starts_with($one, 'workforce.'))), [$this->books['ours']->id]);
        $numbers = range(100_001, 100_000 + count(ApprovalOperation::OF_THE_WORKFORCE));
        $body = ['digest' => str_repeat('a', 64), 'note' => 'Invented', 'reason' => 'Invented'];
        $tried = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_contains($route->uri(), '{approval}') || ! in_array('POST', $route->methods(), true) || str_starts_with($route->uri(), 'api/v1/workforce/')) {
                continue;
            }

            foreach ($numbers as $number) {
                $at = '/'.str_replace(['{approval}', '{entity}'], [(string) $number, (string) $this->ours->id], $route->uri());
                DB::beginTransaction();
                $this->signIn($without);
                $this->assertSame(404, $this->ask('POST', $at, $body)->status(), $at);
                $this->signIn($this->asked);
                $this->ask('POST', $at, $body);
                // Whoever asked may take back what they asked for, and nothing else.
                $this->assertContains(DB::table('approvals')->where('id', $number)->value('status'), [Approval::PENDING, Approval::WITHDRAWN], $at);
                DB::rollBack();
                $tried++;
            }
        }

        $this->assertGreaterThan(60, $tried);
    }

    #[Test]
    public function a_budget_is_asked_for_and_said_yes_to_in_one_breath_by_the_owner_of_the_installation_alone(): void
    {
        $this->pricedModel('invented');
        $costs = '/api/v1/workforce/offices/'.$this->oursOffice->id.'/costs/budgets';
        $this->signIn($this->asked);
        $this->ask('POST', $costs.'/now', self::BUDGET)->assertForbidden()->assertJsonPath('problems', ['not_permitted']);
        $asked = $this->ask('POST', $costs, self::BUDGET);
        $this->assertSame('', $asked->isSuccessful() ? '' : (string) $asked->getContent());
        $id = (int) $asked->json('data.id');
        $digest = (string) DB::table('approvals')->where('operation', ApprovalOperation::WORKFORCE_BUDGET_RAISE)->latest('id')->value('payload_digest');
        $this->ask('POST', $costs.'/'.$id.'/approve', ['digest' => $digest])->assertUnprocessable()->assertJsonPath('problems', ['asked_by_the_same']);
        $this->signIn($this->other);
        $this->ask('POST', $costs.'/'.$id.'/approve', ['digest' => str_repeat('b', 64)])->assertUnprocessable();
        $this->ask('POST', $costs.'/'.$id.'/approve', ['digest' => $digest])->assertSuccessful();
    }

    #[Test]
    public function what_is_to_be_known_everywhere_is_decided_by_somebody_who_did_not_write_it(): void
    {
        $said = ['kind' => 'concept', 'title_en' => 'Invented', 'title_ar' => 'مخترع', 'text_en' => 'Invented', 'text_ar' => 'مخترع', 'source_name' => 'Invented', 'as_of' => '2027-06-01'];
        $this->signIn($this->asked);
        $id = (int) $this->ask('POST', '/api/v1/workforce/center/public-knowledge', $said)->assertSuccessful()->json('data.id');
        $at = '/api/v1/workforce/center/public-knowledge/'.$id.'/decision';
        $this->ask('POST', $at, ['agrees' => true])->assertUnprocessable();
        $this->signIn($this->other);
        $this->ask('POST', $at, ['agrees' => true])->assertSuccessful();
    }
}
