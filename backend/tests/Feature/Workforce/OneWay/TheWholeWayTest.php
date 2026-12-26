<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\OneWay;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TheOneWay;
use Tests\TestCase;

/**
 * From a role in the studio to what was learned of its work, in one office, while another with the same names and roles
 * goes a part of the same way. Each chapter goes on where the one before ended, and reads like the day of the people
 * who go it.
 */
final class TheWholeWayTest extends TestCase
{
    use RefreshDatabase;
    use TheOneWay;

    private const array MAY = ['from' => '2026-05-01', 'to' => '2026-05-31'];

    private const string MORE = 'Name the largest expense beside the sales.';

    /** @var array<string, array<string, mixed>> those at work here, by role */
    private array $team = [];

    #[Test]
    public function from_the_studio_to_what_was_learned(): void
    {
        $this->openTheWay();
        $this->in('theirs', $this->theyGoAPartOfIt(...));
        $this->peopleAndEmployeesComeToWork();
        $order = $this->aQuestionToAPersonAndItsAnswer();
        $project = $this->aPlanOfSeveralWithAYes();
        $this->itsFile($project);
        $this->aMeetingAboutIt($project);
        $this->whatWasCorrectedIsLearned($order);

        $this->everyPageAnswers(['7777.7', '7,777.7', 'Quince']);
        $this->in('theirs', function (): void {
            $this->theyAgree('the other office is as it was');
            $this->everyPageAnswers(['1000.5', '1,000.5', 'Saffron', 'What May tells us', self::MORE]);
        });
    }

    private function theyGoAPartOfIt(): void
    {
        $this->does('writes', 'POST', 'departments', ['keys' => ['finance']]);
        $one = $this->comesToWork('financial_analyst');
        $order = $this->given($one, 'How May went: Quince');
        $this->theClockComesBy();

        self::assertSame('in_review', $this->stands($order));
        self::assertTrue(str_contains($this->resultOf($order), '7,777.70 USD'));
        $this->theyAgree('theirs');
    }

    private function peopleAndEmployeesComeToWork(): void
    {
        $this->does('writes', 'POST', 'departments', ['keys' => ['finance', 'audit', 'direction']]);
        $this->theyAgree('nobody is there yet');

        foreach (['gives', 'looks', 'decides'] as $does) {
            $this->does('writes', 'POST', 'people', ['user_id' => $this->who($does)->id, 'title_en' => 'Colleague', 'title_ar' => 'زميل']);
        }

        // Whoever looks at the work of others, and whoever puts it together, is set to work by who governs.
        foreach (['financial_analyst' => 'appoints', 'expense_controller' => 'appoints', 'financial_reviewer' => 'governs', 'chief_of_staff' => 'governs'] as $role => $by) {
            $this->team[$role] = $this->comesToWork($role, $by);
            self::assertSame('active', $this->team[$role]['state']);
        }

        $seats = DB::table('workforce_seats')->where('office_id', $this->here()->id)->whereNull('left_at')->pluck('deployment_id')->filter()->values()->all();
        self::assertEqualsCanonicalizing(array_column($this->team, 'id'), $seats, 'each has a desk of its own');
        $this->theyAgree('everybody has a desk');
    }

