<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Profile\MinimumEvidence;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalOnboarding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * Entering a company over several sittings, and giving the companies already here a record each.
 */
final class OnboardingTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->clerk = $this->clerkOf($this->company);
    }

    #[Test]
    public function a_company_on_odoo_is_claimed_and_waits_for_somebody_else(): void
    {
        $offered = $this->actingAs($this->clerk)->getJson('/api/v1/legal/onboarding')->assertOk();
        // Only the companies this person reaches, and only those with no record.
        $this->assertSame([(int) $this->company->id], array_column($offered->json('data.companies'), 'id'));
        $this->assertSame(['in_odoo', 'without_odoo', 'planned'], array_column($offered->json('meta.ways'), 'key'));

        $this->begin(['way_in' => 'in_odoo', 'name' => 'Example Trading', 'country_code' => 'AE'])->assertUnprocessable()->assertJsonPath('problems', ['missing:company_id']);
        // Another reader's company is not there, and the company this would have made is not either.
        $this->begin(['way_in' => 'in_odoo', 'name' => 'Example Trading', 'country_code' => 'AE', 'company_id' => $this->other->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['unknown:company_id']);
        $this->assertSame(0, LegalEntity::query()->withoutGlobalScopes()->count());

        $begun = $this->begin(['way_in' => 'in_odoo', 'name' => 'Example Trading', 'country_code' => 'AE', 'company_id' => $this->company->id, 'status' => 'dissolved'])->assertCreated()->json('data');
        $this->assertSame(['registered', 'active'], [$begun['entity']['kind'], $begun['entity']['status']]);

        $link = LegalEntityCompany::query()->withoutGlobalScopes()->sole();
        $this->assertSame([LegalEntityCompany::PROPOSED, (int) $this->company->id, null], [$link->link_state, (int) $link->company_id, $link->verified_at]);
        $this->assertSame([], $this->actingAs($this->clerk)->getJson('/api/v1/legal/onboarding')->json('data.companies'));
        $this->begin(['way_in' => 'in_odoo', 'name' => 'Example Again', 'country_code' => 'AE', 'company_id' => $this->company->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['company_belongs_to_another_legal_entity:company_id']);
    }

    /** The page is often narrowed to one company, and the others have a record all the same. */
    #[Test]
    public function a_company_somebody_has_a_record_for_is_not_offered_again_whatever_is_on_show(): void
    {
        $this->begin(['way_in' => 'in_odoo', 'name' => 'Example Trading', 'country_code' => 'AE', 'company_id' => $this->company->id])->assertCreated();

        $offered = fn (string $shown): array => array_column(
            $this->actingAs($this->ownerUser())->getJson('/api/v1/legal/onboarding'.$shown)->assertOk()->json('data.companies'), 'id',
        );

        $this->assertSame([(int) $this->other->id], $offered(''));

        $this->entityOf($this->other);
        $this->assertSame([[], []], [$offered(''), $offered("?companies[]={$this->other->id}")]);
    }

    #[Test]
    public function a_company_that_is_not_on_odoo_gets_no_odoo_company(): void
    {
        $companies = DB::table('companies')->count();
        $this->begin(['way_in' => 'without_odoo', 'name' => 'Example Consulting', 'country_code' => 'AE', 'company_id' => $this->company->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['not_on_odoo:company_id']);

        $alone = $this->begin(['way_in' => 'without_odoo', 'name' => 'Example Consulting', 'country_code' => 'AE'])->assertCreated()->json('data.entity');
        $planned = $this->begin(['way_in' => 'planned', 'name' => 'Example Newco', 'country_code' => 'SA'])->assertCreated()->json('data.entity');

        $this->assertSame([['registered', 'active'], ['planned', 'draft']], [[$alone['kind'], $alone['status']], [$planned['kind'], $planned['status']]]);
        $this->assertSame([$companies, 0], [DB::table('companies')->count(), LegalEntityCompany::query()->withoutGlobalScopes()->count()]);

        // Whoever entered it reaches it, and nobody else does by being asked.
        $this->actingAs($this->clerk)->getJson('/api/v1/legal/entities/'.$alone['id'].'/onboarding?entities=all')->assertOk();
        $this->actingAs($this->clerkOf($this->other))->getJson('/api/v1/legal/entities/'.$alone['id'].'/onboarding?entities=all')->assertNotFound();
        $this->begin(['way_in' => 'a_fourth', 'name' => 'X', 'country_code' => 'AE'])->assertUnprocessable()->assertJsonPath('problems', ['unknown:way_in']);
        // Each thing missing is named by its field, so a form can say it beside the field.
        $refused = $this->begin(['way_in' => 'planned'])->assertUnprocessable()->json('reasons');
        $this->assertSame(['missing:name', 'missing:country_code'], array_column($refused, 'key'));
        $this->assertSame(['This is needed.', 'هذا الحقل مطلوب.'], [$refused[0]['text'], $refused[0]['text_ar']]);
    }

    #[Test]
    public function it_is_taken_up_where_it_was_left_and_a_part_called_finished_still_says_what_it_lacks(): void
    {
        $id = $this->begin(['way_in' => 'without_odoo', 'name' => 'Example Consulting', 'country_code' => 'AE'])->json('data.entity.id');
        $url = '/api/v1/legal/entities/'.$id.'/onboarding?entities=all';
        [$first, $second, $third] = MinimumEvidence::SECTIONS;

        $said = $this->actingAs($this->clerk)->patchJson($url, ['step' => $first, 'state' => 'done'])->assertOk()->json('data');
        $this->assertSame([$second, 1, count(MinimumEvidence::SECTIONS)], [$said['next']['key'], $said['gone_through'], $said['parts']]);
        $this->assertSame('done', $said['steps'][0]['state']);
        $this->assertNotSame([], $said['steps'][0]['lacks'], 'the record is still missing its registration');
        $this->assertContains('nothing_recorded', array_column($said['steps'][0]['lacks'], 'because'));

        $this->actingAs($this->clerk)->patchJson($url, ['step' => $second, 'state' => 'later'])->assertUnprocessable()->assertJsonPath('problems', ['say_why:note']);
        $this->actingAs($this->clerk)->patchJson($url, ['step' => $second, 'state' => 'later', 'note' => 'Waiting for the share register'])->assertOk();
        $this->actingAs($this->clerk)->patchJson($url, ['step' => 'astrology', 'state' => 'done'])->assertUnprocessable()->assertJsonPath('problems', ['unknown:step']);

        // Somebody else opens it another day, and starts at the first part nobody went through.
        $colleague = $this->clerkOf(LegalEntity::query()->withoutGlobalScopes()->findOrFail($id));
        $listed = $this->actingAs($colleague)->getJson('/api/v1/legal/onboarding?entities=all')->assertOk()->json('data.unfinished');
        $this->assertSame([[$id, $third, 2]], array_map(static fn (array $row): array => [$row['entity']['id'], $row['next']['key'], $row['gone_through']], $listed));

        $finish = '/api/v1/legal/entities/'.$id.'/onboarding/finish?entities=all';
        $this->actingAs($colleague)->postJson($finish)->assertUnprocessable()->assertJsonPath('problems', ['a_part_was_not_gone_through:step']);

        foreach (array_slice(MinimumEvidence::SECTIONS, 2) as $step) {
            $this->actingAs($colleague)->patchJson($url, ['step' => $step, 'state' => 'done'])->assertOk();
        }

        // What was put off is what comes next once everything else has been gone through.
        $this->assertSame($second, $this->actingAs($colleague)->getJson($url)->json('data.next.key'));
        $this->assertNotNull($this->actingAs($colleague)->postJson($finish)->assertOk()->json('data.finished_at'));
        $this->assertSame([], $this->actingAs($colleague)->getJson('/api/v1/legal/onboarding?entities=all')->json('data.unfinished'));
        // Changing what was said opens it again.
        $this->actingAs($colleague)->patchJson($url, ['step' => $second, 'state' => 'open'])->assertOk()->assertJsonPath('data.finished_at', null);
    }

    #[Test]
    public function a_reader_reads_it_and_writes_nothing(): void
    {
        $id = $this->begin(['way_in' => 'without_odoo', 'name' => 'Example Consulting', 'country_code' => 'AE'])->json('data.entity.id');
        $reader = $this->readerOf(LegalEntity::query()->withoutGlobalScopes()->findOrFail($id));

        $url = '/api/v1/legal/entities/'.$id.'/onboarding?entities=all';

        foreach (['identity' => 'The registrar is closed', 'ownership' => 'Waiting for Example Partner'] as $step => $note) {
            $this->actingAs($this->clerk)->patchJson($url, ['step' => $step, 'state' => 'later', 'note' => $note])->assertOk();
        }

        // A note beside the owners may name one of them, and says that it is withheld.
        $read = array_column($this->actingAs($reader)->getJson($url)->assertOk()->json('data.steps'), null, 'key');
        $this->assertSame(['The registrar is closed', false], [$read['identity']['note'], $read['identity']['note_masked']]);
        $this->assertSame([null, true], [$read['ownership']['note'], $read['ownership']['note_masked']]);
        $this->actingAs($reader)->patchJson('/api/v1/legal/entities/'.$id.'/onboarding?entities=all', ['step' => 'identity', 'state' => 'done'])->assertForbidden();
        $this->actingAs($reader)->postJson('/api/v1/legal/onboarding', ['way_in' => 'planned', 'name' => 'X', 'country_code' => 'AE'])->assertForbidden();
    }

    #[Test]
    public function the_companies_already_here_get_a_record_each_and_nothing_about_them_moves(): void
    {
        Http::fake();
        $owner = $this->ownerUser();
        $this->company->forceFill(['country_code' => 'AE', 'legal_name' => 'Example Trading LLC', 'vat' => 'EX-100'])->save();
        $this->other->forceFill(['country_code' => 'SA', 'vat' => null])->save();
        $before = $this->whatStaysAsItIs();

        // Without being told to, it writes nothing.
        $this->artisan('premier:bring-in-companies')->expectsOutputToContain('Nothing was written')->assertSuccessful();
        $this->assertSame(0, LegalEntity::query()->withoutGlobalScopes()->count());

        $this->artisan('premier:bring-in-companies', ['--write' => true])->assertSuccessful();
        $made = LegalEntity::query()->withoutGlobalScopes()->orderBy('id')->get();
        $this->assertContains('Example Trading LLC', $made->pluck('name')->all());

        foreach ($made as $entity) {
            // Its name, its country and its currency. Not where it is registered and none of its numbers.
            $this->assertSame([null, null, null, null], [$entity->jurisdiction_id, $entity->registration_number, $entity->tax_identification_number, $entity->entity_form]);
        }

        $this->assertSame([LegalEntityCompany::PROPOSED], LegalEntityCompany::query()->withoutGlobalScopes()->distinct()->pluck('link_state')->all());
        $this->assertSame($before, $this->whatStaysAsItIs(), 'who may see a company, which are chosen and what Odoo said are as they were');
        Http::assertNothingSent();

        // Doing it twice does it once.
        $this->artisan('premier:bring-in-companies', ['--write' => true])->expectsOutputToContain('Records made: 0.')->assertSuccessful();
        $this->assertCount($made->count(), LegalEntity::query()->withoutGlobalScopes()->get());

        // One that somebody has worked on is theirs. The rest go, and everything is as it was.
        $worked = $made->firstWhere('name', 'Example Trading LLC');
        $this->actingAs($owner)->patchJson('/api/v1/legal/entities/'.$worked->id.'/onboarding?entities=all', ['step' => 'identity', 'state' => 'done'])->assertOk();
        $this->artisan('premier:bring-in-companies', ['--undo' => true])->expectsOutputToContain('Example Trading LLC: kept')->assertSuccessful();
        $this->assertSame(['Example Trading LLC'], LegalEntity::query()->withoutGlobalScopes()->pluck('name')->all());
        $this->assertSame($before, $this->whatStaysAsItIs());

        // Letting a colleague into one is work on it too: undoing it would shut them out unasked.
        LegalOnboarding::query()->withoutGlobalScopes()->update(['steps' => '{}']);
        $this->let($this->clerk, $worked);
        $this->artisan('premier:bring-in-companies', ['--undo' => true])->expectsOutputToContain('Example Trading LLC: kept')->assertSuccessful();
        DB::table('user_legal_entity_access')->where('user_id', $this->clerk->id)->delete();
        $this->artisan('premier:bring-in-companies', ['--undo' => true])->assertSuccessful();
        $this->assertSame([0, 0, 0], [
            LegalEntity::query()->withoutGlobalScopes()->count(), LegalEntityCompany::query()->withoutGlobalScopes()->count(), LegalOnboarding::query()->withoutGlobalScopes()->count(),
        ]);
    }

    #[Test]
    public function two_companies_with_one_number_and_one_with_no_country_are_left_for_a_person(): void
    {
        $this->ownerUser();
        Company::query()->update(['country_code' => 'AE', 'vat' => null]);
        $this->company->forceFill(['vat' => 'EX 100-1'])->save();
        $this->other->forceFill(['vat' => 'ex1001'])->save();
        $this->artisan('premier:bring-in-companies', ['--write' => true])
            ->expectsOutputToContain('it has the same tax number as another')->assertSuccessful();
        $taken = LegalEntityCompany::query()->withoutGlobalScopes()->pluck('company_id')->map(intval(...))->all();
        $this->assertNotContains((int) $this->company->id, $taken);
        $this->assertNotContains((int) $this->other->id, $taken);

        $this->company->forceFill(['vat' => null, 'country_code' => null])->save();
        $this->artisan('premier:bring-in-companies')->expectsOutputToContain('Odoo does not say which country it is in')->assertSuccessful();

        // A link somebody ended is not made again behind their back.
        $this->company->forceFill(['country_code' => 'AE'])->save();
        $entity = $this->entityOf($this->company);
        LegalEntityCompany::query()->withoutGlobalScopes()->where('legal_entity_id', $entity->id)->update(['link_state' => LegalEntityCompany::UNLINKED, 'unlinked_at' => now(), 'reason' => 'Not this one']);
        $this->artisan('premier:bring-in-companies')->expectsOutputToContain('somebody ended its link before')->assertSuccessful();
        $this->artisan('premier:bring-in-companies', ['--by' => 'nobody@example.test'])->assertFailed();
    }

    /** @param  array<string, mixed>  $body */
    private function begin(array $body): TestResponse
    {
        return $this->actingAs($this->clerk)->postJson('/api/v1/legal/onboarding', $body);
    }

    private function ownerUser(): User
    {
        return User::factory()->create(['is_owner' => true, 'is_active' => true])->refresh();
    }

    /** @return array<string, string> */
    private function whatStaysAsItIs(): array
    {
        $rows = [];

        foreach (['companies', 'user_company_access', 'user_preferences', 'odoo_connections'] as $table) {
            $rows[$table] = (string) json_encode(DB::table($table)->get()->map(static fn (object $row): string => (string) json_encode($row))->sort()->values());
        }

        return $rows;
    }
}
