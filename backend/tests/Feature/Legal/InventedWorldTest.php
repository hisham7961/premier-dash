<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Models\Company;
use App\Models\Currency;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\InventsALegalWorld;
use Tests\TestCase;

/**
 * The invented world holds what its trait says it does, and what has to be kept apart in it is.
 *
 * Numbers that did not really clash would let every test of isolation pass for nothing, so that is
 * asked first.
 */
final class InventedWorldTest extends TestCase
{
    use BuildsASale, InventsALegalWorld, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inventAWorld();
    }

    #[Test]
    public function two_accounts_give_the_same_numbers_to_different_things(): void
    {
        foreach ([[$this->books, $this->otherBooks], [$this->shared, $this->namesake]] as [$ours, $theirs]) {
            self::assertSame((int) $ours->odoo_id, (int) $theirs->odoo_id);
            self::assertNotSame((int) $ours->odoo_connection_id, (int) $theirs->odoo_connection_id);
        }

        // Money of three decimals beside money of two.
        self::assertSame(['KWD' => 3, 'AED' => 2, 'SAR' => 2], collect([$this->books, $this->sisterBooks, $this->otherBooks])
            ->mapWithKeys(static fn (Company $company): array => [
                $company->currency_code => (int) Currency::query()->where('code', $company->currency_code)->value('decimal_places'),
            ])->all());

        $books = static fn (LegalEntity $entity): array => DB::table('legal_entity_companies')
            ->where('legal_entity_id', $entity->id)->pluck('company_id')->map(intval(...))->all();
        self::assertSame(
            [[(int) $this->books->id], [(int) $this->otherBooks->id], [], []],
            array_map($books, [$this->trading, $this->elsewhere, $this->planned, $this->alone]),
        );
        self::assertSame([LegalEntity::KIND_PLANNED, LegalEntity::KIND_REGISTERED], [$this->planned->kind, $this->alone->kind]);
    }

    #[Test]
    public function one_rule_has_two_versions_and_each_governs_its_own_days(): void
    {
        self::assertSame((int) $this->oldRate->legal_rule_id, (int) $this->newRate->legal_rule_id);
        self::assertSame([LegalRuleVersion::SUPERSEDED, LegalRuleVersion::ACTIVE], [$this->oldRate->status, $this->newRate->status]);

        $governing = static fn (int $place, string $day): array => array_map(
            static fn (array $pair): int => (int) $pair[1]->id,
            app(RulesInForce::class)->governingOn($place, $day, [RuleOutcome::RATE])['governing'],
        );
        self::assertSame([(int) $this->oldRate->id], $governing((int) $this->place->id, '2026-06-30'));
        self::assertSame([(int) $this->newRate->id], $governing((int) $this->place->id, '2026-07-01'));

        // The rule somebody made up went into force the same way, and it governs nothing.
        self::assertSame(LegalRuleVersion::ACTIVE, $this->inventedRate->status);
        self::assertSame([], $governing((int) $this->tried->id, '2026-07-01'));
    }

    #[Test]
    public function somebody_of_one_account_meets_nothing_of_the_other(): void
    {
        $this->actingAs($this->readerOf($this->books));

        self::assertSame(
            ['Invented Trading'],
            $this->getJson('/api/v1/legal/entities?companies=all&entities=all')->assertOk()->json('data.*.name'),
        );
        $this->getJson($this->entityUrl($this->trading))->assertOk();

        foreach ([$this->elsewhere, $this->planned, $this->alone] as $other) {
            $this->getJson($this->entityUrl($other))->assertNotFound();
        }

        // Contact 500 is one supplier to both companies of the first account and another to the second.
        foreach ([[$this->books, $this->shared], [$this->sisterBooks, $this->shared], [$this->otherBooks, $this->namesake]] as [$company, $contact]) {
            $this->contextFor($this->userWith([Permissions::SALES_VIEW_CUSTOMERS], [$company->id]), [$company->id]);

            self::assertSame([$contact->name], Partner::query()->where('odoo_id', 500)->pluck('name')->all(), $company->name);
        }
    }

    #[Test]
    public function an_adviser_opens_the_page_they_were_engaged_for_and_nothing_beside_it(): void
    {
        $this->actingAs($this->adviser);
        $at = static fn (LegalEntity $entity, string $page = ''): string => '/api/v1/legal/entities/'.$entity->id.$page;

        self::assertSame(['Invented Trading'], $this->getJson('/api/v1/legal/entities')->assertOk()->json('data.*.name'));
        $this->getJson($at($this->trading, '/calendar'))->assertOk();

        // What is on file about it, and its tax, are other pages of the same entity.
        foreach (['', '/tax-position?from=2026-01-01&to=2026-03-31'] as $page) {
            $this->getJson($at($this->trading, $page))->assertForbidden()->assertJsonPath('error', 'outside_engagement');
        }

        // Another entity is an address like any other that nobody has.
        foreach ([$this->elsewhere, $this->planned, $this->alone] as $other) {
            $this->getJson($at($other, '/calendar'))->assertNotFound();
        }
    }

    #[Test]
    public function tax_is_worked_out_in_the_books_of_one_account_at_the_rate_of_each_day(): void
    {
        $this->sold($this->books, '1000.000', '50.000', '2026-06-30');
        $this->sold($this->books, '400.450', '28.032', '2026-07-01');

        // The other account numbers its first invoice as the first account did.
        $this->nextOdooId = 700_000;
        $this->sold($this->otherBooks, '9000.00', '1350.00', '2026-07-01');
        self::assertSame(2, DB::table('invoices')->where('odoo_id', 700_001)->count());

        // 1,000.000 x 5 / 100 = 50.000, and 400.450 x 7 / 100 = 28.0315, which lies on the half: 28.032.
        $ours = $this->position($this->trading);
        self::assertSame('78.032', $ours['figures']['tax_estimated']->decimal());
        self::assertSame(
            [['5', '1000.000', '50.000', (int) $this->oldRate->id], ['7', '400.450', '28.032', (int) $this->newRate->id]],
            array_map(
                static fn (array $part): array => [$part['rate'], $part['base'], $part['tax'], $part['rule_version_id']],
                $ours['figures']['tax_estimated']->meta['rates'],
            ),
        );
        self::assertSame('78.032', $ours['figures']['tax_collected']->decimal());

        // Where a rate was only made up there is what the books recorded, and no estimate.
        $theirs = $this->position($this->elsewhere);
        self::assertSame(['SAR', '1350.00'], [$theirs['currency'], $theirs['figures']['tax_collected']->decimal()]);
        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $theirs['figures']['tax_estimated']->reason);
    }

    private function sold(Company $books, string $base, string $tax, string $on): void
    {
        $this->aSale(
            (int) $books->odoo_connection_id, (int) $books->id, 'out_invoice', $base, $tax,
            date: $on, currency: $books->currency_code, bookCurrency: $books->currency_code,
        );
    }

    /** @return array<string, mixed> */
    private function position(LegalEntity $entity): array
    {
        return (new TaxPosition)->for($entity, '2026-01-01', '2026-09-30', new TaxDisclosure(recorded: true, modelled: true));
    }
}
