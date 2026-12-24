<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Look;

use App\Domain\Legal\Documents\Contracts\ContractPlaces;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Discovery\Aim;
use App\Domain\Strategy\Discovery\AskedWord;
use App\Domain\Strategy\Discovery\QuerySanitiser;
use App\Domain\Strategy\Discovery\Question;
use App\Domain\Strategy\Discovery\ResearchPlan;
use App\Domain\Strategy\Discovery\ResearchPlanner;
use App\Domain\Strategy\Discovery\ResearchRuns;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Parties\PartyDraft;
use App\Domain\Strategy\Profile\Registers\OfferBook;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Watching\Watchlists;
use App\Domain\Strategy\Watching\WatchVisits;
use App\Models\ComplianceRecord;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalCase;
use App\Models\LegalContractText;
use App\Models\LegalContractTextVersion;
use App\Models\LegalEntityFact;
use App\Models\StrategySearch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksAround;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/** What may be said to a search service, and what never is. */
final class WordsThatLeaveTest extends TestCase
{
    use LooksAround;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        $this->web([]);
    }

    #[Test]
    public function a_search_is_made_of_public_words_a_common_word_and_a_place_and_says_where_each_is_from(): void
    {
        $this->profile($this->ours, self::aShop());
        $plan = $this->plan(new Aim('supplier', languages: ['en']));
        $words = array_map(static fn (Question $one): string => $one->words(), $plan->questions);

        $this->assertContains('Cosmetics retail supplier Kuwait', $words);
        $this->assertContains('Lipstick wholesale Kuwait', $words);
        $this->assertStringNotContainsString('Winter serum', implode(' ', $words), 'What is not marked as public stays here.');
        $this->assertSame([AskedWord::PROFILE, AskedWord::VOCABULARY, AskedWord::PLACE], array_map(static fn (AskedWord $one): string => $one->from, $plan->questions[0]->parts));
        $this->assertSame('activity:1', $plan->questions[0]->parts[0]->key);
    }

    #[Test]
    public function an_arabic_search_is_arabic_as_a_whole(): void
    {
        $this->profile($this->ours, self::aShop());

        $this->assertSame('بيع مستحضرات التجميل متجر إلكتروني الكويت', $this->plan(new Aim('competitor', languages: ['ar']))->questions[0]->words());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function whatDoesNotLeave(): array
    {
        return [
            'an amount' => ['lipstick sales 45,000 KWD', QuerySanitiser::FIGURE],
            'an amount in Arabic digits' => ['مبيعات ٤٥٠٠٠ دينار', QuerySanitiser::FIGURE],
            'an address of somebody' => ['write to buyer@example.test', QuerySanitiser::CONTACT],
            'a customer' => ['shops like Layan Trading House', QuerySanitiser::PRIVATE_NAME],
            'a customer in other letters' => ['LAYAN  trading-house offers', QuerySanitiser::PRIVATE_NAME],
            'a product nobody marked as public' => ['reviews of winter serum', QuerySanitiser::PRIVATE_NAME],
            'a customer with a sign in the name, as it stands in the books' => ['Al-Noor Clinic lipstick', QuerySanitiser::PRIVATE_NAME],
            'the same without the sign' => ['al noor clinic', QuerySanitiser::PRIVATE_NAME],
            'a customer with an ampersand' => ['Harlowe & Sons lipstick', QuerySanitiser::PRIVATE_NAME],
            'a customer with an accent and full stops' => ['cafe rose trading supplier', QuerySanitiser::PRIVATE_NAME],
            'a customer whose name has vowel signs' => ['عروض شركة النور للتجارة', QuerySanitiser::PRIVATE_NAME],
            'a customer without the word for a company, joined to a letter' => ['عروض لنور التجارة', QuerySanitiser::PRIVATE_NAME],
            'a customer of one word beside other words' => ['Zumurraat lipstick suppliers', QuerySanitiser::PRIVATE_NAME],
            'a customer written as one word' => ['LayanTradingHouse', QuerySanitiser::PRIVATE_NAME],
            'a customer beside somebody everybody can find' => ['Lamia Beauty and Layan Trading House', QuerySanitiser::PRIVATE_NAME],
            'a customer whose name holds a public word' => ['Lipstick Corner', QuerySanitiser::PRIVATE_NAME],
            'a product that is in the books and nowhere else' => ['Zephyrix Night Serum price', QuerySanitiser::PRIVATE_NAME],
            'a product written as one word' => ['winterserum launch', QuerySanitiser::PRIVATE_NAME],
            'a market that is planned' => ['expansion saudi arabia', QuerySanitiser::PRIVATE_NAME],
            'the same in Arabic' => ['التوسع في السعودية', QuerySanitiser::PRIVATE_NAME],
            'another company of the owner' => ['Gulf Harbour new shop', QuerySanitiser::PRIVATE_NAME],
            'a number to call in groups' => ['call 99 88 77 66', QuerySanitiser::FIGURE],
            'a share without its sign' => ['margin 38', QuerySanitiser::FIGURE],
            'a share in words' => ['margin of 8 per cent', QuerySanitiser::FIGURE],
            'a share in Arabic words' => ['هامش ٨ بالمئة', QuerySanitiser::FIGURE],
            'an amount in short' => ['lipstick sales 45k', QuerySanitiser::FIGURE],
            'a large amount in short' => ['sales 1.2m', QuerySanitiser::FIGURE],
            'the currency in short behind it' => ['sales 5 KD', QuerySanitiser::FIGURE],
            'the currency in short before it' => ['sales KD 5', QuerySanitiser::FIGURE],
            'the currency in short in Arabic' => ['مبيعات 5 د.ك', QuerySanitiser::FIGURE],
            'an amount in words' => ['revenue two million dinars', QuerySanitiser::FIGURE],
            'an amount in Arabic words' => ['مبيعات خمسة آلاف دينار', QuerySanitiser::FIGURE],
            'somebody who sells for the company' => ['Yara Al-Sabti lipstick', QuerySanitiser::PRIVATE_NAME],
            'somebody who buys for it' => ['ask badr al otaibi', QuerySanitiser::PRIVATE_NAME],
            'somebody who works here' => ['Huda Marzouq cosmetics', QuerySanitiser::PRIVATE_NAME],
            'an employee in the register' => ['منى الراشد خبيرة تجميل', QuerySanitiser::PRIVATE_NAME],
            'somebody who runs the company' => ['Saleh Al Mutairi investments', QuerySanitiser::PRIVATE_NAME],
            'the other side of a contract' => ['Borealis Cold Stores rent', QuerySanitiser::PRIVATE_NAME],
            'the other side of a case' => ['Zenobia fit-out reviews', QuerySanitiser::PRIVATE_NAME],
            'the other side in a paper' => ['who is Quillfeather Logistics', QuerySanitiser::PRIVATE_NAME],
            'the other side of a contract that is being written' => ['Marlowe Kiosks prices', QuerySanitiser::PRIVATE_NAME],
            'an address of mail in words' => ['buyer at example.test', QuerySanitiser::CONTACT],
            'a whole paragraph' => [str_repeat('lipstick for every day ', 12), QuerySanitiser::TOO_LONG],
        ];
    }

    #[Test]
    #[DataProvider('whatDoesNotLeave')]
    public function what_is_not_public_stops_the_question_and_says_why(string $typed, string $why): void
    {
        $this->aCompanyWithMuchToKeep();
        $this->searchFinds(['' => []]);
        $aim = new Aim('competitor', words: [$typed]);

        $this->assertSame([['text' => $typed, 'why' => $why]], $this->plan($aim)->stopped);
        [$run, $problems] = $this->unattended($this->ours, fn () => app(ResearchRuns::class)->start($this->known($this->ours), $aim, null));
        $this->assertSame([null, [$why]], [$run, $problems]);
        $this->assertCount(0, $this->searched);
        $this->assertSame(0, $this->unattended($this->ours, fn () => StrategySearch::query()->count()), 'What was stopped is not kept as a search.');
    }

    #[Test]
    public function what_was_public_when_it_was_planned_and_is_not_any_more_is_kept_back(): void
    {
        $shop = self::aShop();
        $this->profile($this->ours, $shop);
        $this->searchFinds(['' => []]);
        [$run] = $this->unattended($this->ours, fn () => app(ResearchRuns::class)->start($this->known($this->ours), new Aim('supplier', about: ['offer:1'], languages: ['en']), null));
        $shop[Section::OFFERS][0] = self::said('offer:1', ['name' => 'Lipstick', 'kind' => 'product'], isPublic: false);
        $this->profile($this->ours, $shop);
        $this->unattended($this->ours, fn () => app(ResearchRuns::class)->carryOn($run, $this->known($this->ours), now()->addMinutes(2)));

        $this->assertCount(0, $this->searched);
        $kept = $this->unattended($this->ours, fn () => StrategySearch::query()->firstOrFail());
        $this->assertSame([StrategySearch::WITHHELD, null, []], [$kept->state, $kept->words, $kept->origin]);
    }

    #[Test]
    public function an_address_is_read_only_where_anybody_can_open_it(): void
    {
        $this->profile($this->ours, self::aShop());

        foreach (['http://10.0.0.4/prices', 'https://user:secret@shop.example.test/', 'https://localhost/x', 'our price list'] as $address) {
            $this->assertSame(['address_not_public'], $this->plan(new Aim('competitor', seeds: [$address]))->problems, $address);
        }

        $this->assertSame(['https://shop.example.test/about'], $this->plan(new Aim('competitor', seeds: ['https://shop.example.test/about']))->seeds);
    }

    #[Test]
    public function without_a_public_word_nothing_is_asked(): void
    {
        $this->profile($this->ours, [Section::ACTIVITIES => [self::said('activity:1', ['name' => 'Cosmetics'], isPublic: false)]]);
        $this->assertSame(['nothing_is_public'], $this->plan(new Aim('competitor'))->problems);
        $this->assertSame(['profile_says_too_little'], $this->unattended($this->twoBooks, fn () => app(ResearchPlanner::class)->plan($this->known($this->twoBooks), new Aim('competitor')))->problems);
    }

    #[Test]
    public function a_market_the_profile_leaves_out_is_not_looked_in(): void
    {
        $this->profile($this->ours, [...self::aShop(), Section::EXCLUSIONS => [self::said('exclusion:1', ['kind' => 'market', 'name' => 'Qatar'])]]);
        $places = static fn (ResearchPlan $plan): array => array_values(array_unique(array_map(static fn (Question $one): ?string => $one->country, $plan->questions)));

        $this->assertSame(['KW'], $places($this->plan(new Aim('supplier', countries: ['QA', 'KW']))));
    }

    /** @return array<string, array{0: string}> */
    public static function whatMayBeSaid(): array
    {
        return [
            'a public product with a model in its name' => ['Lipstick S24 reviews'],
            'a size that is part of a word' => ['face cream 50ml'],
            'somebody everybody can find' => ['Lamia Beauty lipstick'],
            'everyday words, though a customer is called by one of them' => ['online shop trends in Kuwait'],
            'words that are only alike' => ['noor and layan as names'],
            'a first name somebody here has as well' => ['huda beauty lipstick'],
            'an authority the company has a case with' => ['Invented Customs Office lipstick rules'],
        ];
    }

    #[Test]
    #[DataProvider('whatMayBeSaid')]
    public function what_everybody_says_goes_out(string $typed): void
    {
        $this->aCompanyWithMuchToKeep();

        $this->assertSame([], $this->plan(new Aim('competitor', words: [$typed]))->stopped);
    }

    /** @return array<string, array{0: string, 1: string|null}> */
    public static function addresses(): array
    {
        return [
            'an amount asked for' => ['https://shop.example.test/search?q=sales+45000+KWD', QuerySanitiser::FIGURE],
            'a share asked for' => ['https://shop.example.test/?margin=38%25', QuerySanitiser::FIGURE],
            'a number to call' => ['https://shop.example.test/?tel=96599887766', QuerySanitiser::FIGURE],
            'an address of mail in signs of signs' => ['https://shop.example.test/?mail=buyer%2540example.test', QuerySanitiser::CONTACT],
            'a customer asked for' => ['https://shop.example.test/?q=Al-Noor+Clinic', QuerySanitiser::PRIVATE_NAME],
            'a customer in signs of signs' => ['https://shop.example.test/?q=Layan%2520Trading%2520House', QuerySanitiser::PRIVATE_NAME],
            'a customer of one word asked for' => ['https://shop.example.test/?q=zumurraat', QuerySanitiser::PRIVATE_NAME],
            'a customer as the name of a site' => ['https://layan-trading-house.example.test/', QuerySanitiser::PRIVATE_NAME],
            'a product nobody has seen as the name of a site' => ['https://winter-serum.example.test/', QuerySanitiser::PRIVATE_NAME],
            'what a site counts by' => ['https://shop.example.test/p/lipstick-4500?id=45001&page=12&variant=44012345678', null],
            'the page of somebody who works here' => ['https://people.example.test/in/huda-marzouq', QuerySanitiser::PRIVATE_NAME],
            'the site of whoever a contract is with' => ['https://borealis-cold-stores.example.test/about', null],
            'a page under the name somebody goes by' => ['https://www.tiktok.com/@lamia.beauty', null],
            'the site of a supplier, where it writes from' => ['https://rose-petal-supplies.example.com/prices', null],
            'a page with a product we also sell' => ['https://shop.example.test/zephyrix-night-serum', null],
        ];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function an_address_carries_nothing_out_that_words_may_not(string $address, ?string $why): void
    {
        $this->aCompanyWithMuchToKeep();
        $this->mirror('ours')->partner('Rose Petal Supplies', ['email' => 'orders@example.com']);

        $this->assertSame($why === null ? [] : [['text' => $address, 'why' => $why]], $this->plan(new Aim('competitor', seeds: [$address]))->stopped);
        [$item, $problems] = $this->unattended($this->ours, function () use ($address): array {
            $lists = app(Watchlists::class);

            return $lists->follow($lists->make($this->known($this->ours), ['name' => 'Rivals'], $this->owner), $this->known($this->ours), ['kind' => 'site', 'name' => 'A page', 'address' => $address], $this->owner);
        });
        $this->assertSame($why === null ? [] : [$why], $problems);
        $this->assertSame($why === null, $item !== null);
    }

    #[Test]
    public function what_the_company_keeps_to_itself_today_stays_here_before_the_profile_is_approved_again(): void
    {
        $this->aCompanyWithMuchToKeep();
        $typed = fn (string $text): ?string => $this->unattended($this->ours, fn () => app(QuerySanitiser::class)->whyNotTyped($this->known($this->ours), $text));
        $this->assertNull($typed('Moonlit Balm packaging'));

        $this->unattended($this->ours, fn () => app(OfferBook::class)->enter($this->ours, ['name' => 'Moonlit Balm', 'kind' => 'product'], 'person', $this->owner));
        $this->assertSame(QuerySanitiser::PRIVATE_NAME, $typed('Moonlit Balm packaging'));
    }

    #[Test]
    public function a_market_that_is_planned_is_not_named_from_a_list_either(): void
    {
        $this->aCompanyWithMuchToKeep();
        $plan = $this->plan(new Aim('supplier', countries: ['SA', 'QA']));

        $this->assertSame([[], [QuerySanitiser::NOT_PUBLIC]], [$plan->questions, $plan->problems]);
        $this->assertNotSame([], $this->plan(new Aim('supplier', countries: ['QA']))->questions);
    }

    #[Test]
    public function whoever_does_not_hold_another_company_of_the_owner_cannot_send_its_name_and_reads_the_same_answer(): void
    {
        $this->aCompanyWithMuchToKeep();
        $this->actingAs($this->letInto($this->userWith(['strategy.view', 'strategy.view_sources', 'strategy.manage_watchlists'], [$this->books['ours']->id])));
        $ask = fn (string $typed): array => $this->postJson("/api/v1/strategy/companies/{$this->ours->id}/research/plan", ['kind' => 'partner', 'words' => [$typed]])->assertOk()->json('data.stopped.0.why');

        $this->assertSame($ask('Layan Trading House'), $ask('Gulf Harbour new shop'));
    }

    #[Test]
    public function an_address_that_was_typed_is_asked_about_again_before_it_is_opened(): void
    {
        $this->profile($this->ours, self::aShop());
        $this->web(['layan-trading-house.example.test/' => ['body' => '<title>One</title><p>Cosmetics</p>']]);
        $this->searchFinds(['' => []]);
        $address = 'https://layan-trading-house.example.test/';
        $who = $this->known($this->ours);
        [[$run], $item] = $this->unattended($this->ours, function () use ($who, $address): array {
            $lists = app(Watchlists::class);

            return [app(ResearchRuns::class)->start($who, new Aim('competitor', seeds: [$address], limits: ['searches' => 0]), null),
                $lists->follow($lists->make($who, ['name' => 'Rivals'], $this->owner), $who, ['kind' => 'site', 'name' => 'A page', 'address' => $address], $this->owner)[0]];
        });
        $this->mirror('ours')->partner('Layan Trading House');
        $this->unattended($this->ours, fn () => app(ResearchRuns::class)->carryOn($run, $who, now()->addMinutes(2)));
        $this->unattended($this->ours, fn () => app(WatchVisits::class)->visit($item->refresh()->load('watchlist'), $who));

        $this->assertSame([], $this->asked());
        $this->assertSame([StrategySearch::WITHHELD, QuerySanitiser::PRIVATE_NAME], [$item->last_state, $item->last_reason]);
    }

    /** Customers, products, a plan and a sister, and one competitor everybody can find. */
    private function aCompanyWithMuchToKeep(): void
    {
        $this->profile($this->ours, [...self::aShop(), Section::MARKETS => [
            self::said('market:1', ['country' => 'KW', 'state' => 'present']), self::said('market:2', ['country' => 'SA', 'state' => 'planned'], isPublic: false),
        ]]);
        $books = $this->mirror('ours');

        foreach (['Layan Trading House', 'Al-Noor Clinic', 'Harlowe & Sons', 'Café Rosé Trading Co. W.L.L.', 'شركة النُور للتجارة', 'مؤسسة نور التجارة', 'Zumurraat', 'Lipstick Corner', 'Online'] as $name) {
            $books->partner($name);
        }

        $books->product('Zephyrix Night Serum');
        $this->namesOnRecord($books);
        $this->unattended($this->ours, fn () => app(PartyBook::class)->suggest($this->known($this->ours), new PartyDraft(
            'Lamia Beauty', 'look', ['competitor' => []], Confidence::of(Confidence::LOW, Said::of('strategy_core.because.one_source')), address: 'https://lamia.example.test/',
        )));
    }

    /** Those who work here, those who run it, and the other sides of its contracts, papers and cases. */
    private function namesOnRecord(MirroredBooks $books): void
    {
        DB::table('sales_orders')->where('id', $books->order('S/1', '2026-06-01', [['subtotal' => '1.000']])->id)->update(['salesperson_name' => 'Yara Al-Sabti']);
        DB::table('purchase_orders')->where('id', $books->purchase('P/1', '2026-06-01', [['subtotal' => '1.000']])->id)->update(['user_name' => 'Badr Al-Otaibi']);
        User::factory()->create(['name' => 'Huda Marzouq']);
        $of = ['legal_entity_id' => $this->ours->id];
        $register = static fn (string $module, string $kind, array $names): bool => (new ComplianceRecord)->forceFill([...$of, 'module_key' => $module, 'kind' => $kind, 'label' => 'Invented', 'data' => [], 'personal_data' => $names, 'retain_until' => '2030-01-01'])->save();
        $register('employment', 'workforce_document', ['person_name' => 'منى الراشد']);
        $register('contracts', 'contract', ['parties' => [$this->ours->name, 'Borealis Cold Stores']]);
        $country = Jurisdiction::query()->create(['code' => 'QA', 'level' => 'country', 'country_code' => 'QA', 'name' => 'Qatar']);
        $authority = LegalAuthority::query()->create(['jurisdiction_id' => $country->id, 'code' => 'INVENTED', 'name' => 'Invented Customs Office', 'kind' => 'customs']);

        foreach (['Zenobia Fit-Out', $authority->name] as $side) {
            LegalCase::query()->create([
                ...$of, 'type' => 'dispute', 'forum' => 'between_the_parties', 'posture' => 'brought_against_us', 'stage' => 'draft', 'counterparty' => $side, 'recorded_at' => now(),
                ...array_fill_keys(['title', 'title_ar', 'description', 'description_ar'], 'Invented'),
            ]);
        }

        foreach ([[LegalFactKey::DIRECTOR, 'Saleh Al-Mutairi'], [LegalFactKey::DOCUMENT_PARTY, 'Quillfeather Logistics']] as [$key, $name]) {
            LegalEntityFact::query()->create([...$of, 'fact_key' => $key, 'value' => ['name' => $name, 'role' => 'party'], 'provenance' => 'asserted', 'effective_from' => '2026-01-01', 'recorded_at' => now()]);
        }

        $template = LegalContractText::query()->create([...$of, 'kind' => 'template', 'contract_type' => 'service', 'language' => 'en', 'title' => 'Invented', 'title_ar' => 'Invented']);
        LegalContractTextVersion::query()->create([...$of, 'legal_contract_text_id' => $template->id, 'version' => 1, 'how' => 'filled', 'clauses' => [['key' => 'parties']], 'text_sha256' => str_repeat('0', 64), 'open_places' => 0, 'by_model' => 0,
            'gives_an_amount' => false, 'written_at' => now(), 'filled' => [['place' => ContractPlaces::OTHER_PARTY, 'name' => 'Other party', 'en' => 'Marlowe Kiosks', 'ar' => 'Marlowe Kiosks', 'from' => ['kind' => 'typed', 'id' => 1]]]]);
    }

    private function plan(Aim $aim): ResearchPlan
    {
        return $this->unattended($this->ours, fn () => app(ResearchPlanner::class)->plan($this->known($this->ours), $aim));
    }
}
