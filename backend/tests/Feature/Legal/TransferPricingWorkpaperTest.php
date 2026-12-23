<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Models\Approval;
use App\Models\Company;
use App\Models\LegalEntityCompany;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsAgreements;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * Why a price between two related parties is one a stranger would have paid: written by a person,
 * tied to approved rules, approved by a person, and never a change to any figure.
 */
final class TransferPricingWorkpaperTest extends TestCase
{
    use HoldsAgreements;
    use RefreshDatabase;

    private const ARGUMENT = [
        'method' => 'cost_plus', 'method_reason' => 'The other side adds nothing of its own.', 'tested_party' => 'theirs',
        'benchmark_source' => 'An invented study of invented companies.', 'range_unit' => 'percent', 'range_low' => '4', 'range_high' => '8.5',
        'tested_result' => '6', 'conclusion' => 'The margin is inside the range.',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithAgreements();
    }

    #[Test]
    public function a_transfer_pricing_workpaper_changes_no_figure_in_the_books(): void
    {
        $this->askingRule();
        $this->sale('1000');
        $before = $this->books();

        $paper = $this->draft();
        $this->approve($paper);
        $this->ask($this->both, 'GET', $this->papers((string) $paper))->assertOk();

        self::assertSame($before, $this->books());
    }

    #[Test]
    public function an_approved_workpaper_names_its_rule_versions(): void
    {
        $rule = $this->askingRule();
        $silent = $this->treatmentRule($this->here, CrossBorderVocabulary::TRANSFER_PRICING, 'documentation_required', [
            // It asks about somebody else, so it is not one this paper answers.
            'expression' => ['not' => ['always' => true]],
        ], 'A file');
        $this->sale('1000');
        $paper = $this->draft();
        $seen = $this->approve($paper);

        self::assertSame('approved', $seen['state']);
        self::assertSame([$rule], $seen['rule_version_ids']);
        self::assertNotContains($silent, $seen['rule_version_ids']);
        self::assertSame(['documentation_required', 'A master file'], [$seen['rules'][0]['says'], $seen['rules'][0]['names']]);
        self::assertSame([$rule], json_decode((string) DB::table('transfer_pricing_workpapers')->value('rule_version_ids'), true));

        // The payload that was approved names them too, so the decision and the paper cannot part.
        $approval = DB::table('approvals')->where('id', $seen['approval_id'])->first();
        self::assertSame([$rule], json_decode((string) $approval->payload, true)['rule_version_ids']);
        self::assertNotNull($approval->consumed_at);
    }

    #[Test]
    public function an_approved_workpaper_is_replaced_by_a_new_version_and_never_rewritten(): void
    {
        $this->askingRule();
        $this->sale('1000');
        $first = $this->draft();
        $this->approve($first);

        $this->ask($this->both, 'PATCH', $this->papers((string) $first), ['conclusion' => 'Something else.'])
            ->assertStatus(422)->assertJsonPath('problems', ['it_is_no_longer_a_draft']);
        $this->assertRefusedByTheDatabase(static fn () => DB::table('transfer_pricing_workpapers')->where('id', $first)->update(['conclusion' => 'Something else.']));

        // The next one begins from the argument of the last, and reads the books again.
        $this->sale('250', '2026-11-20');
        $second = $this->ask($this->both, 'POST', $this->papers(), $this->period())->assertCreated()->json('data');
        self::assertSame([2, 'draft', 'The margin is inside the range.', 2], [$second['version'], $second['state'], $second['conclusion'], count($second['transactions'])]);
        self::assertSame('approved', DB::table('transfer_pricing_workpapers')->where('id', $first)->value('state'), 'it stands until the new one is approved');

        // And there is one draft at a time.
        $this->ask($this->both, 'POST', $this->papers(), $this->period())->assertStatus(422)->assertJsonPath('problems', ['there_is_already_a_draft_of_it']);

        $approved = $this->approve($second['id']);
        self::assertSame([['approved', 2], ['superseded', 1]], array_map(static fn (array $one): array => [$one['state'], $one['version']], $approved['versions']));
        self::assertSame('The margin is inside the range.', $this->ask($this->both, 'GET', $this->papers((string) $first))->json('data.conclusion'));
    }

