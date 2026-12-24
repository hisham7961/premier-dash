<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Know;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\PublicTerm;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SaysWhoWeAre;
use Tests\TestCase;

/** A word goes to somebody outside as long as the person's mark stands on the very thing it was put on. */
final class WhatMayLeaveTest extends TestCase
{
    use RefreshDatabase;
    use SaysWhoWeAre;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2027-06-15 09:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_PROFILE, P::STRATEGY_MANAGE_ASSETS, P::STRATEGY_VIEW_FINANCE]);
    }

    /** @return list<string> */
    private function terms(string $language = 'en'): array
    {
        return $this->unattended($this->ours, fn (): array => array_map(static fn (PublicTerm $one): string => $one->term, app(CompanyKnowledge::class)->of($this->ours)->publicTerms($language)));
    }

    #[Test]
    public function a_mark_that_is_taken_back_holds_at_once_whatever_the_version_says(): void
    {
        $brand = $this->go('POST', 'brands', ['name' => 'Dune Rose', 'is_public' => true])->assertCreated()->json('data.id');
        $offer = $this->go('POST', 'offers', ['kind' => 'product', 'name' => 'Night cream', 'is_public' => true])->assertCreated()->json('data.id');
        $word = $this->go('POST', 'assets', ['kind' => 'alias', 'name' => 'Rosalie', 'is_public' => true])->assertCreated()->json('data.id');
        $site = $this->go('POST', 'assets', ['kind' => 'website', 'address' => 'https://rosalie.example.test', 'name' => 'The shop', 'is_public' => true])->assertCreated()->json('data.id');
        $segment = $this->go('POST', 'facts', ['section' => 'segments', 'value' => ['kind' => 'consumer', 'name' => 'Mothers'], 'is_public' => true])->assertCreated()->json('data.id');
        $channel = $this->go('POST', 'facts', ['section' => 'channels', 'value' => ['kind' => 'shop', 'name' => 'Corner shop'], 'is_public' => true])->assertCreated()->json('data.id');
        self::assertSame([], $this->terms(), 'no version names it yet');
        $this->makeAVersion();
        self::assertEqualsCanonicalizing(['Dune Rose', 'Night cream', 'Rosalie', 'The shop', 'Mothers', 'Corner shop'], $this->terms());

        $this->go('PATCH', "brands/{$brand}", ['is_public' => false])->assertOk();
        self::assertNotContains('Dune Rose', $this->terms());
        $this->go('POST', 'offers/decisions', ['what' => 'archive', 'ids' => [$offer]])->assertOk();
        self::assertNotContains('Night cream', $this->terms());
        $this->go('POST', 'assets/decisions', ['what' => 'archive', 'ids' => [$word]])->assertOk();
        self::assertNotContains('Rosalie', $this->terms());
        $this->go('PATCH', "assets/{$site}", ['role' => 'reseller'])->assertOk();
        self::assertNotContains('The shop', $this->terms());
        $this->go('POST', "facts/{$segment}/withdraw", ['because' => 'No longer'])->assertOk();
        self::assertSame(['Corner shop'], $this->terms());
        $this->go('POST', 'facts', ['section' => 'channels', 'key' => $this->go('GET', "facts/{$channel}")->json('data.key'), 'instead_of' => $channel, 'value' => ['kind' => 'shop', 'name' => 'Another shop'], 'is_public' => true])->assertCreated();
        self::assertSame([], $this->terms(), 'the new name is in no version yet, and the old one holds no longer');

        // Given again, it stands again.
        $this->go('PATCH', "brands/{$brand}", ['is_public' => true])->assertOk();
        self::assertSame(['Dune Rose'], $this->terms());
    }

    #[Test]
    public function a_mark_belongs_to_the_name_it_was_put_on(): void
    {
        $offer = $this->go('POST', 'offers', ['kind' => 'product', 'name' => 'Night cream', 'is_public' => true])->json('data.id');
        $brand = $this->go('POST', 'brands', ['name' => 'Dune Rose', 'is_public' => true])->json('data.id');
        $this->go('PATCH', "offers/{$offer}", ['pack' => '50 ml'])->assertOk()->assertJsonPath('data.is_public', true);
        $this->makeAVersion();

        $this->go('PATCH', "offers/{$offer}", ['name' => 'Private label for Al Noor 2028'])->assertOk()->assertJsonPath('data.is_public', false);
        $this->go('PATCH', "brands/{$brand}", ['name_ar' => 'وردة الكثبان'])->assertOk()->assertJsonPath('data.is_public', false);
        self::assertSame([], $this->terms());
        $this->makeAVersion();
        self::assertSame([[], []], [$this->terms(), $this->terms('ar')]);

        // Whoever marks the new name in the same breath has marked it.
        $this->go('PATCH', "offers/{$offer}", ['name' => 'Day cream', 'is_public' => true])->assertOk()->assertJsonPath('data.is_public', true);
        $this->makeAVersion();
        self::assertSame(['Day cream'], $this->terms());
    }
}
