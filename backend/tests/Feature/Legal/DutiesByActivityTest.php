<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Status\StatusJudgement;
use App\Jobs\EvaluateLegalObligations;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * The grid of what each thing a company does brings it in each place: that a duty two activities call
 * for stands under both and stays one, that a line and the list it opens have the same number, and
 * that what nobody researched or confirmed is never a nought. Every rule and name here is invented.
 */
final class DutiesByActivityTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $first;

    private Company $second;

    private Jurisdiction $country;

    private LegalEntity $ours;

    private LegalEntity $elsewhere;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 09:00:00');
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->country = $this->placeOnTheMap('AE');
        $city = $this->placeOnTheMap('AE-DU', 'AE', 'emirate', $this->country);
        $this->ours = $this->entityOf($this->second, ['jurisdiction_id' => $city->id]);
        $this->elsewhere = $this->entityOf($this->first, ['jurisdiction_id' => $this->placeOnTheMap('KW', 'KW')->id]);
        $this->reader = $this->granted([Permissions::LEGAL_VIEW], $this->first, $this->second);

        // One duty of every business, one that two activities call for, one of an activity nobody confirmed here.
        $this->rule('duty.return', null, publish: false);
        $this->rule('duty.import', ['cosmetics', 'trading'], publish: false);
        $this->rule('duty.host', ['hosting'], publish: true);

        foreach (['cosmetics', 'trading', 'wholesale'] as $code) {
            $this->does($this->ours, $code);
        }

        $this->does($this->elsewhere, 'cosmetics');
        // Recorded, and checked by nobody.
        $this->does($this->elsewhere, 'logistics', LegalFactKey::ASSERTED);
        EvaluateLegalObligations::dispatchSync((int) $this->ours->id);
    }

    #[Test]
    public function what_two_activities_call_for_stands_under_both_and_is_one_duty_all_the_same(): void
    {
        $grid = $this->grid();

        self::assertSame([
            ['AE', '', ['yes' => 1, 'unknown' => 0, 'exempt' => 0, 'no' => 0]],
            ['AE', 'cosmetics', ['yes' => 1, 'unknown' => 0, 'exempt' => 0, 'no' => 0]],
            ['AE', 'trading', ['yes' => 1, 'unknown' => 0, 'exempt' => 0, 'no' => 0]],
        ], array_values(array_map(
            static fn (array $row): array => [$row['place']['code'], $row['activity_code'], $row['counts']],
            array_filter($grid['data'], static fn (array $row): bool => $row['is_confirmed'] || $row['applies_regardless_of_activity']),
        )));

        // The one that asks about something nobody confirmed is told apart, with what it asks about.
        self::assertCount(1, $grid['meta']['not_confirmed']);
        self::assertSame(['hosting'], $grid['meta']['not_confirmed'][0]['activity_codes']);
        self::assertSame(1, $grid['meta']['not_confirmed'][0]['counts']['unknown']);

        // Three duties, however many lines they stand in.
        self::assertSame(3, $this->found()['counts']['in_all']);
    }

    #[Test]
    public function a_line_has_as_many_duties_as_the_page_it_opens(): void
    {
        foreach (['cosmetics', 'trading', 'hosting'] as $code) {
            $grid = $this->grid(['activity_code' => $code]);
            $lines = [...$grid['data'], ...$grid['meta']['not_confirmed']];
            self::assertNotSame([], $lines);
            self::assertSame([$code], array_values(array_unique(array_column($grid['data'], 'activity_code'))));

            foreach ($lines as $line) {
                $opened = $this->found($this->ours, ['activity_code' => $code, 'jurisdiction_id' => $line['jurisdiction_id']])['counts'];
                self::assertSame($line['counts'], array_intersect_key($opened, $line['counts']), "{$code} does not open what it counts");
            }

            self::assertSame(1, $this->found(null, ['activity_code' => $code])['counts']['in_all']);
        }

        // Neither a duty somebody closed nor one of a period over before anybody looked is asked of today.
        LegalObligation::query()->withoutGlobalScopes()->where('obligation_key', 'like', '%duty.return')->update(['lifecycle_state' => LegalObligation::CLOSED, 'closure_reason' => 'Fixture.']);
        LegalObligation::query()->withoutGlobalScopes()->where('obligation_key', 'like', '%duty.import')
            ->update(['compliance_status' => LegalObligation::UNKNOWN, 'status_because' => StatusJudgement::NOTHING_RECORDED]);
        self::assertSame(['hosting'], array_column($this->grid()['data'], 'activity_code'));
    }

    #[Test]
    public function an_activity_no_approved_rule_names_is_told_with_its_places_and_never_as_nought(): void
    {
        $silent = collect($this->grid()['meta']['activities_with_nothing_researched'])->map(static fn (array $one): array => [
            $one['company']['id'], $one['activity_code'], $one['research'], array_column($one['places'], 'code'),
        ])->sortBy(static fn (array $one): string => $one[0].$one[1])->values()->all();

        self::assertEqualsCanonicalizing([
            // The country has a rule about these two and the city has none.
            [$this->ours->id, 'cosmetics', 'no_rules_researched', ['AE-DU']],
            [$this->ours->id, 'trading', 'no_rules_researched', ['AE-DU']],
            [$this->ours->id, 'wholesale', 'no_rules_researched', ['AE-DU', 'AE']],
            // What nobody checked is a question about the company and is not among them.
            [$this->elsewhere->id, 'cosmetics', 'no_rules_researched', ['KW']],
        ], $silent);

        self::assertNotContains('wholesale', array_column($this->grid()['data'], 'activity_code'));
    }

    #[Test]
    public function a_company_out_of_reach_has_no_line_whatever_is_asked_for(): void
    {
        $this->reader = $this->granted([Permissions::LEGAL_VIEW], $this->first);

        foreach ([[], ['legal_entity_ids' => [$this->ours->id]], ['jurisdiction_id' => $this->country->id], ['activity_code' => 'trading']] as $asked) {
            $said = json_encode($this->grid($asked), JSON_THROW_ON_ERROR);
            self::assertStringNotContainsString('"legal_entity_id":'.$this->ours->id.',', $said);
            self::assertStringNotContainsString('"activity_code":"trading"', $said);
        }
    }

    /** @param  list<string>|null  $activities */
    private function rule(string $key, ?array $activities, bool $publish): void
    {
        $this->approvedRule(
            $this->country, RuleOutcome::FILING_REQUIREMENT, ['form' => 'EXAMPLE-'.$key, 'frequency' => 'quarter'], key: $key,
            packCode: 'FIX.licensing', topic: 'licensing', effectiveFrom: '2020-01-01',
            expression: $activities === null ? ['always' => true] : ['any_in' => ['input' => 'activities', 'values' => $activities]],
            inputs: $activities === null ? [] : ['activities' => [
                'type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::ACTUAL_ACTIVITY, 'reads' => RuleInputs::READS_SET,
            ]],
            publish: $publish,
        );
    }

    private function does(LegalEntity $entity, string $code, string $provenance = LegalFactKey::VERIFIED): void
    {
        $this->factOn($entity, LegalFactKey::ACTUAL_ACTIVITY, ['label' => ucfirst($code), 'code' => $code], more: [
            'provenance' => $provenance,
            ...($provenance === LegalFactKey::VERIFIED ? ['verified_by' => $this->someone()->id, 'verified_at' => now()] : []),
        ]);
    }

    /** @param  array<string, mixed>  $with  @return array<string, mixed> */
    private function grid(array $with = []): array
    {
        return $this->asked('obligations/matrix', $with);
    }

    /** @param  array<string, mixed>  $with  @return array<string, mixed> */
    private function found(?LegalEntity $entity = null, array $with = []): array
    {
        return $this->asked('discovery'.($entity === null ? '' : '/'.$entity->id), $with)['data'];
    }

    /** @param  array<string, mixed>  $with  @return array<string, mixed> */
    private function asked(string $path, array $with): array
    {
        return $this->actingAs($this->reader)
            ->getJson('/api/v1/legal/'.$path.'?'.http_build_query(['companies' => 'all', 'entities' => 'all'] + $with))
            ->assertOk()
            ->json();
    }
}