    #[Test]
    public function what_is_not_finished_is_not_put_to_anybody(): void
    {
        $empty = $this->ask($this->both, 'POST', $this->papers(), $this->period())->assertCreated()->json('data');
        self::assertSame('draft', $empty['state']);

        $answer = $this->ask($this->both, 'POST', $this->papers("{$empty['id']}/approval-request"))->assertStatus(422);
        self::assertSame([
            'say_which_method_and_why', 'it_rests_on_no_benchmark', 'it_has_no_conclusion', 'it_cites_no_approved_rule', 'there_is_nothing_in_it_to_price',
        ], $answer->json('problems'));

        self::assertSame($answer->json('problems'), array_column($answer->json('details'), 'code'), 'a reason has no sentence');
        foreach ($answer->json('details') as $reason) {
            self::assertNotSame($reason['code'], $reason['en']);
            self::assertNotSame($reason['en'], $reason['ar']);
        }

        // A range with one end, and a comparison kept in somebody else's file.
        $this->ask($this->both, 'PATCH', $this->papers((string) $empty['id']), ['range_low' => '9', 'range_high' => '4', 'range_unit' => 'percent'])
            ->assertStatus(422)->assertJsonPath('problems', ['a_range_has_two_ends_and_a_unit']);
        $this->ask($this->both, 'PATCH', $this->papers((string) $empty['id']), ['benchmark_document_id' => $this->paperOf($this->sister)])
            ->assertStatus(422)->assertJsonPath('problems', ['the_document_is_not_in_this_entity_s_file']);
    }

    #[Test]
    public function a_paper_drawn_up_on_books_that_have_moved_is_not_approved(): void
    {
        $this->askingRule();
        $this->sale('1000');
        $paper = $this->draft();
        $asked = $this->ask($this->both, 'POST', $this->papers("{$paper}/approval-request"))->assertStatus(202)->json('data');
        $this->decided($asked['approval_id'], $this->another);

        // One more sale of the period is posted between the decision and its use.
        $this->sale('5', '2026-11-28');
        $now = $this->ask($this->both, 'GET', $this->papers((string) $paper))->json('data');
        self::assertTrue($now['has_drifted']);
        self::assertSame(['id' => $asked['approval_id'], 'status' => 'approved'], $now['approval']);
        $this->ask($this->both, 'POST', $this->papers("{$paper}/approval"), ['approval_id' => $asked['approval_id']])
            ->assertStatus(422)->assertJsonPath('problems', ['the_books_have_changed_since']);

        // Saved again it is another content, and the approval was for the one before.
        $this->ask($this->both, 'PATCH', $this->papers((string) $paper), [])->assertOk()->assertJsonPath('data.has_drifted', false);
        $this->ask($this->both, 'POST', $this->papers("{$paper}/approval"), ['approval_id' => $asked['approval_id']])->assertStatus(422);
        self::assertSame('draft', DB::table('transfer_pricing_workpapers')->value('state'));
    }

    /** The argument is theirs, whoever asks for it to be approved. */
    #[Test]
    public function whoever_drew_it_up_does_not_approve_it(): void
    {
        $this->askingRule();
        $this->sale('1000');
        $paper = $this->draft();
        $asked = (int) $this->ask($this->another, 'POST', $this->papers("{$paper}/approval-request"))->assertStatus(202)->json('data.approval_id');
        $digest = (string) Approval::query()->withoutGlobalScopes()->findOrFail($asked)->payload_digest;

        self::assertSame([null, ['you_prepared_it']], app(ApprovalGate::class)->approve($asked, $this->both, $digest, null, 'a qualified reviewer'));
        $this->decided($asked, $this->holderOf([$this->company, $this->otherCompany]));
        $this->ask($this->both, 'POST', $this->papers("{$paper}/approval"), ['approval_id' => $asked])->assertOk();
    }

