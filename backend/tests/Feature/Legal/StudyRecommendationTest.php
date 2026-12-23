<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Expansion\StudyLibrary;
use App\Domain\Legal\Expansion\StudyRecommendations;
use App\Domain\Legal\LegalFactKey;
use App\Models\ExpansionStudy;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §19's recommendations and what they are allowed to rest on — R19.19.
 *
 * Two rules, and the second is the one that would be broken quietly.
 *
 * **Citation.** Every recommendation names the `legal_entity_facts` rows it rested on, by id, key
 * and provenance. A recommendation with no citation is one a reader cannot check, and an
 * uncheckable recommendation about somebody's legal position is worse than none.
 *
 * **Exclusion.** A fact a model proposed is absent from the derivation and from the citation list.
 * §33 is explicit that an AI reviewer role is not human legal sign-off; a proposal that reached a
 * recommendation would be this platform advising a business on a sentence a model wrote.
 *
 * And the standing rule that shapes the whole class: every recommendation here is an observation
 * about the record, never a claim about what a law requires. The test below asserts that in the
 * only way it can be asserted mechanically — no recommendation key names a statutory act.
 */
final class StudyRecommendationTest extends TestCase
{
    use RefreshDatabase;

    private ?User $author = null;

    /** @var array<string, Jurisdiction> */
    private array $jurisdictions = [];

    #[Test]
    public function a_study_about_a_company_that_does_not_exist_says_so_rather_than_recommending_nothing(): void
    {
        // The honest state. An empty list of recommendations reads as "nothing to do here", which
        // about a prospective company is the opposite of true.
        $study = $this->study();

        $answer = $this->recommendations($study);

        self::assertSame(StudyRecommendations::NOT_ABOUT_AN_ENTITY, $answer['state']);
        self::assertSame([], $answer['recommendations']);
        self::assertNotSame('', trim((string) $answer['reason']));
        self::assertNotSame('', trim((string) $answer['reason_ar']));
    }

    #[Test]
    public function an_entity_with_no_recorded_fact_says_so_rather_than_recommending_nothing(): void
    {
        $study = $this->study($this->entity());

        $answer = $this->recommendations($study);

        self::assertSame(StudyRecommendations::NO_FACTS_ON_RECORD, $answer['state']);
        self::assertSame([], $answer['facts_considered']);
        self::assertStringContainsString('does not mean there is nothing to record', (string) $answer['reason']);
    }

    #[Test]
    public function a_verified_fact_is_read_and_cited_by_id_key_and_provenance(): void
    {
        $entity = $this->entity();
        $fact = $this->fact($entity, LegalFactKey::EMPLOYEE_COUNT, LegalFactKey::OBSERVED);
        $study = $this->study($entity);

        $answer = $this->recommendations($study);

        self::assertSame(StudyRecommendations::DERIVED, $answer['state']);
        self::assertSame(
            [[
                'legal_entity_fact_id' => (int) $fact->id,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
                'provenance' => LegalFactKey::OBSERVED,
                'is_sensitive' => false,
            ]],
            $answer['facts_considered'],
        );
    }

    #[Test]
    public function a_citation_carries_no_value(): void
    {
        // §32's privacy-by-default rule. A citation is checkable from the id alone, and the fact's
        // own route serves the value under the permission that gates it.
        $entity = $this->entity();
        $this->fact($entity, LegalFactKey::EMPLOYEE_COUNT, LegalFactKey::OBSERVED, [
            'headcount' => 41,
            'note' => 'SYNTHETIC-VALUE-MARKER',
        ]);
        $study = $this->study($entity);

        $serialised = json_encode($this->recommendations($study), JSON_THROW_ON_ERROR);

        // The marker, not the column name: `declared_headcount` is the study's own question and
        // belongs in the answer, whereas the fact's recorded value does not.
        self::assertStringNotContainsString(
            'SYNTHETIC-VALUE-MARKER',
            $serialised,
            'A fact value reached the citation.',
        );
        // The numeric value is checked against the citations themselves rather than against the
        // whole payload: the Arabic sentences are JSON-escaped, and a digit pair matches inside a
        // \uXXXX sequence often enough to make a substring search over them meaningless.
        foreach ($this->recommendations($study)['facts_considered'] as $citation) {
            self::assertSame(
                ['legal_entity_fact_id', 'fact_key', 'provenance', 'is_sensitive'],
                array_keys($citation),
                'A citation carries a key beyond the four that make it checkable.',
            );
        }
    }