    private function aQuestionToAPersonAndItsAnswer(): int
    {
        $this->aModelSays(['Sales of the month stand at what the books say.']);
        $budget = $this->does('pays', 'POST', 'costs/budgets', ['scope' => 'office', 'currency' => 'USD', 'month_money' => '100.00', 'paid_sources' => ['scripted'], 'limits' => (object) [], 'when_near' => 'go_on', 'because' => 'For the month']);
        $this->does($this->owner, 'POST', "costs/budgets/{$budget['id']}/approve", ['digest' => $budget['approval']['digest']]);

        // It is not told how it shall go about it, and asks rather than guess.
        $order = $this->does('gives', 'POST', 'orders', ['title' => 'Saffron', 'purpose' => 'Look into it', 'to' => 'd'.$this->team['financial_analyst']['id'], 'expects' => ['result' => 'An answer', 'words' => true], 'begins' => true])['id'];
        $this->theClockComesBy();
        self::assertSame('needs_answer', $this->stands($order));
        $this->theyAgree('it asks');

        foreach (['method' => 'finance_picture', 'period' => self::MAY] as $name => $answer) {
            $asks = $this->asks('gives', 'GET', "orders/{$order}/runs")->json('meta');

            if ($asks['asks'] === null) {
                break;
            }

            $this->does('gives', 'POST', "orders/{$order}/details", ['seen' => $asks['seen'], 'answers' => [$name => $answer]]);
            $this->theClockComesBy();
        }

        self::assertSame('in_review', $this->stands($order));
        self::assertTrue(str_contains($this->resultOf($order), '1000.500'));

        // What a model said for it stands on its account, and on that of whoever did it.
        $paid = DB::table('ai_spend')->where('workforce_order_id', $order)->get();
        self::assertCount(1, $paid);
        self::assertSame($this->team['financial_analyst']['id'], $paid[0]->workforce_deployment_id);
        self::assertSame(DB::table('ai_spend')->where('workforce_order_id', $order)->sum('estimated_cost'), $this->does('pays', 'GET', "costs/of/order/{$order}")['spent']['total']);
        $this->theyAgree('it was answered');
        $this->looksAt($order);
        self::assertSame('completed', $this->stands($order));
        $this->theyAgree('it was looked at');

        return $order;
    }

    private function aPlanOfSeveralWithAYes(): int
    {
        $made = $this->does('gives', 'POST', 'projects', ['request' => 'Monthly review of finance', 'known' => ['without' => ['cash', 'owed']]]);
        self::assertSame(['proposed', [], []], [$made['state'], $made['proposed']['problems'], $made['proposed']['missing']]);
        $made = $this->does('gives', 'POST', "projects/{$made['id']}/ask_for_yes", ['number' => 1, 'seen' => $made['seen']]);
        $this->theyAgree('a yes is asked for');

        // A yes takes the password of who gives it, at that moment.
        $one = $this->does('decides', 'GET', 'approvals/'.$this->does('decides', 'GET', 'approvals?status=pending&for=me')[0]['id']);
        $this->nothingIsRemembered();
        $this->callAs($this->who('decides'), 'POST', '/api/v1/workforce/offices/'.$this->here()->id.'/approvals/'.$one['id'].'/approve', ['digest' => $one['digest']], false)->assertForbidden();
        self::assertSame(0, DB::table('workforce_orders')->where('project_id', $made['id'])->count());
        $this->does('decides', 'POST', 'approvals/'.$one['id'].'/approve', ['digest' => $one['digest']]);

        $this->theOfficeRestsAndGoesOn();

        $steps = array_column($this->does('gives', 'GET', 'projects/'.$made['id'])['plan']['steps'], 'became');
        [$results, $expenses, $checks] = array_column($steps, 'order_id');
        self::assertSame(['in_review', 'in_review'], [$this->stands($results), $this->stands($expenses)]);
        self::assertContains($this->stands($checks), ['queued', 'draft', 'waiting', 'assigned']);

        // Sent back with a finding, it is done again; the first stays beside the second.
        $this->looksAt($results, 'returned', [['issue' => 'wrong_figure', 'severity' => 'material', 'said' => 'Say first what the month left over.']]);
        self::assertSame('queued', $this->stands($results));
        $this->theyAgree('sent back');
        $this->theClockComesBy(6);
        self::assertSame('in_review', $this->stands($results));
        self::assertSame(2, DB::table('workforce_deliverables')->where('order_id', $results)->count());
        $this->theyAgree('corrected');
        $this->looksAt($results);
        $this->looksAt($expenses);
        $this->theClockComesBy();

        // The books are looked at once more by somebody of another department, and what it found names where it is from.
        self::assertSame('in_review', $this->stands($checks));
        self::assertSame([], $this->checksThatFailed($checks));
        $this->looksAt($checks);
        $this->theClockComesBy();
        $whole = $this->does('gives', 'GET', 'projects/'.$made['id']);
        self::assertSame(['all' => 3, 'done' => 3, 'without' => 0], $whole['steps']);
        self::assertSame([], $this->checksThatFailed($whole['order_id']));
        $this->looksAt($whole['order_id']);
        $this->theClockComesBy();

        $whole = $this->does('gives', 'GET', 'projects/'.$made['id']);
        self::assertSame(['completed', 'd'.$this->team['chief_of_staff']['id'], true], [$whole['state'], $whole['result']['who']['id'], $whole['result']['is_final']]);
        self::assertTrue(str_contains($this->resultOf($whole['order_id']), '1000.500'));
        $this->theyAgree('it was put together', true);

        return $made['id'];
    }