    #[Test]
    public function an_argument_changed_after_it_was_approved_is_not_approved(): void
    {
        $this->askingRule();
        $this->sale('1000');

        foreach (self::ARGUMENT as $what => $_) {
            $paper = $this->draft();
            $asked = $this->ask($this->both, 'POST', $this->papers("{$paper}/approval-request"))->assertStatus(202)->json('data');
            $this->decided($asked['approval_id'], $this->another);

            $this->ask($this->both, 'PATCH', $this->papers((string) $paper), [$what => match ($what) {
                'method' => 'resale_price', 'tested_party' => 'ours', 'range_unit' => 'points',
                'range_low', 'tested_result' => '5', 'range_high' => '9', default => 'Something else.',
            }])->assertOk();
            $this->ask($this->both, 'POST', $this->papers("{$paper}/approval"), ['approval_id' => $asked['approval_id']])->assertStatus(422);
            self::assertSame('draft', DB::table('transfer_pricing_workpapers')->where('id', $paper)->value('state'), "{$what} was changed under an approval");

            DB::table('transfer_pricing_workpapers')->delete();
        }
    }

    #[Test]
    public function an_agreement_is_priced_on_what_was_recorded_under_it(): void
    {
        $this->askingRule();
        $loan = $this->agree('loan');
        $paper = $this->ask($this->both, 'POST', $this->papers(), [
            'intercompany_arrangement_id' => $loan, 'period_from' => '2026-01-01', 'period_to' => '2026-12-31', ...self::ARGUMENT,
        ])->assertCreated()->json('data');

        self::assertSame('loan', $paper['category']);
        self::assertSame([['entry', 'draw', '100000.000'], ['worked_out', 'interest', '5000.000']], array_map(
            static fn (array $one): array => [$one['what'], $one['flow'], $one['amount']['amount']], $paper['transactions'],
        ));

        $this->attach($loan, 'contract', $this->paperOf($this->entity));
        $this->attach($loan, 'rate_benchmark', $this->paperOf($this->entity));
        self::assertSame('review_required', $this->ask($this->both, 'GET', $this->agreements((string) $loan))->json('data.status'));

        // What was drawn is in the books, and what it came to is an estimate of ours.
        $clerk = $this->holderOf([$this->company, $this->otherCompany], [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]);
        $partly = $this->ask($clerk, 'GET', $this->papers((string) $paper['id']))->json('data');
        self::assertSame(['100000.000', null], [$partly['transactions'][0]['amount']['amount'], $partly['transactions'][1]['amount']]);
        self::assertSame([false, true, ['draw']], [$partly['amounts_withheld'], $partly['estimates_withheld'], array_column($partly['totals'], 'flow')]);
        self::assertFigureNowhere('5000', $partly['transactions']);

        $this->approve($paper['id']);
        $seen = $this->ask($this->both, 'GET', $this->agreements((string) $loan))->json('data');
        self::assertSame(['documented', []], [$seen['status'], $seen['reasons']], 'papers on file and a price somebody qualified accepted');
        self::assertSame(['id' => $paper['id'], 'state' => 'approved', 'version' => 1], $seen['workpaper']);
    }

    #[Test]
    public function rows_of_a_company_the_reader_does_not_hold_are_left_out_and_counted(): void
    {
        $this->askingRule();
        $extra = $this->thirdCompany();
        $this->sale('1000');
        $this->document($this->party('AE', 'Sister as a contact there', of: $extra), of: $extra);
        $contact = DB::table('partners')->where('company_id', $extra->id)->value('id');
        $everything = $this->holderOf([$this->company, $this->otherCompany, $extra]);

        // One party, met in two companies' books under one number of the account they share.
        DB::table('partners')->where('id', $contact)->update(['commercial_partner_odoo_id' => $this->sisterAtOurs->odoo_id]);
        DB::table('invoices')->where('company_id', $extra->id)->update(['commercial_partner_odoo_id' => $this->sisterAtOurs->odoo_id]);

        $paper = $this->ask($everything, 'POST', $this->papers(), [...$this->period(), ...self::ARGUMENT])->assertCreated()->json('data');
        self::assertSame([2, 0], [count($paper['transactions']), $paper['transactions_left_out']]);
        self::assertCount(2, $paper['totals'], 'one total for each currency, and the two are not added');

        $partly = $this->ask($this->both, 'GET', $this->papers((string) $paper['id']))->json('data');
        self::assertSame([1, 1], [count($partly['transactions']), $partly['transactions_left_out']]);
        self::assertNull($partly['totals'], 'a total of what somebody may see is not the total of the paper');
    }

