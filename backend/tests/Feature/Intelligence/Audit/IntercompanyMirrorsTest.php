<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\BooksSweep;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\Checks\IntercompanyMirrors;
use App\Domain\Legal\CrossBorder\IntercompanyMatching;
use App\Jobs\RunBooksAudit;
use App\Models\BooksAuditFinding;
use App\Models\Company;
use App\Models\LegalEntityCompany;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsTwoEntities;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/**
 * What one company billed another of the owner's: when the two may be set side by side, how each is
 * known in the other's books, and that the answer is the one the page of the two ledgers gives.
 *
 * The two entities, the register and the link between them are made the way a person makes them.
 */
final class IntercompanyMirrorsTest extends TestCase
{
    use HoldsTwoEntities;
    use RefreshDatabase;

    private const PERIOD = ['2026-10-01', '2026-11-30'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithTwoEntities();
        (new MirroredBooks($this->company))->readEverything();
    }

    // ─── When two companies may be compared ───

    #[Test]
    public function two_companies_are_compared_only_while_an_approved_link_stands(): void
    {
        $this->nameEachOther();
        $sale = $this->sale('1000');
        $alone = $this->mirrors(beside: []);
        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NEEDS_ANOTHER_COMPANY], [$alone->status, $alone->code]);

        // The same words where there is another company and no link: they do not say that it is there.
        self::assertEquals($alone, $this->mirrors());

        $asked = $this->ask($this->both, 'POST', 'intercompany-links', [
            'legal_entity_id' => $this->sister->id, 'counterparty_legal_entity_id' => $this->entity->id, 'purpose' => 'Agree the balances.',
        ])->assertStatus(202)->json('data');
        self::assertEquals($alone, $this->mirrors(), 'A link somebody asked for is not a link.');

        $this->decided($asked['approval_id'], $this->both);
        $this->ask($this->both, 'POST', "intercompany-links/{$asked['id']}/approval", ['approval_id' => $asked['approval_id']])->assertOk();
        $found = $this->mirrors();
        self::assertSame([$this->numberOf($sale)], array_column($found->evidence, 'reference'));
        self::assertSame((int) $this->otherCompany->id, $found->evidence[0]['other_company_id']);
        self::assertSame('not_booked_by_the_other_company', $found->evidence[0]['condition']);

        $this->takeBack($asked['id']);
        self::assertEquals($alone, $this->mirrors());

        // Nor is a company that is only thought to keep an entity's books.
        $this->linkTheTwo();
        self::assertSame(CheckResult::FOUND, $this->mirrors()->status);
        LegalEntityCompany::query()->withoutLegalEntityScope()->where('company_id', $this->otherCompany->id)
            ->update(['link_state' => LegalEntityCompany::PROPOSED, 'verified_by' => null, 'verified_at' => null]);
        self::assertEquals($alone, $this->mirrors());
    }

    /** What a run found through a link is not shown through a link that is no longer there. */
    #[Test]
    public function what_was_found_through_a_link_is_hidden_when_the_link_is_taken_back(): void
    {
        $this->nameEachOther();
        $link = $this->linkTheTwo();
        $this->sale('1000');
        // In the same account, and nobody has said that it may be set beside either of them.
        $this->company(9, 'Synthetic Stranger');
        $this->look();
        $finding = $this->finding();
        self::assertSame((int) $this->otherCompany->id, (int) $finding->other_company_id);

        self::assertSame((int) $this->otherCompany->id, $this->audit("/findings/{$finding->id}")->assertOk()->json('data.other_company.id'));
        self::assertSame(['found', 1, 1], $this->standing());
        $this->audit("/findings/{$finding->id}", $this->holderOf([$this->company]))->assertNotFound();

        $this->takeBack($link);
        $this->audit("/findings/{$finding->id}")->assertNotFound();
        self::assertSame(['not_checked', 0, null], $this->standing());

        foreach (['', '/findings', '/checks/intercompany_mirrors'] as $page) {
            self::assertStringNotContainsString($this->sisterName(), $this->audit($page)->assertOk()->getContent(), $page);
        }

        // A run made meanwhile looked at neither of them, and does not say that it is gone.
        $this->look();
        self::assertNull($finding->refresh()->gone_at);

        $this->linkTheTwo();
        $this->audit("/findings/{$finding->id}")->assertOk();
        self::assertSame($finding->id, $this->finding()->id, 'The same finding, and not a second one.');
    }

    /** A run that set one pair side by side does not answer for another. */
    #[Test]
    public function a_run_closes_nothing_between_two_companies_it_did_not_compare(): void
    {
        $this->nameEachOther();
        $link = $this->linkTheTwo();
        $this->sale('1000');
        $third = $this->company(9, 'Synthetic Branch');
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $third->id, 'odoo_connection_id' => $third->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->both->id, 'verified_at' => now(),
        ]);
        $third->forceFill(['vat' => 'KW-900'])->saveQuietly();
        $branch = $this->party('KW', 'Branch as a contact');
        $branch->forceFill(['vat' => 'KW 900'])->save();
        $this->company->forceFill(['vat' => 'KW-100'])->saveQuietly();
        $this->oursAtSisters->forceFill(['vat' => 'KW-100'])->save();
        $this->document($branch, '2026-11-10', more: ['amount_total' => '77', 'currency_code' => 'KWD']);
        $this->look();
        $between = $this->findings();
        self::assertEqualsCanonicalizing([(int) $this->otherCompany->id, (int) $third->id], array_map(intval(...), $between->pluck('other_company_id')->all()));

        // The link to the sister is gone, the branch booked its document, and the check still runs.
        $this->takeBack($link, $this->holderOf([$this->company, $this->otherCompany, $third]));
        $this->document($this->oursAtSisters, '2026-11-10', 'in_invoice', ['amount_total' => '77', 'currency_code' => 'KWD'], $third);
        $this->look();

        $gone = $this->findings()->mapWithKeys(static fn (BooksAuditFinding $row): array => [(int) $row->other_company_id => $row->gone_at !== null])->all();
        self::assertSame([(int) $this->otherCompany->id => false, (int) $third->id => true], $gone);
    }

    // ─── What answers what ───

    /** Two pages about one document must not say two things. */
    #[Test]
    public function the_check_says_of_every_document_what_the_page_of_the_two_ledgers_says(): void
    {
        $party = $this->nameEachOther();
        $this->linkTheTwo();
        $quoting = fn (int $sale): array => ['ref' => $this->numberOf($sale)];

        $this->purchase('1000', more: $quoting($this->sale('1000')));
        $this->purchase('1000.500', '2026-10-20', $quoting($this->sale('1000')));
        $this->purchase('1050', '2026-10-20', ['amount_untaxed' => '1000', ...$quoting($this->sale('1000'))]);
        $this->purchase('12000', more: ['currency_code' => 'AED', ...$quoting($this->sale('1000'))]);
        $this->purchase('60', '2026-12-20', $quoting($this->sale('60', '2026-10-05')));
        $this->purchase('61', more: ['state' => 'draft', ...$quoting($this->sale('61'))]);
        $this->purchase('62', more: ['state' => 'cancel', ...$quoting($this->sale('62'))]);
        $this->sale('250.500');
        // Not posted by us, so there is nothing for them to have booked.
        $this->sale('260', more: ['state' => 'draft']);
        $this->sale('700', '2026-11-01');
        $this->purchase('700', '2026-11-25');
        $this->sale('300', '2026-11-03');
        $this->purchase('300', '2026-11-13');
        $this->sale('500', '2026-11-03');
        $this->sale('500', '2026-11-05');
        $this->purchase('500', '2026-11-04');
        // One answers the first by its number, so the second is left with nothing.
        $this->purchase('400', '2026-11-04', $quoting($this->sale('400', '2026-11-03')));
        $this->sale('400', '2026-11-05');
        // Theirs quotes one we cancelled, which leaves nothing for the one of the same amount.
        $this->purchase('410', '2026-11-04', $quoting($this->sale('410', '2026-11-03', ['state' => 'cancel'])));
        $this->sale('410', '2026-11-05');
        $this->document($this->sisterAtOurs, '2026-11-10', 'out_refund', ['amount_total' => '120', 'currency_code' => 'KWD']);
        $this->purchase('120');
        $this->document($this->sisterAtOurs, '2026-11-10', 'in_invoice', ['amount_total' => '130', 'currency_code' => 'KWD']);
        $this->document($this->oursAtSisters, '2026-11-12', 'out_invoice', ['amount_total' => '130', 'currency_code' => 'KWD'], $this->otherCompany);
        $this->document($this->sisterAtOurs, '2026-11-10', 'in_invoice', ['amount_total' => '140', 'currency_code' => 'KWD']);
        [$far, $itsPair] = [$this->sale('650', '2026-10-02'), $this->purchase('650', '2026-12-15')];
        [$other, $itsOther] = [$this->sale('640'), $this->purchase('610')];

        foreach ([[$far, $itsPair], [$other, $itsOther]] as [$ours, $theirs]) {
            $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/pairs"), ['what' => 'document', 'ours' => $ours, 'theirs' => $theirs])->assertCreated();
        }

        $onThePage = ['missing' => [], 'differing' => [], 'several' => 0];
        $flows = $this->ask($this->both, 'GET', $this->registerOf($this->entity, "{$party}/ledgers?from=".self::PERIOD[0].'&to='.self::PERIOD[1]))->assertOk()->json('data.flows');

        foreach ($flows as $flow) {
            foreach (in_array($flow['flow'], ['sold', 'bought'], true) ? $flow['rows'] : [] as $row) {
                $isAsked = $row['ours'] !== null && $row['ours']['state'] === 'posted' && $row['ours']['on'] >= self::PERIOD[0] && $row['ours']['on'] <= self::PERIOD[1];

                match (true) {
                    ! $isAsked => null,
                    in_array('several_could_be_it', $row['why'], true) => $onThePage['several']++,
                    $row['theirs'] === null, $row['theirs']['state'] !== 'posted' => $onThePage['missing'][] = $row['ours']['name'],
                    array_intersect(['the_amounts_differ', 'only_the_tax_differs', 'the_currencies_differ'], $row['why']) !== [] => $onThePage['differing'][] = $row['ours']['name'],
                    default => null,
                };
            }
        }

        $result = $this->mirrors(limit: 50);
        $by = static fn (string $condition): array => array_values(array_column(array_filter($result->evidence, static fn (array $row): bool => $row['condition'] === $condition), 'reference'));

        self::assertEqualsCanonicalizing($onThePage['missing'], $by('not_booked_by_the_other_company'));
        self::assertEqualsCanonicalizing($onThePage['differing'], $by('booked_with_another_total'));
        self::assertSame($onThePage['several'], $this->unjudged($result, 'more than one'));
        self::assertSame([8, 4, 2], [count($onThePage['missing']), count($onThePage['differing']), $onThePage['several']], 'Every kind of answer is among them.');
        self::assertSame(IntercompanyMatching::DAYS_APART, IntercompanyMirrors::DAYS_APART, 'And the method says the number of days that is used.');
    }

    /** That a draft of it is there is what the other accountant needs to hear. */
    #[Test]
    public function a_draft_or_a_cancelled_document_is_named_and_does_not_count_as_booked(): void
    {
        $this->nameEachOther();
        $this->linkTheTwo();
        $draft = $this->sale('61');
        $cancelled = $this->sale('62');
        $theirs = $this->purchase('61', more: ['state' => 'draft', 'ref' => $this->numberOf($draft)]);
        $this->purchase('62', more: ['state' => 'cancel', 'ref' => $this->numberOf($cancelled)]);

        $rows = array_column($this->mirrors()->evidence, null, 'reference');

        self::assertSame([$this->numberOf($theirs), 'Draft'], array_column($rows[$this->numberOf($draft)]['values'], 'value'));
        self::assertSame('Cancelled', $rows[$this->numberOf($cancelled)]['values'][1]['value']);
        self::assertSame(['not_booked_by_the_other_company'], array_values(array_unique(array_column($rows, 'condition'))));
    }

    #[Test]
    public function two_documents_somebody_paired_answer_each_other_whatever_the_days_between_them(): void
    {
        $party = $this->nameEachOther();
        $this->linkTheTwo();
        [$sale, $purchase] = [$this->sale('900', '2026-10-05'), $this->purchase('900', '2026-06-01')];
        self::assertSame(1, $this->mirrors()->affected, 'Too far apart to be taken for one.');

        $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/pairs"), ['what' => 'document', 'ours' => $sale, 'theirs' => $purchase])->assertCreated();
        self::assertSame(CheckResult::CLEAN, $this->mirrors()->status);

        $theirs = $this->mirrors($this->otherCompany, [$this->company], period: ['2026-05-01', '2026-06-30']);
        self::assertSame([CheckResult::CLEAN, 1], [$theirs->status, $theirs->examined], 'And seen from the other side.');
    }

    // ─── How one is known in the other's books ───

    #[Test]
    public function books_that_do_not_say_who_this_company_is_say_nothing_of_what_they_lack(): void
    {
        // Only our side has said who the other is.
        $this->declareParty($this->entity, $this->sisterAtOurs, 'Synthetic Sister', ['counterparty_legal_entity_id' => $this->sister->id]);
        $this->linkTheTwo();
        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $this->mirrors()->code, 'Known, and nothing was posted.');

        $sale = $this->sale('1000');
        $this->purchase('1000', more: ['ref' => $this->numberOf($sale)]);
        $result = $this->mirrors();
        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NOT_CLASSIFIED], [$result->status, $result->code]);
        self::assertStringContainsString('other company\'s books', $result->said['en']);

        // The other company looks at its own books, where nothing says who we are.
        $result = $this->mirrors(of: $this->otherCompany, beside: [$this->company]);
        self::assertSame(CheckResult::NOT_CLASSIFIED, $result->code);
        self::assertStringContainsString('Nothing in these books', $result->said['en']);

        // Our number on their contact is enough.
        $this->company->forceFill(['vat' => 'KW-100'])->saveQuietly();
        $this->oursAtSisters->forceFill(['vat' => 'kw 100'])->save();
        self::assertSame(CheckResult::CLEAN, $this->mirrors()->status);
    }

    /** A person at the other company, or its branch, is the other company. */
    #[Test]
    public function a_document_with_somebody_under_the_chosen_contact_is_with_the_company(): void
    {
        $this->nameEachOther();
        $this->linkTheTwo();
        $person = $this->party('AE', 'Somebody at the sister', isACompany: false);
        $person->forceFill(['commercial_partner_odoo_id' => $this->sisterAtOurs->odoo_id])->save();
        $sale = $this->document($person, '2026-11-10', more: ['currency_code' => 'KWD']);

        self::assertSame([$this->numberOf($sale)], array_column($this->mirrors()->evidence, 'reference'));
    }

    #[Test]
    public function a_contact_chosen_for_an_entity_with_two_companies_does_not_say_which(): void
    {
        $this->nameEachOther();
        $this->linkTheTwo();
        $this->sale('1000');
        $branch = $this->company(9, 'Synthetic Second');
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->sister->id, 'company_id' => $branch->id, 'odoo_connection_id' => $branch->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->both->id, 'verified_at' => now(),
        ]);

        self::assertSame(CheckResult::NOT_CLASSIFIED, $this->mirrors(beside: [$this->otherCompany, $branch])->code);
        self::assertSame(CheckResult::NOT_CLASSIFIED, $this->mirrors()->code, 'Nor to somebody who asks about one of the two.');

        // One of them has a number, so what is with it can be compared, and the other is counted.
        $this->otherCompany->forceFill(['vat' => 'AE-700'])->saveQuietly();
        $this->sisterAtOurs->forceFill(['vat' => 'AE 700'])->save();
        $result = $this->mirrors(beside: [$this->otherCompany, $branch]);
        self::assertSame([CheckResult::FOUND, 1, 1], [$result->status, $result->affected, $this->unjudged($result, 'Companies that no contact')]);
    }

    /** The register says who a contact is from a day on, and nothing of the time before it. */
    #[Test]
    public function a_contact_is_the_other_company_on_the_days_the_register_gives(): void
    {
        $this->declareParty($this->sister, $this->oursAtSisters, 'Synthetic Trading', ['counterparty_legal_entity_id' => $this->entity->id]);
        $this->declareParty($this->entity, $this->sisterAtOurs, 'Synthetic Sister', [
            'counterparty_legal_entity_id' => $this->sister->id, 'effective_from' => '2026-11-05', 'effective_to' => '2026-11-20',
        ]);
        $this->linkTheTwo();
        $this->sale('10', '2026-11-04');
        $during = $this->sale('20', '2026-11-05');
        $this->sale('30', '2026-11-21');

        self::assertSame([$this->numberOf($during)], array_column($this->mirrors()->evidence, 'reference'));
    }

    // ─── What has been read ───

    #[Test]
    public function nothing_is_said_to_be_missing_while_the_books_are_still_being_read(): void
    {
        $this->nameEachOther();
        $this->linkTheTwo();
        $this->sale('1000');
        DB::table('sync_checkpoints')->where('step_key', 'invoices')->update(['backfill_complete' => false]);

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::OUTSIDE_COVERAGE], [$this->mirrors()->status, $this->mirrors()->code]);
    }

    /** What they entered after the last reading is not here to be seen. */
    #[Test]
    public function the_days_of_grace_are_those_before_the_last_reading(): void
    {
        $this->nameEachOther();
        $this->linkTheTwo();
        $early = $this->sale('10', '2026-11-20');
        $this->sale('20', '2026-11-26');
        self::assertSame(2, $this->mirrors()->affected, 'Read today, both have had their time.');

        DB::table('sync_checkpoints')->where('step_key', 'invoices')->update(['last_success_at' => '2026-12-01 03:00:00']);
        $result = $this->mirrors();

        self::assertSame([$this->numberOf($early)], array_column($result->evidence, 'reference'));
        self::assertSame(1, $this->unjudged($result, 'last read'));
    }

    // ─── Helpers ───

    /**
     * @param  list<Company>|null  $beside
     * @param  array{0: string, 1: string}  $period
     */
    private function mirrors(?Company $of = null, ?array $beside = null, int $limit = 5, array $period = self::PERIOD): CheckResult
    {
        $audit = app(BooksAudit::class);

        return $audit->examine($audit->check('intercompany_mirrors'), new AuditScope(
            [(int) ($of ?? $this->company)->id],
            DateRange::of(...$period),
            $limit,
            besideIds: array_map(static fn (Company $company): int => (int) $company->id, $beside ?? [$this->otherCompany]),
        ));
    }

    /** How many of the records left unjudged are counted under the sentence with these words. */
    private function unjudged(CheckResult $result, string $words): int
    {
        return (int) array_sum(array_column(array_filter($result->unjudged, static fn (array $left): bool => str_contains($left['en'], $words)), 'count'));
    }

    private function audit(string $path = '', ?User $as = null)
    {
        return $this->ask($as ?? $this->both, 'GET', "entities/{$this->entity->id}/books-audit{$path}?companies={$this->company->id}");
    }

    /** @return array{0: string, 1: int, 2: ?int} what the overview says of the check, how many stand open and how many were looked at */
    private function standing(): array
    {
        $check = collect($this->audit()->assertOk()->json('data.checks'))->firstWhere('check', 'intercompany_mirrors');

        return [$check['state'], $check['open'], $check['examined']];
    }

    /** A new run each time: one that somebody asked for is not answered with an earlier one of the same day. */
    private function look(): void
    {
        $this->travel(1)->minutes();
        $run = app(BooksSweep::class)->openRecent((int) $this->company->id, $this->both);
        self::assertTrue($run->wasRecentlyCreated);
        $this->app->call([new RunBooksAudit((int) $run->id), 'handle']);
    }

    private function findings()
    {
        return BooksAuditFinding::query()->withoutCompanyScope()->where('company_id', $this->company->id)
            ->where('check_key', 'intercompany_mirrors')->orderBy('id')->get();
    }

    private function finding(): BooksAuditFinding
    {
        return $this->findings()->sole();
    }

    private function takeBack(int $link, ?User $as = null): void
    {
        $this->ask($as ?? $this->both, 'POST', "intercompany-links/{$link}/revocation", ['because' => 'The mandate ended.'])->assertOk();
    }

    private function company(int $odooId, string $name): Company
    {
        return Company::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => $odooId, 'name' => $name,
            'currency_code' => 'KWD', 'country_code' => 'KW', 'is_active' => true, 'sequence' => $odooId,
        ]);
    }

    private function sisterName(): string
    {
        return (string) $this->otherCompany->displayName();
    }
}
