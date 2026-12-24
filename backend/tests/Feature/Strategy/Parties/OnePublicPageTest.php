<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Parties;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Models\StrategyParty;
use App\Models\StrategyPresencePlace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RivalsWorld;
use Tests\TestCase;

/** Rivals, presence, partners and plans take the address of a page by one rule, and it is the one research reads by. */
final class OnePublicPageTest extends TestCase
{
    use RefreshDatabase;
    use RivalsWorld;

    /** @return array<string, array{string}> */
    public static function whatIsNoPage(): array
    {
        return array_map(static fn (string $one): array => [$one], [
            'not encrypted' => 'http://quay.example.test/', 'without a beginning' => 'quay.example.test', 'a sign-in' => 'https://user:secret@quay.example.test/', 'another port' => 'https://quay.example.test:8443/',
            'a number' => 'https://10.0.0.1/', 'the short form of one' => 'https://127.1/', 'version six' => 'https://[::1]/', 'a name without a dot' => 'https://intranet/',
            'an inner name' => 'https://books.internal/', 'two hosts in one' => 'https://quay.example.test\\@evil.example.test/', 'a file' => 'file:///etc/passwd',
        ]);
    }

    #[Test]
    #[DataProvider('whatIsNoPage')]
    public function what_no_page_stands_at_is_refused_by_every_form_with_the_same_words(string $address): void
    {
        $this->openTheStrategy([P::STRATEGY_VIEW_SOURCES, P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE]);
        self::assertFalse(PublicPlace::isAPage($address));
        $said = [];

        foreach ([['rivals', ['name' => 'Quay Goods', 'address' => $address]], ['presence/mentions', ['address' => $address]], ['partners', ['name' => 'Quay Goods', 'role' => 'supplier', 'address' => $address]]] as [$form, $with]) {
            $said[] = $this->callAs($this->insider, 'POST', "/api/v1/strategy/companies/{$this->ours->id}/{$form}", $with)->assertUnprocessable()->assertJsonValidationErrors('address')->json('errors.address.0');
        }

        self::assertSame([(string) __('strategy_core.not_a_public_page')], array_values(array_unique($said)));
        self::assertSame(0, $this->unattended($this->ours, static fn (): int => StrategyParty::query()->count() + StrategyPresencePlace::query()->count()));
    }

    #[Test]
    public function an_address_anybody_can_open_is_one_in_any_letters_and_with_its_usual_port(): void
    {
        foreach (['https://quay.example.test', 'HTTPS://Quay.Example.test/Shop?id=4', 'https://quay.example.test:443/about', 'https://متجر.example.test/', 'https://instagram.com/quay.goods'] as $address) {
            self::assertTrue(PublicPlace::isAPage($address), $address);
        }

        self::assertFalse(PublicPlace::isAPage(null));
    }
}
