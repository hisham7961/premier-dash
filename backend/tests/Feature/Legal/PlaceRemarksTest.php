<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Expansion\PlaceRemarks;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Currency;
use App\Models\ExpansionFact;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalSourceVersion;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\Support\BuildsAnApprovedRule;
use Tests\TestCase;

/**
 * What a study says follows for the places it compares, and what each remark rests on. Every
 * place, limit, rule and text is invented.
 */
final class PlaceRemarksTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RefreshDatabase;

    private Jurisdiction $here;

    private Jurisdiction $there;

    private Jurisdiction $unread;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 10:00:00');
        $this->seedPermissions();

        foreach (['KWD' => 3, 'AED' => 2] as $code => $places) {
            Currency::query()->updateOrCreate(['code' => $code], ['name' => $code, 'name_ar' => $code, 'symbol' => $code, 'decimal_places' => $places, 'is_active' => true]);
        }

        cache()->forget('currency_codes');

        [$this->here, $this->there, $this->unread] = array_map(static fn (string $code, string $coverage): Jurisdiction => Jurisdiction::query()->create([
            'code' => $code, 'level' => 'country', 'country_code' => $code, 'name' => 'Example '.$code, 'name_ar' => 'مثال '.$code,
            'timezone' => 'Asia/Kuwait', 'coverage_status' => $coverage,
        ]), ['XA', 'XB', 'XC'], ['active', 'active', Jurisdiction::COVERAGE_UNKNOWN]);
    }

    #[Test]
    public function a_company_nobody_has_formed_is_told_what_to_find_out_about_each_place(): void
    {
        $answer = $this->ask();

        self::assertSame('not_about_an_entity', $answer['state'], 'its own file still has nothing to say');
        self::assertSame(['Example XA', 'Example XB', 'Example XC'], array_column($answer['about_the_places']['places'], 'name'), 'in the order they were written');

        $missing = $this->remark($answer, PlaceRemarks::LOOK_UP_WHAT_IS_MISSING);
        self::assertContains('foreign_ownership', $missing['subjects']);
        self::assertContains('formation_cost', $missing['subjects']);
        self::assertNotContains('residence', $missing['subjects'], 'this study does not ask for it');

        // A place nobody reviewed is not compared, so nothing else is said of it.
        self::assertSame([PlaceRemarks::HAVE_THE_RULES_REVIEWED], $this->keys($answer, $this->unread));

        foreach ($this->everyRemark($answer) as $remark) {
            self::assertNotSame([], $remark['rests_on'], $remark['key'].' rests on nothing a reader could look at');
            self::assertNotSame($remark['statement'], $remark['statement_ar'], $remark['key']);
        }
    }

    #[Test]
    public function a_share_over_the_limit_names_the_question_the_finding_and_the_text_it_was_read_in(): void
    {
        $draft = $this->unacceptedText();
        $this->record('foreign_ownership', ['outcome' => 'capped', 'cap_percent' => '49', 'legal_source_version_id' => $draft->id])->assertOk();

        $answer = $this->ask();
        $remark = $this->remark($answer, PlaceRemarks::ASK_HOW_TO_HOLD_THE_SHARE);
        $asked = collect($remark['rests_on'])->where('kind', 'asked')->pluck('says', 'field');
        $finding = collect($remark['rests_on'])->firstWhere('kind', 'finding');

        self::assertSame('100%', $asked['intended_ownership_percent']);
        self::assertStringContainsString('49%', $remark['statement']);
        self::assertSame(['2026-06-01', 'Law of companies, article 9', false], [$finding['read_on'], $finding['read_in'], $finding['is_checked']]);
        self::assertSame([false, 'draft'], [$finding['source']['is_accepted'], $finding['source']['standing']['code']]);
        self::assertSame('/legal/sources/'.$draft->legal_source_id, $finding['source']['to']);
        self::assertSame(['foreign_ownership'], $this->remark($answer, PlaceRemarks::HAVE_IT_CHECKED)['subjects'], 'a text nobody accepted settles nothing');

        // The same limit is not about owners who are from there.
        $home = $this->ask(['owner_nationalities' => ['XA']]);
        self::assertNull($this->remark($home, PlaceRemarks::ASK_HOW_TO_HOLD_THE_SHARE));
        self::assertNotNull($this->remark($home, PlaceRemarks::CONFIRM_THE_LIMIT_IS_FOR_OTHERS));
    }

    #[Test]
    public function a_remark_drawn_from_an_approved_rule_names_the_rule_and_its_text(): void
    {
        $rule = $this->approvedRule(
            $this->there, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent'],
            key: 'vat.zone', packCode: 'XB.vat',
            expression: ['compare' => ['input' => 'free_zone', 'op' => '=', 'value' => true]],
            inputs: ['free_zone' => ['type' => 'boolean', 'source' => 'supplied', 'label' => 'In a free zone', 'label_ar' => 'في منطقة حرة']],
        );

        $answer = $this->ask();
        $remark = $this->remark($answer, PlaceRemarks::ANSWER_WHAT_THE_TAX_TURNS_ON, $this->there);
        $cited = collect($remark['rests_on'])->firstWhere('kind', 'rule');

        self::assertStringContainsString('In a free zone', $remark['statement']);
        self::assertSame((int) $rule->id, $cited['rule_version_id']);
        self::assertSame(['Fixture authority publication', 'Article 1'], [$cited['texts'][0]['name'], $cited['texts'][0]['article']]);

        // Before the rule was the law there is nothing it could turn on.
        self::assertNull($this->remark($this->ask(on: '2025-12-31'), PlaceRemarks::ANSWER_WHAT_THE_TAX_TURNS_ON, $this->there));
    }

    #[Test]
    public function what_a_model_proposed_about_a_place_is_not_reasoned_from(): void
    {
        ExpansionFact::query()->create([
            'jurisdiction_id' => $this->here->id, 'dimension' => 'foreign_ownership', 'outcome' => 'not_permitted',
            'statement' => 'A model said so.', 'statement_ar' => 'قال نموذج ذلك.', 'provenance' => LegalFactKey::AI_PROPOSED,
            'needs_expert_verification' => true, 'as_of' => '2026-06-01', 'recorded_at' => now(),
        ]);

        $answer = $this->ask();

        self::assertNull($this->remark($answer, PlaceRemarks::ASK_WHO_MAY_OWN_IT), 'a proposal closed a country');
        self::assertSame(['foreign_ownership'], $this->remark($answer, PlaceRemarks::HAVE_IT_CHECKED)['subjects']);

        $this->record('foreign_ownership', ['outcome' => 'not_permitted'])->assertOk();

        self::assertNotNull($this->remark($this->ask(), PlaceRemarks::ASK_WHO_MAY_OWN_IT), 'somebody read it');
    }

    #[Test]
    public function a_reader_who_may_not_see_costs_learns_nothing_of_the_currency_one_is_quoted_in(): void
    {
        $this->record('formation_cost', ['amount' => '900', 'currency' => 'AED'], [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE])->assertOk();

        $seen = $this->remark($this->ask(keys: [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]), PlaceRemarks::RECORD_AN_EXCHANGE_RATE);
        self::assertStringContainsString('AED', $seen['statement']);
        self::assertStringNotContainsString('900', (string) json_encode($seen), 'a remark names the subject and never the amount');

        $answer = $this->ask();
        self::assertNull($this->remark($answer, PlaceRemarks::RECORD_AN_EXCHANGE_RATE));
        self::assertStringNotContainsString('AED', (string) json_encode($answer));
    }

    #[Test]
    public function the_companys_own_file_is_cited_where_somebody_checked_it_and_nowhere_else(): void
    {
        $company = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Invented Trading', 'name_ar' => 'تجارة مخترعة', 'country_code' => 'XA', 'status' => 'active']);
        $does = $this->fact($company, LegalFactKey::ACTUAL_ACTIVITY, ['label' => 'Trading', 'code' => 'trading'], LegalFactKey::VERIFIED);
        $this->fact($company, LegalFactKey::MARKET, ['country' => 'SA'], LegalFactKey::AI_PROPOSED);
        $this->record('permitted_activities', ['outcome' => 'not_permitted', 'activities' => ['trading']])->assertOk();
        $this->record('import_export', ['requirements' => [['statement' => 'A certificate of origin.', 'statement_ar' => 'شهادة منشأ.', 'markets' => ['SA']]]])->assertOk();

        $answer = $this->ask(about: $company);
        $facts = fn (string $key): array => collect($this->remark($answer, $key)['rests_on'])->where('kind', 'fact')->pluck('legal_entity_fact_id')->all();

        self::assertSame([(int) $does->id], $facts(PlaceRemarks::ASK_ABOUT_A_CLOSED_ACTIVITY));
        self::assertSame([], $facts(PlaceRemarks::FIND_OUT_WHAT_THE_MARKETS_ASK), 'a market a model proposed is not one the company sells into');
    }

    /** The owner's rule: what to find out next, and never that a place is allowed, safe or better. */
    #[Test]
    public function every_remark_has_words_in_both_languages_and_none_of_them_approves_of_a_place(): void
    {
        $keys = array_filter((new ReflectionClass(PlaceRemarks::class))->getReflectionConstants(), static fn ($one): bool => $one->isPublic());

        foreach ($keys as $constant) {
            foreach (['en', 'ar'] as $language) {
                self::assertTrue(trans()->hasForLocale('legal_studies.remark.'.$constant->getValue(), $language), "{$constant->getValue()} has no words in {$language}");
            }
        }

        foreach (['en' => '/\b(safe|best|better|cheap\w*|recommend\w*|is legal|is allowed)\b/i', 'ar' => '/(آمن|الأفضل|أفضل من|الأرخص|نوصي|قانوني تماماً)/u'] as $language => $approving) {
            foreach (trans()->get('legal_studies.remark', [], $language) as $key => $words) {
                self::assertDoesNotMatchRegularExpression($approving, $words, $key);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $profile
     * @param  list<string>  $keys  beside the ones a study needs
     * @return array<string, mixed>
     */
    private function ask(array $profile = [], array $keys = [], ?LegalEntity $about = null, ?string $on = null): array
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, ...$keys]);

        if ($about !== null) {
            UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $about->id]);
            app(LegalEntityContext::class)->resolve($reader->fresh() ?? $reader);
        }

        $study = $this->actingAs($reader)->postJson('/api/v1/legal/expansion-studies', [
            'title' => 'Where next', 'title_ar' => 'أين بعد ذلك', 'reporting_currency' => 'KWD', 'legal_entity_id' => $about?->id,
            'jurisdiction_ids' => [$this->here->id, $this->there->id, $this->unread->id],
            'profile' => $profile + ['activities' => ['trading'], 'owner_nationalities' => ['LB'], 'intended_ownership_percent' => '100', 'target_markets' => ['SA']],
        ])->assertCreated()->json('data.id');

        return $this->getJson("/api/v1/legal/expansion-studies/{$study}/recommendations".($on === null ? '' : '?as_of='.$on))->assertOk()->json('data');
    }

    /** @param  array<string, mixed>  $given  @param  list<string>  $keys */
    private function record(string $subject, array $given, array $keys = []): TestResponse
    {
        return $this->actingAs($this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS, ...$keys]))
            ->putJson("/api/v1/legal/jurisdictions/{$this->here->id}/research/{$subject}", $given + [
                'statement' => 'What was read.', 'statement_ar' => 'ما قُرئ.', 'as_of' => '2026-06-01',
                'source_locator' => 'Law of companies, article 9', 'provenance' => 'observed',
            ]);
    }

    /** @param  array<string, mixed>  $value */
    private function fact(LegalEntity $company, string $kind, array $value, string $provenance): LegalEntityFact
    {
        $checked = $provenance === LegalFactKey::VERIFIED;

        return LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $company->id, 'fact_key' => $kind, 'value' => $value, 'provenance' => $provenance,
            'effective_from' => '2026-01-01', 'recorded_at' => now(), 'recorded_by' => $this->ruleCurator()->id,
            'verified_by' => $checked ? $this->ruleCurator()->id : null, 'verified_at' => $checked ? now() : null,
        ]);
    }

    private function unacceptedText(): LegalSourceVersion
    {
        return LegalSourceVersion::query()->create([
            'legal_source_id' => $this->acceptedSourceText()->legal_source_id, 'version_label' => 'draft', 'status' => LegalSourceVersion::DRAFT,
            'original_text' => 'Not read yet', 'original_language' => 'en', 'content_digest' => hash('sha256', 'draft'), 'normalised_digest' => hash('sha256', 'draft'),
            'recorded_by' => $this->ruleCurator()->id, 'recorded_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $answer  @return array<string, mixed>|null */
    private function remark(array $answer, string $key, ?Jurisdiction $place = null): ?array
    {
        return collect($this->placeIn($answer, $place)['remarks'])->firstWhere('key', $key);
    }

    /** @param  array<string, mixed>  $answer  @return list<string> */
    private function keys(array $answer, Jurisdiction $place): array
    {
        return array_column($this->placeIn($answer, $place)['remarks'], 'key');
    }

    /** @param  array<string, mixed>  $answer  @return array<string, mixed> */
    private function placeIn(array $answer, ?Jurisdiction $place): array
    {
        return collect($answer['about_the_places']['places'])->firstWhere('id', ($place ?? $this->here)->id);
    }

    /** @param  array<string, mixed>  $answer  @return list<array<string, mixed>> */
    private function everyRemark(array $answer): array
    {
        return [...array_merge(...array_column($answer['about_the_places']['places'], 'remarks')), ...$answer['about_the_places']['together']];
    }
}