    #[Test]
    public function the_file_holds_what_this_reader_was_shown(): void
    {
        Storage::fake('local');
        $this->askingRule();
        $this->sale('1000');
        $paper = $this->draft();

        $exporter = fn (array $without): User => $this->userWith(array_values(array_diff([
            Permissions::LEGAL_VIEW, Permissions::REPORTS_EXPORT, Permissions::FINANCE_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
        ], $without)), [(int) $this->company->id, (int) $this->otherCompany->id]);

        $this->ask($this->both, 'POST', $this->papers("{$paper}/export"), ['format' => 'csv'])->assertForbidden();

        $csv = $this->exported($exporter([]), $paper);
        self::assertStringContainsString('Synthetic Sister', $csv);
        self::assertStringContainsString('The margin is inside the range.', $csv);
        self::assertStringContainsString('1000.000', $csv);
        self::assertStringContainsString('Nobody has approved it', $csv);
        // As a person writes them, and not with the noughts their columns add.
        self::assertStringContainsString('4% to 8.5%', $csv);
        self::assertStringNotContainsString('.000000', $csv);

        $masked = $this->exported($exporter([Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]), $paper);
        self::assertStringNotContainsString('Synthetic Sister', $masked);
        self::assertStringContainsString('Withheld', $masked);

        // Whoever named an agreement often named the other side in it, so a file about one keeps that back too.
        $loan = $this->agree('loan', ['title' => 'Loan from Synthetic Sister']);
        $about = (int) $this->ask($this->both, 'POST', $this->papers(), [
            'intercompany_arrangement_id' => $loan, 'period_from' => '2026-01-01', 'period_to' => '2026-12-31', ...self::ARGUMENT,
        ])->assertCreated()->json('data.id');
        self::assertStringContainsString('Loan from Synthetic Sister', $this->exported($exporter([]), $about));
        self::assertStringNotContainsString('Synthetic Sister', $this->exported($exporter([Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]), $about));

        $this->ask($exporter([]), 'POST', $this->papers("{$paper}/export"), ['format' => 'xlsx'])->assertCreated()->assertJsonPath('data.status', 'completed');

        // The record of the export names the paper and none of its content.
        self::assertStringNotContainsString('range', (string) json_encode(ReportExport::query()->latest('id')->firstOrFail()->filters));
    }

    #[Test]
    public function a_file_is_fetched_by_whoever_made_it_while_they_may_still_read_what_is_in_it(): void
    {
        Storage::fake('local');
        $this->askingRule();
        $this->sale('1000');
        $paper = $this->draft();
        $companies = [(int) $this->company->id, (int) $this->otherCompany->id];
        $rights = [Permissions::LEGAL_VIEW, Permissions::REPORTS_EXPORT, Permissions::FINANCE_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES];

        $maker = $this->userWith($rights, $companies);
        $link = $this->ask($maker, 'POST', $this->papers("{$paper}/export"), ['format' => 'csv'])->assertCreated()->json('data.download_url');
        $fetch = fn (User $by) => $this->actingAs($by->fresh())->getJson($link);
        $fileOf = fn (User $by) => ReportExport::query()->latest('id')->firstOrFail()->forceFill(['user_id' => $by->id])->save();

        self::assertStringContainsString('Synthetic Sister', (string) $fetch($maker)->assertOk()->streamedContent());
        $fetch($this->userWith($rights, $companies))->assertNotFound();

        // The names in it, and the company it came from, each have to be theirs still.
        $fileOf($nameless = $this->userWith(array_slice($rights, 0, 3), $companies));
        $fetch($nameless)->assertForbidden()->assertJsonPath('error', 'not_permitted');
        $fileOf($elsewhere = $this->userWith($rights, [(int) $this->otherCompany->id]));
        $fetch($elsewhere)->assertForbidden()->assertJsonPath('error', 'company_revoked');
    }

    #[Test]
    public function a_file_of_several_companies_is_refused_before_it_is_made_and_not_after(): void
    {
        Storage::fake('local');
        $this->askingRule();
        $extra = $this->thirdCompany();
        $this->sale('1000');
        $this->document($this->sisterAtOurs, of: $extra);
        $companies = [(int) $this->company->id, (int) $this->otherCompany->id, (int) $extra->id];
        $rights = [Permissions::LEGAL_VIEW, Permissions::REPORTS_EXPORT, Permissions::FINANCE_VIEW, Permissions::TAX_PREPARE_CALCULATIONS];
        $paper = $this->ask($this->userWith($rights, $companies), 'POST', $this->papers(), [...$this->period(), ...self::ARGUMENT])->assertCreated()->json('data');
        self::assertCount(2, $paper['transactions']);

        $export = fn (array $rights) => $this->ask($this->userWith($rights, $companies), 'POST', $this->papers("{$paper['id']}/export"), ['format' => 'csv']);
        $export($rights)->assertUnprocessable()->assertJsonPath('details.0.code', 'a_file_of_several_companies_needs_combined_reporting');
        self::assertSame(0, ReportExport::query()->count());

        $link = $export([...$rights, Permissions::REPORTS_VIEW_COMBINED])->assertCreated()->json('data.download_url');
        $this->getJson($link)->assertOk();
    }

