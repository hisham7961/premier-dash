<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Expansion\PlaceForms;
use App\Domain\Legal\Packs\FormsOfCompany;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\TestCase;

/**
 * An invented place with two authorities and three forms of company, each with another limit on
 * ownership from abroad, read back the way a client reads them.
 */
final class FormsOfCompanyTest extends TestCase
{
    use AsksAScenario, RefreshDatabase;

    private Jurisdiction $place;

    /** @var list<int> */
    private array $companyIds;

    /** @var array<string, LegalRuleVersion> */
    private array $forms;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->companyIds = [(int) $first->id];
        $this->place = $this->place('QX', 'Fixture Land');

        $form = static fn (string $code, array $more): array => [RuleOutcome::ENTITY_FORM, [
            'form' => $code, 'called' => 'Form '.$code, 'called_ar' => 'شكل '.$code, ...$more,
        ]];

        $this->forms = $this->pack($this->place, 'company_formation', [
            'form.open' => $form('open_company', ['most_held_from_abroad' => '100', 'least_owners' => 1]),
            'form.shared' => $form('shared_company', ['most_held_from_abroad' => '49', 'needs_a_local_partner' => true, 'least_capital' => '20000', 'unit' => 'currency:AED']),
            'form.silent' => $form('silent_company', ['needs_a_resident_manager' => true]),
        ]);
    }

    #[Test]
    public function two_authorities_and_three_forms_are_read_back_with_what_each_rests_on(): void
    {
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS], $this->companyIds);
        $text = $this->acceptedSourceText();
        $address = '/api/v1/legal/jurisdictions/'.$this->place->id;

        foreach ([['REG', 'registrar', ['legal_source_version_id' => $text->id, 'source_locator' => 'Article 3']], ['TAX', 'tax', []]] as [$code, $kind, $more]) {
            $this->actingAs($reader)->postJson($address.'/authorities', ['code' => $code, 'kind' => $kind, 'name' => 'Authority '.$code, 'name_ar' => 'جهة '.$code, ...$more])->assertCreated();
        }

        $authorities = array_column($this->getJson($address)->assertOk()->json('data.authorities'), null, 'code');
        self::assertSame([LegalAuthority::NAMED_IN_AN_ACCEPTED_TEXT, 'Article 3', (int) $text->id], [
            $authorities['REG']['standing']['code'], $authorities['REG']['source_locator'], $authorities['REG']['text']['source_version_id'],
        ]);
        self::assertSame([LegalAuthority::NO_TEXT_NAMED, null], [$authorities['TAX']['standing']['code'], $authorities['TAX']['text']]);

        $forms = array_column($this->getJson($address.'/forms-of-company?on=2026-06-15')->assertOk()->json('data.forms'), null, 'code');
        self::assertSame(['open_company' => '100', 'shared_company' => '49', 'silent_company' => null], array_map(
            static fn (array $form): ?string => $form['says']['most_held_from_abroad'] ?? null,
            collect($forms)->sortKeys()->all(),
        ));

        foreach ($forms as $form) {
            self::assertSame('active', $form['standing']['code']);
            self::assertNotSame([], $form['sources'], 'every form rests on a text');
        }

        // Left out is said to be left out, and is not a form without a limit.
        self::assertContains('most_held_from_abroad', array_column($forms['silent_company']['not_said'], 'field'));
        self::assertNotContains('most_held_from_abroad', array_column($forms['silent_company']['limits'], 'field'));

        // The version of the pack that carries them says the same.
        $version = $this->forms['form.open']->packVersion;
        $carried = $this->getJson("/api/v1/legal/packs/{$version->country_pack_id}/versions/{$version->id}")->assertOk()->json('data.forms_of_company');
        self::assertSame(['open_company', 'shared_company', 'silent_company'], array_column($carried, 'code'));
        self::assertSame([1, 1, 1], array_column($carried, 'cites'));

        // The day before any of it is in force there is nothing to read, and no form is made up.
        self::assertSame([], $this->getJson($address.'/forms-of-company?on=2025-12-31')->assertOk()->json('data.forms'));
    }

    #[Test]
    public function an_authority_does_not_rest_on_a_text_nobody_accepted(): void
    {
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS], $this->companyIds);
        $draft = LegalSourceVersion::query()->create([
            'legal_source_id' => $this->acceptedSourceText()->legal_source_id, 'version_label' => 'draft', 'status' => LegalSourceVersion::DRAFT,
            'original_text' => 'Not read yet', 'original_language' => 'en', 'content_digest' => hash('sha256', 'draft'), 'normalised_digest' => hash('sha256', 'draft'),
            'recorded_by' => $reader->id, 'recorded_at' => now(),
        ]);
        $body = ['code' => 'REG', 'kind' => 'registrar', 'name' => 'Registrar', 'name_ar' => 'السجل'];

        $this->actingAs($reader)->postJson("/api/v1/legal/jurisdictions/{$this->place->id}/authorities", [...$body, 'legal_source_version_id' => $draft->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['the_text_is_not_accepted:legal_source_version_id']);
        $this->postJson("/api/v1/legal/jurisdictions/{$this->place->id}/authorities", [...$body, 'source_locator' => 'Article 9'])
            ->assertUnprocessable()->assertJsonPath('problems', ['a_place_in_a_text_names_the_text:source_locator']);
    }

    #[Test]
    public function a_study_is_told_what_each_form_would_let_it_hold(): void
    {
        $this->place->forceFill(['coverage_status' => 'active'])->save();
        $other = $this->place('QY', 'Other Fixture');
        $study = fn (array $owners, string $share): int => (int) $this->actingAs($this->planner($this->companyIds))->postJson('/api/v1/legal/expansion-studies', [
            'title' => 'A place to be', 'title_ar' => 'مكان', 'reporting_currency' => 'AED', 'jurisdiction_ids' => [$this->place->id, $other->id],
            'profile' => ['activities' => ['trade'], 'owner_nationalities' => $owners, 'intended_ownership_percent' => $share],
        ])->assertCreated()->json('data.id');

        $answers = function (int $study): array {
            $rows = array_column($this->getJson("/api/v1/legal/expansion-studies/{$study}/comparison?as_of=2026-06-15")->assertOk()->json('data.dimensions'), null, 'dimension');
            $cell = $rows['foreign_ownership']['cells'][(string) $this->place->id];
            // Nobody looked the place up. The rules speak for its forms all the same.
            self::assertNull($cell['outcome']);

            return array_map(static fn (array $form): string => $form['answer']['code'], array_column($cell['by_form']['forms'], null, 'code'));
        };

        self::assertEquals(
            ['open_company' => FormsOfCompany::FITS, 'shared_company' => FormsOfCompany::ABOVE_THE_LIMIT, 'silent_company' => FormsOfCompany::NOT_SAID],
            $answers($study(['IN'], '60')),
        );
        self::assertSame([PlaceForms::NOT_FROM_ABROAD], array_values(array_unique($answers($study(['QX'], '60')))));
        self::assertSame([PlaceForms::OWNERS_ARE_MIXED], array_values(array_unique($answers($study(['QX', 'IN'], '60')))));
    }

    #[Test]
    public function a_company_reads_what_its_own_form_asks_and_a_form_no_rule_names_asks_nothing_known(): void
    {
        $entity = $this->entityIn('Fixture Company', $this->place, $this->companyIds[0], 'AED');
        $reader = $this->planner($this->companyIds);
        $asked = function (?string $form) use ($entity, $reader): array {
            $entity->forceFill(['entity_form' => $form])->save();

            return $this->actingAs($reader)->getJson("/api/v1/legal/entities/{$entity->id}/form-of-company?entities=all&as_of=2026-06-15")->assertOk()->json('data');
        };

        // By its code or by its name, however it was typed.
        self::assertSame(['shared_company'], array_column($asked(' Shared_Company ')['asks'], 'code'));
        self::assertSame(['shared_company'], array_column($asked('شكل shared_company')['asks'], 'code'));

        $unknown = $asked('something else');
        self::assertSame([], $unknown['asks']);
        self::assertSame(['open_company', 'shared_company', 'silent_company'], collect($unknown['offered'])->pluck('code')->sort()->values()->all());
        self::assertSame([], $asked(null)['asks']);
    }

    /** Rules that ask every company something are in force there too, and none of those names a kind. */
    #[Test]
    public function the_tower_calls_a_kind_of_company_covered_only_where_a_rule_names_it(): void
    {
        $entity = $this->entityIn('Fixture Company', $this->place, $this->companyIds[0], 'AED');
        $this->pack($this->place, 'value_added_tax', ['rate.standard' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent']]]);
        $reader = $this->userWithEverything($this->companyIds);
        $kinds = function (?string $form) use ($entity, $reader): array {
            $entity->forceFill(['entity_form' => $form])->save();

            return $this->actingAs($reader)->getJson('/api/v1/legal/control-tower')->assertOk()->json('data.coverage_by_kind.company_kinds');
        };

        self::assertSame(['covered' => 1, 'uncovered' => 0, 'unknown' => 0, 'missing' => []], $kinds('Form shared_company'));

        $unnamed = $kinds('A form nobody described');
        self::assertSame([0, 1, 'uncovered', 'A form nobody described'], [$unnamed['covered'], $unnamed['uncovered'], $unnamed['missing'][0]['state'], $unnamed['missing'][0]['form']]);
        self::assertSame([0, 0, 1], array_values(array_slice($kinds(null), 0, 3)));
    }
}
