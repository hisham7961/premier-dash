<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Know;

use App\Domain\Access\Permissions as P;
use App\Domain\Research\BoundedAllowance;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Registers\AssetScout;
use App\Models\LegalDocument;
use App\Models\StrategyAsset;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\SaysWhoWeAre;
use Tests\TestCase;

/** A paper, a role and an address show something as long as they hold, and are told as ended from the day after. */
final class WhatHasEndedTest extends TestCase
{
    use InventedWeb;
    use RefreshDatabase;
    use SaysWhoWeAre;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2027-06-15 09:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_PROFILE, P::STRATEGY_MANAGE_ASSETS, P::STRATEGY_VIEW_FINANCE, P::LEGAL_VIEW]);
    }

    #[Test]
    public function a_role_is_proven_and_held_until_its_last_day_and_no_longer(): void
    {
        $paper = $this->unattended($this->ours, fn () => LegalDocument::query()->create(['legal_entity_id' => $this->ours->id, 'classification' => 'contract', 'title' => 'Agency', 'title_ar' => 'وكالة', 'version' => 1, 'state' => 'active', 'legal_hold' => false, 'expires_on' => '2027-07-01', 'expiry_provenance' => 'asserted']));
        [$one, $two] = array_map(fn (string $name): int => $this->go('POST', 'brands', ['name' => $name])->assertCreated()->json('data.id'), ['Dune Rose', 'Oud House']);
        $this->go('POST', "brands/{$one}/roles", ['role' => 'agent', 'proof_type' => 'legal_document', 'proof_id' => $paper->id])->assertCreated();
        $this->go('POST', "brands/{$two}/roles", ['role' => 'exclusive_distributor', 'valid_to' => '2027-06-30'])->assertCreated();
        $this->go('POST', "brands/{$two}/roles", ['role' => 'reseller'])->assertCreated();
        $this->makeAVersion();
        $says = fn (): array => array_map(static fn ($brand): array => [$brand->value['role'], array_map(static fn (array $role): array => [$role['role'], $role['is_proven'], $role['has_lapsed']], $brand->value['roles'])],
            $this->unattended($this->ours, fn (): array => app(CompanyKnowledge::class)->of($this->ours)->brands()));

        CarbonImmutable::setTestNow('2027-06-30 09:00:00');
        self::assertSame([['agent', [['agent', true, false]]], ['exclusive_distributor', [['exclusive_distributor', false, false], ['reseller', false, false]]]], $says());

        CarbonImmutable::setTestNow('2027-07-01 09:00:00');
        self::assertSame([['agent', [['agent', true, false]]], ['reseller', [['reseller', false, false]]]], $says());

        CarbonImmutable::setTestNow('2027-07-02 09:00:00');
        self::assertSame([['agent', [['agent', false, true]]], ['reseller', [['reseller', false, false]]]], $says());
        $this->go('GET', "brands/{$one}")->assertOk()->assertJsonPath('data.rights.0.is_proven', false)->assertJsonPath('data.rights.0.has_lapsed', true);
        self::assertSame([[false], [false]], array_map(static fn (array $brand): array => array_column($brand['roles'], 'is_proven'), $this->go('GET', 'brands')->json('data')));

        // The version stays as it was made, and the next one is asked for.
        self::assertCount(2, $this->go('GET', 'profile/versions/1')->json('data.sections.brands.1.value.roles'));
        self::assertCount(2, $this->go('GET', 'profile/draft')->assertOk()->json('data.changes'));
    }

    #[Test]
    public function a_paper_that_is_taken_out_of_force_proves_nothing_from_then_on(): void
    {
        $paper = $this->unattended($this->ours, fn () => LegalDocument::query()->create(['legal_entity_id' => $this->ours->id, 'classification' => 'contract', 'title' => 'Agency', 'title_ar' => 'وكالة', 'version' => 1, 'state' => 'active', 'legal_hold' => false]));
        $brand = $this->go('POST', 'brands', ['name' => 'Dune Rose'])->json('data.id');
        $this->go('POST', "brands/{$brand}/roles", ['role' => 'agent', 'proof_type' => 'legal_document', 'proof_id' => $paper->id])->assertCreated()->assertJsonPath('data.roles.0.is_proven', true);
        $this->unattended($this->ours, static fn () => $paper->forceFill(['state' => LegalDocument::RETIRED])->save());

        $this->go('GET', "brands/{$brand}")->assertJsonPath('data.roles.0.is_proven', false)->assertJsonPath('data.roles.0.has_lapsed', true);
    }

    #[Test]
    public function a_site_shows_that_an_account_is_ours_as_long_as_it_is_ours_itself(): void
    {
        $site = (int) $this->go('POST', 'assets', ['address' => 'https://rosalie.example.test', 'kind' => 'website'])->assertCreated()->json('data.id');
        $this->web(['rosalie.example.test/' => ['body' => '<title>Shop</title><p>A shop of invented things for a quiet evening at home.</p><a href="https://instagram.com/rosalie.example">Instagram</a>']]);
        $look = fn (): array => $this->unattended($this->ours, fn (): array => app(AssetScout::class)->look(app(CompanyKnowledge::class)->of($this->ours), StrategyAsset::query()->findOrFail($site), BoundedAllowance::forPages(10)));
        $look();
        $account = $this->unattended($this->ours, static fn (): int => (int) StrategyAsset::query()->where('kind', 'instagram')->value('id'));
        $this->go('POST', 'assets/decisions', ['what' => 'confirm', 'ids' => [$account]])->assertOk();
        $shown = fn (): array => $this->go('GET', "assets/{$account}")->assertOk()->json('data');
        self::assertSame([true, ['2027-06-15']], [$shown()['is_supported'], array_column($shown()['supported_by'], 'on')]);

        CarbonImmutable::setTestNow('2027-06-22 09:00:00');
        $look();
        self::assertSame(['2027-06-22'], array_column($shown()['supported_by'], 'on'), 'once, with the day it was last seen');

        $this->go('PATCH', "assets/{$site}", ['role' => 'reseller'])->assertOk();
        self::assertSame([false, [], 'support_ended'], [$shown()['is_supported'], $shown()['supported_by'], $shown()['history'][0]['what']]);
        self::assertSame([false], array_column(array_column($this->working()['assets'], 'value'), 'is_supported'));

        // Ours again and read again, it shows it again. Put away, it does not.
        $this->go('PATCH', "assets/{$site}", ['role' => 'official'])->assertOk();
        $look();
        self::assertTrue($shown()['is_supported']);
        $this->go('POST', 'assets/decisions', ['what' => 'archive', 'ids' => [$site]])->assertOk();
        self::assertFalse($shown()['is_supported']);
    }
}
