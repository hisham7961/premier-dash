<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Two entities of one owner, each with books of its own, and what each one's books call the other.
 *
 * The first is the entity of {@see TradesAcrossBorders} in Kuwait. The second is in the Emirates and
 * keeps its books in a second company of the same Odoo account.
 */
trait HoldsTwoEntities
{
    use TradesAcrossBorders;

    private LegalEntity $sister;

    /** The other entity as a contact in the first one's books, and the first in the other's. */
    private Partner $sisterAtOurs;

    private Partner $oursAtSisters;

    /** Holds both entities and both companies, and may do everything these screens offer. */
    private User $both;

    /** Another who may do the same, because nobody approves what they drew up or asked for themselves. */
    private User $another;

    private function startWithTwoEntities(): void
    {
        $this->startTrading();
        $this->otherCompany->forceFill(['country_code' => 'AE'])->saveQuietly();
        $this->sister = $this->entityFor($this->otherCompany, 'Synthetic Sister', $this->there);
        $this->sisterAtOurs = $this->party('AE', 'Sister as a contact');
        $this->oursAtSisters = $this->party('KW', 'Trading as a contact', of: $this->otherCompany);
        $this->both = $this->holderOf([$this->company, $this->otherCompany]);
        $this->another = $this->holderOf([$this->company, $this->otherCompany]);
    }

    /** @param  list<Company>  $companies */
    private function holderOf(array $companies, array $without = []): User
    {
        return $this->userWith(array_values(array_diff([
            Permissions::BOOKS_PREPARE, Permissions::BOOKS_VIEW_STATEMENTS,
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, Permissions::LEGAL_MANAGE_OBLIGATIONS,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::LEGAL_APPROVE_ACTIONS, Permissions::FINANCE_VIEW,
            Permissions::TAX_VIEW_EXPOSURE, Permissions::TAX_PREPARE_CALCULATIONS, Permissions::TAX_REVIEW_CALCULATIONS,
        ], $without)), array_map(static fn (Company $company): int => (int) $company->id, $companies));
    }

    /** An entity's register, asked for with the company whose books are that entity's selected. */
    private function registerOf(LegalEntity $entity, string $path = ''): string
    {
        $company = $entity->is($this->sister) ? $this->otherCompany : $this->company;
        $separator = str_contains($path, '?') ? '&' : '?';

        return "entities/{$entity->id}/related-parties".($path === '' || str_starts_with($path, '?') ? $path : '/'.$path)
            .$separator."companies={$company->id}";
    }

    /**
     * Put a party on an entity's register, as somebody who may.
     *
     * @param  array<string, mixed>  $more
     */
    private function declareParty(LegalEntity $entity, ?Partner $contact, string $name = 'Synthetic Related', array $more = [], ?User $as = null): int
    {
        return (int) $this->ask($as ?? $this->both, 'POST', $this->registerOf($entity), [
            'name' => $name, 'partner_id' => $contact?->id, 'basis' => 'common_ownership',
            'effective_from' => '2025-01-01', ...$more,
        ])->assertCreated()->json('data.id');
    }

    /** Each entity names the other. Answers with the first one's row about the second. */
    private function nameEachOther(): int
    {
        $this->declareParty($this->sister, $this->oursAtSisters, 'Synthetic Trading', ['counterparty_legal_entity_id' => $this->entity->id]);

        return $this->declareParty($this->entity, $this->sisterAtOurs, 'Synthetic Sister', ['counterparty_legal_entity_id' => $this->sister->id]);
    }

    /** Ask for the two to be read together, have it approved, and put it in force. */
    private function linkTheTwo(?LegalEntity $other = null): int
    {
        $asked = $this->ask($this->both, 'POST', 'intercompany-links', [
            'legal_entity_id' => $this->entity->id, 'counterparty_legal_entity_id' => ($other ?? $this->sister)->id,
            'purpose' => 'Agree the balances before the year end.',
        ])->assertStatus(202)->json('data');

        $this->decided($asked['approval_id'], $this->both);
        $this->ask($this->both, 'POST', "intercompany-links/{$asked['id']}/approval", ['approval_id' => $asked['approval_id']])
            ->assertOk()->assertJsonPath('data.state', 'in_force');

        return (int) $asked['id'];
    }

    /** A sale in the first one's books, or a purchase in the other's. */
    private function sale(string $total, string $date = '2026-11-10', array $more = []): int
    {
        return $this->document($this->sisterAtOurs, $date, 'out_invoice', [
            'amount_untaxed' => $total, 'amount_total' => $total, 'currency_code' => 'KWD', ...$more,
        ]);
    }

    private function purchase(string $total, string $date = '2026-11-10', array $more = []): int
    {
        return $this->document($this->oursAtSisters, $date, 'in_invoice', [
            'amount_untaxed' => $total, 'amount_total' => $total, 'currency_code' => 'KWD', ...$more,
        ], $this->otherCompany);
    }

    /** @param  array<string, mixed>  $more */
    private function payment(Partner $with, string $amount, string $type = 'inbound', string $date = '2026-11-15', array $more = [], ?Company $of = null): int
    {
        $of ??= $this->company;
        $id = ++$this->nextMoveId;

        return (int) DB::table('payments')->insertGetId([
            'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $of->id, 'name' => 'PAY/'.$id,
            'payment_type' => $type, 'partner_type' => 'customer', 'partner_id' => $with->id, 'partner_odoo_id' => $with->odoo_id,
            'partner_name' => $with->name, 'state' => 'paid', 'date' => $date, 'amount' => $amount, 'currency_code' => 'KWD',
            'company_currency_code' => $of->currency_code, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(), ...$more,
        ]);
    }

    private function numberOf(int $invoice): string
    {
        return (string) DB::table('invoices')->where('id', $invoice)->value('name');
    }
}
