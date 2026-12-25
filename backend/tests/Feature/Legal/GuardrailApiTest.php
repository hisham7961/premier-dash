<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingWorkspace;
use App\Domain\Legal\Guardrails\EntityStanding;
use App\Domain\Legal\Guardrails\FindingKind;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailAudit;
use App\Domain\Legal\Guardrails\GuardrailVocabulary;
use App\Domain\Legal\Guardrails\IntegrationSignal;
use App\Domain\Legal\Guardrails\PolicyDefinition;
use App\Domain\Legal\Guardrails\PolicyRegistry;
use App\Domain\Legal\Guardrails\PolicyState;
use App\Domain\Legal\Guardrails\ReadsFindings;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Http\Guardrails\WhatItWasAbout;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\ApprovalEvent;
use App\Models\AuditLog;
use App\Models\LegalEntity;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalGuardrailRelease;
use App\Models\ReportExport;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\GuardrailWorld;
use Tests\TestCase;

/**
 * The guardrails screen's API: what it answers, who may do what through it, and what it leaves
 * exactly as it found it.
 */
final class GuardrailApiTest extends TestCase
{
    use GuardrailWorld;
    use RefreshDatabase;

    private const API = '/api/v1/legal/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildGuardrailWorld();
        $this->app->instance(IntegrationSignal::class, new IntegrationSignal);
        Storage::fake((string) config('premier.exports.disk', 'local'));
    }

    // ------------------------------------------------------------------ what would happen now

    #[Test]
    public function a_fresh_platform_says_every_operation_would_go_ahead_and_that_no_policy_covers_it(): void
    {
        $answer = $this->actingAs($this->staff())->getJson(self::API.'entities/'.$this->entity->id.'/guardrails')->assertOk();

        self::assertSame(GuardedOperation::keys(), $answer->json('data.operations.*.operation'));
        $answer->assertJsonPath('data.entity.name', 'Cedarline Trading')
            ->assertJsonPath('data.entity.name_ar', 'سيدارلاين للتجارة')
            ->assertJsonPath('data.waiting', 0)
            ->assertJsonPath('data.policies_not_applied', []);

        foreach ($answer->json('data.operations') as $operation) {
            self::assertCount(1, $operation['answers'], $operation['operation']);
            self::assertSame('proceeded', $operation['answers'][0]['effect']);
            self::assertSame('no_policy_covers_this', $operation['answers'][0]['because']);
            self::assertNull($operation['answers'][0]['policy']);
        }
    }

    /** A policy that stopped being applied is the one thing nobody would notice by looking at outcomes. */
    #[Test]
    public function a_policy_that_is_no_longer_applied_is_named_with_the_reason_in_words(): void
    {
        $live = $this->policyInForce($this->about(), self::says('approval'));

        DB::statement('ALTER TABLE legal_guardrail_policy_versions DISABLE TRIGGER USER');
        DB::table('legal_guardrail_policy_versions')->where('id', $live->id)->update(['definition_version' => PolicyDefinition::VERSION - 1]);
        DB::statement('ALTER TABLE legal_guardrail_policy_versions ENABLE TRIGGER USER');

        $reader = $this->actingAs($this->staff());
        $left = $reader->getJson(self::API.'entities/'.$this->entity->id.'/guardrails')->assertOk()->json('data.policies_not_applied.0');
        self::assertSame('Export control', $left['title']);
        self::assertSame(GuardrailVocabulary::problem(PolicyDefinition::OLDER_VOCABULARY), $left['reason']);

        $policy = $reader->getJson(self::API.'guardrails/policies/'.$live->legal_guardrail_policy_id)->assertOk();
        self::assertSame(PolicyState::CANNOT_RUN, $policy->json('data.state'));
        self::assertSame($left['reason'], $policy->json('data.cannot_run_because'));
    }

    #[Test]
    public function the_standing_names_the_policy_the_rule_and_why_for_the_one_operation_it_covers(): void
    {
        $rule = $this->ruleInForce();
        $risk = $this->establishedBreach($rule);
        $this->policyInForce(
            $this->about('export.produce', ['legal_rule_version_id' => $rule->id, 'severity' => 'high', 'jurisdiction_id' => $this->country->id]),
            self::says('enforcement'),
        );

        $answer = $this->actingAs($this->staff())->getJson(self::API.'entities/'.$this->entity->id.'/guardrails')->assertOk();
        $byOperation = array_column($answer->json('data.operations'), 'answers', 'operation');

        $export = $byOperation['export.produce'][0];
        self::assertSame('blocked', $export['effect']);
        self::assertSame('violation', $export['finding']);
        self::assertSame('Export control', $export['policy']['title']);
        self::assertSame('fixture.records '.$rule->version_label, $export['rule_version']);
        self::assertSame('the_only_policy_that_covers_this', $export['because']);

        // The seven questions, in the order they are asked, with a place said as a place.
        self::assertSame(['scope', 'rule_version', 'violation_type', 'severity', 'activity', 'jurisdiction', 'operation'], array_column($export['dimensions'], 'key'));
        $dimensions = array_column($export['dimensions'], null, 'key');
        self::assertSame('Example country', $dimensions['jurisdiction']['wanted']['en']);
        self::assertSame('بلد تجريبي', $dimensions['jurisdiction']['wanted']['ar']);
        self::assertSame('matched', $dimensions['severity']['state']);
        self::assertSame('High or worse', $dimensions['severity']['wanted']['en']);
        self::assertSame('not_asked', $dimensions['activity']['state']);

        // The record by its kind and number, and not one word of what it says.
        self::assertSame((int) $risk->id, $export['governing_record']['id']);
        self::assertStringNotContainsString('Zephyr', (string) $answer->getContent());
        self::assertStringNotContainsString('Quillfeather', (string) $answer->getContent());

        foreach (array_diff(GuardedOperation::keys(), ['export.produce']) as $other) {
            self::assertSame(['warned', null], [$byOperation[$other][0]['effect'], $byOperation[$other][0]['policy']], $other.' is not the operation this policy is about');
        }

        self::assertSame(0, LegalGuardrailDecision::query()->withoutGlobalScopes()->count(), 'looking decides nothing');
    }

    #[Test]
    public function an_activity_is_called_what_the_records_a_reader_can_open_call_it(): void
    {
        $this->licensedFor($this->entity, ['label' => 'Wholesale of tea', 'code' => '46.30']);
        $this->licensedFor($this->otherEntity, ['label' => 'Somebody else’s word for it', 'code' => '46.30']);
        $named = $this->policyInForce($this->about('export.produce', ['activity_code' => '46.30']), self::says('approval'));
        $unnamed = $this->policyInForce($this->about('export.produce', ['activity_code' => '01.27']), self::says('approval'));
        $this->establishedBreach();
        $reader = $this->staff();

        $answers = $this->actingAs($reader)->getJson(self::API.'entities/'.$this->entity->id.'/guardrails')->assertOk()->json('data.operations');
        $activity = array_column(array_column($answers, 'answers', 'operation')['export.produce'][0]['dimensions'], null, 'key')['activity'];
        $said = ['en' => 'Wholesale of tea', 'ar' => 'Wholesale of tea'];
        self::assertSame(['matched', $said, $said], [$activity['state'], $activity['wanted'], $activity['had']]);

        $about = fn (User $by, LegalGuardrailPolicyVersion $version, string $of = ''): array => $this->actingAs($by)
            ->getJson(self::API.'guardrails/policies/'.$version->legal_guardrail_policy_id.$of)->assertOk()->json('data.about');
        self::assertSame('Somebody else’s word for it', $about($this->owner, $named, '?companies=all')['activity'], 'the owner reads both files');
        self::assertSame(['46.30', 'Wholesale of tea'], [$about($reader, $named)['activity_code'], $about($reader, $named)['activity']]);
        self::assertSame('01.27', $about($reader, $unnamed)['activity'], 'the code is said where no record names it');
    }

    #[Test]
    public function a_company_of_the_entity_that_a_policy_treats_differently_has_a_line_of_its_own(): void
    {
        DB::table('legal_entity_companies')->where('company_id', $this->otherCompany->id)->delete();
        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->otherCompany->id,
            'odoo_connection_id' => $this->otherCompany->odoo_connection_id, 'link_state' => 'verified',
            'verified_by' => $this->owner->id, 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->policyInForce(
            ['scope_kind' => 'company', 'company_id' => $this->otherCompany->id, 'operation' => 'export.produce'],
            self::says('approval', ['trigger' => 'every_time']),
        );

        $both = $this->actingAs($this->owner)->getJson(self::API.'entities/'.$this->entity->id.'/guardrails')->assertOk();
        $exports = array_column($both->json('data.operations'), 'answers', 'operation')['export.produce'];

        self::assertEqualsCanonicalizing(['proceeded', 'held'], array_column($exports, 'effect'));
        $held = array_values(array_filter($exports, static fn (array $row): bool => $row['effect'] === 'held'))[0];
        self::assertSame([(int) $this->otherCompany->id], array_column($held['companies'], 'id'));

        // Somebody who holds the entity through its first company is told there is another company
        // and not which one.
        $narrow = $this->actingAs($this->staff())->getJson(self::API.'entities/'.$this->entity->id.'/guardrails')->assertOk();
        self::assertStringNotContainsString((string) $this->otherCompany->name, (string) $narrow->getContent());
    }

    // ------------------------------------------------------------------ what waits, what was decided

    #[Test]
    public function what_waits_is_listed_oldest_first_with_what_this_reader_may_do_about_each(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $this->policyInForce($this->about(), self::says('approval', ['escalate_after_hours' => 4]));
        $clerk = $this->clerk([Permissions::LEGAL_VIEW]);

        $this->travelTo(now()->subHours(3));
        $first = $this->askForAReport($clerk)->assertStatus(409)->json('guardrail');
        $this->travelBack();
        $second = $this->askForAReport($clerk, 'sales_by_product')->assertStatus(409)->json('guardrail');

        $list = $this->actingAs($this->officer())->getJson(self::API.'guardrails/holds')->assertOk();
        self::assertSame([$first['decision_id'], $second['decision_id']], $list->json('data.*.id'));
        self::assertSame(['Sales by product', 'المبيعات حسب المنتج'], array_values($list->json('data.1.what')), 'and says which report');
        self::assertSame($first['release']['approval_id'], $list->json('data.0.asked.approval_id'));
        self::assertTrue($list->json('data.0.may.release'));
        self::assertTrue($list->json('data.0.may.override'));
        self::assertFalse($list->json('data.0.may.emergency'), 'the check was made, so there is no emergency');
        self::assertFalse($list->json('data.0.escalated'));
        self::assertNotNull($list->json('data.0.escalates_at'));

        // A notice opens the operation itself, so everything that can be answered in the list can be
        // answered there.
        $page = $this->actingAs($this->officer())->getJson(self::API.'guardrails/decisions/'.$first['decision_id'])->assertOk();
        self::assertSame($list->json('data.0.asked'), $page->json('data.asked'));
        self::assertSame($list->json('data.0.may'), $page->json('data.may'));
        self::assertSame($list->json('data.0.escalates_at'), $page->json('data.escalates_at'));
        self::assertFalse($page->json('data.escalated'));

        // The person who is waiting sees it too, and may not let themselves through.
        $own = $this->actingAs($clerk)->getJson(self::API.'guardrails/holds')->assertOk();
        self::assertSame([false, false, false, false, true], array_values($own->json('data.0.may')));

        // Released on the ordinary approvals queue, it stops waiting.
        $this->actingAs($this->officer())->postJson(self::API.'approvals/'.$list->json('data.0.asked.approval_id').'/approval', [
            'seen_digest' => $list->json('data.0.asked.seen_digest'),
        ])->assertOk();
        self::assertSame([$second['decision_id']], $this->actingAs($this->officer())->getJson(self::API.'guardrails/holds')->json('data.*.id'));

        $answered = $this->actingAs($this->officer())->getJson(self::API.'guardrails/decisions/'.$first['decision_id'])->assertOk();
        self::assertNull($answered->json('data.asked'), 'and nobody is asked to answer it twice');
        self::assertFalse($answered->json('data.may.release'));
        self::assertNull($answered->json('data.escalates_at'), 'nor is it on its way to anybody else');
    }

    /**
     * "Held" is no use without what was held. Every file a guard covers has a name in both
     * languages, whether a report defines it or a screen does, and so has every approval.
     */
    #[Test]
    public function what_an_operation_was_about_is_named_in_both_languages(): void
    {
        $subjects = [];

        foreach (Route::getRoutes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && preg_match('/^guardrail:export\.produce,(\w+)$/', $middleware, $found) === 1 && $found[1] !== 'report') {
                    $subjects[] = $found[1];
                }
            }
        }

        self::assertEqualsCanonicalizing(array_values(array_unique($subjects)), array_keys((array) trans('guardrails.view', [], 'en')));

        foreach ([...$subjects, ...ReportCatalogue::ids()] as $report) {
            $this->assertNamed(WhatItWasAbout::named(GuardedOperation::EXPORT, ['report' => $report]), $report);
        }

        foreach (ApprovalOperation::keys() as $operation) {
            $this->assertNamed(WhatItWasAbout::named(GuardedOperation::APPROVAL, ['approved_operation' => $operation]), $operation);
        }

        foreach ([ClosingLifecycle::IN_REVIEW, ClosingLifecycle::APPROVED] as $state) {
            $moved = WhatItWasAbout::named(GuardedOperation::CLOSING, ['closing_period' => '2026-01', 'state' => $state]);
            $this->assertNamed($moved, $state);
            self::assertStringStartsWith('2026-01', $moved['ar']);
        }

        self::assertSame(['en' => '2026-01', 'ar' => '2026-01'], WhatItWasAbout::named(GuardedOperation::REOPENING, ['closing_period' => '2026-01']));
        self::assertSame(['en' => 'Letter 7001', 'ar' => 'المراسلة رقم 7001'], WhatItWasAbout::named(GuardedOperation::DRAFT, ['draft' => 'correspondence:7001']));

        // Nothing is made up about what cannot be named.
        self::assertNull(WhatItWasAbout::named(GuardedOperation::EXPORT, ['report' => 'a_report_that_has_gone']));
        self::assertNull(WhatItWasAbout::named(GuardedOperation::TOOL_CALL, ['tool' => 'tax_position']));
        self::assertNull(WhatItWasAbout::named(GuardedOperation::CLOSING, []));
    }

    /** @param  array{en: string, ar: string}|null  $what */
    private function assertNamed(?array $what, string $of): void
    {
        self::assertNotNull($what, "{$of} has no name");
        self::assertNotSame('', trim($what['en']), "{$of} has no English name");
        self::assertMatchesRegularExpression('/[\x{0600}-\x{06FF}]/u', $what['ar'], "{$of} has no Arabic name");
    }

    #[Test]
    public function a_company_matched_to_no_entity_is_named_beside_an_empty_list(): void
    {
        DB::table('legal_entity_companies')->where('company_id', $this->otherCompany->id)->delete();

        $list = $this->actingAs($this->officer())->getJson(self::API.'guardrails/holds?companies='.$this->otherCompany->id)->assertOk();

        self::assertSame([], $list->json('data'));
        self::assertSame([(int) $this->otherCompany->id], $list->json('meta.companies_without_an_entity.*.id'));
    }

    #[Test]
    public function a_decision_goes_on_naming_what_governed_it_after_the_policy_has_changed(): void
    {
        $rule = $this->ruleInForce();
        $this->establishedBreach($rule);
        $first = $this->policyInForce($this->about('export.produce', ['legal_rule_version_id' => $rule->id]), self::says('enforcement'));
        $id = $this->askForAReport($this->clerk())->assertStatus(423)->json('guardrail.decision_id');

        $this->actAs($this->owner);
        [$second, $problems] = app(PolicyRegistry::class)->revise(
            $first->policy()->firstOrFail(), self::says('advisory', ['title' => 'Something else entirely', 'title_ar' => 'شيء آخر']), $this->owner,
        );
        self::assertSame([], $problems);
        $this->putInForce($second);

        $shown = $this->actingAs($this->staff())->getJson(self::API.'guardrails/decisions/'.$id)->assertOk();
        $shown->assertJsonPath('data.effect', 'blocked')
            ->assertJsonPath('data.trace.policy.version_id', (int) $first->id)
            ->assertJsonPath('data.trace.policy.version_number', 1)
            ->assertJsonPath('data.trace.policy.title', 'Export control')
            ->assertJsonPath('data.rule_version', 'fixture.records '.$rule->version_label);
        self::assertStringContainsString('Export control', $shown->json('data.reason_en'));
        // By its name, kept in one piece, with its number after it and not before.
        self::assertStringContainsString($this->ruleNamed('fixture.records', 'ar')." (الإصدار {$rule->version_label})", $shown->json('data.reason_ar'));
        self::assertStringNotContainsString('Something else entirely', (string) $shown->getContent());
    }

    #[Test]
    public function decisions_are_found_by_what_happened_and_by_what_was_found(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $policy = $this->policyInForce($this->about(), self::says('approval'));
        $this->askForAReport($this->clerk())->assertStatus(409);

        $reader = $this->actingAs($this->staff());

        foreach ([
            ['effect=held', 1], ['effect=blocked', 0], ['finding=violation', 1], ['finding=suspected', 0],
            ['operation=export.produce', 1], ['operation=closing.reopen', 0], ['entity='.$this->entity->id, 1],
            ['policy='.$policy->legal_guardrail_policy_id, 1], ['policy=999999', 0], ['from='.now()->addDays(2)->toDateString(), 0],
        ] as [$filter, $expected]) {
            self::assertSame($expected, $reader->getJson(self::API.'guardrails/decisions?'.$filter)->assertOk()->json('meta.total'), $filter);
        }

        // Half past one in the morning here is still yesterday on the clock the moment is kept in.
        $night = CarbonImmutable::now('UTC')->addDays(2)->setTime(22, 30);
        $this->travelTo($night);
        $this->askForAReport($this->clerk(), 'sales_by_product')->assertStatus(409);
        $this->travelBack();
        $reader = $this->actingAs($this->staff());
        $on = fn (string $day): int => $reader->getJson(self::API."guardrails/decisions?from={$day}&to={$day}")->assertOk()->json('meta.total');
        self::assertSame([0, 1], [$on($night->toDateString()), $on($night->addDay()->toDateString())]);

        $reader->getJson(self::API.'guardrails/decisions?effect=forbidden')->assertStatus(422);
        $reader->getJson(self::API.'guardrails/decisions?operation=odoo.invoice')->assertStatus(422);
    }

    // ------------------------------------------------------------------ the life of a policy

    #[Test]
    public function a_policy_is_written_agreed_and_put_in_force_by_three_separate_acts(): void
    {
        $writer = $this->staff([Permissions::LEGAL_MANAGE_SETTINGS]);

        $proposed = $this->actingAs($writer)->postJson(self::API.'guardrails/policies', $this->about('export.produce') + self::says('approval', ['trigger' => 'every_time']))->assertCreated();
        $policy = $proposed->json('data.id');
        $version = $proposed->json('data.proposed.id');
        self::assertSame(PolicyState::WAITING, $proposed->json('data.state'));
        self::assertNull($proposed->json('data.in_force'));
        self::assertNotEmpty($proposed->json('message'));
        $this->assertStands('proceeded');

        $this->actingAs($writer)->postJson(self::API.'guardrails/versions/'.$version.'/activation')
            ->assertStatus(422)->assertJsonPath('problems', ['not_approved']);
        $this->assertStands('proceeded');

        $this->approveAs($this->officer(), (int) $proposed->json('data.proposed.approval.id'));
        self::assertSame(PolicyState::AGREED, $this->actingAs($writer)->getJson(self::API.'guardrails/policies/'.$policy)->json('data.state'));
        $this->assertStands('proceeded');

        $this->actingAs($writer)->postJson(self::API.'guardrails/versions/'.$version.'/activation')
            ->assertOk()->assertJsonPath('data.state', PolicyState::IN_FORCE)->assertJsonPath('data.in_force.version_number', 1);
        $this->assertStands('held');

        // Changed, gone back on, and ended, each waiting in its turn.
        $second = $this->actingAs($writer)->postJson(self::API.'guardrails/policies/'.$policy.'/versions', self::says('advisory'))->assertCreated();
        self::assertSame(2, $second->json('data.proposed.version_number'));
        self::assertSame(1, $second->json('data.in_force.version_number'));
        $this->assertStands('held');
        $this->agreeAndActivate($writer, $second);
        $this->assertStands('proceeded');

        $back = $this->actingAs($writer)->postJson(self::API.'guardrails/policies/'.$policy.'/rollback', ['version_number' => 1])->assertCreated();
        self::assertSame(3, $back->json('data.proposed.version_number'));
        self::assertSame(1, $back->json('data.proposed.restores_version'));
        $this->agreeAndActivate($writer, $back);
        $this->assertStands('held');

        $this->actingAs($writer)->postJson(self::API.'guardrails/policies/'.$policy.'/ending', ['reason' => 'short'])->assertStatus(422);
        $end = $this->actingAs($writer)->postJson(self::API.'guardrails/policies/'.$policy.'/ending', ['reason' => 'It is no longer needed here.'])->assertCreated();
        $this->assertStands('held');
        $this->agreeAndActivate($writer, $end);
        $this->assertStands('proceeded');

        $list = $this->actingAs($this->staff())->getJson(self::API.'guardrails/policies')->assertOk();
        self::assertSame([PolicyState::ENDED], $list->json('data.*.state'));
        self::assertFalse($list->json('meta.may_write'));
        self::assertCount(4, $this->actingAs($this->staff())->getJson(self::API.'guardrails/policies/'.$policy)->json('data.versions'));
    }

    #[Test]
    public function a_refusal_to_save_is_explained_in_the_readers_language_and_by_name(): void
    {
        $writer = $this->staff([Permissions::LEGAL_MANAGE_SETTINGS]);
        $draft = $this->draftRule();

        $odoo = $this->actingAs($writer)->postJson(self::API.'guardrails/policies', $this->about('odoo.invoice.post') + self::says('advisory'), ['X-Locale' => 'en'])
            ->assertStatus(422)->assertJsonPath('problems', ['operation_is_outside_this_platform']);
        self::assertStringContainsString('happens in another system', $odoo->json('message'));

        $arabic = $this->actingAs($writer)->postJson(self::API.'guardrails/policies', $this->about('odoo.invoice.post') + self::says('advisory'), ['X-Locale' => 'ar']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $arabic->json('message'));
        self::assertStringNotContainsString('operation_is_outside', $arabic->json('message'));

        $this->actingAs($writer)->postJson(self::API.'guardrails/policies', $this->about('export.produce', ['legal_rule_version_id' => $draft]) + self::says('enforcement'))
            ->assertStatus(422)->assertJsonFragment(['rule_version_is_not_approved']);

        self::assertSame(0, LegalGuardrailPolicy::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function the_form_says_of_each_rule_whether_anything_may_be_refused_over_it(): void
    {
        $rule = $this->ruleInForce();
        $this->licensedFor($this->entity, ['label' => 'Wholesale of tea', 'code' => '46.30']);
        $this->licensedFor($this->entity, ['label' => 'Wholesale of tea, recorded again', 'code' => '46.30']);
        $this->licensedFor($this->entity, ['label' => 'Something with no code']);
        $this->licensedFor($this->otherEntity, ['label' => 'Somebody else’s trade', 'code' => '01.27']);
        $writer = $this->staff([Permissions::LEGAL_MANAGE_SETTINGS]);

        $form = $this->actingAs($writer)->getJson(self::API.'guardrails/policy-form')->assertOk();
        $offered = collect($form->json('data.rule_versions'))->firstWhere('id', $rule->id);

        self::assertTrue($offered['may_refuse']);
        self::assertSame([(int) $this->entity->id], $form->json('data.entities.*.id'), 'only what this person holds');
        self::assertSame([(int) $this->company->id], $form->json('data.companies.*.id'));
        self::assertFalse($form->json('data.group'), 'a policy for the group is for somebody who holds all of it');
        self::assertSame([['code' => '46.30', 'label' => 'Wholesale of tea']], $form->json('data.activities'), 'an activity with no code cannot be matched on, and another company\'s is not offered');
        self::assertTrue($this->actingAs($this->owner)->getJson(self::API.'guardrails/policy-form')->json('data.group'));
    }

    // ------------------------------------------------------------------ letting something through

    #[Test]
    public function an_override_lets_one_person_through_until_it_is_taken_back(): void
    {
        $rule = $this->ruleInForce();
        $this->establishedBreach($rule);
        $this->policyInForce($this->about('export.produce', ['legal_rule_version_id' => $rule->id]), self::says('enforcement'));
        $clerk = $this->clerk();
        $id = $this->askForAReport($clerk)->assertStatus(423)->json('guardrail.decision_id');
        $officer = $this->officer();

        $this->actingAs($officer)->postJson(self::API.'guardrails/decisions/'.$id.'/override', ['reason' => 'because', 'hours' => 4])
            ->assertStatus(422)->assertJsonPath('problems', ['reason_is_too_short']);
        $this->actingAs($officer)->postJson(self::API.'guardrails/decisions/'.$id.'/override', ['reason' => 'The auditor needs it today.', 'hours' => 169])
            ->assertStatus(422)->assertJsonPath('problems', ['expiry_is_too_far']);
        $given = $this->actingAs($officer)->postJson(self::API.'guardrails/decisions/'.$id.'/override', ['reason' => 'The auditor needs it today.', 'hours' => 4])->assertCreated();

        self::assertSame((int) $officer->id, $given->json('data.granted_by.id'));
        self::assertSame((int) $clerk->id, $given->json('data.granted_to.id'));
        self::assertTrue($given->json('data.standing'));
        $this->askForAReport($clerk)->assertCreated();

        $this->actingAs($officer)->postJson(self::API.'guardrails/releases/'.$given->json('data.id').'/revocation', ['reason' => 'The auditor has gone home.'])
            ->assertOk()->assertJsonPath('data.standing', false);
        $this->askForAReport($clerk)->assertStatus(423);

        // The decision says all of it, and still says it was refused.
        $shown = $this->actingAs($this->staff())->getJson(self::API.'guardrails/decisions/'.$id)->assertOk();
        self::assertSame('blocked', $shown->json('data.effect'));
        self::assertSame('The auditor needs it today.', $shown->json('data.releases.0.reason'));
        self::assertSame('The auditor has gone home.', $shown->json('data.releases.0.revoked_reason'));
    }

    #[Test]
    public function a_correction_opens_work_and_an_emergency_release_needs_an_emergency(): void
    {
        $rule = $this->ruleInForce();
        $this->establishedBreach($rule);
        $this->policyInForce($this->about('export.produce', ['legal_rule_version_id' => $rule->id]), self::says('enforcement', ['on_outage' => 'hold']));
        $clerk = $this->clerk();
        $officer = $this->officer();
        $id = $this->askForAReport($clerk)->assertStatus(423)->json('guardrail.decision_id');

        $this->actingAs($officer)->postJson(self::API.'guardrails/decisions/'.$id.'/emergency-release', ['reason' => 'It cannot wait until tomorrow.', 'hours' => 2])
            ->assertStatus(422)->assertJsonPath('problems', ['the_check_was_made']);

        $corrected = $this->actingAs($officer)->postJson(self::API.'guardrails/decisions/'.$id.'/correction', ['reason' => 'The papers were in the archive all along.', 'hours' => 24])->assertCreated();
        self::assertSame(1, Task::query()->withoutGlobalScopes()->where('kind', Task::GUARDRAIL_REMEDIATION)->whereKey($corrected->json('task_id'))->count());
        $this->askForAReport($clerk)->assertCreated();

        // With the registers unreadable the same policy asks for a person, and the way past it works
        // without them.
        LegalGuardrailRelease::query()->withoutGlobalScopes()->update(['revoked_at' => now(), 'revoked_by' => $officer->id, 'revoked_reason' => 'fixture']);
        $this->registersDown();
        $down = $this->askForAReport($clerk, 'sales_by_product')->assertStatus(409);
        $waiting = $this->actingAs($officer)->getJson(self::API.'guardrails/holds')->assertOk();
        self::assertSame(FindingKind::ENGINE_UNAVAILABLE, $waiting->json('data.0.finding'));
        self::assertTrue($waiting->json('data.0.may.emergency'));

        $this->actingAs($officer)->postJson(self::API.'guardrails/decisions/'.$down->json('guardrail.decision_id').'/emergency-release', ['reason' => 'Checked by hand against the file.', 'hours' => 2])
            ->assertCreated()->assertJsonPath('data.basis', 'engine_unavailable');
        $this->askForAReport($clerk, 'sales_by_product')->assertCreated();
    }

    #[Test]
    public function a_hold_nobody_answers_is_put_on_a_list_once(): void
    {
        $this->establishedBreach($this->ruleInForce());
        $this->policyInForce($this->about(), self::says('approval'));
        $clerk = $this->clerk([Permissions::LEGAL_VIEW]);
        $id = $this->askForAReport($clerk)->assertStatus(409)->json('guardrail.decision_id');

        $this->actingAs($clerk)->postJson(self::API.'guardrails/decisions/'.$id.'/escalation')->assertForbidden();

        $keeper = $this->staff([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $first = $this->actingAs($keeper)->postJson(self::API.'guardrails/decisions/'.$id.'/escalation')->assertOk()->json('data.task_id');
        self::assertSame($first, $this->actingAs($keeper)->postJson(self::API.'guardrails/decisions/'.$id.'/escalation')->assertOk()->json('data.task_id'));
        self::assertTrue($this->actingAs($keeper)->getJson(self::API.'guardrails/holds')->json('data.0.escalated'));
        self::assertTrue($this->actingAs($keeper)->getJson(self::API.'guardrails/decisions/'.$id)->json('data.escalated'));
    }

    /**
     * Every act there is, done over the API, and one row for each on the company it belongs to. The
     * ones that change what this platform will stop, or let something past it, are on the security
     * log as well.
     */
    #[Test]
    public function every_act_is_on_the_companys_trail_and_the_serious_ones_reach_the_security_log(): void
    {
        $logged = [];
        Log::listen(static function (MessageLogged $message) use (&$logged): void {
            $logged[] = $message->message;
        });

        $rule = $this->ruleInForce();
        $this->establishedBreach($rule);
        $clerk = $this->clerk();
        $officer = $this->officer();

        // Seen, held, turned down, held again, released and used.
        $this->askForAReport($clerk)->assertCreated();
        $this->policyInForce($this->about(), self::says('approval'));
        $first = $this->askForAReport($clerk)->assertStatus(409)->json('guardrail.release.approval_id');
        $this->actingAs($officer)->postJson(self::API.'guardrails/decisions/'.LegalGuardrailDecision::query()->withoutGlobalScopes()->latest('id')->value('id').'/escalation')->assertOk();
        $this->actingAs($officer)->postJson(self::API.'approvals/'.$first.'/refusal', ['seen_digest' => $this->digestOf($first), 'note' => 'Not today.'])->assertOk();
        $second = $this->askForAReport($clerk, 'sales_by_product')->assertStatus(409)->json('guardrail.release.approval_id');
        $this->actingAs($officer)->postJson(self::API.'approvals/'.$second.'/approval', ['seen_digest' => $this->digestOf($second)])->assertOk();
        $this->askForAReport($clerk, 'sales_by_product')->assertCreated();

        // Refused outright, let past three ways, one of them taken back, and the refusal taken off.
        $blocking = $this->policyInForce($this->about('export.produce', ['legal_rule_version_id' => $rule->id]), self::says('enforcement', ['on_outage' => 'block']));
        $blocked = $this->askForAReport($clerk, 'sales_by_brand')->assertStatus(423)->json('guardrail.decision_id');
        $said = ['reason' => 'The auditor needs it today.', 'hours' => 1];
        $release = $this->actingAs($officer)->postJson(self::API.'guardrails/decisions/'.$blocked.'/override', $said)->assertCreated()->json('data.id');
        $this->actingAs($officer)->postJson(self::API.'guardrails/releases/'.$release.'/revocation', ['reason' => 'The auditor has gone home.'])->assertOk();
        $this->actingAs($officer)->postJson(self::API.'guardrails/decisions/'.$blocked.'/correction', $said)->assertCreated();
        $this->registersDown();
        $unread = $this->askForAReport($clerk, 'sales_by_category')->assertStatus(423)->json('guardrail.decision_id');
        $this->actingAs($officer)->postJson(self::API.'guardrails/decisions/'.$unread.'/emergency-release', $said)->assertCreated();
        $this->actAs($this->owner);
        [$end] = app(PolicyRegistry::class)->end($blocking->policy()->firstOrFail(), 'It is no longer needed here.', $this->owner);
        $this->putInForce($end);

        // Leaving out what was agreed about the rule the policies name: it is public law, and nobody's own.
        $rows = AuditLog::query()->where('action', 'like', 'legal.%')->get()
            ->reject(static fn (AuditLog $row): bool => str_starts_with($row->action, 'legal.approval.')
                && preg_match('/^legal\.(policy|guardrail)\./', (string) $row->context['operation']) !== 1)
            ->groupBy('action');

        foreach ([...GuardrailAudit::ACTIONS, 'legal.approval.granted', 'legal.approval.refused'] as $action) {
            self::assertNotEmpty($rows[$action] ?? [], $action.' left nothing on the trail');

            foreach ($rows[$action] as $row) {
                // What was done with one file is its company's. What was agreed about a policy belongs to
                // whoever the policy covers.
                self::assertTrue(
                    (int) $row->company_id === (int) $this->company->id || (int) $row->legal_entity_id === (int) $this->entity->id,
                    $action.' does not say whose it is',
                );
                self::assertLessThanOrEqual(64, strlen($action));
            }
        }

        foreach ([
            GuardrailAudit::ENFORCEMENT_ON, GuardrailAudit::ENFORCEMENT_OFF, GuardrailAudit::BLOCKED, GuardrailAudit::OVERRIDDEN,
            GuardrailAudit::CORRECTED, GuardrailAudit::EMERGENCY, GuardrailAudit::REVOKED, 'legal.approval.granted',
        ] as $serious) {
            self::assertContains($serious, $logged, $serious.' is not on the security log');
        }

        // Who, and on what ground. Never what the record behind it says.
        $emergency = $rows[GuardrailAudit::EMERGENCY]->first();
        self::assertSame((int) $officer->id, (int) $emergency?->user_id);
        self::assertSame('engine_unavailable', $emergency?->context['basis'] ?? null);
        self::assertStringNotContainsString('Zephyr', (string) $rows->toJson());
    }

    // ------------------------------------------------------------------ trying a policy

    /**
     * The whole of a dry run is that nothing happened. Every table that would show it did is
     * counted, and the policy is one that would have held or refused every one of the operations.
     */
    #[Test]
    public function trying_a_policy_on_what_was_really_done_writes_nothing_anywhere(): void
    {
        $rule = $this->ruleInForce();
        $clerk = $this->clerk();
        $this->askForAReport($clerk)->assertCreated();
        $this->askForAReport($clerk, 'sales_by_product')->assertCreated();
        $this->establishedBreach($rule);
        $writer = $this->staff([Permissions::LEGAL_MANAGE_SETTINGS]);
        $before = self::everythingThatWouldShowIt();

        $tried = $this->actingAs($writer)->postJson(self::API.'guardrails/dry-run', $this->about('export.produce', ['legal_rule_version_id' => $rule->id])
            + ['title' => null, 'title_ar' => null, 'rationale' => null] + self::says('enforcement') + ['days' => 30])->assertOk();

        self::assertSame('blocked', $tried->json('data.now.0.effect'));
        self::assertSame(2, $tried->json('data.past.looked_at'));
        self::assertSame(['proceeded' => 0, 'warned' => 2, 'held' => 0, 'blocked' => 0], $tried->json('data.past.by_operation.0.now'));
        self::assertSame(['proceeded' => 0, 'warned' => 0, 'held' => 0, 'blocked' => 2], $tried->json('data.past.by_operation.0.tried'));
        self::assertSame(2, $tried->json('data.past.different'));
        self::assertEqualsCanonicalizing(['sales_over_time', 'sales_by_product'], $tried->json('data.past.answers.*.summary.report'));
        self::assertSame(['warned', 'warned'], $tried->json('data.past.answers.*.before'));
        self::assertStringNotContainsString((string) $clerk->name, (string) $tried->getContent(), 'who did it is not what is being tried');

        self::assertSame($before, self::everythingThatWouldShowIt());
        $this->askForAReport($clerk)->assertCreated();
    }

    #[Test]
    public function a_saved_version_can_be_tried_before_and_after_somebody_agrees_to_it(): void
    {
        $this->askForAReport($this->clerk())->assertCreated();
        $live = $this->policyInForce($this->about(), self::says('approval', ['trigger' => 'every_time']));
        $before = self::everythingThatWouldShowIt();

        $tried = $this->actingAs($this->staff())->getJson(self::API.'guardrails/versions/'.$live->id.'/dry-run?days=7')->assertOk();

        self::assertSame('held', $tried->json('data.now.0.effect'));
        self::assertSame(1, $tried->json('data.past.by_operation.0.tried.held'));
        self::assertSame(0, $tried->json('data.past.different'), 'it is the policy that governs already');
        self::assertSame($before, self::everythingThatWouldShowIt());

        // An older vocabulary cannot be tried any more than it can govern.
        DB::statement('ALTER TABLE legal_guardrail_policy_versions DISABLE TRIGGER USER');
        DB::table('legal_guardrail_policy_versions')->where('id', $live->id)->update(['definition_version' => 0]);
        DB::statement('ALTER TABLE legal_guardrail_policy_versions ENABLE TRIGGER USER');
        $this->actingAs($this->staff())->getJson(self::API.'guardrails/versions/'.$live->id.'/dry-run')
            ->assertStatus(422)->assertJsonPath('problems', ['policy_was_written_in_an_older_vocabulary']);
    }

    #[Test]
    public function what_the_assistant_looked_up_is_counted_and_never_listed(): void
    {
        /** @var AiConversation $conversation */
        $conversation = AiConversation::query()->create(['user_id' => $this->owner->id, 'title' => 'Private words', 'company_ids' => [$this->company->id]]);
        AiMessage::query()->create([
            'ai_conversation_id' => $conversation->id, 'role' => 'assistant', 'content' => 'x', 'tool_calls' => 1,
            // As the assistant keeps it with an answer.
            'evidence' => ['calls' => [['tool' => 'sales_summary'], ['tool' => 'finance_overview', 'refused' => 'not permitted']], 'classification' => 'internal'],
            'company_ids' => [$this->company->id], 'created_at' => now()->subHour(),
        ]);
        $writer = $this->staff([Permissions::LEGAL_MANAGE_SETTINGS]);

        $tried = $this->actingAs($writer)->postJson(self::API.'guardrails/dry-run', $this->about('assistant.tool_call') + self::says('approval', ['trigger' => 'every_time']))->assertOk();

        self::assertSame(1, $tried->json('data.past.looked_at'), 'a lookup that was refused was never made');
        self::assertSame(1, $tried->json('data.past.not_listed'));
        self::assertSame([], $tried->json('data.past.answers'));
        self::assertStringNotContainsString('sales_summary', (string) $tried->getContent());
        self::assertStringNotContainsString('Private words', (string) $tried->getContent());
    }

    #[Test]
    public function every_kind_of_past_operation_is_found_where_it_was_written_down(): void
    {
        $this->askForAReport($this->clerk())->assertCreated();
        $this->audited(ClosingWorkspace::STATE_MOVED, ['from' => ClosingLifecycle::OPEN, 'to' => ClosingLifecycle::IN_REVIEW]);
        $this->audited(ClosingWorkspace::STATE_MOVED, ['from' => ClosingLifecycle::IN_REVIEW, 'to' => ClosingLifecycle::OPEN]);
        $this->audited(ClosingWorkspace::REOPENED, []);
        $this->audited(ClosingWorkspace::REOPENED, [], (int) $this->otherCompany->id);
        DB::table('legal_correspondence')->insert([
            'id' => 7001, 'legal_entity_id' => $this->entity->id, 'direction' => 'outgoing', 'classification' => 'tax_assessment',
            'subject' => 'Fixture', 'subject_ar' => 'تجريبي', 'state' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('legal_correspondence_events')->insert([
            'legal_correspondence_id' => 7001, 'legal_entity_id' => $this->entity->id, 'from_state' => 'internal_draft',
            'to_state' => 'approved', 'acted_at' => now()->subDay(),
        ]);
        $writer = $this->staff([Permissions::LEGAL_MANAGE_SETTINGS]);
        $this->policyInForce($this->about('closing.reopen', ['scope_kind' => 'legal_entity']), self::says('advisory', ['advice' => 'warn', 'trigger' => 'every_time']));

        $tried = $this->actingAs($writer)->postJson(self::API.'guardrails/dry-run', ['operation' => null] + $this->about() + self::says('advisory', ['advice' => 'warn', 'trigger' => 'every_time']))->assertOk();
        $looked = array_column($tried->json('data.past.by_operation'), 'looked_at', 'operation');

        self::assertSame(1, $looked['export.produce']);
        self::assertSame(1, $looked['closing.advance'], 'taking a period back a step is not moving it forward');
        self::assertSame(1, $looked['closing.reopen'], 'and what another company did is not this reader\'s');
        self::assertSame(1, $looked['draft.finalise']);
    }

    // ------------------------------------------------------------------ who may, and who sees

    /** @return iterable<string, array{0: string, 1: string, 2: string, 3: array<string, mixed>}> */
    public static function writes(): iterable
    {
        $says = self::says('approval', ['trigger' => 'every_time']);

        yield 'write a policy' => ['POST', 'guardrails/policies', Permissions::LEGAL_MANAGE_SETTINGS, $says];
        yield 'write a version' => ['POST', 'guardrails/policies/{policy}/versions', Permissions::LEGAL_MANAGE_SETTINGS, $says];
        yield 'go back' => ['POST', 'guardrails/policies/{policy}/rollback', Permissions::LEGAL_MANAGE_SETTINGS, ['version_number' => 1]];
        yield 'end' => ['POST', 'guardrails/policies/{policy}/ending', Permissions::LEGAL_MANAGE_SETTINGS, ['reason' => 'It is no longer needed here.']];
        yield 'put in force' => ['POST', 'guardrails/versions/{version}/activation', Permissions::LEGAL_MANAGE_SETTINGS, []];
        yield 'override' => ['POST', 'guardrails/decisions/{decision}/override', Permissions::LEGAL_APPROVE_ACTIONS, ['reason' => 'The auditor needs it.', 'hours' => 1]];
        yield 'correct' => ['POST', 'guardrails/decisions/{decision}/correction', Permissions::LEGAL_APPROVE_ACTIONS, ['reason' => 'The auditor needs it.', 'hours' => 1]];
        yield 'emergency' => ['POST', 'guardrails/decisions/{decision}/emergency-release', Permissions::LEGAL_APPROVE_ACTIONS, ['reason' => 'The auditor needs it.', 'hours' => 1]];
        yield 'revoke' => ['POST', 'guardrails/releases/{release}/revocation', Permissions::LEGAL_APPROVE_ACTIONS, ['reason' => 'The auditor needs it.']];
    }

    /**
     * Setting a policy and letting something past it are two authorities, and neither is enough for
     * the other. Holding the right one is still not enough on a token whose password was last typed
     * an hour ago.
     *
     * @param  array<string, mixed>  $body
     */
    #[Test]
    #[DataProvider('writes')]
    public function each_act_asks_for_its_own_authority_and_for_the_password_again(string $method, string $path, string $permission, array $body): void
    {
        $uri = self::API.$this->filledIn($path);
        $other = $permission === Permissions::LEGAL_MANAGE_SETTINGS ? Permissions::LEGAL_APPROVE_ACTIONS : Permissions::LEGAL_MANAGE_SETTINGS;
        $before = self::everythingThatWouldShowIt();

        $this->actingAs($this->staff([$other, Permissions::LEGAL_MANAGE_OBLIGATIONS]))->json($method, $uri, $body)
            ->assertForbidden();

        $holder = $this->staff([$permission]);
        $token = $holder->createToken('t');
        $this->asToken($token->plainTextToken, $method, $uri, $body)
            ->assertForbidden()->assertJsonPath('error', 'reauth_required');

        self::assertSame($before, self::everythingThatWouldShowIt(), 'a refusal at the door does nothing behind it');

        $token->accessToken->forceFill(['reauth_confirmed_at' => now()])->save();
        self::assertNotSame(403, $this->asToken($token->plainTextToken, $method, $uri, $body)->getStatusCode());
    }

    /**
     * Another company's policy, version, decision and release are not found, by reading or by
     * writing, whatever this person may do in their own company.
     */
    #[Test]
    public function nothing_of_another_company_is_found_by_its_number(): void
    {
        [$policy, $version, $decision, $release] = $this->oneOfEach();
        $stranger = $this->staff([
            Permissions::LEGAL_MANAGE_SETTINGS, Permissions::LEGAL_APPROVE_ACTIONS, Permissions::LEGAL_APPROVE_RULES, Permissions::LEGAL_MANAGE_OBLIGATIONS,
        ], [$this->otherCompany->id]);
        $before = self::everythingThatWouldShowIt();

        foreach ([
            ['GET', 'entities/'.$this->entity->id.'/guardrails', []],
            ['GET', "guardrails/policies/{$policy}", []],
            ['GET', "guardrails/versions/{$version}/dry-run", []],
            ['GET', "guardrails/decisions/{$decision}", []],
            ['POST', "guardrails/policies/{$policy}/versions", self::says()],
            ['POST', "guardrails/policies/{$policy}/rollback", ['version_number' => 1]],
            ['POST', "guardrails/policies/{$policy}/ending", ['reason' => 'It is no longer needed here.']],
            ['POST', "guardrails/versions/{$version}/activation", []],
            ['POST', "guardrails/decisions/{$decision}/override", ['reason' => 'The auditor needs it.', 'hours' => 1]],
            ['POST', "guardrails/decisions/{$decision}/correction", ['reason' => 'The auditor needs it.', 'hours' => 1]],
            ['POST', "guardrails/decisions/{$decision}/emergency-release", ['reason' => 'The auditor needs it.', 'hours' => 1]],
            ['POST', "guardrails/decisions/{$decision}/escalation", []],
            ['POST', "guardrails/releases/{$release}/revocation", ['reason' => 'The auditor needs it.']],
        ] as [$method, $path, $body]) {
            $there = $this->actingAs($stranger)->json($method, self::API.$path, $body);
            $nowhere = $this->actingAs($stranger)->json($method, self::API.(string) preg_replace('~/\d+(?=/|$)~', '/98765432', $path), $body);

            self::assertSame(404, $there->getStatusCode(), $path);
            self::assertSame($nowhere->json(), $there->json(), $path.' answers exactly as a number nobody ever used does');
        }

        self::assertSame([], $this->actingAs($stranger)->getJson(self::API.'guardrails/policies')->assertOk()->json('data'));
        self::assertSame([], $this->actingAs($stranger)->getJson(self::API.'guardrails/holds')->assertOk()->json('data'));
        self::assertSame(0, $this->actingAs($stranger)->getJson(self::API.'guardrails/decisions')->assertOk()->json('meta.total'));
        self::assertSame(0, $this->actingAs($stranger)->getJson(self::API.'guardrails/decisions?entity='.$this->entity->id)->assertOk()->json('meta.total'));

        // Written about, and tried on, by naming it in the body.
        foreach (['guardrails/policies', 'guardrails/dry-run'] as $path) {
            $this->actingAs($stranger)->postJson(self::API.$path, $this->about() + self::says())
                ->assertStatus(422)->assertJsonPath('problems', ['unknown:legal_entity']);
            $this->actingAs($stranger)->postJson(self::API.$path, ['scope_kind' => 'company', 'company_id' => $this->company->id, 'operation' => 'export.produce'] + self::says())
                ->assertStatus(422)->assertJsonPath('problems', ['unknown:company']);
        }
        $this->actingAs($stranger)->postJson(self::API.'guardrails/dry-run', ['policy_id' => $policy] + self::says())->assertNotFound();

        self::assertSame($before, self::everythingThatWouldShowIt());
    }

    #[Test]
    public function a_dry_run_over_the_whole_group_reads_only_what_the_reader_has_selected(): void
    {
        $this->askForAReport($this->clerk())->assertCreated();
        $neighbour = $this->userWith([Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW], [$this->otherCompany->id]);
        $this->askForAReport($neighbour)->assertCreated();

        $group = ['scope_kind' => 'global', 'operation' => 'export.produce'] + self::says('approval', ['trigger' => 'every_time']);
        $mine = $this->actingAs($this->staff([Permissions::LEGAL_MANAGE_SETTINGS]))->postJson(self::API.'guardrails/dry-run', $group)->assertOk();

        self::assertSame(1, $mine->json('data.past.looked_at'));
        self::assertSame([(int) $this->company->id], array_values(array_unique(array_merge(...array_map(
            static fn (array $answer): array => array_column($answer['companies'], 'id'), $mine->json('data.now'),
        )))));
    }

    // ------------------------------------------------------------------ helpers

    /** @param  list<string>  $more */
    private function clerk(array $more = []): User
    {
        return $this->clerk ??= $this->userWith([Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW, ...$more], [$this->company->id]);
    }

    private ?User $clerk = null;

    private function askForAReport(User $by, string $report = 'sales_over_time'): TestResponse
    {
        return $this->actingAs($by)->postJson('/api/v1/exports', [
            'report' => $report, 'format' => 'csv', 'range' => 'custom',
            'from' => '2026-06-01', 'to' => '2026-06-30', 'mode' => 'sync',
        ]);
    }

    /** @param  array<string, string>  $licence */
    private function licensedFor(LegalEntity $entity, array $licence): void
    {
        DB::table('legal_entity_facts')->insert([
            'legal_entity_id' => $entity->id, 'fact_key' => LegalFactKey::LICENSED_ACTIVITY, 'value' => json_encode($licence), 'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2026-01-01', 'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function digestOf(int $approvalId): string
    {
        return (string) $this->actingAs($this->officer())->getJson(self::API.'approvals/'.$approvalId)->assertOk()->json('data.payload_digest');
    }

    private function registersDown(): void
    {
        $this->app->instance(ReadsFindings::class, new class implements ReadsFindings
        {
            public function about(int $legalEntityId, CarbonImmutable $asOf): EntityStanding
            {
                throw new RuntimeException('down');
            }
        });
    }

    /** What an export for the first entity would meet, asked of the API. */
    private function assertStands(string $effect): void
    {
        $answer = $this->actingAs($this->staff())->getJson(self::API.'entities/'.$this->entity->id.'/guardrails')->assertOk();

        self::assertSame($effect, array_column($answer->json('data.operations'), 'answers', 'operation')['export.produce'][0]['effect']);
    }

    private function agreeAndActivate(User $writer, TestResponse $proposal): void
    {
        $this->approveAs($this->officer(), (int) $proposal->json('data.proposed.approval.id'));
        $this->actingAs($writer)->postJson(self::API.'guardrails/versions/'.$proposal->json('data.proposed.id').'/activation')->assertOk();
    }

    /** @param  array<string, mixed>  $payload */
    private function asToken(string $token, string $method, string $uri, array $payload = []): TestResponse
    {
        // One application answers every request in a test, and the guard remembers whom it first saw.
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token)->json($method, $uri, $payload);
    }

    /** @return array{0: int, 1: int, 2: int, 3: int} a policy, its version, a decision under it and a release of that decision */
    private function oneOfEach(): array
    {
        $rule = $this->ruleInForce();
        $this->establishedBreach($rule);
        $version = $this->policyInForce($this->about('export.produce', ['legal_rule_version_id' => $rule->id]), self::says('enforcement'));
        $decision = (int) $this->askForAReport($this->clerk())->assertStatus(423)->json('guardrail.decision_id');
        $release = (int) $this->actingAs($this->officer())->postJson(self::API.'guardrails/decisions/'.$decision.'/override', [
            'reason' => 'The auditor needs it today.', 'hours' => 4,
        ])->assertCreated()->json('data.id');

        return [(int) $version->legal_guardrail_policy_id, (int) $version->id, $decision, $release];
    }

    private function filledIn(string $path): string
    {
        [$policy, $version, $decision, $release] = $this->oneOfEach();

        return strtr($path, ['{policy}' => $policy, '{version}' => $version, '{decision}' => $decision, '{release}' => $release]);
    }

    /** @param  array<string, mixed>  $changes */
    private function audited(string $action, array $changes, ?int $companyId = null): void
    {
        AuditLog::query()->create([
            'action' => $action, 'company_id' => $companyId ?? $this->company->id, 'subject_type' => 'closing_period', 'subject_id' => 1,
            'changes' => $changes, 'created_at' => now()->subDay(),
        ]);
    }

    private function draftRule(): int
    {
        $active = $this->ruleInForce('fixture.draft');
        $copy = (array) DB::table('legal_rule_versions')->where('id', $active->id)->first();
        unset($copy['id']);

        return (int) DB::table('legal_rule_versions')->insertGetId([
            'version_label' => 'draft-1', 'status' => 'draft', 'approval_id' => null, 'reviewed_by' => null, 'reviewed_at' => null,
        ] + $copy);
    }

    /** @return array<string, int> */
    private static function everythingThatWouldShowIt(): array
    {
        $counts = [];

        foreach ([
            'legal_guardrail_decisions', 'legal_guardrail_releases', 'legal_guardrail_policies', 'legal_guardrail_policy_versions',
            'approvals', (new ApprovalEvent)->getTable(), 'tasks', 'audit_logs', 'notifications', 'report_exports',
        ] as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        // Not one version changed what it is, either.
        $counts['live'] = LegalGuardrailPolicyVersion::query()->withoutGlobalScopes()->where('state', LegalGuardrailPolicyVersion::LIVE)->count();
        $counts['files'] = ReportExport::query()->whereNotNull('file_path')->count();

        return $counts;
    }
}
