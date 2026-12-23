<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Roles;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\OdooConnection;
use App\Models\Partner;
use App\Models\Role;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Support\Facades\Hash;

/**
 * One small invented world, for a test that would otherwise build two of everything by hand to see
 * whether they are kept apart.
 *
 * Two Odoo accounts that give the same numbers to different things: both have a company 1 and a
 * company 2, and both have a contact 500. The first keeps books in a currency of three decimals. One
 * entity has its books in each account, one is only planned, and one has no company at all.
 *
 * `XA` and `XB` are codes no country will ever be given. In the first, one approved rule was changed
 * in the middle of 2026: 5 per cent before July, 7 per cent from then on. In the second nobody ever
 * read a law, and a rule of 90 per cent was made up to try the software. All three went into force
 * the way a rule does here, because the database takes one no other way.
 *
 * An accountant from outside is engaged for the first entity, for one of its pages and for none of
 * its figures.
 */
trait InventsALegalWorld
{
    use RecordsALegalEntity, SupersedesAnApprovedRule;

    private OdooConnection $alpha;

    private OdooConnection $beta;

    /** The two companies of the first account, in KWD and in AED, and the first of the other, in SAR. */
    private Company $books;

    private Company $sisterBooks;

    private Company $otherBooks;

    /** Contact 500 of the first account, which its two companies share, and contact 500 of the other. */
    private Partner $shared;

    private Partner $namesake;

    /** Where there is approved law, and where there is only an invented rule. */
    private Jurisdiction $place;

    private Jurisdiction $tried;

    private LegalEntity $trading;

    private LegalEntity $elsewhere;

    private LegalEntity $planned;

    private LegalEntity $alone;

    private LegalRuleVersion $oldRate;

    private LegalRuleVersion $newRate;

    private LegalRuleVersion $inventedRate;

    private User $adviser;

    private function inventAWorld(): void
    {
        $this->seedPermissions();
        [$this->alpha, $this->books, $this->sisterBooks, $this->beta, $this->otherBooks] = $this->seedTwoConnections();

        $this->shared = $this->contactOfTheWholeAccount($this->alpha, 'Invented Supplier');
        $this->namesake = $this->contactOfTheWholeAccount($this->beta, 'Another Supplier');

        $this->place = $this->placeOnTheMap('XA', 'XA');
        $this->tried = $this->placeOnTheMap('XB', 'XB');
        $in = static fn (Jurisdiction $place, string $currency): array => [
            'country_code' => $place->country_code, 'jurisdiction_id' => $place->id, 'functional_currency' => $currency,
        ];

        $this->trading = $this->entityOf($this->books, ['name' => 'Invented Trading'] + $in($this->place, 'KWD'));
        $this->elsewhere = $this->entityOf($this->otherBooks, ['name' => 'Invented Elsewhere'] + $in($this->tried, 'SAR'));
        $this->planned = $this->entityOf(null, ['name' => 'Invented Plan', 'kind' => LegalEntity::KIND_PLANNED] + $in($this->place, 'KWD'));
        $this->alone = $this->entityOf(null, ['name' => 'Invented Alone'] + $in($this->tried, 'USD'));

        $rate = static fn (string $percent): array => ['rate' => $percent, 'unit' => 'percent'];
        $first = $this->approvedRule($this->place, RuleOutcome::RATE, $rate('5'), key: 'vat.standard', packCode: 'XA.vat');
        $this->newRate = $this->supersedeApprovedRule(
            $first, $rate('7'), packVersionLabel: '2026.07', ruleVersionLabel: '2026.07.1', effectiveFrom: '2026-07-01',
        );
        $this->oldRate = $first->refresh();

        $this->inventedPack($this->tried, 'XB.tried');
        $this->inventedRate = $this->approvedRule($this->tried, RuleOutcome::RATE, $rate('90'), key: 'vat.standard', packCode: 'XB.tried');

        $this->adviser = $this->engagedFor($this->trading, ['obligations']);
    }

    /** A pack made up to try the software out. A rule put in it is nobody's law, whoever approved it. */
    private function inventedPack(Jurisdiction $place, string $code, string $topic = 'value_added_tax'): void
    {
        $this->assertNoProblems(app(CountryPackRegistry::class)->createPack([
            'jurisdiction_id' => $place->id, 'topic' => $topic, 'code' => $code, 'test_only' => true,
            'title' => 'Made up to try the software', 'title_ar' => 'مخترعة لتجربة البرنامج',
        ], $this->ruleCurator())[1], 'createPack');
    }

    /** Odoo shares a contact between the companies of one database by naming no company on it. */
    private function contactOfTheWholeAccount(OdooConnection $account, string $name): Partner
    {
        return Partner::query()->create([
            'odoo_connection_id' => $account->id, 'odoo_id' => 500, 'company_id' => null, 'name' => $name,
            'is_company' => true, 'is_customer' => true, 'is_supplier' => true, 'customer_rank' => 1, 'supplier_rank' => 1,
            'active' => true, 'synced_at' => now(),
        ]);
    }

    /**
     * Somebody from outside, engaged for these pages of one entity and to be shown no figure on them.
     *
     * @param  list<string>  $areas
     */
    private function engagedFor(LegalEntity $entity, array $areas): User
    {
        $adviser = User::query()->create([
            'name' => 'Invented Accountant',
            'email' => 'accountant@outside.example',
            'password' => Hash::make('password-not-used-outside'),
            'role_id' => Role::query()->where('key', Roles::EXTERNAL_ACCOUNTANT)->sole()->id,
            'locale' => 'en', 'timezone' => 'Asia/Kuwait',
            'is_owner' => false, 'is_active' => true, 'must_change_password' => false,
        ]);

        UserLegalEntityAccess::query()->create([
            'user_id' => $adviser->id, 'legal_entity_id' => $entity->id, 'granted_by' => $this->someone()->id,
            'kind' => UserLegalEntityAccess::ADVISOR, 'discipline' => 'accounting', 'purpose' => 'To read the duties of one year',
            'areas' => $areas, 'starts_at' => now()->subDay(), 'expires_at' => now()->addMonth(),
        ]);

        // As a session reads them: an account just made lacks the columns the database fills in itself.
        return $adviser->refresh();
    }
}