    #[Test]
    public function a_fact_a_model_proposed_is_in_neither_the_derivation_nor_the_citations(): void
    {
        $entity = $this->entity();
        $proposed = $this->fact($entity, LegalFactKey::EMPLOYEE_COUNT, LegalFactKey::AI_PROPOSED);
        $study = $this->study($entity);

        $answer = $this->recommendations($study);

        self::assertSame([], $answer['facts_considered'], 'A proposal was read into the derivation.');
        self::assertSame(
            [(int) $proposed->id],
            array_column($answer['facts_excluded'], 'legal_entity_fact_id'),
        );

        // And it is not silently dropped: the reader is told there is something to review, because
        // a reviewer who cannot see the queue will not empty it.
        self::assertSame(
            [StudyRecommendations::REVIEW_THE_PROPOSED_FACTS],
            array_column($answer['recommendations'], 'key'),
        );
    }

    #[Test]
    public function a_claimed_activity_is_a_recommendation_to_verify_it_and_never_a_conclusion_from_it(): void
    {
        // §15's standard, which `LegalEntityFact::conclusive()` applies per fact key: an activity
        // claimed and not checked against the licence is `asserted`, and no conclusion rests on it.
        // The recommendation is to go and check — citing the row somebody has to open.
        $entity = $this->entity();
        $asserted = $this->fact($entity, LegalFactKey::ACTUAL_ACTIVITY, LegalFactKey::ASSERTED);
        $this->fact($entity, LegalFactKey::EMPLOYEE_COUNT, LegalFactKey::OBSERVED);
        $study = $this->study($entity);

        $answer = $this->recommendations($study);

        $keys = array_column($answer['recommendations'], 'key');
        self::assertContains(StudyRecommendations::VERIFY_A_CLAIMED_ACTIVITY, $keys);

        $recommendation = $answer['recommendations'][array_search(
            StudyRecommendations::VERIFY_A_CLAIMED_ACTIVITY,
            $keys,
            true,
        )];

        self::assertSame(
            [(int) $asserted->id],
            array_column($recommendation['rests_on'], 'legal_entity_fact_id'),
        );

        // The asserted activity is NOT in the facts a conclusion was drawn from: §15 holds the
        // activity kinds to `verified`, and the claim is the subject of the recommendation rather
        // than its evidence.
        self::assertNotContains(
            (int) $asserted->id,
            array_column($answer['facts_considered'], 'legal_entity_fact_id'),
        );
    }

    #[Test]
    public function a_verified_activity_is_read_as_a_fact_and_raises_no_verification_recommendation(): void
    {
        // The other side of the same boundary, which is what makes the test above mean something.
        $entity = $this->entity();
        $verified = $this->fact($entity, LegalFactKey::ACTUAL_ACTIVITY, LegalFactKey::VERIFIED);
        $study = $this->study($entity);

        $answer = $this->recommendations($study);

        self::assertSame(
            [(int) $verified->id],
            array_column($answer['facts_considered'], 'legal_entity_fact_id'),
        );
        self::assertNotContains(
            StudyRecommendations::VERIFY_A_CLAIMED_ACTIVITY,
            array_column($answer['recommendations'], 'key'),
        );
    }

    #[Test]
    public function declared_markets_with_nothing_on_file_are_named_and_cite_nothing(): void
    {
        // A recommendation that rests on the ABSENCE of a fact cites no fact. Citing the rows it
        // did not read would be a citation that does not support it.
        $entity = $this->entity();
        $this->fact($entity, LegalFactKey::EMPLOYEE_COUNT, LegalFactKey::OBSERVED);
        $study = $this->study($entity);

        $answer = $this->recommendations($study);

        $keys = array_column($answer['recommendations'], 'key');
        self::assertContains(StudyRecommendations::RECORD_THE_DECLARED_MARKETS, $keys);

        $recommendation = $answer['recommendations'][array_search(
            StudyRecommendations::RECORD_THE_DECLARED_MARKETS,
            $keys,
            true,
        )];

        self::assertSame([], $recommendation['rests_on']);
        self::assertSame(['AE', 'SA'], $recommendation['declared_markets']);
    }