    private function theOfficeRestsAndGoesOn(): void
    {
        $told = $this->does('governs', 'GET', 'emergency/foreseen?scope=office');
        $hold = $this->does('governs', 'POST', 'emergency', ['scope' => 'office', 'kind' => 'pause', 'why' => 'The books are being read again', 'confirmed' => array_map(static fn (array|string $one): string => $one['key'] ?? $one, $told['warnings'])]);
        $begun = DB::table('workforce_runs')->whereNotNull('began_at')->count();
        $this->theClockComesBy();
        self::assertSame($begun, DB::table('workforce_runs')->whereNotNull('began_at')->count(), 'nothing begins in an office that rests');
        self::assertSame(['paused'], array_values(array_unique($this->statesOfTheEmployees())));
        $this->theyAgree('it rests');

        $this->does('governs', 'POST', "emergency/{$hold['id']}/lift", ['why' => 'They were read']);
        $this->theClockComesBy();
        self::assertGreaterThan($begun, DB::table('workforce_runs')->whereNotNull('began_at')->count());
        self::assertNotContains('paused', $this->statesOfTheEmployees());
        $this->theyAgree('it goes on');
    }

    private function itsFile(int $project): void
    {
        $result = $this->does('gives', 'GET', 'projects/'.$project)['result']['id'];
        $file = $this->does('gives', 'POST', "results/{$result}/files", ['format' => 'xlsx']);
        $this->theHouseWorks();
        $file = $this->does('gives', 'POST', "results/{$result}/files", ['format' => 'xlsx']);
        self::assertSame('completed', $file['status']);
        $at = parse_url($file['download_url'], PHP_URL_PATH);

        $this->nothingIsRemembered();
        $this->callAs($this->who('gives'), 'GET', $at)->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->nothingIsRemembered();
        self::assertContains($this->callAs($this->people['theirs']['gives'], 'GET', $at)->status(), [403, 404]);
    }

