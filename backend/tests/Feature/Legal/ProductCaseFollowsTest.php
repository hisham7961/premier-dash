<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\DutyEvent;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Notifications\NotificationTypes;
use App\Jobs\EvaluateLegalObligations;
use App\Models\AuditLog;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceDraft;
use App\Models\Notification;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * What follows from a report that a product harmed somebody and from a recall: a duty where an
 * approved rule says so, a notice, a letter a person hands in, and nothing about the person outside
 * the report. Every rule, authority and person here is invented.
 */
final class ProductCaseFollowsTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    /** Each of these stays on the report. */
    private const PERSON = [
        'reporter_name' => 'Fixture Reporter Example',
        'reporter_contact' => '+965 5555 0101',
        'patient_description' => 'A woman of forty from the invented quarter',
        'narrative' => 'Her left hand turned red and swollen within one hour of use',
    ];

    /** Works on cases and may read who was harmed. */
    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithOneProduct();
        $this->travelTo('2026-12-22 09:00:00');
        $this->here->forceFill(['timezone' => 'Asia/Kuwait'])->save();
        $this->regulator($this->here);
        $this->officer = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_VIEW_ADVERSE_EVENTS,
        ], [(int) $this->company->id]);
    }

    /** In this invented country a regulator hears of serious harm within ten days, on a form of its own. */
    private function aRuleAboutSeriousHarm(): void
    {
        $common = ['packCode' => 'FIX.harm', 'topic' => 'sector_specific', 'effectiveFrom' => '2026-01-01'];

        $this->approvedRule($this->here, RuleOutcome::DUE_DATE, ['anchor' => 'event_date', 'offset_days' => 10], ...['key' => 'fixture.harm.date', 'publish' => false, ...$common]);
        $this->approvedRule($this->here, RuleOutcome::EVENT_DUTY, [
            'form' => 'EXAMPLE-H1', 'on_event' => DutyEvent::SERIOUS_PRODUCT_REPORT, 'dated_by' => 'fixture.harm.date',
            'authority' => 'A product regulator', 'authority_ar' => 'جهة تنظيم المنتجات',
        ], ...['key' => 'fixture.harm.duty', ...$common]);
    }

    /** @param  array<string, mixed>  $more */
    private function report(array $more = []): int
    {
        return (int) $this->ask($this->officer, 'POST', 'product-adverse-events', [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'product_id' => $this->product->id,
            'jurisdiction_id' => $this->here->id, 'reported_on' => '2026-12-20', 'occurred_on' => '2026-12-18',
            'source' => 'consumer', 'severity' => 'serious', 'batch' => 'LOT-77', ...self::PERSON, ...$more,
        ])->assertCreated()->json('data.id');
    }

    /** What the worker does after a report was written down. */
    private function workOut(): void
    {
        app()->call([new EvaluateLegalObligations((int) $this->entity->id), 'handle']);
    }

    private function onTheReport(int $report, ?User $reader = null): TestResponse
    {
        return $this->ask($reader ?? $this->officer, 'GET', "product-adverse-events/{$report}")->assertOk();
    }

    private static function saysNothingAboutThePerson(string $text, string $where): void
    {
        foreach (self::PERSON as $field => $value) {
            self::assertStringNotContainsString($value, $text, "{$where} repeats {$field}");
        }
    }

    // ── the duty ──────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function serious_harm_begins_the_duty_an_approved_rule_names_with_its_authority_and_its_day(): void
    {
        $this->aRuleAboutSeriousHarm();
        $serious = $this->report();
        $slight = $this->report(['severity' => 'not_serious']);
        $this->workOut();

        $duty = $this->onTheReport($serious)->json('data.duties');
        self::assertCount(1, $duty);
        self::assertSame(
            ['yes', 'A product regulator', 'EXAMPLE-H1', '2026-12-30'],
            [$duty[0]['applicability'], $duty[0]['authority'], $duty[0]['form'], $duty[0]['due_on']],
        );
        self::assertSame([], $this->onTheReport($slight)->json('data.duties'), 'the rule speaks of serious harm alone');
    }

    #[Test]
    public function without_a_rule_the_page_names_no_authority_and_no_day_and_says_what_that_does_not_mean(): void
    {
        $report = $this->report();
        $this->workOut();

        $answer = $this->onTheReport($report);
        self::assertSame([], $answer->json('data.duties'));
        self::assertSame('no_approved_rule_names_an_authority_or_a_day', $answer->json('data.duties_note.code'));
        self::assertStringContainsString('does not mean nobody has to be told', (string) $answer->json('data.duties_note.en'));

        // And a letter about it names nobody either.
        $letter = $this->ask($this->officer, 'POST', "product-adverse-events/{$report}/letters")->assertCreated();
        self::assertNull($letter->json('data.authority'));
    }

    #[Test]
    public function a_report_nobody_has_weighed_leaves_the_duty_open_and_weighing_it_settles_it(): void
    {
        $this->aRuleAboutSeriousHarm();
        $report = $this->report(['severity' => 'not_known']);
        $this->workOut();

        self::assertSame('unknown', $this->onTheReport($report)->json('data.duties.0.applicability'), 'not known is not the same as not serious');

        $this->ask($this->officer, 'POST', "product-adverse-events/{$report}/corrections", ['severity' => 'serious', 'reported_on' => '2026-12-21', 'reason' => 'The hospital wrote to us'])->assertOk();
        $this->workOut();

        $answer = $this->onTheReport($report);
        self::assertSame(['yes', '2026-12-31'], [$answer->json('data.duties.0.applicability'), $answer->json('data.duties.0.due_on')]);
        // What it said before is still there, with who changed it and why.
        self::assertSame([$this->officer->name, 'The hospital wrote to us'], [$answer->json('data.corrections.0.by'), $answer->json('data.corrections.0.why')]);
        self::assertContains(['kind' => 'day', 'on' => '2026-12-20'], array_column($answer->json('data.corrections.0.said'), 'was'));

        // The reason can speak of the person, so it is not for everybody who reads the centre.
        $reader = $this->onTheReport($report, $this->reader);
        self::assertNull($reader->json('data.corrections.0.why'));
        self::assertTrue($reader->json('data.corrections.0.why_withheld'));
    }

    // ── who is told, and of what ──────────────────────────────────────────────────────────────

    #[Test]
    public function serious_harm_is_told_at_once_and_the_notice_says_nothing_about_the_person_or_the_product(): void
    {
        $this->report(['severity' => 'not_serious']);
        self::assertSame(0, Notification::query()->where('type', NotificationTypes::LEGAL_PRODUCT_CASE)->count());

        $this->report();
        $told = Notification::query()->where('type', NotificationTypes::LEGAL_PRODUCT_CASE)->get();

        self::assertTrue($told->contains('user_id', $this->officer->id));
        self::assertTrue($told->contains('user_id', $this->clerk->id), 'whoever answers for the duties of the company is told');
        self::assertFalse($told->contains('user_id', $this->reader->id));

        foreach ($told as $notice) {
            $text = (string) json_encode($notice->getAttributes(), JSON_UNESCAPED_UNICODE);
            self::saysNothingAboutThePerson($text, 'the notice');
            self::assertStringNotContainsString((string) $this->product->name, $text);
        }
    }

    // ── the letter ────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_letter_to_the_authority_is_a_draft_that_says_nothing_about_the_person_and_nothing_is_sent(): void
    {
        Http::fake();
        Mail::fake();
        $this->aRuleAboutSeriousHarm();
        $report = $this->report();
        $this->workOut();
        $duty = $this->onTheReport($report)->json('data.duties.0.id');

        $letter = $this->ask($this->officer, 'POST', "product-adverse-events/{$report}/letters", ['duty_id' => $duty])->assertCreated();
        $id = (int) $letter->json('data.id');
        self::assertSame(['internal_draft', 'A product regulator'], [$letter->json('data.state'), $letter->json('data.authority.name')]);

        $kept = LegalCorrespondenceDraft::query()->where('legal_correspondence_id', $id)->get()->toJson(JSON_UNESCAPED_UNICODE);
        self::saysNothingAboutThePerson($kept.$letter->json('data.subject').$letter->json('data.subject_ar'), 'the draft');
        self::assertStringContainsString('LOT-77', $kept);

        // Asked for again it is the same letter, and one for a duty of another case is refused.
        self::assertSame($id, $this->ask($this->officer, 'POST', "product-adverse-events/{$report}/letters", ['duty_id' => $duty])->assertCreated()->json('data.id'));
        $other = $this->report(['severity' => 'not_serious']);
        $this->ask($this->officer, 'POST', "product-adverse-events/{$other}/letters", ['duty_id' => $duty])->assertUnprocessable();

        Http::assertNothingSent();
        Mail::assertNothingOutgoing();
    }

    #[Test]
    public function words_about_the_person_are_refused_wherever_they_would_leave_the_report(): void
    {
        $report = $this->report();
        $letter = (int) $this->ask($this->officer, 'POST', "product-adverse-events/{$report}/letters")->assertCreated()->json('data.id');
        $at = "entities/{$this->entity->id}/correspondence/{$letter}";
        $statement = static fn (string $text): array => ['based_on_version' => 1, 'paragraphs' => [['kind' => 'statement', 'text' => $text, 'rests_on' => [['kind' => 'case']]]]];

        // Typed in another spelling it is still what the report keeps.
        self::assertSame(['about_a_person:text'], $this->ask($this->officer, 'POST', "{$at}/drafts", $statement('FIXTURE REPORTER told us of it.'))->assertUnprocessable()->json('problems'));
        self::assertSame(['about_a_person:text'], $this->ask($this->officer, 'PATCH', $at, ['subject' => 'About Fixture Reporter Example'])->assertUnprocessable()->json('problems'));
        $this->ask($this->officer, 'POST', "{$at}/drafts", $statement('The report reached us on 20 December 2026 about batch LOT-77.'))->assertCreated();

        // Work about the report stands on lists more people read than the report.
        $task = fn (string $title): TestResponse => $this->ask($this->officer, 'POST', "product-adverse-events/{$report}/tasks", ['title' => $title, 'responsible_user_id' => $this->clerk->id]);
        self::assertSame(['these_words_say_something_about_the_person'], $task('Call Fixture Reporter on 5555 0101')->assertUnprocessable()->json('problems'));
        $task('Ask the laboratory about batch LOT-77')->assertCreated();
        self::assertSame(1, Task::query()->withoutGlobalScopes()->where('kind', Task::REPORT_ACTION)->count());

        // The trail says that it was refused, and not what was typed.
        $trail = AuditLog::query()->get()->toJson(JSON_UNESCAPED_UNICODE);
        self::saysNothingAboutThePerson($trail, 'the trail');
        self::assertStringNotContainsStringIgnoringCase('fixture reporter', $trail);
    }

    /** Whoever is cleared to know who owns a company is not cleared by that to know who was hurt, nor the other way round. */
    #[Test]
    public function the_words_of_work_about_a_report_are_for_whoever_may_read_the_report_wherever_work_is_listed(): void
    {
        $report = $this->report();
        $this->ask($this->officer, 'POST', "product-adverse-events/{$report}/tasks", [
            'title' => 'Ask whether the wound has healed', 'responsible_user_id' => $this->clerk->id, 'target_on' => '2026-12-29',
        ])->assertCreated();
        Task::query()->withoutGlobalScopes()->create([
            'scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->entity->id, 'kind' => Task::RISK_CORRECTIVE_ACTION,
            'title' => 'Write to Saffron', 'state' => Task::OPEN, 'target_on' => '2026-12-28',
            'created_by' => $this->officer->id, 'assigned_to' => $this->clerk->id, 'assigned_by' => $this->officer->id, 'assigned_at' => now(),
        ]);

        $lists = [
            'the board' => ['tasks', 'data'],
            'everybody\'s work' => ['inbox/everybody', 'data'],
            'the calendar' => ['calendar?from=2026-12-01&to=2026-12-31&kinds[]=task', 'data.entries'],
            'the tower' => ['control-tower', 'data.figures.tasks_open.meta.rows'],
        ];

        // The officer may read about the person and not who the parties are, and the clerk the other way round.
        foreach ([[$this->officer, 'wound', 'Saffron'], [$this->clerk, 'Saffron', 'wound']] as [$reader, $told, $kept]) {
            foreach ($lists as $where => [$path, $rows]) {
                $answer = $this->ask($reader, 'GET', $path)->assertOk();
                self::assertCount(2, $answer->json($rows), "{$where} leaves work out");
                self::assertStringContainsString($told, (string) $answer->getContent(), $where);
                self::assertStringNotContainsString($kept, (string) $answer->getContent(), $where);
            }

            $found = fn (string $word): array => collect($this->ask($reader, 'GET', 'search?q='.$word)->assertOk()->json('data.groups'))->where('type', 'legal_task')->all();
            self::assertNotSame([], $found($told));
            self::assertSame([], $found($kept), 'a search says that there is work with this word in it');
        }

        // Whoever was given it is not told on a list what it says, and reads it on the report it is about.
        $mine = collect($this->ask($this->clerk, 'GET', 'inbox')->assertOk()->json('data'))->firstWhere('what.code', Task::REPORT_ACTION);
        self::assertSame([null, true], [$mine['title'], $mine['is_title_withheld']]);
        self::assertStringStartsWith("/legal/products/reports/{$report}", $mine['link']);
        self::assertSame('Ask whether the wound has healed', $this->onTheReport($report, $this->clerk)->json('data.tasks.0.title'));
        self::assertNull($this->onTheReport($report, $this->reader)->json('data.tasks.0.title'));
    }

    #[Test]
    public function only_whoever_may_read_about_the_person_writes_the_letter_or_puts_the_report_right(): void
    {
        $report = $this->report();
        $letter = (int) $this->ask($this->officer, 'POST', "product-adverse-events/{$report}/letters")->assertCreated()->json('data.id');
        $at = "entities/{$this->entity->id}/correspondence/{$letter}";

        // The clerk keeps documents and obligations, and may not read about the person.
        foreach ([
            ['POST', "product-adverse-events/{$report}/letters", []],
            ['POST', "product-adverse-events/{$report}/corrections", ['severity' => 'not_serious', 'reason' => 'It was nothing']],
            ['POST', "product-adverse-events/{$report}/tasks", ['title' => 'Look at it', 'responsible_user_id' => $this->clerk->id]],
            ['PATCH', $at, ['subject' => 'Another subject']],
            ['POST', "{$at}/drafts", ['based_on_version' => 1, 'paragraphs' => [['kind' => 'wording', 'text' => 'Good morning']]]],
            ['POST', "{$at}/approval-request", []],
        ] as [$method, $path, $body]) {
            $this->ask($this->clerk, $method, $path, $body)->assertForbidden();
        }

        $read = $this->ask($this->clerk, 'GET', $at)->assertOk();
        self::assertFalse($read->json('data.may_be_written'));
        self::assertSame(['report', $report], [$read->json('data.about.kind'), $read->json('data.about.id')]);
        self::assertSame('serious', $this->onTheReport($report)->json('data.severity'));
        self::assertSame(1, LegalCorrespondence::query()->withoutGlobalScopes()->where('product_adverse_event_id', $report)->count());
    }

    #[Test]
    public function another_company_reaches_neither_the_report_nor_its_letters(): void
    {
        $report = $this->report();
        $stranger = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_VIEW_ADVERSE_EVENTS,
        ], [(int) $this->otherCompany->id]);
        $this->entityFor($this->otherCompany, 'Another Trading', $this->there);

        foreach ([['letters', []], ['corrections', ['severity' => 'fatal', 'reason' => 'None']], ['tasks', ['title' => 'Look', 'responsible_user_id' => $stranger->id]]] as [$what, $body]) {
            $this->ask($stranger, 'POST', "product-adverse-events/{$report}/{$what}", $body)->assertNotFound();
        }

        self::assertSame(0, LegalCorrespondence::query()->withoutGlobalScopes()->where('product_adverse_event_id', $report)->count());
    }

    #[Test]
    public function a_recall_in_a_country_begins_the_duty_of_that_country_and_one_found_not_needed_does_not(): void
    {
        $common = ['packCode' => 'FIX.recall', 'topic' => 'sector_specific', 'effectiveFrom' => '2026-01-01'];
        $this->approvedRule($this->here, RuleOutcome::EVENT_DUTY, ['form' => 'EXAMPLE-R1', 'on_event' => DutyEvent::PRODUCT_RECALL, 'authority' => 'A product regulator', 'authority_ar' => 'جهة تنظيم المنتجات'], ...['key' => 'fixture.recall.duty', ...$common]);

        $open = fn (int $place): int => (int) $this->ask($this->officer, 'POST', 'product-recalls', [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'product_id' => $this->product->id, 'kind' => 'recall',
            'title' => 'A torn seal', 'reason' => 'Two buyers saw it', 'jurisdiction_ids' => [$place], 'batches' => ['LOT-77'],
        ])->assertCreated()->json('data.id');
        [$here, $there] = [$open((int) $this->here->id), $open((int) $this->there->id)];
        $this->workOut();

        $duty = $this->ask($this->officer, 'GET', "product-recalls/{$here}")->assertOk()->json('data.duties');
        self::assertSame([['A product regulator', null]], array_map(static fn (array $one): array => [$one['authority'], $one['due_on']], $duty), 'the rule gives no day, so none is given');
        self::assertSame([], $this->ask($this->officer, 'GET', "product-recalls/{$there}")->assertOk()->json('data.duties'), 'another country has rules of its own');

        $this->ask($this->officer, 'PATCH', "product-recalls/{$here}", ['state' => 'not_needed', 'note' => 'The seal was whole'])->assertOk();
        $this->workOut();
        self::assertNotContains('yes', array_column($this->ask($this->officer, 'GET', "product-recalls/{$here}")->json('data.duties'), 'applicability'));
    }
}
