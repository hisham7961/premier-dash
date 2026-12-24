<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Parties;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PartyDraft;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Domain\Support\RefusedInBoth;
use App\Models\LegalEntity;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use App\Models\StrategyProfileVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

final class PartyBookTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
    }

    #[Test]
    public function the_same_name_at_another_address_is_somebody_else_until_a_person_says_otherwise(): void
    {
        $one = $this->found(['name' => 'Amber House', 'address' => 'https://www.amber-house.example/en']);
        $other = $this->found(['name' => 'Amber House', 'address' => 'https://amberhouse.example']);
        $bare = $this->found(['name' => 'AMBER HOUSE']);

        $this->assertCount(3, array_unique([$one->id, $other->id, $bare->id]));
        $may = $this->unattended($this->ours, fn () => app(PartyBook::class)->mayBeTheSame($one));
        $this->assertSame([[(int) $other->id, 'strategy_core.party_may_be.same_name'], [(int) $bare->id, 'strategy_core.party_may_be.same_name']], array_map(static fn (array $row): array => [(int) $row['party']->id, $row['why']->key], $may));
    }

    #[Test]
    public function the_same_site_the_same_page_and_the_same_number_are_one_party_however_they_are_written(): void
    {
        $site = $this->found(['name' => 'Amber House', 'address' => 'https://www.amber-house.example/en?utm_source=x', 'needs' => [P::FINANCE_VIEW_PROFIT]]);
        $again = $this->found(['name' => 'بيت العنبر', 'address' => 'http://amber-house.example/contact', 'markets' => ['kw'], 'identifiers' => ['vat' => '300-111'], 'roles' => [PartyRole::SUPPLIER => []]]);

        $this->assertTrue($site->is($again));
        $this->assertSame(['بيت العنبر'], $again->aliases);
        $this->assertSame([['KW'], ['vat' => '300-111'], []], [$again->markets, $again->identifiers, $again->needs]);
        $this->assertEqualsCanonicalizing([PartyRole::COMPETITOR, PartyRole::SUPPLIER], $this->unattended($this->ours, fn () => StrategyPartyRole::query()->where('strategy_party_id', $again->id)->pluck('role')->all()));
        $this->assertTrue($site->is($this->found(['name' => 'Another name', 'identifiers' => ['vat' => '٣٠٠ ١١١']])));

        // Millions have a page there. Only the page says who.
        $page = $this->found(['name' => 'Musk Lane', 'address' => 'https://www.instagram.com/Musk.Lane/?hl=en']);
        $this->assertNull($page->domain);
        $this->assertTrue($page->is($this->found(['name' => 'Musk', 'address' => 'instagram.com/musk.lane'])));
        $this->assertFalse($page->is($this->found(['name' => 'Oud Lane', 'address' => 'https://instagram.com/oud.lane'])));
    }

    #[Test]
    public function a_number_of_a_register_counts_only_inside_one_country_and_two_firms_may_share_a_site(): void
    {
        $here = $this->found(['name' => 'First', 'identifiers' => ['register' => '1010'], 'markets' => ['KW']]);
        $this->assertFalse($here->is($this->found(['name' => 'Second', 'identifiers' => ['register' => '1010'], 'markets' => ['SA']])));
        $this->assertTrue($here->is($this->found(['name' => 'First again', 'identifiers' => ['register' => '1010'], 'markets' => ['KW', 'AE']])));

        $mall = $this->found(['name' => 'Third', 'address' => 'https://both.example', 'identifiers' => ['vat' => '7']]);
        $this->assertFalse($mall->is($this->found(['name' => 'Fourth', 'address' => 'https://both.example', 'identifiers' => ['vat' => '8']])));
    }

    #[Test]
    public function what_is_ours_is_no_stranger(): void
    {
        $this->write([
            Section::BRANDS => [
                new Statement('b1', ['name' => 'Rosalie', 'name_ar' => 'روزالي', 'role' => 'owner'], Standing::OWNER_STATED),
                new Statement('b2', ['name' => 'Traded Brand', 'role' => 'reseller'], Standing::OWNER_STATED),
            ],
            Section::ASSETS => [new Statement('s1', ['kind' => 'site', 'address' => 'https://rosalie.example'], Standing::OWNER_STATED)],
            Section::ALIASES => [new Statement('l1', ['of' => 'b1', 'name' => 'Rosaly'], Standing::OWNER_STATED)],
        ]);

        foreach ([
            'address' => ['name' => 'Some shop', 'address' => 'https://shop.rosalie.example.', 'expect' => null],
            'the address itself' => ['name' => 'Some shop', 'address' => 'https://www.rosalie.example/shop', 'expect' => 'address'],
            'the brand' => ['name' => 'ROSALIE', 'expect' => 'name'],
            'the brand in Arabic' => ['name' => 'روزالى', 'expect' => 'name'],
            'another way to write it' => ['name' => 'Rosaly', 'expect' => 'name'],
            'the company' => ['name' => $this->ours->name, 'expect' => 'name'],
            'a brand we only trade in' => ['name' => 'Traded Brand', 'expect' => null],
        ] as $case => $its) {
            $why = $this->whyNot(array_diff_key($its, ['expect' => 1]));
            $this->assertSame($its['expect'] === null ? null : 'strategy_core.party_is_ours.'.$its['expect'], $why?->key, $case);
        }

        $this->assertNull($this->found(['name' => 'Rosalie']));

        // Our name with an address of its own is a question and no answer.
        $asks = $this->found(['name' => 'Rosalie', 'address' => 'https://rosalie-shop.example']);
        $this->assertSame([Confidence::LOW, 'strategy_core.party_is_ours.only_named_like_it'], [$asks->confidence['level'], $asks->confidence['because'][0]['key'] ?? null]);
    }

    #[Test]
    public function what_was_only_guessed_calls_nobody_ours_and_what_the_profile_leaves_out_is_left_out(): void
    {
        $this->write([
            Section::BRANDS => [new Statement('b1', ['name' => 'Guessed', 'role' => 'owner'], Standing::INFERRED)],
            Section::EXCLUSIONS => [
                new Statement('x1', ['kind' => 'party', 'name' => 'Old Partner'], Standing::OWNER_STATED),
                new Statement('x2', ['kind' => 'domain', 'name' => 'left-out.example'], Standing::OWNER_STATED),
            ],
        ]);

        $this->assertNull($this->whyNot(['name' => 'Guessed']));
        $this->assertSame('strategy_core.party_is_ours.excluded', $this->whyNot(['name' => 'old partner', 'address' => 'https://old.example'])?->key);
        $this->assertSame('strategy_core.party_is_ours.excluded', $this->whyNot(['name' => 'Anybody', 'address' => 'https://www.left-out.example/about'])?->key);
        $this->assertNull($this->found(['name' => 'Anybody', 'address' => 'https://left-out.example']));
    }

    /** Unattended work does not know whose the other companies are, and nobody is told of one they do not hold. */
    #[Test]
    public function another_company_of_the_same_owner_is_known_to_whoever_holds_it_and_to_nobody_else(): void
    {
        $its = ['name' => $this->twoBooks->name];
        $party = $this->found($its);
        $this->assertNotNull($party);

        $alone = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $book = app(PartyBook::class);
        $why = fn ($reader) => $this->readingAs($reader, fn () => $book->whyLeftOut($this->known(), $this->draft($its)));

        $this->assertSame('strategy_core.party_is_ours.company', $why($this->owner)?->key);
        $this->assertNull($why($alone));
        $this->assertSame([(int) $party->id], array_keys($this->readingAs($this->owner, fn () => $book->companiesOf($this->owner, [$party]))));
        $this->assertSame([], $this->readingAs($alone, fn () => $book->companiesOf($alone, [$party])));
    }

    #[Test]
    public function what_a_person_decided_stays_when_the_same_party_is_found_again(): void
    {
        $its = ['name' => 'Amber House', 'address' => 'https://amber-house.example'];
        $party = $this->found($its);
        $book = app(PartyBook::class);
        $this->unattended($this->ours, fn () => $book->exclude($party, $this->owner, 'Closed'));

        $again = $this->found(['aliases' => ['Amber']] + $its);
        $this->assertSame([(int) $party->id, StrategyParty::EXCLUDED, []], [(int) $again->id, $again->state, $again->aliases]);

        $stays = $this->found(['name' => 'Amber Group', 'address' => 'https://amber.example']);
        $goes = $this->found(['name' => 'Amber Shop', 'address' => 'https://amber-shop.example', 'markets' => ['KW']]);
        $merged = $this->unattended($this->ours, fn () => $book->merge($stays, $goes, $this->owner, 'One firm'));
        $this->assertSame([['Amber Shop'], ['KW']], [$merged->aliases, $merged->markets]);
        $this->assertTrue($stays->is($this->found(['name' => 'Amber Shop', 'address' => 'https://amber-shop.example'])));
    }

    #[Test]
    public function what_one_role_rests_on_is_not_told_by_a_find_that_may_be_read_without_it(): void
    {
        $its = ['name' => 'Amber House', 'address' => 'https://amber-house.example'];
        $open = Said::of('strategy_core.party_may_be.same_site');
        $closed = Said::of('strategy_core.party_may_be.same_name');
        $party = $this->found(['roles' => [PartyRole::COMPETITOR => [$open]]] + $its);
        $this->found(['roles' => [PartyRole::COMPETITOR => [$closed]], 'needs' => [P::FINANCE_VIEW_PROFIT]] + $its);

        $role = $this->unattended($this->ours, fn () => StrategyPartyRole::query()->where('strategy_party_id', $party->id)->sole());
        $this->assertSame([$open->key], array_column($role->why, 'key'));
    }

    #[Test]
    public function what_a_party_was_concluded_from_is_read_only_by_whoever_may_read_all_of_it(): void
    {
        $closed = ['name' => 'Known inside as Amber', 'aliases' => ['Inside name'], 'identifiers' => ['vat' => '77'], 'markets' => ['OM'], 'roles' => [PartyRole::COMPETITOR => [Said::of('strategy_core.because.own_records')]], 'needs' => [P::FINANCE_VIEW_PROFIT], 'confidence' => Confidence::of(Confidence::HIGH, Said::of('strategy_core.because.own_records'))];
        $told = fn (StrategyParty $one): array => [$one->needs, $one->aliases, $one->identifiers, $one->markets, $one->confidence['level'], array_column($one->confidence['because'], 'key')];
        $open = [[], [], [], [], Confidence::MEDIUM, ['strategy_core.party_may_be.same_name']];

        // Known to everybody, and found again by what not everybody may see.
        $its = ['name' => 'Amber House', 'address' => 'https://amber-house.example'];
        $party = $this->found($its);
        $this->found($closed + $its);
        $this->assertSame($open, $told($party->refresh()));

        // The other way round: found again without it, they are known by what that find says, and by their name.
        $its = ['name' => 'Oud Lane', 'address' => 'https://oud-lane.example'];
        $hidden = $this->found(['name' => 'Oud Lane'] + $closed + $its);
        $this->assertSame([P::FINANCE_VIEW_PROFIT], $hidden->needs);
        $this->assertNull($this->readingAs($this->insider, fn () => StrategyParty::query()->find($hidden->id)));
        $given = $this->readingAs($this->insider, fn () => app(PartyBook::class)->suggest($this->known(), $this->draft($its)));
        $this->assertTrue($hidden->is($given));
        $this->assertSame($open, $told($given));
        $this->assertSame([[]], $this->readingAs($this->insider, fn () => StrategyPartyRole::query()->where('strategy_party_id', $hidden->id)->pluck('why')->all()));
    }

    #[Test]
    public function a_party_a_reader_may_not_read_is_not_handed_to_them_and_they_are_told_that_it_is_known(): void
    {
        $its = ['name' => 'Amber House', 'address' => 'https://amber-house.example'];
        $party = $this->found($its + ['needs' => [P::FINANCE_VIEW_PROFIT]]);
        $book = app(PartyBook::class);
        $this->unattended($this->ours, fn () => $book->confirm($party, $this->owner));

        $this->assertNull($this->readingAs($this->insider, fn () => $book->suggest($this->known(), $this->draft($its))));
        $this->assertSame('strategy_core.party_is_ours.withheld', $this->readingAs($this->insider, fn () => $book->whyLeftOut($this->known(), $this->draft($its)))?->key);
        $this->assertTrue($party->is($this->readingAs($this->owner, fn () => $book->suggest($this->known(), $this->draft($its)))));
        $this->assertSame([P::FINANCE_VIEW_PROFIT], $party->refresh()->needs);
    }

    /** The second person has the page open since before the first one joined them. */
    #[Test]
    public function two_people_who_join_the_same_two_parties_leave_one_that_counts(): void
    {
        [$one, $other] = [$this->found(['name' => 'One', 'address' => 'https://one.example']), $this->found(['name' => 'Other', 'address' => 'https://other.example'])];
        $book = app(PartyBook::class);
        [$oneBefore, $otherBefore] = [$one->fresh(), $other->fresh()];
        $this->unattended($this->ours, fn () => $book->merge($one, $other, $this->owner, 'One firm'));

        foreach ([
            fn () => $book->merge($otherBefore, $oneBefore, $this->owner, 'One firm'),
            fn () => $book->merge($oneBefore, $otherBefore, $this->owner, 'Again'),
            fn () => $book->confirm($otherBefore, $this->owner),
            fn () => $book->reject($otherBefore, $this->owner, 'Not them'),
        ] as $late) {
            try {
                $this->unattended($this->ours, $late);
                $this->fail('What was joined was decided about once more.');
            } catch (RefusedInBoth $refused) {
                $this->assertSame([__('strategy_core.party_is_merged', [], 'en'), __('strategy_core.party_is_merged', [], 'ar')], [$refused->getMessage(), $refused->arabic]);
            }
        }

        $this->assertSame([[StrategyParty::SUGGESTED, null], [StrategyParty::MERGED, (int) $one->id]], [[$one->refresh()->state, $one->merged_into_id], [$other->refresh()->state, $other->merged_into_id]]);
        $this->assertTrue($one->is($this->found(['name' => 'Other', 'address' => 'https://other.example'])));
    }

    #[Test]
    public function what_a_party_was_and_what_speaks_for_it_goes_to_the_one_it_is_joined_to_and_everybody_hears_of_it(): void
    {
        $heard = new class implements HearsOfAChange
        {
            /** @var list<Change> */
            public array $told = [];

            public function changed(LegalEntity $company, Change $change): void
            {
                $this->told[] = $change;
            }
        };
        $this->app->instance('a listener', $heard);
        $this->app->tag('a listener', HearsOfAChange::class);
        [$site, $name, $records] = array_map(Said::of(...), ['strategy_core.party_may_be.same_site', 'strategy_core.party_may_be.same_name', 'strategy_core.because.own_records']);
        $stays = $this->found(['name' => 'One', 'address' => 'https://one.example', 'roles' => [PartyRole::COMPETITOR => [$site]]]);
        $goes = $this->found(['name' => 'Other', 'address' => 'https://other.example', 'roles' => [PartyRole::COMPETITOR => [$name]]]);
        $this->found(['name' => 'Other', 'address' => 'https://other.example', 'roles' => [PartyRole::SUPPLIER => [$records]], 'needs' => [P::FINANCE_VIEW_PROFIT]]);

        $this->unattended($this->ours, function () use ($stays, $goes): void {
            $desk = app(EvidenceDesk::class);
            $desk->attach($goes, $desk->keep($this->ours, new EvidenceDraft(EvidenceKind::STATEMENT, ['text' => 'We buy from them', 'by' => $this->owner->id], Standing::OWNER_STATED, needs: [P::FINANCE_VIEW_PROFIT])), EvidenceKind::CONTRADICTS);
            app(PartyBook::class)->merge($stays, $goes, $this->owner, 'One firm');
        });

        $roles = $this->unattended($this->ours, fn () => StrategyPartyRole::query()->where('strategy_party_id', $stays->id)->orderBy('id')->get()
            ->map(static fn (StrategyPartyRole $one): array => [$one->role, array_column($one->why, 'key'), $one->needs])->all());
        $this->assertSame([[PartyRole::COMPETITOR, [$site->key, $name->key], []], [PartyRole::SUPPLIER, [$records->key], [P::FINANCE_VIEW_PROFIT]]], $roles);

        $rests = fn ($reader) => $this->readingAs($reader, fn () => app(EvidenceDesk::class)->of($stays, $reader));
        $this->assertSame([EvidenceKind::CONTRADICTS], $rests($this->owner)->rows->pluck('role')->all());
        $this->assertSame([0, true], [$rests($this->insider)->rows->count(), $rests($this->insider)->withheld]);
        $this->assertSame([[Change::PARTY, (int) $goes->id, ['party:'.$stays->id]]], array_map(static fn (Change $one): array => [$one->kind, $one->recordId, $one->about], $heard->told));
    }

    #[Test]
    public function a_number_of_ours_is_ours_among_numbers_of_its_kind_and_in_the_country_of_its_register(): void
    {
        $this->ours->forceFill(['country_code' => 'KW', 'registration_number' => '10101', 'tax_identification_number' => '300-55'])->save();
        $number = 'strategy_core.party_is_ours.number';

        foreach ([
            'our register' => [['register' => '10 101'], ['SA', 'kw'], 'Some shop', $number],
            'the register of another country' => [['register' => '10101'], ['SA'], 'Some shop', null],
            'a number a marketplace gave them' => [['marketplace' => '10101'], ['KW'], 'Some shop', null],
            'our number for tax' => [['vat' => '30055'], [], 'Some shop', $number],
            'our register as a number for tax' => [['vat' => '10101'], ['KW'], 'Some shop', null],
            'nobody says where' => [['register' => '10101'], [], 'Some shop', null],
            'nobody says where, and it has our name' => [['register' => '10101'], [], $this->ours->name, $number],
        ] as $case => [$identifiers, $markets, $name, $expected]) {
            $this->assertSame($expected, $this->whyNot(['name' => $name, 'address' => 'https://some-shop.example', 'identifiers' => $identifiers, 'markets' => $markets])?->key, $case);
        }

        // The same for the other companies of whoever reads.
        $party = $this->found(['name' => 'Some shop', 'identifiers' => ['register' => '20202'], 'markets' => ['SA']]);
        $of = fn (string $country): array => array_keys($this->readingAs($this->owner, function () use ($party, $country): array {
            $this->twoBooks->forceFill(['country_code' => $country, 'registration_number' => '20202'])->save();

            return app(PartyBook::class)->companiesOf($this->owner, [$party]);
        }));
        $this->assertSame([[], [(int) $party->id]], [$of('AE'), $of('SA')]);
    }

    #[Test]
    public function our_name_at_another_address_stays_a_question_however_often_it_is_found(): void
    {
        $its = ['name' => $this->ours->name, 'address' => 'https://another-rosalie.example'];
        $this->found($its);
        $this->assertSame(['strategy_core.party_is_ours.only_named_like_it'], array_column($this->found($its)->confidence['because'], 'key'));
    }

    #[Test]
    public function an_address_is_compared_without_what_says_nothing_of_whose_it_is(): void
    {
        $this->assertSame('apps.apple.com/kw/app/id1', PublicPlace::of('https://apps.apple.com/kw/app/id1?uo=4')->whole);
        $this->assertSame('play.google.com/store/apps/details?id=one.app', PublicPlace::of('https://play.google.com/store/apps/details?hl=ar&id=one.app')->whole);
        $this->assertSame('shop.example', PublicPlace::of('HTTPS://WWW.Shop.Example./index.html')->whole);
        $this->assertTrue(PublicPlace::of('https://www.amazon.com.sa/stores/one')->isShared);
        $this->assertFalse(PublicPlace::of('https://box.example')->isShared);
        $this->assertFalse(PublicPlace::of('https://instagram.com')->saysWho());

        foreach ([null, '', 'mailto:somebody', 'ftp://shop.example', 'a shop'] as $none) {
            $this->assertNull(PublicPlace::of($none), (string) $none);
        }
    }

    /** @param  array<string, mixed>  $its */
    private function draft(array $its): PartyDraft
    {
        return new PartyDraft(...$its + ['foundBy' => 'rivals', 'roles' => [PartyRole::COMPETITOR => []], 'confidence' => Confidence::of(Confidence::MEDIUM, Said::of('strategy_core.party_may_be.same_name'))]);
    }

    /** @param  array<string, mixed>  $its */
    private function found(array $its): ?StrategyParty
    {
        return $this->unattended($this->ours, fn () => app(PartyBook::class)->suggest($this->known(), $this->draft($its))?->refresh());
    }

    /** @param  array<string, mixed>  $its */
    private function whyNot(array $its): ?Said
    {
        return $this->unattended($this->ours, fn () => app(PartyBook::class)->whyLeftOut($this->known(), $this->draft($its)));
    }

    /** @param  array<string, list<Statement>>  $sections */
    private function write(array $sections): void
    {
        $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, $sections, $this->owner));
    }

    private function known(): Knowledge
    {
        return $this->unattended($this->ours, fn () => app(CompanyKnowledge::class)->of($this->ours));
    }
}