    private function aMeetingAboutIt(int $project): void
    {
        $result = $this->does('gives', 'GET', 'projects/'.$project)['result']['id'];
        $analyst = $this->team['financial_analyst']['id'];
        $meeting = $this->does('decides', 'POST', 'meetings', [
            'subject' => 'What May tells us', 'aim' => 'To agree what is done in June', 'kind' => 'work', 'about' => ['kind' => 'project', 'id' => $project], 'people' => [$this->who('gives')->id],
            'employees' => [['id' => $analyst, 'asked_for' => 'The results of May']], 'evidence' => [['kind' => 'result', 'id' => $result]],
        ])['id'];

        foreach (['decides', 'gives'] as $one) {
            $this->does($one, 'POST', "meetings/{$meeting}/join");
        }

        // Only who joined sits at the table, in the picture as in the minutes.
        $now = $this->does('gives', 'GET', 'now');
        self::assertSame([['u'.$this->who('gives')->id, 'u'.$this->who('decides')->id]], array_map(static function (array $one): array {
            sort($one['figures'], SORT_NATURAL);

            return $one['figures'];
        }, $now['gatherings']));
        $this->theyAgree('they meet');
        $this->theClockComesBy();
        $read = $this->does('gives', 'GET', 'meetings/'.$meeting);
        self::assertSame(['Monthly review of finance', "/workforce/projects/{$project}?office={$this->here()->id}"], [$read['about']['title'], $read['about']['to']]);
        self::assertSame([$analyst], DB::table('workforce_orders')->where('meeting_id', $meeting)->pluck('deployment_id')->all(), 'what an employee brings is work of its own');

        // Whoever proposes does not decide, and what is decided to be done is work for somebody.
        $point = $this->does('gives', 'POST', "meetings/{$meeting}/items", ['kind' => 'decision', 'words' => 'Rent is looked at in June'])['minutes']['decisions'][0];
        self::assertGreaterThanOrEqual(400, $this->asks('gives', 'POST', "meetings/{$meeting}/items/{$point['id']}/decide", ['yes' => true, 'seen' => $point['seen']])->status());
        $this->does('decides', 'POST', "meetings/{$meeting}/items/{$point['id']}/decide", ['yes' => true, 'seen' => $point['seen']]);
        $act = $this->does('gives', 'POST', "meetings/{$meeting}/items", ['kind' => 'action', 'words' => 'Bring the expenses of May once more', 'to' => 'd'.$this->team['expense_controller']['id'], 'due_on' => '2026-06-10'])['minutes']['actions'][0];
        $this->does('gives', 'POST', "meetings/{$meeting}/items/{$act['id']}/give", ['seen' => $act['seen']]);
        $this->does('decides', 'POST', "meetings/{$meeting}/end", ['seen' => $this->does('decides', 'GET', 'meetings/'.$meeting)['seen']]);
        $this->does('decides', 'POST', "meetings/{$meeting}/confirm", ['digest' => $this->does('decides', 'GET', 'meetings/'.$meeting)['minutes']['digest']]);

        $minutes = $this->does('gives', 'GET', 'meetings/'.$meeting)['minutes'];
        self::assertSame(['approved', 'given'], [$minutes['decisions'][0]['state'], $minutes['actions'][0]['state']]);
        $follows = $minutes['actions'][0]['order']['id'];
        self::assertSame([$this->team['expense_controller']['id'], null, $meeting], array_values((array) DB::table('workforce_orders')->where('id', $follows)->first(['deployment_id', 'project_id', 'meeting_id'])), 'the project is over, the work after it stands by itself');
        $this->theClockComesBy();
        self::assertNotSame('queued', $this->stands($follows));
        self::assertSame([], $this->does('gives', 'GET', 'now')['gatherings']);
        $this->theyAgree('they met');
    }

