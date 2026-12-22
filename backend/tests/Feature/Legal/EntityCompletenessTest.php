<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\FactField;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\Completeness;
use App\Domain\Legal\Profile\Gap;
use App\Domain\Legal\Profile\MinimumEvidence;
use App\Domain\Quality\Finding;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * What an entity's record lacks, named one by one, and never as a percentage.
 */
final class EntityCompletenessTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company);
        $this->clerk = $this->clerkOf($this->company);
    }

    #[Test]
    public function an_entity_nobody_has_described_is_unknown_and_never_in_order(): void
    {
        $blank = $this->let($this->clerk, $this->entityOf(null, ['name' => 'Example Blank', 'functional_currency' => null]));
        $answer = $this->actingAs($this->clerk)->getJson($this->entityUrl($blank, 'completeness'))->assertOk();

        $this->assertSame(Gap::UNKNOWN, $answer->json('data.record.state'));

        foreach ($answer->json('data.findings') as $finding) {
            $expected = $finding['about'] === 'country_code' ? Gap::HEALTHY : Gap::UNKNOWN;
            $this->assertSame($expected, $finding['state'], $finding['about']);
        }

        // One thing is on record, and what it is out of is said as a count.
        $this->assertSame(1, $answer->json('data.record.on_record'));
        $this->assertSame(count($answer->json('data.findings')) - 1, $answer->json('data.record.not_recorded'));
        $this->assertDoesNotMatchRegularExpression('/percent|per_cent|score|%/i', json_encode(array_keys($answer->json('data.record'))));
    }

    #[Test]
    public function every_kind_of_fact_is_asked_for_or_named_as_not_asked_for(): void
    {
        $declared = [...array_keys(MinimumEvidence::facts()), ...array_keys(MinimumEvidence::notAsked())];

        $this->assertEqualsCanonicalizing(LegalFactKey::all(), $declared);

        foreach (LegalFactKey::all() as $key) {
            $this->assertContains(MinimumEvidence::sectionOf($key), MinimumEvidence::SECTIONS, $key);
            $this->assertContains(MinimumEvidence::behind($key), [MinimumEvidence::PAPER, MinimumEvidence::SOURCE, MinimumEvidence::WORD], $key);
        }
    }

    #[Test]
    public function it_speaks_the_quality_centres_four_words_and_every_word_is_in_both_languages(): void
    {
        $this->assertEqualsCanonicalizing(Finding::STATES, Gap::STATES);

        $about = [...LegalFactKey::all(), ...array_keys(MinimumEvidence::IDENTITY_FIELDS), MinimumEvidence::PLACES, MinimumEvidence::TAX_REGISTRATIONS];
        $keys = [
            ...array_map(static fn (string $reason): string => 'gaps.'.$reason, Completeness::REASONS),
            ...array_map(static fn (string $name): string => 'asked.'.$name, $about),
            ...array_map(static fn (string $section): string => 'sections.'.$section, MinimumEvidence::SECTIONS),
        ];

        foreach (LegalFactKey::catalogue() as $kind => [, $required, $optional]) {
            foreach ([...$required, ...$optional] as $field) {
                $keys[] = 'fields.'.$field;
                array_push($keys, ...array_map(static fn (string $choice): string => 'choices.'.$choice, FactField::choicesFor($kind, $field)));
            }
        }

        foreach (array_unique($keys) as $key) {
            $english = __('legal_entities.'.$key, locale: 'en');
            $arabic = __('legal_entities.'.$key, locale: 'ar');

            $this->assertNotSame('legal_entities.'.$key, $english, $key.' has no English');
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $arabic, $key.' has no Arabic');
        }
    }

    #[Test]
    public function each_thing_that_falls_short_says_how(): void
    {
        $paper = $this->paperOf($this->entity)->id;
        $on = fn (string $key, array $value, array $more = []) => $this->factOn($this->entity, $key, $value, '2024-01-01', $more);

        $on(LegalFactKey::SHAREHOLDER, ['name' => 'First', 'percentage' => '60'], ['evidence_document_id' => $paper]);
        $on(LegalFactKey::LICENCE, ['label' => 'Trade licence', 'expires_on' => '2025-01-31'], ['evidence_document_id' => $paper]);
        $on(LegalFactKey::LICENCE, ['label' => 'Import permit'], ['evidence_document_id' => $paper]);
        $on(LegalFactKey::DIRECTOR, ['name' => 'Example Director']);
        $on(LegalFactKey::EMPLOYEE_COUNT, ['count' => 4]);
        $on(LegalFactKey::MARKET, ['country' => 'AE'], ['source_note' => 'The owner said so.']);
        $on(LegalFactKey::TAX_CLASSIFICATION, ['classification' => 'Example'], ['provenance' => LegalFactKey::AI_PROPOSED]);

        $found = $this->findings();

        $this->assertSame([[Gap::CONFIRMED, 'part_of_it_unknown']], $found['shareholder']);
        $this->assertSame([[Gap::CONFIRMED, 'expired'], [Gap::WARNING, 'no_expiry']], $found['licence']);
        $this->assertSame([[Gap::WARNING, 'no_paper']], $found['director']);
        $this->assertSame([[Gap::WARNING, 'no_source']], $found['employee_count']);
        $this->assertSame([[Gap::WARNING, 'not_checked']], $found['market']);
        $this->assertSame([[Gap::UNKNOWN, 'only_proposed']], $found['tax_classification']);
        // A connected company answers for the books by itself.
        $this->assertSame([[Gap::HEALTHY, 'on_record']], $found['accounting_source']);
        // Something recorded and short outranks something nobody has said, and both are counted.
        $this->assertSame(Gap::CONFIRMED, $this->record()['state']);
        $this->assertSame(2, $this->record()['falls_short']);
    }

    #[Test]
    public function writing_down_that_the_books_are_in_odoo_connects_no_company_there(): void
    {
        $alone = $this->let($this->clerk, $this->entityOf(null, ['name' => 'Example Alone']));
        $books = fn (): array => $this->findingsFor($this->clerk, $alone)['accounting_source'];

        $this->assertSame([[Gap::UNKNOWN, 'nothing_recorded']], $books());

        $this->factOn($alone, LegalFactKey::ACCOUNTING_SOURCE, ['label' => 'Example books', 'kind' => 'erp']);
        $this->assertSame([[Gap::WARNING, 'no_odoo_company']], $books());

        $this->factOn($alone, LegalFactKey::ACCOUNTING_SOURCE, ['label' => 'Example accountant', 'kind' => 'accountant']);
        $this->assertSame([[Gap::HEALTHY, 'on_record']], $books());
    }

    #[Test]
    public function what_is_recorded_with_what_it_needs_is_in_order(): void
    {
        $paper = $this->paperOf($this->entity)->id;
        $place = $this->placeOnTheMap('AE');
        $by = ['evidence_document_id' => $paper, 'provenance' => LegalFactKey::VERIFIED, 'source_note' => 'Example note', 'verified_by' => $this->clerk->id, 'verified_at' => now()];

        $this->factOn($this->entity, LegalFactKey::SHAREHOLDER, ['name' => 'Only Holder', 'percentage' => '100'], '2024-01-01', $by);
        $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Trade licence', 'expires_on' => '2030-01-31'], '2024-01-01', $by);
        $this->factOn($this->entity, LegalFactKey::MARKET, ['country' => 'AE'], '2024-01-01', $by);
        LegalEntityEstablishment::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'kind' => 'office', 'name' => 'Head office', 'country_code' => 'AE',
            'opened_on' => '2024-01-01', 'evidence_document_id' => $paper,
        ]);
        LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'kind' => 'vat', 'status' => 'active', 'number' => 'EX-100',
            'jurisdiction_id' => $place->id, 'effective_from' => '2024-01-01', 'evidence_document_id' => $paper,
        ]);

        foreach (['shareholder', 'licence', 'market', 'establishment', 'tax_registration'] as $about) {
            $this->assertSame([[Gap::HEALTHY, 'on_record']], $this->findings()[$about], $about);
        }
    }

    #[Test]
    public function a_registration_marked_as_running_with_no_number_is_a_gap_and_none_at_all_is_a_question(): void
    {
        $this->assertSame([[Gap::UNKNOWN, 'nothing_recorded']], $this->findings()['tax_registration']);

        LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'kind' => 'vat', 'status' => 'active', 'number' => null,
        ]);

        $this->assertSame([Gap::CONFIRMED, 'no_number'], $this->findings()['tax_registration'][0]);
        $this->assertContains([Gap::WARNING, 'no_start'], $this->findings()['tax_registration']);
    }

    #[Test]
    public function an_activity_whose_code_no_licence_carries_is_a_mismatch_and_other_words_are_only_a_question(): void
    {
        $done = fn (array $value) => $this->factOn($this->entity, LegalFactKey::ACTUAL_ACTIVITY, $value);
        $licensed = fn (array $value) => $this->factOn($this->entity, LegalFactKey::LICENSED_ACTIVITY, $value);

        $licensed(['label' => 'General trading', 'code' => '46', 'classification' => 'EXAMPLE-1']);
        $matched = $done(['label' => 'Buying and selling', 'code' => '46', 'classification' => 'EXAMPLE-1']);
        $this->assertNotContains([Gap::CONFIRMED, 'not_licensed'], $this->findings()['actual_activity']);

        $done(['label' => 'Pharmacy', 'code' => '47', 'classification' => 'EXAMPLE-1']);
        // The same number on another list is another activity, and nobody can say whether it is allowed.
        $done(['label' => 'Tailoring', 'code' => '46', 'classification' => 'EXAMPLE-2']);

        $this->assertContains([Gap::CONFIRMED, 'not_licensed'], $this->findings()['actual_activity']);
        $this->assertContains([Gap::WARNING, 'not_matched'], $this->findings()['actual_activity']);

        $compared = collect($this->getJson($this->entityUrl($this->entity, 'twin'))->json('data.sections'))->firstWhere('key', 'activities')['compared'];
        $this->assertSame(
            ['licensed', 'not_licensed', 'not_matched'],
            collect($compared['actual'])->sortBy('fact_id')->pluck('standing')->values()->all(),
        );
        $this->assertSame((int) $matched->id, collect($compared['actual'])->firstWhere('standing', 'licensed')['fact_id']);
    }

    #[Test]
    public function an_activity_nobody_licensed_is_not_called_unlicensed_where_no_licence_is_on_record(): void
    {
        $this->factOn($this->entity, LegalFactKey::ACTUAL_ACTIVITY, ['label' => 'Pharmacy', 'code' => '47', 'classification' => 'EXAMPLE-1']);

        $this->assertNotContains([Gap::CONFIRMED, 'not_licensed'], $this->findings()['actual_activity']);
        $this->assertSame([[Gap::UNKNOWN, 'nothing_recorded']], $this->findings()['licensed_activity']);
    }

    #[Test]
    public function how_much_of_the_company_is_unaccounted_for_is_not_told_to_a_reader_without_the_names(): void
    {
        $paper = $this->paperOf($this->entity)->id;
        $this->factOn($this->entity, LegalFactKey::SHAREHOLDER, ['name' => 'First', 'percentage' => '60'], '2024-01-01', ['evidence_document_id' => $paper]);
        $reader = $this->readerOf($this->company);

        $short = $this->findingsFor($reader)['shareholder'];
        $this->factOn($this->entity, LegalFactKey::SHAREHOLDER, ['name' => 'Second', 'percentage' => '40'], '2024-01-01', ['evidence_document_id' => $paper]);

        // The same answer whether the holdings come to the whole or not.
        $this->assertSame([[Gap::UNKNOWN, 'not_yours_to_see']], $short);
        $this->assertSame($short, $this->findingsFor($reader)['shareholder']);
        $this->assertSame([[Gap::HEALTHY, 'on_record']], $this->findingsFor($this->clerk)['shareholder']);

        // Somebody recorded it, so to this reader it is withheld and not a thing nobody recorded.
        $this->assertSame([1, 0], [$this->record($reader)['withheld'], $this->record()['withheld']]);
        $this->assertSame($this->record()['not_recorded'], $this->record($reader)['not_recorded']);
    }

    #[Test]
    public function a_company_nobody_has_formed_is_not_asked_for_what_only_an_authority_can_give(): void
    {
        $planned = $this->let($this->clerk, $this->entityOf(null, ['name' => 'Example Plan', 'kind' => 'planned', 'status' => 'draft']));

        $asked = array_keys($this->findingsFor($this->clerk, $planned));

        $this->assertContains('entity_form', $asked);
        $this->assertContains('shareholder', $asked);

        foreach (['registration_number', 'formation_date', 'tax_registration', 'licence', 'bank_account', 'establishment'] as $given) {
            $this->assertNotContains($given, $asked, $given);
        }
    }

    #[Test]
    public function a_past_day_is_measured_against_that_day(): void
    {
        $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Trade licence', 'expires_on' => '2025-01-31'], '2024-01-01', ['evidence_document_id' => $this->paperOf($this->entity)->id]);

        $this->assertSame([[Gap::HEALTHY, 'on_record']], $this->findingsFor($this->clerk, null, 'as_of=2025-01-31')['licence']);
        $this->assertSame([[Gap::CONFIRMED, 'expired']], $this->findingsFor($this->clerk, null, 'as_of=2025-02-01')['licence']);
        $this->assertSame([[Gap::UNKNOWN, 'nothing_recorded']], $this->findingsFor($this->clerk, null, 'as_of=2023-06-01')['licence']);
    }

    #[Test]
    public function an_entity_out_of_reach_is_not_found(): void
    {
        $theirs = $this->entityOf(null, ['name' => 'Example Stranger']);

        foreach (['completeness', 'twin', 'calendar', 'footprint'] as $page) {
            $this->actingAs($this->clerk)->getJson($this->entityUrl($theirs, $page))->assertNotFound();
        }
    }

    /** @return array<string, list<array{0: string, 1: string}>> what was asked for => [state, reason] */
    private function findings(): array
    {
        return $this->findingsFor($this->clerk);
    }

    /** @return array<string, list<array{0: string, 1: string}>> */
    private function findingsFor(User $reader, ?LegalEntity $entity = null, string $query = ''): array
    {
        return collect($this->actingAs($reader)->getJson($this->entityUrl($entity ?? $this->entity, 'completeness', $query))->assertOk()->json('data.findings'))
            ->groupBy('about')
            ->map(static fn ($rows): array => $rows->map(static fn (array $row): array => [$row['state'], $row['because']])->all())
            ->all();
    }

    /** @return array<string, mixed> */
    private function record(?User $reader = null): array
    {
        return $this->actingAs($reader ?? $this->clerk)->getJson($this->entityUrl($this->entity, 'completeness'))->json('data.record');
    }
}
