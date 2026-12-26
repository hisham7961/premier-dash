<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\OneWay;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TheOneWay;
use Tests\TestCase;

final class TheWholeWayTest extends TestCase
{
    use RefreshDatabase;
    use TheOneWay;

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
        $this->aMeetingAboutIt($project);
        $this->whatWasCorrectedIsLearned($order);
    }

    private function theyGoAPartOfIt(): void
    {
        $this->does('writes', 'POST', 'departments', ['keys' => ['finance']]);
        $one = $this->comesToWork('financial_analyst');
        $this->does('gives', 'POST', 'orders', ['title' => 'How May went: Quince', 'purpose' => 'To know what is earned', 'to' => 'd'.$one['id'], 'expects' => ['result' => 'The month'], 'input' => ['method' => 'finance_picture', 'period' => ['from' => '2026-05-01', 'to' => '2026-05-31']], 'begins' => true]);
        $this->theClockComesBy();

        $this->theyAgree('theirs');
    }

    private function peopleAndEmployeesComeToWork(): void
    {
        $this->does('writes', 'POST', 'departments', ['keys' => ['finance', 'audit', 'direction']]);
        $this->theyAgree('nobody is there yet');

        foreach (['gives', 'looks', 'decides'] as $does) {
            $this->does('writes', 'POST', 'people', ['user_id' => $this->who($does)->id, 'title_en' => 'Colleague', 'title_ar' => 'زميل']);
        }

        foreach (['financial_analyst' => 'appoints', 'expense_controller' => 'appoints', 'financial_reviewer' => 'governs', 'chief_of_staff' => 'governs'] as $role => $by) {
            $this->team[$role] = $this->comesToWork($role, $by);
        }

        $this->theyAgree('everybody has a desk');
    }

    private function aQuestionToAPersonAndItsAnswer(): int
    {
        $this->aModelSays(['Sales of the month stand at what the books say.']);
        $budget = $this->does('pays', 'POST', 'costs/budgets', ['scope' => 'office', 'currency' => 'USD', 'month_money' => '100.00', 'paid_sources' => ['scripted'], 'limits' => (object) [], 'when_near' => 'go_on', 'because' => 'For the month']);
        $this->does($this->owner, 'POST', "costs/budgets/{$budget['id']}/approve", ['digest' => $budget['approval']['digest']]);
        $order = $this->does('gives', 'POST', 'orders', ['title' => 'Saffron', 'purpose' => 'Look into it', 'to' => 'd'.$this->team['financial_analyst']['id'], 'expects' => ['result' => 'An answer', 'words' => true], 'begins' => true])['id'];
        $this->theClockComesBy();
        $this->theyAgree('it asks');

        foreach (['method' => 'finance_picture', 'period' => ['from' => '2026-05-01', 'to' => '2026-05-31']] as $name => $answer) {
            $asks = $this->asks('gives', 'GET', "orders/{$order}/runs")->json('meta');
            if ($asks['asks'] === null) break;
            $this->does('gives', 'POST', "orders/{$order}/details", ['seen' => $asks['seen'], 'answers' => [$name => $answer]]);
            $this->theClockComesBy();
        }
        echo $this->stands($order), json_encode($this->asks('pays', 'GET', "costs/of/order/{$order}")->json('data.spent')), "\n";
        $this->theyAgree('it was answered');
        $this->looksAt($order);
        echo $this->stands($order), "\n";
        $this->theyAgree('it was looked at');

        return $order;
    }

    private function aPlanOfSeveralWithAYes(): int
    {
        $made = $this->does('gives', 'POST', 'projects', ['request' => 'Monthly review of finance', 'known' => ['without' => ['cash', 'owed']]]);
        echo json_encode([$made['state'], $made['proposed']['problems'], $made['proposed']['missing']]), "\n";
        $made = $this->does('gives', 'POST', "projects/{$made['id']}/ask_for_yes", ['number' => 1, 'seen' => $made['seen']]);
        $this->theyAgree('a yes is asked for');
        $waiting = $this->does('decides', 'GET', 'approvals?status=pending&for=me');
        $one = $this->does('decides', 'GET', 'approvals/'.$waiting[0]['id']);
        $where = '/api/v1/workforce/offices/'.$this->here()->id.'/approvals/'.$one['id'].'/approve';
        $x = $this->callAs($this->who('decides'), 'POST', $where, ['digest' => $one['digest']], false);
        $this->does('decides', 'POST', 'approvals/'.$one['id'].'/approve', ['digest' => $one['digest']]);
        $f = $this->does('governs', 'GET', 'emergency/foreseen?scope=office');
        $hold = $this->does('governs', 'POST', 'emergency', ['scope' => 'office', 'kind' => 'pause', 'why' => 'The books are being read again', 'confirmed' => array_map(static fn ($w) => $w['key'] ?? $w, $f['warnings'])]);
        $this->theClockComesBy();
        $this->theyAgree('it rests');
        echo json_encode(array_column($this->does('gives', 'GET', 'now')['figures'], 'state', 'id')), "\n";
        $this->does('governs', 'POST', "emergency/{$hold['id']}/lift", ['why' => 'They were read']);
        $this->theClockComesBy();
        $this->theyAgree('it goes on');
        $p = $this->does('gives', 'GET', 'projects/'.$made['id']);
        [$results, $expenses, $checks] = array_map(static fn (array $one): int => $one['became']['order_id'], $p['plan']['steps']);
        $this->looksAt($results, 'returned', [['issue' => 'wrong_figure', 'severity' => 'material', 'said' => 'Say first what the month left over.']]);
        echo $this->stands($results), "\n";
        $this->theyAgree('sent back');
        $this->theClockComesBy(6);
        echo $this->stands($results), "\n";
        $this->theyAgree('corrected');
        $this->looksAt($expenses);
        $this->looksAt($results);
        $this->theClockComesBy();
        echo $this->stands($checks), "\n";
        $this->theyAgree('third');
        $w = $this->does('looks', 'GET', 'quality/reviews?state=waiting');
        echo json_encode(array_map(fn ($o) => [$o['order']['id'], $o['reviewer']['id'], $o['level'], $o['why']], $w)), "\n";
        foreach ($w as $o) $this->looksAt($o['order']['id'], as: array_search((int) substr($o['reviewer']['id'], 1), array_map(fn ($u) => $u->id, $this->people['ours'])));
        $this->theClockComesBy();
        $p = $this->does('gives', 'GET', 'projects/'.$made['id']);
        echo json_encode([$p['state'], $p['why'], $p['steps'], $p['result'], $p['may'], $p['lies_with'], $this->stands($p['order_id'])]), "\n";
        $this->looksAt($p['order_id']);
        $this->theClockComesBy();
        $p = $this->does('gives', 'GET', 'projects/'.$made['id']);
        echo json_encode([$p['state'], $p['why'], $p['steps'], $p['result'], $p['may'], $p['lies_with'], $this->stands($p['order_id'])]), "\n";
        $this->theyAgree('joined', true);

        return $made['id'];
    }

    private function aMeetingAboutIt(int $project): void
    {
        $result = $this->does('gives', 'GET', 'projects/'.$project)['result'];
        $file = $this->does('gives', 'POST', "results/{$result['id']}/files", ['format' => 'xlsx']);
        $this->theHouseWorks();
        echo json_encode($file), "\n";
        $analyst = $this->team['financial_analyst']['id'];
        $meeting = $this->does('decides', 'POST', 'meetings', ['subject' => 'What May tells us', 'aim' => 'To agree what is done in June', 'kind' => 'work', 'about' => ['kind' => 'project', 'id' => $project], 'people' => [$this->who('gives')->id], 'employees' => [['id' => $analyst, 'asked_for' => 'The results of May']], 'evidence' => [['kind' => 'result', 'id' => $result['id']]]])['id'];
        foreach (['decides', 'gives'] as $one) $this->does($one, 'POST', "meetings/{$meeting}/join", []);
        $this->theyAgree('they meet');
        echo json_encode(array_column($this->does('gives', 'GET', 'now')['figures'], 'state', 'id')), json_encode($this->does('gives', 'GET', 'now')['gatherings']), "\n";
        $this->theClockComesBy();
        $this->theyAgree('and work');
        $m = $this->does('gives', 'GET', 'meetings/'.$meeting);
        echo json_encode([$m['state'], $m['may'], $m['minutes']['employees']]), "\n";
        $decision = $this->does('gives', 'POST', "meetings/{$meeting}/items", ['kind' => 'decision', 'words' => 'Rent is looked at in June']);
        $action = $this->does('gives', 'POST', "meetings/{$meeting}/items", ['kind' => 'action', 'words' => 'Bring the expenses of May once more', 'to' => 'd'.$this->team['expense_controller']['id'], 'due_on' => '2026-06-10']);
        echo json_encode([$decision, $action]), "\n";
        $x = $this->does('decides', 'POST', "meetings/{$meeting}/items/{$decision['id']}/decide", ['yes' => true, 'seen' => $decision['seen'] ?? 1]);
        $x = $this->does('gives', 'POST', "meetings/{$meeting}/items/{$action['id']}/give", ['seen' => $action['seen'] ?? 1]);
        echo json_encode([$x]), "\n";
        $m = $this->does('decides', 'GET', 'meetings/'.$meeting);
        $this->does('decides', 'POST', "meetings/{$meeting}/end", ['seen' => $m['seen']]);
        $m = $this->does('decides', 'GET', 'meetings/'.$meeting);
        $this->does('decides', 'POST', "meetings/{$meeting}/confirm", ['digest' => $m['minutes']['digest']]);
        echo json_encode($this->does('gives', 'GET', 'meetings/'.$meeting)['minutes']), "\n";
        $this->theClockComesBy();
        $this->theyAgree('after');
    }

    private function whatWasCorrectedIsLearned(int $order): void
    {
        $analyst = $this->team['financial_analyst'];
        $said = $this->does('gives', 'POST', "orders/{$order}/feedback", ['verdict' => 'incomplete', 'reason' => 'The rent was not named', 'right_answer' => 'Name the largest expense beside the sales.']);
        $said = $this->does('governs', 'GET', 'academy/feedback/'.$said['id']);
        $asked = ['accepts' => true, 'lock_version' => $said['lock_version'], 'becomes' => 'terms', 'terms' => ['also' => 'Name the largest expense beside the sales.']];
        echo $this->asks('governs', 'POST', "academy/feedback/{$said['id']}/review", $asked)->getContent(), "\n";
        $said = $this->does('writes', 'POST', "academy/feedback/{$said['id']}/review", $asked);
        echo json_encode($said), "\n";
        $version = $said['new_version_id'];
        $read = $this->does('writes', 'GET', 'versions/'.$version);
        echo json_encode([$read['state'], $read['terms']['instructions'], $read['trial']]), "\n";
        $this->does('writes', 'POST', "versions/{$version}/moves", ['to' => 'testing', 'lock_version' => $read['lock_version']]);
        $lock = fn () => $this->does('writes', 'GET', 'versions/'.$version)['lock_version'];
        echo $this->asks('writes', 'POST', "versions/{$version}/moves", ['to' => 'in_review', 'lock_version' => $lock()])->getContent(), "\n";
        $this->isTried($analyst['id'], $version);
        $this->does('writes', 'POST', "versions/{$version}/moves", ['to' => 'in_review', 'lock_version' => $lock()]);
        $this->isApproved('versions/'.$version);
        $now = $this->does('gives', 'GET', 'deployments/'.$analyst['id']);
        echo json_encode([$now['state'], $now['version'], $now['in_force']['number']]), "\n";
        $lesson = $this->does('gives', 'POST', 'academy/lessons', ['title' => 'Rent first', 'language' => 'en', 'recommended' => 'Look at the rent before the sales.', 'order_id' => $order]);
        echo json_encode($lesson), "\n";
        $lesson = $this->does('gives', 'POST', "academy/lessons/{$lesson['id']}/act", ['act' => 'review', 'lock_version' => $lesson['lock_version'], 'cause' => 'likely', 'better' => 'Name the rent first.']);
        $lesson = $this->does('gives', 'POST', "academy/lessons/{$lesson['id']}/act", ['act' => 'propose', 'lock_version' => $lesson['lock_version']]);
        $w = $this->does('appoints', 'GET', 'approvals?status=pending&for=me');
        echo json_encode($w), "\n";
        $w = $this->does('appoints', 'GET', 'approvals/'.$w[0]['id']);
        $this->does('appoints', 'POST', 'approvals/'.$w['id'].'/approve', ['digest' => $w['digest']]);
        echo json_encode($this->does('gives', 'GET', 'academy/lessons/'.$lesson['id'])), "\n";
        $this->theyAgree('learned', true);
    }
}
