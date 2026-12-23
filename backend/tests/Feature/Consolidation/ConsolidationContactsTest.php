<?php

declare(strict_types=1);

namespace Tests\Feature\Consolidation;

use App\Domain\Access\Permissions;
use App\Domain\Consolidation\Matching\KnownPartners;
use App\Domain\Consolidation\Matching\MatchFinder;
use App\Models\Company;
use App\Models\ConsolidationContact;
use App\Models\ConsolidationMatch;
use App\Models\ConsolidationPairRuling;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRun;
use App\Models\ConsolidationStructure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ConsolidatesAGroup;
use Tests\TestCase;

/**
 * Which contact in the books of one company is another company of the group.
 *
 * The three companies are in two Odoo accounts. Every name and every number here is invented.
 */
final class ConsolidationContactsTest extends TestCase
{
    use ConsolidatesAGroup;
    use RefreshDatabase;

    private const NUMBER = '999000111222333';

    private const ANOTHER = '999000111222444';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openAGroup();
        $this->tradeForAQuarter();
    }

    /** @return array<string, array{0: string, 1: string|null, 2: string}> the company's name, its legal name, and how the contact is written */
    public static function oneBusiness(): array
    {
        return [
            'a dot at the end' => ['Beta Second Company', null, 'Beta Second Company.'],
            'capitals and spaces' => ['Beta Second Company', null, '  BETA   second company'],
            'a hyphen' => ['Beta Second Company', null, 'Beta-Second Company'],
            'the form with dots' => ['Beta Second Trading WLL', null, 'Beta Second Trading W.L.L.'],
            'the form spelled out' => ['Beta Second Trading W.L.L.', null, 'Beta Second Trading, with limited liability'],
            'its legal name' => ['Beta Second', 'Beta Second Trading Co. W.L.L.', 'BETA SECOND TRADING CO WLL'],
            'in Arabic, with other letters for the same' => ['شركة بيتا الثانية للتجارة ذ.م.م', null, 'شركه بيتا الثانيه للتجاره ذ م م'],
        ];
    }

    #[Test]
    #[DataProvider('oneBusiness')]
    public function a_dot_a_capital_or_how_a_legal_form_is_written_makes_no_other_business(string $name, ?string $legal, string $written): void
    {
        $this->dollars->forceFill(['name' => $name, 'legal_name' => $legal])->save();
        $contact = $this->headBooks->partner($written);

        self::assertSame([$contact => (int) $this->dollars->id], $this->known()[$this->head->id]);
        self::assertSame([], $this->open()[$this->head->id]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function notTheSameName(): array
    {
        return [
            'a form on the side of the company only' => ['Beta Second Trading W.L.L.', 'Beta Second Trading'],
            'a form on the side of the contact only' => ['Beta Second Trading', 'Beta Second Trading W.L.L.'],
            'another form' => ['Beta Second Trading W.L.L.', 'Beta Second Trading K.S.C.'],
        ];
    }

    /** Another legal form is another legal person, and one that is left out is often the same. A person says which. */
    #[Test]
    #[DataProvider('notTheSameName')]
    public function a_legal_form_only_one_side_carries_leaves_it_to_a_person(string $name, string $written): void
    {
        $this->dollars->forceFill(['name' => $name])->save();
        $contact = $this->headBooks->partner($written);

        self::assertSame([], $this->known()[$this->head->id]);
        self::assertSame([[(int) $this->dollars->id], [KnownPartners::NEAR_NAME]], [$this->open()[$this->head->id][$contact]['may_be'], $this->open()[$this->head->id][$contact]['signs']]);
    }

    #[Test]
    public function a_name_beside_another_tax_number_is_not_taken_for_the_company(): void
    {
        $this->dollars->forceFill(['vat' => self::NUMBER])->save();
        $contact = $this->headBooks->partner('Beta Second Company', ['vat' => self::ANOTHER]);

        self::assertSame([], $this->known()[$this->head->id]);
        self::assertSame([KnownPartners::ANOTHER_NUMBER], $this->open()[$this->head->id][$contact]['signs']);

        // One without a number has nothing against it, and one with the number is the company whatever it is called.
        [$plain, $numbered] = [$this->headBooks->partner('Beta Second Company'), $this->headBooks->partner('Second purchases', ['vat' => '999 000 111 222 333'])];
        $this->forgotten();
        self::assertEquals([$plain => (int) $this->dollars->id, $numbered => (int) $this->dollars->id], $this->known()[$this->head->id]);
    }

    /**
     * Three companies registered for tax under one number. The invoice of 62 dinars is to a contact that
     * carries it and none of their names, and the bill of 200 dollars is from "First Company": 61 dinars
     * at the last day's 0.305, and 64 at February's 0.320.
     */
    #[Test]
    public function a_contact_that_fits_several_companies_is_named_with_its_amount_until_somebody_settles_it(): void
    {
        $contact = $this->oneNumberForAll();
        $this->basisUnderOneNumber();
        $run = $this->report();

        self::assertFalse($run->is_complete);
        self::assertSame(1, $run->companies->firstWhere('company_id', $this->head->id)->coverage['dealings']['may_be']);
        self::assertSame([
            'Documents of First Company with a contact that may be a company of the group: 1. Somebody has to say which company it is.',
            'In the books of First Company, 62.000 KWD stands under Assets with Purchases of the group, which may be a company of the group. Somebody has to say which company it is.',
            'In the books of First Company, 62.000 KWD stands under Income with Purchases of the group, which may be a company of the group. Somebody has to say which company it is.',
        ], $this->said($run, $this->head));
        self::assertSame([
            'Documents of Beta Second Company with other companies of the group that nobody has verified: 1. They are still in the figures.',
            'In the books of Beta Second Company, 61.000 KWD with First Company stands under Liabilities, and nothing takes it out.',
            'In the books of Beta Second Company, 64.000 KWD with First Company stands under Expenses, and nothing takes it out.',
        ], $this->said($run, $this->dollars));

        // The two are proposed as one dealing all the same, and say what is not known about them.
        $this->contextFor($this->preparer);
        self::assertSame(1, app(MatchFinder::class)->find($this->group, '2026-01-01', '2026-03-31', $this->preparer)['proposed']);
        self::assertContains(MatchFinder::NOT_SETTLED, ConsolidationMatch::query()->sole()->remarks);

        Sanctum::actingAs($this->preparer);
        $list = $this->getJson($this->address())->assertOk()->assertJsonPath('meta.open', 1)->json('data.0');
        self::assertSame(['Purchases of the group', ['Beta First Company', 'Beta Second Company'], ['same_tax_number'], true, null], [
            $list['name'], collect($list['may_be'])->pluck('name')->sort()->values()->all(), array_column($list['signs'], 'code'), $list['is_open'], $list['settled'],
        ]);
        self::assertStringNotContainsString(self::NUMBER, $this->getJson($this->address())->getContent(), 'that it is the same is said, and the number is not');

        $this->postJson($this->address(), ['contact_id' => $contact, 'company_id' => $this->dollars->id])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson($this->address(), ['contact_id' => $contact, 'company_id' => $this->dollars->id, 'note' => 'A fixture remark.'])
            ->assertOk()->assertJsonPath('meta.open', 0)->assertJsonPath('data.0.settled.is.id', $this->dollars->id)->assertJsonPath('data.0.settled.note', 'A fixture remark.');
        self::assertSame(1, DB::table('audit_logs')->where('action', 'finance.consolidation.contact_settled')->where('company_id', $this->head->id)->count());

        $run = $this->report();
        self::assertSame([
            'Documents of First Company with other companies of the group that nobody has verified: 1. They are still in the figures.',
            'In the books of First Company, 62.000 KWD with Beta Second Company stands under Assets, and nothing takes it out.',
            'In the books of First Company, 62.000 KWD with Beta Second Company stands under Income, and nothing takes it out.',
        ], $this->said($run, $this->head));
    }

    /** What was said of a contact is about the business it was then. */
    #[Test]
    public function one_that_is_none_of_them_stays_out_until_it_gets_another_name_or_number(): void
    {
        $contact = $this->oneNumberForAll();
        $this->basisUnderOneNumber();
        Sanctum::actingAs($this->preparer);
        $this->postJson($this->address(), ['contact_id' => $contact, 'company_id' => null, 'note' => 'A fixture remark.'])->assertOk()->assertJsonPath('data.0.settled.is', null);
        self::assertSame([], $this->said($this->report(), $this->head));

        DB::table('partners')->where('id', $contact)->update(['name' => 'Purchases of the group, second desk']);
        Sanctum::actingAs($this->preparer);
        $this->getJson($this->address())->assertJsonPath('meta.open', 1)->assertJsonPath('data.0.is_open', true)->assertJsonPath('data.0.settled.note', 'A fixture remark.');
        self::assertContains('dealings_may_be_inside', $this->lacking($this->report(), $this->head));
    }

    /** What the legal register records about a contact is asked before its name, and what was settled here before both. */
    #[Test]
    public function the_register_and_then_a_person_come_before_the_name(): void
    {
        $this->oneInvoicesTheOther();
        $named = (int) DB::table('partners')->where('name', 'Beta Second Company')->value('id');
        $number = (int) DB::table('partners')->where('id', $named)->value('odoo_id');
        self::assertSame((int) $this->dollars->id, $this->known()[$this->head->id][$number]);

        $this->relatedOnTheRegister($this->head, $this->riyals, $named);
        $this->forgotten();
        self::assertSame((int) $this->riyals->id, $this->known()[$this->head->id][$number]);

        ConsolidationContact::query()->create([
            'consolidation_group_id' => $this->group->id, 'partner_id' => $named, 'is_company_id' => $this->dollars->id, 'note' => 'A fixture remark.',
            'contact_digest' => KnownPartners::digestOf('Beta Second Company', null), 'settled_by' => $this->preparer->id, 'settled_at' => now(),
        ]);
        $this->forgotten();
        self::assertSame((int) $this->dollars->id, $this->known()[$this->head->id][$number]);
    }

    #[Test]
    public function settling_takes_the_whole_group_and_a_contact_that_waits(): void
    {
        $contact = $this->oneNumberForAll();
        $given = ['contact_id' => $contact, 'company_id' => $this->dollars->id, 'note' => 'A fixture remark.'];
        $some = $this->userWith([...self::READS, Permissions::FINANCE_PREPARE_CONSOLIDATION], [$this->head->id, $this->dollars->id]);

        // Somebody who holds two of the three is shown what it may be among those, and settles nothing.
        Sanctum::actingAs($some);
        $this->getJson($this->address())->assertOk()->assertJsonPath('data.0.may_be.*.id', [(int) $this->dollars->id]);
        $this->postJson($this->address(), $given)->assertNotFound();

        Sanctum::actingAs($this->approver);
        $this->getJson($this->address())->assertOk();
        $this->postJson($this->address(), $given)->assertForbidden();

        Sanctum::actingAs($this->preparer);
        $stranger = $this->headBooks->partner('Somebody Else');
        $this->postJson($this->address(), ['contact_id' => DB::table('partners')->where('odoo_id', $stranger)->value('id')] + $given)->assertNotFound();
        $this->postJson($this->address(), ['company_id' => $this->company('Quite Another Company')->id] + $given)->assertUnprocessable()->assertJsonPath('details.0.code', 'company_not_of_the_group');
        self::assertSame(0, ConsolidationContact::query()->withoutGlobalScopes()->count());

        // And a company somebody is said to be stays on the list of the group.
        $this->postJson($this->address(), $given)->assertOk();
        $this->deleteJson('/api/v1/finance/consolidation/groups/'.$this->group->id.'/companies/'.$this->dollars->id)
            ->assertUnprocessable()->assertJsonPath('details.0.code', 'company_is_named_already');
    }

    // --------------------------------------------------------------

    /** The invoice of one to a contact with the number all of them have, and the bill of the other. @return int the contact */
    private function oneNumberForAll(): int
    {
        Company::query()->whereKey([$this->head->id, $this->dollars->id, $this->riyals->id])->update(['vat' => self::NUMBER]);
        $contact = $this->headBooks->partner('Purchases of the group', ['vat' => self::NUMBER]);
        $this->headBooks->invoice('INV/2026/0001', '2026-02-10', ['untaxed' => '62', 'partner' => $contact]);
        $this->dollarBooks->bill('BILL/2026/0001', '2026-02-12', ['untaxed' => '200', 'partner' => $this->dollarBooks->partner('First Company', ['vat' => self::NUMBER]), 'ref' => 'INV/2026/0001']);

        return (int) DB::table('partners')->where('odoo_connection_id', $this->head->odoo_connection_id)->where('odoo_id', $contact)->value('id');
    }

    /** One number on several companies looks like one business kept twice, so somebody says that they are not. */
    private function basisUnderOneNumber(): void
    {
        $two = static fn (Company $one, Company $other): array => ['company_id' => $one->id, 'other_company_id' => $other->id, 'verdict' => ConsolidationPairRuling::DIFFERENT, 'basis' => 'A fixture paper.'];
        $this->approved(ConsolidationStructure::class, $this->structure() + ['rulings' => [$two($this->head, $this->dollars), $two($this->head, $this->riyals)]]);
        $this->approved(ConsolidationPolicy::class, $this->policy());
        $this->approveAccounts();
        $this->takeOutTheInvestment($this->dollars, '240');
        $this->takeOutTheInvestment($this->riyals, '80');
        self::assertSame(ConsolidationRun::COMPLETED, $this->report()->state);
    }

    private function company(string $name): Company
    {
        return Company::query()->create(['name' => $name, 'odoo_connection_id' => $this->head->odoo_connection_id, 'odoo_id' => 990001, 'currency_code' => 'KWD', 'is_active' => true]);
    }

    /** @return array<int, array<int, int>> */
    private function known(): array
    {
        return app(KnownPartners::class)->among((int) $this->group->id, $this->all());
    }

    /** @return array<int, array<int, array<string, mixed>>> */
    private function open(): array
    {
        return app(KnownPartners::class)->open((int) $this->group->id, $this->all());
    }

    private function forgotten(): void
    {
        app(KnownPartners::class)->forget();
    }

    /** @return list<int> */
    private function all(): array
    {
        return [(int) $this->head->id, (int) $this->dollars->id, (int) $this->riyals->id];
    }

    private function address(): string
    {
        return '/api/v1/finance/consolidation/groups/'.$this->group->id.'/matches/contacts';
    }
}