    #[Test]
    public function only_somebody_who_may_and_only_in_their_own_entity(): void
    {
        $this->askingRule();
        $this->sale('1000');
        $paper = $this->draft();

        $this->ask($this->reader, 'GET', $this->papers())->assertOk()->assertJsonPath('data.0.party.name', null);
        $this->ask($this->reader, 'POST', $this->papers(), $this->period())->assertForbidden();
        $this->ask($this->holderOf([$this->company], [Permissions::TAX_REVIEW_CALCULATIONS]), 'POST', $this->papers("{$paper}/approval"), ['approval_id' => 1])->assertForbidden();
        $this->ask($this->both, 'GET', "entities/{$this->sister->id}/transfer-pricing/{$paper}?companies={$this->otherCompany->id}")->assertNotFound();
        $this->ask($this->holderOf([$this->otherCompany]), 'GET', $this->papers((string) $paper))->assertNotFound();

        // And the list can be asked for by party, by what was priced and by period.
        foreach (["party={$this->party}" => 1, 'party=999999' => 0, 'category=goods' => 1, 'category=loan' => 0, 'from=2026-12-01' => 0, 'to=2026-11-15' => 1] as $by => $count) {
            $this->ask($this->both, 'GET', $this->papers("?{$by}"))->assertOk()->assertJsonCount($count, 'data');
        }
    }

    /** An invented rule of this entity's country that asks for a file. */
    private function askingRule(): int
    {
        return $this->treatmentRule($this->here, CrossBorderVocabulary::TRANSFER_PRICING, 'documentation_required', ['topic' => 'corporate_tax'], 'A master file');
    }

    private function papers(string $path = ''): string
    {
        return "entities/{$this->entity->id}/transfer-pricing".($path === '' || str_starts_with($path, '?') ? $path : '/'.$path);
    }

    /** @return array<string, mixed> */
    private function period(): array
    {
        return ['related_party_id' => $this->party, 'category' => 'goods', 'period_from' => '2026-11-01', 'period_to' => '2026-11-30'];
    }

    private function draft(): int
    {
        return (int) $this->ask($this->both, 'POST', $this->papers(), [...$this->period(), ...self::ARGUMENT])->assertCreated()->json('data.id');
    }

    /** @return array<string, mixed> */
    private function approve(int $paper): array
    {
        $asked = $this->ask($this->both, 'POST', $this->papers("{$paper}/approval-request"))->assertStatus(202)->json('data');
        $this->decided($asked['approval_id'], $this->another);

        return $this->ask($this->both, 'POST', $this->papers("{$paper}/approval"), ['approval_id' => $asked['approval_id']])->assertOk()->json('data');
    }

    private function exported(User $by, int $paper): string
    {
        $this->ask($by, 'POST', $this->papers("{$paper}/export"), ['format' => 'csv'])->assertCreated()->assertJsonPath('data.status', 'completed');

        return (string) ReportExport::query()->latest('id')->firstOrFail()->file()?->contents();
    }

    /** A second company of the first entity, in another currency. */
    private function thirdCompany(): Company
    {
        $company = $this->otherCompany->replicate();
        $company->forceFill(['odoo_id' => 77, 'name' => 'Third synthetic company', 'currency_code' => 'AED'])->saveQuietly();

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->both->id, 'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $this->entity->id);

        return $company;
    }

    private function assertRefusedByTheDatabase(callable $write): void
    {
        DB::statement('SAVEPOINT before_the_write');

        try {
            $write();
        } catch (QueryException) {
            DB::statement('ROLLBACK TO SAVEPOINT before_the_write');

            return;
        }

        self::fail('the database accepted it');
    }
}
