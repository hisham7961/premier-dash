<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\Determinations;
use App\Models\CrossBorderDetermination;
use App\Models\CrossBorderPresence;
use App\Models\Jurisdiction;
use App\Models\LegalEntityEstablishment;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TradesAcrossBorders;
use Tests\TestCase;

/**
 * What an entity has abroad, and how far a rule may go in saying what it amounts to.
 *
 * Every rule here is invented. What is under test is that the platform can say that exposure is
 * indicated and can never say that an establishment exists: only a person does, through an approval.
 */
final class EstablishmentExposureTest extends TestCase
{
    use RefreshDatabase;
    use TradesAcrossBorders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startTrading();
    }

    /** @param  array<string, mixed>  $more */
    private function presenceIn(Jurisdiction $country, array $more = []): int
    {
        return (int) $this->ask($this->clerk, 'POST', $this->presencesPath(), [
            'jurisdiction_id' => $country->id, 'kind' => 'office', 'effective_from' => '2026-01-01', ...$more,
        ])->assertCreated()->json('data.id');
    }

    /** @return array<string, mixed> the row for one country, after asking */
    private function asked(Jurisdiction $country): array
    {
        $rows = $this->ask($this->clerk, 'POST', $this->presencesPath('determination'))->assertOk()->json('data');

        return collect($rows)->firstWhere('jurisdiction.id', $country->id) ?? [];
    }

    /** @return array<string, mixed> a rule that turns on how many people work there */
    private function fromPeople(int $count): array
    {
        return [
            'expression' => ['compare' => ['input' => 'people', 'op' => '>=', 'value' => (string) $count]],
            'inputs' => ['people' => ['type' => 'integer', 'source' => 'record', 'record_key' => 'personnel_count']],
        ];
    }

    #[Test]
    public function a_physical_presence_fact_alone_does_not_assert_pe(): void
    {
        $this->presenceIn($this->there, ['has_premises' => true, 'personnel_count' => 40]);

        $row = $this->ask($this->reader, 'GET', $this->presencesPath())->assertOk()->json('data.0');
        self::assertNull($row['answer'], 'a country nobody has asked about reads as an answer');

        $answer = $this->asked($this->there)['answer'];
        self::assertSame('review_required', $answer['status']);
        self::assertNull($answer['outcome']);
        self::assertSame('nobody_has_approved_a_rule_on_establishments_there', $answer['reasons'][0]['key']);
        self::assertSame([], $answer['rules']);
        self::assertNull($answer['conclusion']);
    }

    #[Test]
    public function a_rule_may_indicate_exposure_and_the_answer_still_goes_to_a_person(): void
    {
        $version = $this->treatmentRule($this->there, CrossBorderVocabulary::PERMANENT_ESTABLISHMENT, 'exposure_indicated', $this->fromPeople(5));
        $this->presenceIn($this->there, ['personnel_count' => 6]);

        $answer = $this->asked($this->there)['answer'];

        self::assertSame('review_required', $answer['status']);
        self::assertSame('exposure_indicated', $answer['outcome']);
        self::assertSame('legal.approve_actions', $answer['reviewer']['permission']);
        self::assertSame($version, $answer['rules'][0]['rule_version_id']);
        self::assertContains(['field' => 'personnel_count', 'value' => 6, 'masked' => false, 'table' => 'cross_border_presences', 'id' => CrossBorderPresence::query()->withoutGlobalScopes()->value('id')], $answer['facts_used']);
    }

    /** Nobody indicated exposure is not the same as there being none. */
    #[Test]
    public function no_exposure_needs_a_rule_that_says_so_of_everything_there(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::PERMANENT_ESTABLISHMENT, 'no_exposure', [
            'expression' => ['compare' => ['input' => 'people', 'op' => '<', 'value' => '3']],
            'inputs' => ['people' => ['type' => 'integer', 'source' => 'record', 'record_key' => 'personnel_count']],
        ]);
        $this->presenceIn($this->there, ['personnel_count' => 1]);
        self::assertSame(['determined', 'no_exposure'], [$this->asked($this->there)['answer']['status'], $this->asked($this->there)['answer']['outcome']]);

        // A second place the rule does not clear.
        $this->presenceIn($this->there, ['kind' => 'warehouse', 'personnel_count' => 9]);
        $answer = $this->asked($this->there)['answer'];
        self::assertSame('review_required', $answer['status']);
        self::assertSame('no_rule_says_there_is_no_exposure', $answer['reasons'][0]['key']);

        // A third nobody counted.
        $this->presenceIn($this->there, ['kind' => 'agent']);
        $open = $this->asked($this->there)['answer'];
        self::assertSame('undetermined', $open['status']);
        self::assertSame(['personnel_count'], $open['reasons'][0]['names']);
    }

    #[Test]
    public function there_is_one_row_for_each_country_and_none_for_the_entitys_own(): void
    {
        $region = Jurisdiction::query()->create([
            'code' => 'AE-RG', 'level' => 'emirate', 'parent_id' => $this->there->id, 'country_code' => 'AE',
            'name' => 'A region', 'name_ar' => 'منطقة', 'coverage_status' => 'active', 'is_active' => true,
        ]);
        $this->presenceIn($this->there);
        $this->presenceIn($region, ['kind' => 'warehouse']);
        $this->presenceIn($this->here);

        // An address on the entity's own register that nobody has described.
        LegalEntityEstablishment::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->there->id, 'kind' => 'retail_outlet',
            'name' => 'A shop abroad', 'opened_on' => '2025-01-01',
        ]);

        $rows = $this->ask($this->reader, 'GET', $this->presencesPath())->assertOk();

        self::assertSame([$this->there->id], array_column(array_column($rows->json('data'), 'jurisdiction'), 'id'));
        self::assertCount(2, $rows->json('data.0.presences'));
        self::assertSame(['A shop abroad'], array_column($rows->json('data.0.premises'), 'name'));
        self::assertSame(1, $rows->json('meta.not_asked'));
    }

    #[Test]
    public function a_permanent_establishment_conclusion_cannot_be_reached_without_review(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::PERMANENT_ESTABLISHMENT, 'exposure_indicated', $this->fromPeople(1));
        $this->presenceIn($this->there, ['personnel_count' => 2]);
        $answer = $this->asked($this->there)['answer']['id'];
        $approver = $this->approverOf();
        $said = ['conclusion' => 'established', 'why' => 'An adviser said so in writing.'];

        // No rule may answer that one exists, and the clerk may not say so either.
        self::assertNotContains('established', CrossBorderVocabulary::ANSWERS[CrossBorderVocabulary::PERMANENT_ESTABLISHMENT]);
        $this->ask($this->clerk, 'POST', $this->presencesPath("answers/{$answer}/conclusion-request"), $said)->assertForbidden();

        $approval = $this->ask($approver, 'POST', $this->presencesPath("answers/{$answer}/conclusion-request"), $said)
            ->assertStatus(202)->json('data.approval_id');

        // Asked for, and not decided by anybody.
        $this->ask($approver, 'POST', $this->presencesPath("answers/{$answer}/conclusion"), $said + ['approval_id' => $approval])->assertStatus(422);
        self::assertNull(CrossBorderDetermination::query()->withoutGlobalScopes()->findOrFail($answer)->conclusion);
        $waitsOn = fn (): ?array => $this->ask($this->reader, 'GET', $this->presencesPath())->json('data.0.answer.approval');
        self::assertSame(['id' => $approval, 'status' => 'pending'], $waitsOn());

        $this->decided($approval, $approver);
        self::assertSame(['id' => $approval, 'status' => 'approved'], $waitsOn());
        self::assertEquals($said, $this->ask($approver, 'GET', $this->presencesPath())->json('data.0.answer.approval.asked'), 'whoever carries it out is given the words that were approved');

        // The approval is for these words and no others.
        $this->ask($approver, 'POST', $this->presencesPath("answers/{$answer}/conclusion"), [
            'conclusion' => 'not_established', 'why' => $said['why'], 'approval_id' => $approval,
        ])->assertStatus(422);

        $this->ask($approver, 'POST', $this->presencesPath("answers/{$answer}/conclusion"), $said + ['approval_id' => $approval])
            ->assertOk()->assertJsonPath('data.conclusion.says', 'established');

        // The platform's own answer is still what it was. The conclusion is beside it and is theirs.
        $row = CrossBorderDetermination::query()->withoutGlobalScopes()->findOrFail($answer);
        self::assertSame('review_required', $row->status);
        self::assertSame((int) $approver->id, (int) $row->concluded_by);

        // And the database keeps no conclusion without the approval it was given under.
        $this->expectException(QueryException::class);
        DB::table('cross_border_determinations')->where('id', $answer)->update(['approval_id' => null]);
    }

    #[Test]
    public function new_facts_bring_a_new_answer_without_the_old_conclusion(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::PERMANENT_ESTABLISHMENT, 'exposure_indicated', $this->fromPeople(1));
        $presence = $this->presenceIn($this->there, ['personnel_count' => 2]);
        $answer = $this->asked($this->there)['answer']['id'];
        $approver = $this->approverOf();
        $said = ['conclusion' => 'not_established', 'why' => 'Advice on file.'];
        $approval = $this->ask($approver, 'POST', $this->presencesPath("answers/{$answer}/conclusion-request"), $said)->json('data.approval_id');
        $this->decided($approval, $approver);
        $this->ask($approver, 'POST', $this->presencesPath("answers/{$answer}/conclusion"), $said + ['approval_id' => $approval])->assertOk();

        self::assertSame(0, $this->ask($this->reader, 'GET', $this->presencesPath())->json('meta.to_review'));

        $this->presenceIn($this->there, ['personnel_count' => 12, 'replaces_id' => $presence, 'effective_from' => '2026-06-01']);
        $now = $this->asked($this->there);

        self::assertNotSame($answer, $now['answer']['id']);
        self::assertNull($now['answer']['conclusion']);
        self::assertSame([12], array_column($now['presences'], 'personnel_count'));
        self::assertSame(1, $this->ask($this->reader, 'GET', $this->presencesPath())->json('meta.to_review'));
        self::assertSame('not_established', CrossBorderDetermination::query()->withoutGlobalScopes()->findOrFail($answer)->conclusion);

        // Nobody may add a conclusion to an answer that has been replaced.
        $this->ask($approver, 'POST', $this->presencesPath("answers/{$answer}/conclusion-request"), $said)
            ->assertStatus(422)->assertJsonPath('problems.0', 'a_newer_answer_has_replaced_it');
    }

    /** What is open is counted as open on the overview, and among the compliant nowhere. */
    #[Test]
    public function a_review_required_determination_is_not_counted_as_compliant(): void
    {
        $figures = fn (): array => array_map(
            static fn (array $figure): mixed => $figure['value'],
            $this->ask($this->reader, 'GET', 'control-tower')->assertOk()->json('data.figures'),
        );
        self::assertSame([0, 0], [$figures()['cross_border_to_review'], $figures()['obligations_compliant']]);

        $this->treatmentRule($this->there, CrossBorderVocabulary::PERMANENT_ESTABLISHMENT, 'exposure_indicated', $this->fromPeople(1));
        $this->presenceIn($this->there, ['personnel_count' => 2]);
        $answer = $this->asked($this->there)['answer'];

        self::assertSame('review_required', $answer['status']);
        self::assertSame(['a_rule_indicates_exposure'], array_column($answer['reasons'], 'key'));
        self::assertSame('legal.approve_actions', $answer['reviewer']['permission']);
        self::assertNotEmpty($answer['reviewer']['label_ar']);

        // A supply nobody has said enough about is open as well, for want of a fact and not of a rule.
        $invoice = $this->document($this->party('AE'));
        $this->ask($this->clerk, 'POST', $this->crossings("documents/{$invoice}/determination"))->assertOk();
        $open = CrossBorderDetermination::query()->withoutGlobalScopes()->standing()->open()->count();

        self::assertGreaterThan(1, $open);
        self::assertSame([$open, 0], [$figures()['cross_border_to_review'], $figures()['obligations_compliant']]);

        // Somebody qualified settles the one, and it leaves the count. It joins no other.
        $approver = $this->approverOf();
        $said = ['conclusion' => 'not_established', 'why' => 'Advice on file.'];
        $approval = $this->ask($approver, 'POST', $this->presencesPath("answers/{$answer['id']}/conclusion-request"), $said)->json('data.approval_id');
        $this->decided($approval, $approver);
        $this->ask($approver, 'POST', $this->presencesPath("answers/{$answer['id']}/conclusion"), $said + ['approval_id' => $approval])->assertOk();

        self::assertSame([$open - 1, 0], [$figures()['cross_border_to_review'], $figures()['obligations_compliant']]);
    }

    #[Test]
    public function a_country_everything_has_left_does_not_keep_its_old_warning(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::PERMANENT_ESTABLISHMENT, 'exposure_indicated', $this->fromPeople(1));
        $presence = $this->presenceIn($this->there, ['personnel_count' => 2]);
        self::assertSame('exposure_indicated', $this->asked($this->there)['answer']['outcome']);

        $this->ask($this->clerk, 'POST', $this->presencesPath("{$presence}/end"), ['last_day' => '2026-12-01'])->assertOk();
        $row = $this->asked($this->there);

        self::assertSame([], $row['presences']);
        self::assertNull($row['answer']['outcome']);
        self::assertSame('nothing_is_recorded_there', $row['answer']['reasons'][0]['key']);

        foreach (CrossBorderDetermination::query()->withoutGlobalScopes()->get() as $kept) {
            self::assertTrue(app(Determinations::class)->replay($kept)['agrees']);
        }
    }

    #[Test]
    public function what_a_model_suggests_about_a_presence_is_listed_apart_and_answers_nothing(): void
    {
        $this->treatmentRule($this->there, CrossBorderVocabulary::PERMANENT_ESTABLISHMENT, 'exposure_indicated', $this->fromPeople(1));
        $this->presenceIn($this->there, ['personnel_count' => 2, 'provenance' => 'ai_proposed', 'confidence' => 0.8]);

        $page = $this->ask($this->clerk, 'POST', $this->presencesPath('determination'))->assertOk();

        self::assertSame([], $page->json('data'));
        self::assertSame('ai_proposed', $page->json('meta.proposals.0.provenance'));

        $id = $page->json('meta.proposals.0.id');
        $this->ask($this->reader, 'POST', $this->presencesPath("{$id}/confirmation"), ['checked_against' => 'x'])->assertForbidden();
        $this->ask($this->clerk, 'POST', $this->presencesPath("{$id}/confirmation"), ['checked_against' => 'The lease'])->assertOk();

        self::assertSame('exposure_indicated', $this->asked($this->there)['answer']['outcome']);
    }

    #[Test]
    public function another_entitys_records_are_not_found(): void
    {
        $other = $this->entityFor($this->otherCompany, 'Synthetic Abroad', $this->there);
        $row = CrossBorderPresence::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $other->id, 'jurisdiction_id' => $this->here->id, 'kind' => 'office',
            'provenance' => 'asserted', 'effective_from' => '2026-01-01', 'recorded_at' => now(),
        ]);

        $this->ask($this->reader, 'GET', "entities/{$other->id}/presences")->assertNotFound();
        $this->ask($this->clerk, 'POST', $this->presencesPath("{$row->id}/end"), ['last_day' => '2026-12-01'])->assertNotFound();
        self::assertNull(CrossBorderPresence::query()->withoutGlobalScopes()->findOrFail($row->id)->effective_to);
    }
}
