<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\AppSetting;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as Way;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use ReflectionNamedType;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\WorkforceWorld;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/**
 * What the pages of the releases before answer beside the workforce center. Every address the release before had that
 * reads is asked as the owner, as somebody with a few rights and as an adviser from outside: while an office is at work,
 * and once the center is turned off with that work in it.
 *
 * That the code of the release before answers the same on the same records is asked of it by `tools/release/ask.php --as` and `compare.py --exact`.
 */
final class OlderPagesTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;
    use WorkInAnOffice;

    private const ASKED = 'from=2027-02-01&to=2027-02-28&range=custom&start=2027-02-01&end=2027-02-28&q=re';

    /** What names the center while it is off, and why. */
    private const NAMES_IT = [
        'v1/auth/me' => 'The rights of the reader, and every page with its state: `off` for those of the center.',
        'v1/auth/sessions' => 'What the sign-in of a device may do is the rights of its owner.',
        'v1/admin/roles' => 'Its rights are given before anybody can work with it.',
        'v1/admin/users' => 'The same.',
        'v1/admin/users/{user}/permissions' => 'The same.',
        'v1/ai/capabilities' => 'What the assistant calls a record a question can be about, by its kind. Nobody is shown that list.',
        'v1/admin/audit-log' => 'What was done stays on the trail.',
    ];

    /** What tells of its work while it is on, and why. Everything else answers the same, on or off. */
    private const TELLS_OF_ITS_WORK = [
        'v1/auth/me' => 'The state of its pages.',
        'v1/auth/sessions' => 'Whoever is asking has signed in once more.',
        'v1/admin/audit-log' => 'That it was turned off.',
        'v1/legal/tasks' => 'Work of an employee is a task on the one board.',
        'v1/legal/inbox/everybody' => 'The same.',
        'v1/legal/control-tower' => 'The open tasks are counted.',
        'v1/legal/control-tower/brief' => 'The same.',
        'v1/admin/legal-work' => 'Work that waits is counted.',
        'v1/search' => 'A task is found by its title.',
        'v1/legal/search' => 'The same.',
        'v1/legal/approvals' => 'What it asks somebody to decide is a request beside the others.',
        'v1/legal/inbox' => 'The same.',
        'v1/legal/settings' => 'Which of its decisions two persons take.',
        'v1/notifications/rules' => 'What it can tell somebody.',
    ];

    #[Test]
    public function beside_the_center_an_older_page_answers_as_ever_and_has_no_word_of_it_while_it_is_off(): void
    {
        $this->openTheWork();
        $this->withoutMiddleware(ThrottleRequests::class);
        Http::preventStrayRequests();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00', 'UTC'));
        $this->mirror('ours')->invoice('S/1', '2027-02-04', ['untaxed' => '1000.500']);

        // More than one that is finished: what a list reads for each of them it has to read for all.
        foreach (['Pay the fee', 'Send the return'] as $done) {
            $this->legalTask(['title' => $done, 'state' => Task::DONE, 'completed_at' => now(), 'completed_by' => $this->owner->id]);
        }

        $layla = $this->employ($this->oursOffice);
        $running = $this->take($this->given($layla, ['title' => 'Look at the margin']));
        $this->complete($this->take($this->given($layla, ['title' => 'Bring the figures'])));
        $this->given($layla, ['title' => 'Write it down', 'after' => [(int) $running->id]]);
        $this->approval($running, ['subject_type' => (new Task)->getMorphClass(), 'subject_id' => Task::query()->withoutGlobalScopes()->min('id'), 'payload' => ['task' => 1]]);
        $this->approval($running, ['operation' => ApprovalOperation::WORKFORCE_WORK_APPROVE, 'status' => Approval::PENDING, 'decided_by' => null, 'decided_at' => null]);

        $few = $this->userWith([P::LEGAL_VIEW, P::FINANCE_VIEW, P::REPORTS_VIEW, P::STRATEGY_VIEW, P::WORKFORCE_VIEW], [$this->books['ours']->id]);
        $ways = $this->olderAddresses();
        $on = ['the owner' => $this->answers($this->owner, $ways)];
        self::assertGreaterThan(300, count(self::given200($on['the owner'])));
        $ways = array_intersect_key($ways, self::given200($on['the owner']));
        $on += ['a few rights' => $this->answers($few, $ways), 'an adviser' => $this->answers($this->adviser, $ways)];

        $this->turnTheWorkforce(false);

        foreach (['the owner' => $this->owner, 'a few rights' => $few, 'an adviser' => $this->adviser] as $who => $reader) {
            $theirs = array_intersect_key($ways, self::given200($on[$who]));
            self::assertNotSame([], $theirs, $who);
            $off = $this->answers($reader, $theirs);
            self::assertSame([], array_keys(array_filter($on[$who] + $off, static fn (array $one): bool => $one[0] >= 500)), $who);
            // What the law calls the papers of the people who work in a company, and a field that says nothing.
            $named = array_filter($off, static fn (array $one): bool => preg_match('/workforce(?!_document|_office_id)|AI employee|Layla/i', $one[1]) === 1);
            self::assertSame([], array_keys(array_diff_key($named, self::NAMES_IT)), $who.' reads of the center while it is off');
            $changed = array_filter($off, static fn (array $one, string $way): bool => $one !== $on[$who][$way], ARRAY_FILTER_USE_BOTH);
            self::assertSame([], array_keys(array_diff_key($changed, self::TELLS_OF_ITS_WORK)), $who.' is answered something else for the center');
        }
    }

    /** With the center or with its office alone: whoever could decide it does not find it, and it waits as it was. */
    #[Test]
    public function what_an_office_asks_somebody_to_decide_goes_and_comes_with_the_office(): void
    {
        $this->openTheWork();
        $order = $this->given($this->employ($this->oursOffice));
        $asked = $this->approval($order, ['operation' => ApprovalOperation::WORKFORCE_WORK_APPROVE, 'status' => Approval::PENDING, 'decided_by' => null, 'decided_at' => null]);
        $found = fn (): array => [
            in_array($asked, array_column($this->callAs($this->owner, 'GET', '/api/v1/legal/approvals')->assertOk()->json('data'), 'id'), true),
            in_array('decision:'.$asked, array_column($this->callAs($this->owner, 'GET', '/api/v1/legal/inbox')->assertOk()->json('data'), 'key'), true),
            $this->callAs($this->owner, 'GET', '/api/v1/legal/approvals/'.$asked)->status(),
        ];

        $this->assertSame([true, true, 200], $found());
        $this->putOffice($this->oursOffice, WorkforceOffice::OFF);
        $this->assertSame([false, false, 404], $found());
        $this->putOffice($this->oursOffice, WorkforceOffice::ON);
        $this->turnTheWorkforce(false);
        $this->assertSame([false, false, 404], $found());
        $this->turnTheWorkforce(true);
        $this->assertSame([true, true, 200], $found());
        $this->assertSame(Approval::PENDING, DB::table('approvals')->where('id', $asked)->value('status'));
    }

    /** Whoever saves how the law is run sees no decision of the center while it is off, and so changes none. */
    #[Test]
    public function a_decision_the_settings_do_not_show_stays_as_it_was(): void
    {
        $this->openTheOffices([P::STRATEGY_ADMINISTER, P::WORKFORCE_MANAGE_BUDGETS]);
        $its = ApprovalOperation::WORKFORCE_BUDGET_RAISE;
        $own = ApprovalOperation::STRATEGY_GUARDIAN_CHANGE;
        AppSetting::set(ApprovalOperation::SECOND_PERSON_SETTING, [$its], 'legal', false, (int) $this->owner->id);
        $shown = fn (): array => array_column($this->callAs($this->owner, 'GET', '/api/v1/legal/settings')->assertOk()->json('data.decisions'), 'code');

        self::assertContains($its, $shown());
        $this->turnTheWorkforce(false);
        self::assertNotContains($its, $shown());
        self::assertContains($own, $shown());

        $this->callAs($this->owner, 'PATCH', '/api/v1/legal/settings', ['two_people_for' => [$own]])->assertOk();
        self::assertEqualsCanonicalizing([$its, $own], AppSetting::get(ApprovalOperation::SECOND_PERSON_SETTING));
    }

    /** Every address that reads and that the release before had, but those of the center itself, which came with a release of its own. @return array<string, Way> */
    private function olderAddresses(): array
    {
        $before = json_decode((string) file_get_contents(base_path('tests/Fixtures/release_before.json')), true, flags: JSON_THROW_ON_ERROR)['server']['addresses'];
        $ways = [];

        foreach (Route::getRoutes()->getRoutes() as $way) {
            if (str_starts_with($way->uri(), 'api/v1/') && ! str_starts_with($way->uri(), 'api/v1/workforce') && isset($before['GET '.substr($way->uri(), 4)])) {
                $ways[substr($way->uri(), 4)] = $way;
            }
        }

        return $ways;
    }

    /**
     * @param  array<string, Way>  $ways
     * @return array<string, array{int, string}> what each answers, and nothing of it is kept
     */
    private function answers(User $reader, array $ways): array
    {
        return array_map(function (Way $way) use ($reader): array {
            DB::beginTransaction();
            $answer = $this->callAs($reader, 'GET', '/'.$this->toARecord($way).'?'.self::ASKED);
            DB::rollBack();

            return [$answer->status(), $answer->baseResponse instanceof StreamedResponse ? '' : (string) $answer->getContent()];
        }, $ways);
    }

    /** @param  array<string, array{int, string}>  $answers */
    private static function given200(array $answers): array
    {
        return array_filter($answers, static fn (array $one): bool => $one[0] === 200);
    }

    /** The oldest record there is for each name in the address. */
    private function toARecord(Way $way): string
    {
        $records = [];

        foreach ($way->signatureParameters() as $one) {
            $type = $one->getType();
            $records[$one->getName()] = $type instanceof ReflectionNamedType && is_subclass_of($type->getName(), Model::class) ? DB::table((new ($type->getName()))->getTable())->min('id') : null;
        }

        return (string) preg_replace_callback('/\{(\w+)\??\}/', static fn (array $name): string => (string) ($records[$name[1]] ?? 1), $way->uri());
    }
}