    /** One market on file says nothing about another: the study names two, and each is asked about on its own. */
    #[Test]
    public function a_verified_market_fact_settles_its_own_market_and_no_other(): void
    {
        $entity = $this->entity();
        $emirates = $this->fact($entity, LegalFactKey::MARKET, LegalFactKey::VERIFIED);
        $this->fact($entity, LegalFactKey::MARKET, LegalFactKey::AI_PROPOSED, ['country' => 'SA']);
        $study = $this->study($entity);
        $aboutMarkets = fn (): ?array => collect($this->recommendations($study)['recommendations'])
            ->firstWhere('key', StudyRecommendations::RECORD_THE_DECLARED_MARKETS);

        $open = $aboutMarkets();

        self::assertSame(['SA'], $open['declared_markets'], 'a market a model proposed is not one on file');
        self::assertSame([(int) $emirates->id], array_column($open['rests_on'], 'legal_entity_fact_id'));

        $this->fact($entity, LegalFactKey::CUSTOMER_COUNTRY, LegalFactKey::VERIFIED, ['country' => 'SA']);

        self::assertNull($aboutMarkets(), 'every market the study names is on file as checked');
    }

    #[Test]
    public function every_recommendation_speaks_both_languages(): void
    {
        $entity = $this->entity();
        $this->fact($entity, LegalFactKey::ACTUAL_ACTIVITY, LegalFactKey::ASSERTED);
        $this->fact($entity, LegalFactKey::EMPLOYEE_COUNT, LegalFactKey::OBSERVED);
        $this->fact($entity, LegalFactKey::EMPLOYEE_COUNT, LegalFactKey::AI_PROPOSED);
        $study = $this->study($entity);

        $answer = $this->recommendations($study);

        self::assertGreaterThan(2, count($answer['recommendations']));

        foreach ($answer['recommendations'] as $recommendation) {
            self::assertNotSame('', trim((string) $recommendation['statement']), $recommendation['key']);
            self::assertNotSame('', trim((string) $recommendation['statement_ar']), $recommendation['key']);
            self::assertNotSame(
                $recommendation['statement'],
                $recommendation['statement_ar'],
                $recommendation['key'].' has the same text in both languages.',
            );
        }
    }

    #[Test]
    public function no_recommendation_asserts_what_a_law_requires(): void
    {
        /*
         * The owner's first standing rule, asserted the only way it can be asserted mechanically.
         * Every recommendation this class can emit is an observation about the record — verify this,
         * record that, reconcile these two numbers, review the queue — and none of them names a
         * statutory act. A key called `register_for_vat` would be this platform asserting a
         * threshold nobody published, and it would read on screen exactly like legal advice.
         */
        $keys = [
            StudyRecommendations::VERIFY_A_CLAIMED_ACTIVITY,
            StudyRecommendations::RECORD_THE_DECLARED_MARKETS,
            StudyRecommendations::RECONCILE_THE_HEADCOUNT,
            StudyRecommendations::REVIEW_THE_PROPOSED_FACTS,
        ];

        foreach ($keys as $key) {
            foreach (['register', 'must_', 'required_to', 'liable', 'exempt', 'deadline', 'threshold'] as $forbidden) {
                self::assertStringNotContainsString(
                    $forbidden,
                    $key,
                    $key.' names a statutory act. The law belongs in the comparison matrix, which '
                    .'reads approved rule versions and says unknown where there are none.',
                );
            }
        }
    }

    #[Test]
    public function the_route_answers_the_recommendations_with_their_notes(): void
    {
        $entity = $this->entity();
        $this->fact($entity, LegalFactKey::EMPLOYEE_COUNT, LegalFactKey::OBSERVED);
        $study = $this->study($entity);

        $response = $this->actingAs($this->author())
            ->getJson('/api/v1/legal/expansion-studies/'.$study->id.'/recommendations');

        $response->assertOk();
        $response->assertJsonPath('data.state', StudyRecommendations::DERIVED);
        $response->assertJsonCount(count(StudyRecommendations::KINDS), 'meta.fact_kinds_read');
        self::assertNotSame('', trim((string) $response->json('meta.scope_note')));
        self::assertNotSame('', trim((string) $response->json('meta.exclusion_note')));
    }

