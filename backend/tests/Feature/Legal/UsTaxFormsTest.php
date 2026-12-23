<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Derived\OwnershipFigure;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\FormsAskedFor;
use App\Domain\Legal\Tax\UsClassification;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * Which forms the United States asks of which company, answered from its facts and never its shape.
 *
 * The form and the rule behind it are invented: "SYN-1" is no form of any country, and the share it
 * turns on is nobody's threshold.
 */
final class UsTaxFormsTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    private Jurisdiction $us;

    private int $founded = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 09:00:00');
        $this->startWithOneProduct();
        $this->us = $this->market('US', 'United States', 'الولايات المتحدة');
    }

    /** @return iterable<string, array{string}> */
    public static function classifications(): iterable
    {
        foreach (UsClassification::ALL as $one) {
            yield $one => [$one];
        }
    }

    #[Test]
    #[DataProvider('classifications')]
    public function every_classification_has_a_name_in_both_languages(string $one): void
    {
        self::assertTrue(UsClassification::valid($one));
        self::assertMatchesRegularExpression('/^[A-Z][A-Za-z -]+$/', UsClassification::label($one));
        self::assertMatchesRegularExpression('/^\p{Arabic}/u', UsClassification::labelAr($one));
        self::assertNotSame(UsClassification::label('nothing'), UsClassification::label($one));
        self::assertNotSame(UsClassification::labelAr('nothing'), UsClassification::labelAr($one));
    }

    #[Test]
    public function an_invented_classification_is_not_on_the_list(): void
    {
        self::assertFalse(UsClassification::valid('us_llc'));
        self::assertCount(5, array_unique(UsClassification::ALL));
    }

    #[Test]
    public function one_rule_answers_each_company_from_its_own_record(): void
    {
        $this->rule();
        $abroad = $this->llc();
        $this->classified($abroad, UsClassification::FOREIGN_OWNED_DISREGARDED);
        $this->held($abroad, 'KW', '100');

        $atHome = $this->llc();
        $this->classified($atHome, UsClassification::DISREGARDED);
        $this->held($atHome, 'US', '100');

        $silent = $this->llc();

        self::assertSame(['yes'], $this->answers($abroad));
        self::assertSame(['no'], $this->answers($atHome));
        self::assertSame(['unknown'], $this->answers($silent));

        // Same country, same form of company, three answers: the form of the company is not asked.
        self::assertSame([['US', 'llc']], collect([$abroad, $atHome, $silent])
            ->map(static fn (LegalEntity $one): array => [$one->country_code, $one->entity_form])->unique()->values()->all());
    }

    #[Test]
    public function not_known_names_the_fact_nobody_recorded(): void
    {
        $this->rule();
        $entity = $this->llc();
        $this->classified($entity, UsClassification::FOREIGN_OWNED_DISREGARDED);

        $form = $this->forms($entity)[0];

        self::assertSame('unknown', $form['applies']);
        self::assertSame(
            [['share_abroad', 'nobody_has_recorded_who_owns_it', 'Share held from outside its country', 'الحصة المملوكة من خارج دولتها', 'Nobody has recorded who owns this entity.']],
            array_map(static fn (array $gap): array => [$gap['input'], $gap['reason'], $gap['label'], $gap['label_ar'], $gap['text']], $form['needs']),
        );
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $form['needs'][0]['text_ar']);
    }

    #[Test]
    public function a_company_nobody_classified_is_not_given_a_classification_from_its_form(): void
    {
        $this->rule();
        $entity = $this->llc();
        $this->held($entity, 'KW', '100');

        self::assertNull($this->classificationOf($entity));

        $form = $this->forms($entity)[0];
        self::assertSame(['unknown', ['classification']], [$form['applies'], array_column($form['needs'], 'input')]);
    }

    #[Test]
    public function with_no_approved_rule_no_form_is_named_however_the_company_is_classified(): void
    {
        $entity = $this->llc();
        $this->classified($entity, UsClassification::FOREIGN_OWNED_DISREGARDED);
        $this->held($entity, 'KW', '100');

        self::assertSame([], $this->forms($entity));

        $this->rule(activate: false);

        self::assertSame([], $this->forms($entity), 'A reviewed rule nobody activated asks for nothing.');
    }

    #[Test]
    public function a_rule_of_another_country_is_not_asked_of_this_company(): void
    {
        $this->rule($this->here);
        $entity = $this->llc();
        $this->classified($entity, UsClassification::FOREIGN_OWNED_DISREGARDED);
        $this->held($entity, 'KW', '100');

        self::assertSame([], $this->forms($entity));
    }

    #[Test]
    public function a_classification_is_the_one_that_stood_on_the_day_asked_about(): void
    {
        $entity = $this->llc();
        $first = $this->classified($entity, UsClassification::DISREGARDED, '2024-01-01');
        $second = $this->classified($entity, UsClassification::C_CORPORATION, '2026-07-01');
        LegalEntityFact::query()->withoutLegalEntityScope()->whereKey($first->id)->update([
            'effective_to' => '2026-06-30', 'superseded_by_id' => $second->id,
        ]);

        self::assertSame(UsClassification::DISREGARDED, $this->classificationOf($entity, '2026-06-30')['classification'] ?? null);
        self::assertSame(UsClassification::C_CORPORATION, $this->classificationOf($entity, '2026-07-01')['classification'] ?? null);
        self::assertNull($this->classificationOf($entity, '2023-12-31'));
    }

    #[Test]
    public function a_classification_recorded_for_another_country_is_not_the_american_one(): void
    {
        $entity = $this->llc();
        $this->classified($entity, 'transparent', country: 'DE');

        self::assertNull($this->classificationOf($entity));
    }

    #[Test]
    public function words_that_are_not_on_the_list_are_shown_as_recorded_and_said_to_be_unknown(): void
    {
        $entity = $this->llc();
        $this->classified($entity, 'llc');

        self::assertSame(['llc', false], array_values(array_intersect_key($this->classificationOf($entity) ?? [], ['classification' => 1, 'known' => 1])));
    }

    /** @return iterable<string, array{list<array{0: string|null, 1: string, 2?: string, 3?: string}>, string|null, string|null}> */
    public static function holdings(): iterable
    {
        yield 'all of it abroad' => [[['KW', '100']], '100.0000', null];
        yield 'some of it, summed exactly' => [[['KW', '33.3333'], ['AE', '33.3333'], ['US', '33.3334']], '66.6666', null];
        yield 'none of it' => [[['US', '100']], '0.0000', null];
        yield 'nobody recorded' => [[], null, 'nobody_has_recorded_who_owns_it'];
        yield 'one holder with no country' => [[['KW', '60'], [null, '40']], null, 'a_holder_has_no_country_on_record'];
        yield 'holdings that leave a part out' => [[['KW', '60']], null, 'the_recorded_holdings_do_not_come_to_a_hundred'];
        yield 'holdings over the whole' => [[['KW', '60'], ['US', '60']], null, 'the_recorded_holdings_do_not_come_to_a_hundred'];
        yield 'two classes of share' => [[['KW', '50', 'A'], ['US', '50', 'B']], null, 'the_holdings_are_in_several_classes'];
    }

    /** @param  list<array{0: string|null, 1: string, 2?: string}>  $holdings */
    #[Test]
    #[DataProvider('holdings')]
    public function the_share_held_abroad_is_summed_only_from_a_record_that_is_whole(array $holdings, ?string $share, ?string $gap): void
    {
        $entity = $this->llc();

        foreach ($holdings as $i => $one) {
            $this->held($entity, $one[0], $one[1], 'Holder '.$i, $one[2] ?? null);
        }

        self::assertSame([$share, $gap], $this->share($entity, OwnershipFigure::HELD_ABROAD));
    }

    #[Test]
    public function two_entries_for_one_holder_are_one_holding(): void
    {
        $entity = $this->llc();
        $this->held($entity, 'KW', '15', 'Holder A');
        $this->held($entity, 'KW', '20', 'holder a ');
        $this->held($entity, 'AE', '30', 'Holder B');
        $this->held($entity, 'US', '35', 'Holder C');

        self::assertSame(['35.0000', null], $this->share($entity, OwnershipFigure::LARGEST_HOLDER_ABROAD));
        self::assertSame(['65.0000', null], $this->share($entity, OwnershipFigure::HELD_ABROAD));
    }

    #[Test]
    public function a_holding_that_was_sold_still_counts_for_the_days_it_was_held(): void
    {
        $entity = $this->llc();
        $sold = $this->held($entity, 'KW', '100');
        $bought = $this->held($entity, 'US', '100', 'Holder at home', from: '2026-07-01');
        LegalEntityFact::query()->withoutLegalEntityScope()->whereKey($sold->id)->update([
            'effective_to' => '2026-06-30', 'superseded_by_id' => $bought->id,
        ]);

        self::assertSame(['100.0000', null], $this->share($entity, OwnershipFigure::HELD_ABROAD, '2026-06-30'));
        self::assertSame(['0.0000', null], $this->share($entity, OwnershipFigure::HELD_ABROAD, '2026-07-01'));
    }

    #[Test]
    public function an_entity_that_records_no_country_has_no_abroad(): void
    {
        $entity = $this->llc();
        $entity->forceFill(['country_code' => ''])->saveQuietly();
        $this->held($entity, 'KW', '100');

        self::assertSame([null, 'this_entity_records_no_country'], $this->share($entity, OwnershipFigure::HELD_ABROAD));
    }

    #[Test]
    public function the_percentage_never_reaches_the_trace(): void
    {
        $version = $this->rule();
        $entity = $this->llc();
        $this->classified($entity, UsClassification::FOREIGN_OWNED_DISREGARDED);
        $this->held($entity, 'KW', '73.2500');
        $this->held($entity, 'US', '26.7500', 'Holder at home');

        $verdict = app(LegalEntityContext::class)->runUnscoped(fn () => EntityVerdict::of($entity, $version, '2026-12-22'));
        $said = (string) json_encode($verdict->toArray());

        self::assertTrue($verdict->isYes());
        self::assertStringNotContainsString('73.25', $said);
        self::assertStringContainsString((string) json_encode(LegalFactKey::MASK), $said);
        self::assertStringContainsString(UsClassification::FOREIGN_OWNED_DISREGARDED, $said, 'How it is taxed is no secret and the trace shows it.');
    }

    #[Test]
    public function a_rule_that_measures_ownership_in_anything_but_a_percentage_is_refused(): void
    {
        $declared = fn (array $more): array => ['share' => [
            'type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED,
            'derived_key' => OwnershipFigure::HELD_ABROAD, 'unit' => OwnershipFigure::UNIT, ...$more,
        ]];

        self::assertSame([], RuleInputs::problemsWith($declared([])));
        self::assertContains('an_ownership_figure_is_a_percentage:share', RuleInputs::problemsWith($declared(['unit' => 'currency:USD'])));
        self::assertContains('an_ownership_figure_is_a_percentage:share', RuleInputs::problemsWith($declared(['type' => RuleInputs::INTEGER])));
    }

    #[Test]
    public function no_form_of_any_country_is_written_into_the_program(): void
    {
        $named = [];

        foreach (['app/Domain', 'app/Http', 'app/Jobs', 'app/Providers', 'config'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php' && preg_match('/[\'"][^\'"\n]*\bform[ _-]?(5472|1120|1065|1042|8804|8858)\b/i', (string) file_get_contents($file->getPathname()))) {
                    $named[] = $file->getFilename();
                }
            }
        }

        self::assertSame([], $named, 'A form is an approved rule\'s to name.');
    }

    #[Test]
    public function the_screen_says_all_of_this_to_a_reader_of_that_company_alone(): void
    {
        $this->rule();
        $this->classified($this->entityInTheUs(), UsClassification::FOREIGN_OWNED_DISREGARDED);
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::TAX_VIEW_REGISTRATIONS], [(int) $this->company->id]);
        $body = $this->ask($reader, 'GET', "entities/{$this->entity->id}/tax-registrations")->assertOk()->assertJsonPath('meta.asks_us_classification', true)->json('data');

        self::assertSame(UsClassification::FOREIGN_OWNED_DISREGARDED, $body['us_classification']['classification']);
        self::assertFalse($body['us_classification']['verified'], 'Recorded, and nobody has checked it.');
        self::assertSame(['SYN-1', 'year', 'unknown'], [$body['forms'][0]['form'], $body['forms'][0]['frequency'], $body['forms'][0]['applies']]);
        self::assertSame('nobody_has_recorded_who_owns_it', $body['forms'][0]['needs'][0]['reason']);
    }

    private function entityInTheUs(): LegalEntity
    {
        $this->entity->forceFill(['jurisdiction_id' => $this->us->id, 'country_code' => 'US', 'entity_form' => 'llc'])->saveQuietly();

        return $this->entity;
    }

    /** An invented rule: a company of one classification, held from abroad past an invented share. */
    private function rule(?Jurisdiction $where = null, bool $activate = true): LegalRuleVersion
    {
        return $this->approvedRule(
            $where ?? $this->us,
            RuleOutcome::FILING_REQUIREMENT,
            ['form' => 'SYN-1', 'frequency' => 'year'],
            key: 'fixture.syn_1',
            packCode: 'SYN.forms',
            topic: 'corporate_tax',
            expression: ['all' => [
                ['compare' => ['input' => 'classification', 'op' => '=', 'value' => UsClassification::FOREIGN_OWNED_DISREGARDED]],
                ['compare' => ['input' => 'share_abroad', 'op' => '>=', 'value' => '40']],
            ]],
            inputs: [
                'classification' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::TAX_CLASSIFICATION],
                'share_abroad' => [
                    'type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED,
                    'derived_key' => OwnershipFigure::HELD_ABROAD, 'unit' => OwnershipFigure::UNIT,
                ],
            ],
            activate: $activate,
        );
    }

    private function llc(): LegalEntity
    {
        return LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Synthetic LLC '.++$this->founded, 'entity_form' => 'llc',
            'country_code' => 'US', 'jurisdiction_id' => $this->us->id, 'status' => 'active',
        ]);
    }

    private function classified(LegalEntity $entity, string $as, string $from = '2026-01-01', string $country = 'US'): LegalEntityFact
    {
        return $this->recorded($entity, LegalFactKey::TAX_CLASSIFICATION, ['classification' => $as, 'jurisdiction_code' => $country, 'basis' => 'Synthetic election'], $from);
    }

    private function held(LegalEntity $entity, ?string $country, string $percentage, string $name = 'Synthetic Holder', ?string $class = null, string $from = '2026-01-01'): LegalEntityFact
    {
        return $this->recorded($entity, LegalFactKey::SHAREHOLDER, array_filter(
            ['name' => $name, 'percentage' => $percentage, 'country' => $country, 'share_class' => $class],
            static fn (?string $value): bool => $value !== null,
        ), $from);
    }

    /** @param  array<string, mixed>  $value */
    private function recorded(LegalEntity $entity, string $key, array $value, string $from = '2026-01-01'): LegalEntityFact
    {
        return LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'fact_key' => $key, 'value' => $value,
            'provenance' => LegalFactKey::OBSERVED, 'effective_from' => $from, 'recorded_at' => now(),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function forms(LegalEntity $entity): array
    {
        return app(LegalEntityContext::class)->runUnscoped(
            fn (): array => app(FormsAskedFor::class)->of($entity, CarbonImmutable::today())['forms'],
        );
    }

    /** @return list<string> */
    private function answers(LegalEntity $entity): array
    {
        return array_column($this->forms($entity), 'applies');
    }

    /** @return array<string, mixed>|null */
    private function classificationOf(LegalEntity $entity, string $on = '2026-12-22'): ?array
    {
        return app(LegalEntityContext::class)->runUnscoped(
            fn (): ?array => UsClassification::of($entity, CarbonImmutable::parse($on)),
        );
    }

    /** @return array{0: string|null, 1: string|null} */
    private function share(LegalEntity $entity, string $figure, string $on = '2026-12-22'): array
    {
        return app(LegalEntityContext::class)->runUnscoped(
            fn (): array => OwnershipFigure::of($entity, $figure, CarbonImmutable::parse($on)),
        );
    }
}