    private function whatWasCorrectedIsLearned(int $order): void
    {
        $analyst = $this->team['financial_analyst'];
        $said = $this->does('gives', 'POST', "orders/{$order}/feedback", ['verdict' => 'incomplete', 'reason' => 'The rent was not named', 'right_answer' => self::MORE])['id'];
        $asked = ['accepts' => true, 'lock_version' => $this->does('governs', 'GET', 'academy/feedback/'.$said)['lock_version'], 'becomes' => 'terms', 'terms' => ['also' => self::MORE]];
        $version = $this->does('writes', 'POST', "academy/feedback/{$said}/review", $asked)['new_version_id'];

        // One sentence more, and it is tried and approved like the first; until then it works by the old one.
        $read = $this->does('writes', 'GET', 'versions/'.$version);
        self::assertSame(['draft', self::MORE, 'never_tried'], [$read['state'], $read['terms']['instructions'], $read['trial']['why']]);
        $moves = fn (string $to) => $this->asks('writes', 'POST', "versions/{$version}/moves", ['to' => $to, 'lock_version' => $this->does('writes', 'GET', 'versions/'.$version)['lock_version']]);
        $moves('testing')->assertSuccessful();
        self::assertSame(['not_tested'], $moves('in_review')->json('problems'));
        self::assertGreaterThanOrEqual(400, $this->asks('appoints', 'POST', "versions/{$version}/approve", array_intersect_key($this->does('appoints', 'GET', 'versions/'.$version), ['digest' => 1, 'lock_version' => 1]))->status());
        self::assertSame(1, $this->does('gives', 'GET', 'deployments/'.$analyst['id'])['in_force']['number']);
        $this->isTried($analyst['id'], $version);
        $moves('in_review')->assertSuccessful();
        $this->isApproved('versions/'.$version);
        $now = $this->does('gives', 'GET', 'deployments/'.$analyst['id']);
        self::assertSame(['active', 2], [$now['state'], $now['in_force']['number']]);
        $this->looksAt($this->doneBy($now, 'After what was learned'));

        // What one learned of it is the knowledge of the office once somebody else says so.
        $lesson = $this->does('gives', 'POST', 'academy/lessons', ['title' => 'Rent first', 'language' => 'en', 'recommended' => 'Look at the rent before the sales.', 'order_id' => $order]);
        $lesson = $this->does('gives', 'POST', "academy/lessons/{$lesson['id']}/act", ['act' => 'review', 'lock_version' => $lesson['lock_version'], 'cause' => 'likely', 'better' => 'Name the rent first.']);
        $lesson = $this->does('gives', 'POST', "academy/lessons/{$lesson['id']}/act", ['act' => 'propose', 'lock_version' => $lesson['lock_version']]);
        self::assertNull($lesson['knowledge_id']);
        $one = $this->does('appoints', 'GET', 'approvals/'.$lesson['approval_id']);
        $this->does('appoints', 'POST', 'approvals/'.$one['id'].'/approve', ['digest' => $one['digest']]);
        $lesson = $this->does('gives', 'GET', 'academy/lessons/'.$lesson['id']);
        self::assertSame('adopted', $lesson['state']['key']);
        self::assertSame($this->here()->id, DB::table('workforce_knowledge')->where('id', $lesson['knowledge_id'])->value('office_id'));
        $this->theyAgree('it was learned', true);
    }

    /** @param  array<string, mixed>  $employee */
    private function given(array $employee, string $title): int
    {
        return $this->does('gives', 'POST', 'orders', ['title' => $title, 'purpose' => 'To know what is earned', 'to' => 'd'.$employee['id'], 'expects' => ['result' => 'The month'], 'input' => ['method' => 'finance_picture', 'period' => self::MAY], 'begins' => true])['id'];
    }

    /** @param  array<string, mixed>  $employee */
    private function doneBy(array $employee, string $title): int
    {
        $order = $this->given($employee, $title);
        $this->theClockComesBy();
        self::assertSame($employee['in_force']['id'], DB::table('workforce_runs')->where('order_id', $order)->value('version_id'));

        return $order;
    }

    private function resultOf(int $order): string
    {
        return (string) json_encode($this->does('gives', 'GET', 'results/'.$this->does('gives', 'GET', 'results?order='.$order)[0]['id']));
    }

    /** @return list<string> */
    private function checksThatFailed(int $order): array
    {
        $checks = $this->does('gives', 'GET', "orders/{$order}/quality")['results'][0]['checks'];

        return array_values(array_column(array_filter($checks, static fn (array $one): bool => $one['state']['code'] === 'failed'), 'key'));
    }

    /** @return list<string> */
    private function statesOfTheEmployees(): array
    {
        return array_values(array_column(array_filter($this->does('gives', 'GET', 'now')['figures'], static fn (array $one): bool => $one['being'] === 'ai'), 'state'));
    }
}
