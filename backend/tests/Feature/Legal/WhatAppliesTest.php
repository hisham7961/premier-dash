<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Jobs\EvaluateLegalObligations;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * What the rules put on each company: that every duty is counted once and under its own answer, that
 * what nobody looked at is never a nought, and that each step leads on to the next. Every rule and
 * name here is invented.
 */
final class WhatAppliesTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $first;

    private Company $second;

    private Jurisdiction $country;

    private Jurisdiction $city;

    private Jurisdiction $elsewhere;

    /** In a city of a country with rules. */
    private LegalEntity $ruled;

    /** In a place nobody has rules for. */
    private LegalEntity $unruled;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 09:00:00');
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->country = $this->placeOnTheMap('AE');
        $this->city = $this->placeOnTheMap('AE-DU', 'AE', 'emirate', $this->country);
        $this->elsewhere = $this->placeOnTheMap('KW', 'KW');
        $this->ruled = $this->entityOf($this->second, ['jurisdiction_id' => $this->city->id]);
        $this->unruled = $this->entityOf($this->first, ['jurisdiction_id' => $this->elsewhere->id]);
        $this->reader = $this->granted([Permissions::LEGAL_VIEW], $this->first, $this->second);

        // One duty with no condition, one that waits for a headcount, one that waits for a shareholding.
        $this->rule('duty.return', ['always' => true], [], publish: false);
        $this->rule('duty.staff', ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 5]], ['staff' => [
            'type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT, 'label' => 'Staff', 'label_ar' => 'الموظفون',
        ]], publish: false);
        $this->rule('duty.owners', ['compare' => ['input' => 'held', 'op' => '>=', 'value' => '50']], ['held' => [
            'type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::SHAREHOLDER, 'unit' => 'percent', 'label' => 'Share held', 'label_ar' => 'الحصة المملوكة',
        ]], publish: true);
    }

    #[Test]
    public function a_duty_is_counted_once_under_its_own_answer_and_the_places_and_companies_add_up_to_it(): void
    {
        $this->factOn($this->ruled, LegalFactKey::SHAREHOLDER, ['name' => 'Example holder', 'percentage' => '37.25']);
        $this->goThrough($this->ruled);

        $all = $this->ask();

        self::assertSame(['yes' => 1, 'unknown' => 1, 'exempt' => 0, 'no' => 1, 'in_all' => 3, 'by_a_person' => 0], $all['counts']);

        foreach (['places', 'companies'] as $by) {
            foreach ($all['counts'] as $answer => $count) {
                self::assertSame($count, array_sum(array_column(array_column($all[$by], 'counts'), $answer)), "the {$by} do not add up to {$answer}");
            }
        }

        $one = $this->ask($this->ruled);
        self::assertSame($all['counts'], $one['counts']);
        self::assertSame(['yes', 'unknown', 'no'], array_column($one['rows'], 'answer'));

        // An answer narrows the list and never the counts, so what is not known stays in sight.
        $narrowed = $this->ask($this->ruled, ['answer' => 'yes']);
        self::assertSame($all['counts'], $narrowed['counts']);
        self::assertCount(1, $narrowed['rows']);
    }

    #[Test]
    public function where_nobody_has_a_rule_or_nobody_has_looked_that_is_said_beside_the_nought(): void
    {
        $this->goThrough($this->ruled);

        $all = $this->ask();
        $spoken = array_combine(array_column(array_column($all['places'], 'place'), 'code'), array_column($all['places'], 'subjects_spoken_for'));

        self::assertSame(['AE' => 1, 'AE-DU' => 0, 'KW' => 0], $spoken);
        self::assertSame(2, $all['places_without_rules']);
        self::assertSame(1, $all['companies_never_gone_through']);

        $companies = array_combine(array_column(array_column($all['companies'], 'company'), 'id'), array_column($all['companies'], 'pass'));
        self::assertSame(LegalMonitoringRun::FINISHED, $companies[$this->ruled->id]['state']['code']);
        self::assertNull($companies[$this->unruled->id]);

        $one = $this->ask($this->unruled);
        self::assertSame(0, $one['counts']['in_all']);
        self::assertNull($one['pass']);
        self::assertSame(0, $one['unspoken']['places'][0]['topics_covered']);
        self::assertCount($all['subjects'], $one['unspoken']['places'][0]['topics']);

        // A pass that broke off is told beside the last one that did not.
        LegalMonitoringRun::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->ruled->id, 'subject' => LegalMonitoringRun::RE_EVALUATION, 'slot' => 'fact:broken', 'cause' => LegalMonitoringRun::BY_FACT,
            'state' => LegalMonitoringRun::FAILED, 'why' => 'it_did_not_finish', 'started_at' => now()->addHour(), 'finished_at' => now()->addHour(),
        ]);
        $pass = $this->ask($this->ruled)['pass'];
        self::assertSame(LegalMonitoringRun::FAILED, $pass['state']['code']);
        self::assertSame(now()->toIso8601String(), $pass['finished_at']);
    }

    #[Test]
    public function each_duty_says_what_its_rule_was_told_what_is_missing_and_never_what_is_protected(): void
    {
        $this->factOn($this->ruled, LegalFactKey::EMPLOYEE_COUNT, ['count' => 9]);
        $this->factOn($this->ruled, LegalFactKey::SHAREHOLDER, ['name' => 'Example holder', 'percentage' => '37.25']);
        $this->goThrough($this->ruled);

        $answered = $this->ask($this->ruled);
        [$return, $staff, $owners] = $answered['rows'];

        self::assertSame('the_rule_names_everybody', $return['because']['code']);
        self::assertSame([], $return['rules'][0]['facts']);
        self::assertSame(['2026-Q4', '2026-10-01', '2026-12-31'], [$return['period_key'], $return['period_start'], $return['period_end']]);

        self::assertSame('yes', $staff['answer']);
        self::assertSame('Staff: 5 or more', $staff['rules'][0]['facts'][0]['text']['en']);
        self::assertStringContainsString('9', $staff['rules'][0]['facts'][0]['because']['en']);

        // What was compared is said, and that it is on a protected record. The figure is not.
        self::assertSame('no', $owners['answer']);
        self::assertStringContainsString('protected record', $owners['rules'][0]['facts'][0]['because']['en']);
        self::assertStringNotContainsString('37.25', (string) json_encode($answered));
        self::assertStringNotContainsString('Example holder', (string) json_encode($answered));

        LegalEntityFact::query()->withoutGlobalScopes()->where('fact_key', LegalFactKey::EMPLOYEE_COUNT)->delete();
        $this->goThrough($this->ruled);
        $waiting = collect($this->ask($this->ruled)['rows'])->firstWhere('answer', 'unknown');

        self::assertSame('Staff', $waiting['missing'][0]['called']['en']);
        self::assertSame('nobody_recorded_it', $waiting['missing'][0]['why']['code']);
        self::assertSame('/legal/entities/'.$this->ruled->id.'/who', $waiting['missing'][0]['remediation']['path']);
    }

    #[Test]
    public function every_step_from_all_companies_to_the_text_of_the_law_answers(): void
    {
        $this->goThrough($this->ruled);

        $place = collect($this->ask()['places'])->firstWhere('place.code', 'AE');
        self::assertSame([$this->ruled->id], array_column($place['companies'], 'id'));

        // The country, with the city inside it.
        $country = $this->ask(null, ['jurisdiction_id' => $place['place']['id']]);
        self::assertSame(['AE', 'AE-DU'], array_column(array_column($country['places'], 'place'), 'code'));

        $duty = $this->ask($this->ruled, ['jurisdiction_id' => $place['place']['id']])['rows'][0];
        self::assertSame('/legal/status/'.$duty['id'], $duty['to']);

        $opened = $this->actingAs($this->reader)->getJson('/api/v1/legal/obligations/'.$duty['id'].'?companies=all&entities=all')->assertOk()->json('data');
        $version = $duty['rules'][0]['version'];
        self::assertSame($version['id'], $opened['determined_by_version']['id']);
        self::assertSame('found_by_a_rule', $opened['how_it_came']['code']);
        self::assertSame([], $opened['evidence']);

        $this->getJson('/api/v1/legal/rule-versions/'.$version['id'])->assertOk();
        $this->getJson('/api/v1'.$duty['rules'][0]['texts'][0]['to'])->assertOk();
    }

    #[Test]
    public function a_company_out_of_reach_is_counted_nowhere_and_its_page_is_not_there(): void
    {
        $this->goThrough($this->ruled);
        $this->reader = $this->granted([Permissions::LEGAL_VIEW], $this->first);

        $all = $this->ask();
        self::assertSame(0, $all['counts']['in_all']);
        self::assertSame(['KW'], array_column(array_column($all['places'], 'place'), 'code'));
        self::assertSame([$this->unruled->id], array_column(array_column($all['companies'], 'company'), 'id'));

        $this->getJson('/api/v1/legal/discovery/'.$this->ruled->id.'?companies=all&entities=all')->assertNotFound();
        $this->actingAs($this->granted([Permissions::SALES_VIEW], $this->first))->getJson('/api/v1/legal/discovery')->assertForbidden();
        self::assertSame(3, LegalObligation::query()->withoutGlobalScopes()->count());
    }

    /**
     * @param  array<string, mixed>  $expression
     * @param  array<string, mixed>  $inputs
     */
    private function rule(string $key, array $expression, array $inputs, bool $publish): void
    {
        $this->approvedRule(
            $this->country, RuleOutcome::FILING_REQUIREMENT, ['form' => 'EXAMPLE-'.$key, 'frequency' => 'quarter'], key: $key,
            packCode: 'FIX.licensing', topic: 'licensing', effectiveFrom: '2020-01-01', expression: $expression, inputs: $inputs, publish: $publish,
        );
    }

    private function goThrough(LegalEntity $entity): void
    {
        EvaluateLegalObligations::dispatchSync((int) $entity->id);
    }

    /** @param  array<string, mixed>  $with  @return array<string, mixed> */
    private function ask(?LegalEntity $entity = null, array $with = []): array
    {
        return $this->actingAs($this->reader)
            ->getJson('/api/v1/legal/discovery'.($entity === null ? '' : '/'.$entity->id).'?'.http_build_query(['companies' => 'all', 'entities' => 'all'] + $with))
            ->assertOk()
            ->json('data');
    }
}