    #[Test]
    public function the_route_is_closed_to_a_reader_who_may_not_open_the_study(): void
    {
        // 404, not 403: a 403 would confirm that somebody in this business is thinking about where
        // to put a company next, which is the fact the study's readability rule withholds.
        $study = $this->study($this->entity());

        $stranger = $this->userWith([Permissions::LEGAL_VIEW]);

        $this->actingAs($stranger)
            ->getJson('/api/v1/legal/expansion-studies/'.$study->id.'/recommendations')
            ->assertNotFound();
    }

    // -----------------------------------------------------------------------------------
    // Fixtures
    // -----------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function recommendations(ExpansionStudy $study): array
    {
        $replay = app(StudyLibrary::class)->replay($study);

        self::assertTrue($replay['runnable'], var_export($replay['problems'], true));

        return app(StudyRecommendations::class)->for($study, $replay['profile']);
    }

    private function study(?LegalEntity $entity = null): ExpansionStudy
    {
        [$study, $problems] = app(StudyLibrary::class)->save([
            'title' => 'Going east',
            'title_ar' => 'التوسع شرقاً',
            'reporting_currency' => 'KWD',
            'jurisdiction_ids' => [(int) $this->jurisdiction('KW')->id, (int) $this->jurisdiction('BH')->id],
            'legal_entity_id' => $entity === null ? null : (int) $entity->id,
            'profile' => [
                'activities' => ['trading'],
                'target_markets' => ['AE', 'SA'],
                'owner_nationalities' => ['KW'],
                'intended_ownership_percent' => '100',
                'residence_needed' => true,
                'headcount' => 6,
                'premises_needed' => true,
                'warehousing_needed' => true,
                'turnover_band' => ['low' => '250000', 'high' => '400000'],
            ],
        ], $this->author());

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(ExpansionStudy::class, $study);

        return $study;
    }

    /** @param array<string, mixed>|null $value */
    private function fact(
        LegalEntity $entity,
        string $key,
        string $provenance,
        ?array $value = null,
    ): LegalEntityFact {
        /** @var LegalEntityFact $fact */
        $fact = LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => $key,
            'value' => $value ?? $this->valueFor($key),
            'provenance' => $provenance,
            'effective_from' => '2026-01-01',
            'recorded_at' => now(),
            'recorded_by' => $this->author()->id,
            // A verified fact is attributed, which the schema insists on: `verified` means a named
            // person checked it, and a row claiming verification with nobody behind it would be the
            // standard §15 relies on, without the act that earns it.
            'verified_by' => $provenance === LegalFactKey::VERIFIED ? $this->author()->id : null,
            'verified_at' => $provenance === LegalFactKey::VERIFIED ? now() : null,
        ]);

        return $fact;
    }

    /** @return array<string, mixed> */
    private function valueFor(string $key): array
    {
        return match ($key) {
            LegalFactKey::EMPLOYEE_COUNT => ['headcount' => 6],
            LegalFactKey::ACTUAL_ACTIVITY => ['label' => 'Trading in building materials'],
            LegalFactKey::MARKET => ['country' => 'AE'],
            default => ['label' => 'Written by the recommendation fixture'],
        };
    }

    private function jurisdiction(string $code): Jurisdiction
    {
        if (isset($this->jurisdictions[$code])) {
            return $this->jurisdictions[$code];
        }

        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->create([
            'code' => $code,
            'level' => 'country',
            'country_code' => $code,
            'name' => $code,
            'name_ar' => $code,
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        return $this->jurisdictions[$code] = $jurisdiction;
    }

    private function entity(): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Cedarline Trading FZ-LLC',
            'name_ar' => 'سيدارلاين للتجارة',
            'country_code' => 'KW',
            'status' => 'active',
        ]);

        UserLegalEntityAccess::query()->create([
            'user_id' => $this->author()->id,
            'legal_entity_id' => $entity->id,
        ]);

        app(LegalEntityContext::class)->resolve($this->author()->fresh());

        return $entity;
    }

    private function author(): User
    {
        if ($this->author !== null) {
            return $this->author;
        }

        $this->seedPermissions();

        return $this->author = $this->userWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_ENTITIES,
        ]);
    }
}
