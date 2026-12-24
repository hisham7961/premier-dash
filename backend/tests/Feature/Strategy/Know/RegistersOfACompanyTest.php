<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Know;

use App\Domain\Access\Permissions as P;
use App\Domain\Research\BoundedAllowance;
use App\Domain\Strategy\Parties\WhatIsOurs;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Registers\AssetBook;
use App\Domain\Strategy\Profile\Registers\AssetScout;
use App\Domain\Strategy\Profile\WorkingProfile;
use App\Jobs\Strategy\LookAtAnAsset;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** Brands with a role and its paper, offers with their price, and addresses that are ours because a person says so. */
final class RegistersOfACompanyTest extends TestCase
{
    use InventedWeb;
    use RefreshDatabase;
    use StrategyWorld;

    private User $keeper;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2027-06-15 09:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_PROFILE, P::STRATEGY_MANAGE_ASSETS]);
        $this->keeper = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_MANAGE_PROFILE, P::LEGAL_VIEW], [$this->books['ours']->id]);
    }

    private function at(LegalEntity $company, string $rest = ''): string
    {
        return "/api/v1/strategy/companies/{$company->id}/{$rest}";
    }

    private function paper(LegalEntity $company, ?string $until = null): LegalDocument
    {
        return $this->unattended($company, static fn (): LegalDocument => LegalDocument::query()->create([
            'legal_entity_id' => $company->id, 'classification' => 'contract', 'title' => 'Invented agency agreement', 'title_ar' => 'اتفاقية وكالة مخترعة',
            'version' => 1, 'state' => 'active', 'legal_hold' => false, 'expires_on' => $until,
        ]));
    }

    private function asset(string $address, string $role = 'official'): StrategyAsset
    {
        $id = (int) $this->callAs($this->insider, 'POST', $this->at($this->ours, 'assets'), ['address' => $address, 'kind' => 'website', 'role' => $role])->assertCreated()->json('data.id');

        return $this->unattended($this->ours, static fn (): StrategyAsset => StrategyAsset::query()->findOrFail($id));
    }

    /** @return array{state: string, reason: string|null, found: int, supported: int, prices: int} */
    private function scout(StrategyAsset $asset): array
    {
        return $this->unattended($this->ours, fn (): array => app(AssetScout::class)->look(app(CompanyKnowledge::class)->of($this->ours), $asset, BoundedAllowance::forPages(10)));
    }

    #[Test]
    public function a_role_is_said_by_a_person_and_shown_by_a_paper(): void
    {
        $brand = (int) $this->callAs($this->keeper, 'POST', $this->at($this->ours, 'brands'), ['name' => 'Dune Rose', 'name_ar' => 'وردة الكثيب', 'is_public' => true])->assertCreated()->assertJsonPath('data.role', null)->json('data.id');
        $this->callAs($this->keeper, 'POST', $this->at($this->ours, 'brands'), ['name' => 'DUNE  ROSE'])->assertUnprocessable()->assertJsonPath('problems', ['said_already']);
        $roles = $this->at($this->ours, "brands/{$brand}/roles");
        $theirs = $this->paper($this->theirs);

        $this->callAs($this->keeper, 'POST', $roles, ['role' => 'agent', 'proof_type' => 'legal_document', 'proof_id' => $theirs->id])->assertUnprocessable()->assertJsonPath('problems', ['proof_not_found']);
        $this->callAs($this->keeper, 'POST', $roles, ['role' => 'agent', 'valid_from' => '2027-05-01', 'valid_to' => '2027-04-01'])->assertUnprocessable()->assertJsonPath('problems', ['ends_before_it_begins']);
        $this->callAs($this->keeper, 'POST', $roles, ['role' => 'agent', 'country' => 'KW', 'valid_from' => '2027-01-01', 'valid_to' => '2027-12-31'])->assertCreated()->assertJsonPath('data.role', 'agent')->assertJsonPath('data.roles.0.is_proven', false);

        $right = (int) $this->callAs($this->keeper, 'GET', $this->at($this->ours, "brands/{$brand}"))->assertOk()->assertJsonPath('data.rights.0.proof', null)->json('data.rights.0.id');
        // What was said is kept in words, and never by a code of ours.
        self::assertDoesNotMatchRegularExpression('/Dune Rose: (agent\b|strategy_know)/', (string) json_encode($this->callAs($this->keeper, 'GET', $this->at($this->ours, "brands/{$brand}"))->json('data.evidence')));
        $ours = $this->paper($this->ours);
        $this->callAs($this->keeper, 'GET', $this->at($this->ours, 'brands/proofs'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ours->id);
        $this->callAs($this->keeper, 'PATCH', "{$roles}/{$right}", ['proof_type' => 'legal_document', 'proof_id' => $ours->id])->assertOk()->assertJsonPath('data.roles.0.is_proven', true);

        // Who may not open the paper is told that there is one, and not which.
        $seen = $this->callAs($this->insider, 'GET', $this->at($this->ours, "brands/{$brand}"))->assertOk()->assertJsonPath('data.rights.0.is_proven', true)->assertJsonPath('data.rights.0.proof', null)->assertJsonPath('data.evidence.withheld', true);
        self::assertStringNotContainsString('agency agreement', (string) $seen->getContent());

        // Over on the last day of the year, whoever looks after that finds no role.
        CarbonImmutable::setTestNow('2028-01-02 09:00:00');
        self::assertSame([], $this->unattended($this->ours, fn (): array => app(WorkingProfile::class)->rolesOf($this->ours)));
    }

    #[Test]
    public function the_same_brand_has_another_role_in_another_company(): void
    {
        $roles = [];

        foreach ([[$this->ours, 'owner'], [$this->twoBooks, 'distributor']] as [$company, $role]) {
            $brand = (int) $this->callAs($this->insider, 'POST', $this->at($company, 'brands'), ['name' => 'Dune Rose'])->assertCreated()->json('data.id');
            $this->callAs($this->insider, 'POST', $this->at($company, "brands/{$brand}/roles"), ['role' => $role])->assertCreated();
            $roles[] = $this->callAs($this->insider, 'GET', $this->at($company, 'brands'))->assertOk()->assertJsonCount(1, 'data')->json('data.0.role');
        }

        self::assertSame(['owner', 'distributor'], $roles);
        $first = $this->unattended($this->ours, static fn (): int => (int) StrategyBrand::query()->sole()->id);
        $this->callAs($this->insider, 'GET', $this->at($this->twoBooks, "brands/{$first}"))->assertNotFound();
        $this->callAs($this->insider, 'PATCH', $this->at($this->twoBooks, "brands/{$first}"), ['name' => []])->assertNotFound();
        $this->callAs($this->insider, 'POST', $this->at($this->twoBooks, 'offers'), ['kind' => 'product', 'name' => 'Soap', 'strategy_brand_id' => $first])->assertUnprocessable()->assertJsonValidationErrors('strategy_brand_id');
    }

    #[Test]
    public function what_we_ask_is_said_and_a_page_that_asks_something_else_is_a_conflict(): void
    {
        $offers = $this->at($this->ours, 'offers');
        $this->callAs($this->insider, 'POST', $offers, ['kind' => 'product', 'name' => 'Night cream', 'gtin' => '4006381333932'])->assertUnprocessable()->assertJsonPath('problems', ['barcode_not_right']);
        $offer = (int) $this->callAs($this->insider, 'POST', $offers, ['kind' => 'product', 'name' => 'Night cream', 'gtin' => '4006381333931', 'sku' => 'NC-1', 'pack' => '50 ml'])->assertCreated()->json('data.id');
        $this->callAs($this->insider, 'POST', $offers, ['kind' => 'product', 'name' => 'Something else', 'gtin' => '4006381333931'])->assertUnprocessable()->assertJsonPath('problems', ['said_already']);
        $this->callAs($this->insider, 'POST', "{$offers}/{$offer}/prices", ['price' => '12.50', 'currency' => 'KWD', 'country' => 'KW'])->assertCreated()->assertJsonPath('data.value.price', '12.5');

        $asset = (int) $this->callAs($this->insider, 'POST', $this->at($this->ours, 'assets'), ['address' => 'https://rosalie.example.test/night-cream', 'kind' => 'product_page', 'strategy_offer_id' => $offer, 'country' => 'KW'])->assertCreated()->json('data.id');
        $this->web(['rosalie.example.test/night-cream' => ['body' => '<title>Night cream</title><script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"Night cream","offers":{"@type":"Offer","price":"14.000","priceCurrency":"KWD"}}</script><p>A cream for the night, for dry and tired skin.</p>']]);
        $told = $this->scout($this->unattended($this->ours, static fn (): StrategyAsset => StrategyAsset::query()->findOrFail($asset)));

        self::assertSame(['read', 1], [$told['state'], $told['prices']]);
        $shown = $this->callAs($this->insider, 'GET', "{$offers}/{$offer}")->assertOk()->assertJsonCount(2, 'data.published')->assertJsonPath('data.published.0.is_disputed', true)->assertJsonPath('data.realized', null);
        self::assertSame(['14', '12.5'], array_column(array_column($shown->json('data.published'), 'value'), 'price'));

        // The profile says that sources disagree, and names no price.
        $published = $this->unattended($this->ours, fn (): array => app(WorkingProfile::class)->of($this->ours))['offers'][0]->value['published'];
        self::assertSame([null, 'conflicting', 'KW'], [$published[0]['price'], $published[0]['standing'], $published[0]['country']]);
    }

    /** @return array<string, array{0: string, 1: string|null, 2: string}> */
    public static function addresses(): array
    {
        return [
            'an account' => ['https://www.instagram.com/Rosalie.Example/', null, 'instagram'],
            'a shop of a marketplace' => ['https://www.noon.com/kuwait-en/rosalie-example/', null, 'marketplace'],
            'an own site' => ['rosalie.example.test', 'website', 'website'],
            'the front page of a network' => ['https://www.instagram.com/', null, '!names_no_account'],
            'a post' => ['https://www.instagram.com/p/abc123/', null, '!names_no_account'],
            'another network' => ['https://www.tiktok.com/@rosalie', 'instagram', '!address_is_of_another_kind'],
            'a site as a network' => ['https://rosalie.example.test/', 'instagram', '!address_is_of_another_kind'],
            'with a password' => ['https://me:secret@rosalie.example.test/', 'website', '!address_not_read'],
            'not on the web' => ['ftp://rosalie.example.test/', 'website', '!address_not_read'],
        ];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function an_address_is_what_it_is(string $address, ?string $kind, string $becomes): void
    {
        [$read, $problems] = AssetBook::read($address, $kind);

        self::assertSame($becomes, $read['kind'] ?? '!'.implode(',', $problems));
    }

    #[Test]
    public function what_our_site_links_to_is_offered_and_never_taken_for_ours_by_itself(): void
    {
        $site = $this->asset('https://rosalie.example.test/');
        self::assertFalse($site->supported_by !== []);
        $this->web([
            'rosalie.example.test/' => ['body' => '<title>Rosalie</title><p>Everything for dry and tired skin, made with care in small batches.</p>
                <a href="https://www.instagram.com/rosalie.example/">Instagram</a><a href="https://www.instagram.com/p/abc/">A post</a>
                <a href="https://www.facebook.com/sharer/sharer.php?u=x">Share</a><a href="https://other.example.test/">A friend</a><a href="/contact">Contact</a>'],
            'rosalie.example.test/contact' => ['body' => '<title>Contact</title><p>Write to us whenever you like. Our commercial registration is number 98765432.</p>'],
        ]);
        $this->unattended($this->ours, fn () => $this->ours->forceFill(['registration_number' => '98765432'])->save());

        $told = $this->scout($site);

        self::assertSame(['read', 1], [$told['state'], $told['found']]);
        $found = $this->callAs($this->insider, 'GET', $this->at($this->ours, 'assets?state=proposed'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.kind', 'instagram')->assertJsonPath('data.0.found_from_id', $site->id);
        // On the contact page stands the number of the company, so the site has more than a word for it.
        self::assertCount(1, $site->fresh()->supported_by);

        // Turned down, it stays so however often the site is read.
        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'assets/decisions'), ['what' => 'refuse', 'ids' => [$found->json('data.0.id')], 'because' => 'Not ours'])->assertOk();
        self::assertSame(0, $this->scout($site->fresh())['found']);
        $this->callAs($this->insider, 'GET', $this->at($this->ours, 'assets?state=proposed'))->assertOk()->assertJsonCount(0, 'data');
        $this->callAs($this->insider, 'GET', $this->at($this->ours, 'assets/'.$found->json('data.0.id')))->assertOk()->assertJsonPath('data.state', 'refused')->assertJsonPath('data.history.0.because', 'Not ours');
    }

    #[Test]
    public function the_page_of_a_reseller_is_followed_and_is_not_ours(): void
    {
        $this->asset('https://rosalie.example.test/');
        $this->asset('https://seller.example.test/', 'reseller');
        $sections = $this->unattended($this->ours, fn (): array => app(WorkingProfile::class)->of($this->ours));

        self::assertCount(1, $sections['assets']);
        self::assertStringContainsString('rosalie.example.test', $sections['assets'][0]->value['address']);
        self::assertTrue(class_exists(WhatIsOurs::class));
    }

    #[Test]
    public function an_address_is_put_away_and_taken_back_and_is_read_when_somebody_asks(): void
    {
        Queue::fake();
        $site = $this->asset('https://rosalie.example.test/');
        $of = $this->at($this->ours, "assets/{$site->id}");
        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'assets'), ['address' => 'http://www.rosalie.example.test', 'kind' => 'store'])->assertUnprocessable()->assertJsonPath('problems', ['said_already']);
        $this->callAs($this->insider, 'PATCH', $of, ['address' => 'https://other.example.test/'])->assertUnprocessable()->assertJsonValidationErrors('address');
        $this->callAs($this->insider, 'PATCH', $of, ['looked_every' => 'week', 'language' => 'ar'])->assertOk()->assertJsonPath('data.looked_every', 'week');
        $this->callAs($this->insider, 'POST', $of.'/look')->assertStatus(202);
        Queue::assertPushed(LookAtAnAsset::class, fn (LookAtAnAsset $job): bool => $job->legalEntityId === (int) $this->ours->id && $job->assetId === (int) $site->id && $job->queue === 'research');

        foreach (['archive' => 'archived', 'restore' => 'confirmed'] as $what => $state) {
            $this->callAs($this->insider, 'POST', $this->at($this->ours, 'assets/decisions'), ['what' => $what, 'ids' => [$site->id]])->assertOk();
            $this->callAs($this->insider, 'GET', $of)->assertOk()->assertJsonPath('data.state', $state);
        }

        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'assets/decisions'), ['what' => 'refuse', 'ids' => [$site->id]])->assertUnprocessable()->assertJsonPath('problems', ['already_decided']);
        // The profile and the addresses are kept by whoever was given each.
        $this->callAs($this->keeper, 'PATCH', $of, ['language' => 'en'])->assertForbidden();
        $this->callAs($this->keeper, 'POST', $of.'/look')->assertForbidden();
    }

    #[Test]
    public function a_word_is_entered_without_an_address_and_is_no_address(): void
    {
        $word = (int) $this->callAs($this->insider, 'POST', $this->at($this->ours, 'assets'), ['kind' => 'keyword', 'name' => 'night cream', 'name_ar' => 'كريم ليلي', 'is_public' => true])->assertCreated()->assertJsonPath('data.address', null)->json('data.id');
        $this->callAs($this->insider, 'POST', $this->at($this->ours, 'assets'), ['kind' => 'keyword'])->assertUnprocessable()->assertJsonPath('problems', ['name_missing']);
        $this->callAs($this->insider, 'POST', $this->at($this->ours, "assets/{$word}/look"))->assertUnprocessable()->assertJsonPath('problems', ['has_no_address']);
        $this->callAs($this->insider, 'PATCH', $this->at($this->ours, "assets/{$word}"), ['name' => 'day cream'])->assertUnprocessable()->assertJsonPath('problems', ['word_is_its_name']);

        $sections = $this->unattended($this->ours, fn (): array => app(WorkingProfile::class)->of($this->ours));
        self::assertSame([null, 'keyword', true], [$sections['aliases'][0]->value['of'], $sections['aliases'][0]->value['kind'], $sections['aliases'][0]->isPublic]);
        self::assertSame(0, $this->unattended($this->ours, static fn (): int => StrategyProfileFact::query()->count() + StrategyOffer::query()->where('origin', Origin::BOOKS)->count()));
    }

    #[Test]
    public function addresses_stand_together_by_what_somebody_asks_for_and_name_their_brand(): void
    {
        $brand = (int) $this->callAs($this->insider, 'POST', $this->at($this->ours, 'brands'), ['name' => 'Rosalie'])->assertCreated()->json('data.id');

        foreach ([['a.example.test', 'SA', null], ['b.example.test', 'KW', $brand], ['c.example.test', null, null], ['d.example.test', 'KW', null]] as [$host, $country, $of]) {
            $this->callAs($this->insider, 'POST', $this->at($this->ours, 'assets'), ['address' => "https://{$host}", 'kind' => 'website', 'country' => $country, 'strategy_brand_id' => $of])->assertCreated();
        }

        $by = fn (string $what) => $this->callAs($this->insider, 'GET', $this->at($this->ours, 'assets?by='.$what))->assertOk();
        self::assertSame(['b.example.test', 'd.example.test', 'a.example.test', 'c.example.test'], array_column($by('country')->json('data'), 'host'));
        $by('brand')->assertJsonPath('data.0.brand', ['id' => $brand, 'name' => 'Rosalie', 'name_ar' => null])->assertJsonPath('data.1.brand', null)->assertJsonPath('meta.last_page', 1)->assertJsonPath('meta.per_page', 50);
        $this->callAs($this->insider, 'GET', $this->at($this->ours, 'assets?by=address'))->assertUnprocessable();

        // The bar over the page narrows it in its own words, and a brand opens with all that is under it.
        $this->callAs($this->insider, 'GET', $this->at($this->ours, "assets?brand=brand:{$brand}&activity=activity:retail"))->assertOk()->assertJsonPath('meta.total', 0);
        $this->callAs($this->insider, 'GET', $this->at($this->ours, "assets?brand=brand:{$brand}"))->assertOk()->assertJsonPath('meta.total', 1);
        $this->callAs($this->insider, 'GET', $this->at($this->ours, 'assets?brand=Rosalie'))->assertUnprocessable();

        foreach (['Soap', 'Night cream'] as $name) {
            $this->callAs($this->insider, 'POST', $this->at($this->ours, 'offers'), ['kind' => 'product', 'name' => $name, 'strategy_brand_id' => $brand])->assertCreated();
        }

        $this->callAs($this->insider, 'GET', $this->at($this->ours, "offers?brand=brand:{$brand}"))->assertOk()->assertJsonPath('meta.total', 2);
        $this->callAs($this->insider, 'GET', $this->at($this->ours, "brands?brand=brand:{$brand}"))->assertOk()->assertJsonPath('meta.total', 1);
        $this->callAs($this->insider, 'GET', $this->at($this->ours, "brands/{$brand}"))->assertOk()->assertJsonCount(2, 'data.offers')->assertJsonPath('data.offers.0.brand.name', 'Rosalie');
    }
}
