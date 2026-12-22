<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\Partner;
use Illuminate\Support\Facades\DB;

/**
 * An entity in one country that sells into another: its books, the countries, and invented rules.
 *
 * The countries, the people and one mirrored product are those of {@see KeepsProductFiles}. The
 * company of the first account is in Kuwait and so is the entity.
 */
trait TradesAcrossBorders
{
    use KeepsProductFiles;

    private int $nextMoveId = 880_000;

    private function startTrading(): void
    {
        $this->travelTo('2026-12-22 09:00:00');
        $this->startWithOneProduct();
        $this->company->forceFill(['country_code' => 'KW'])->saveQuietly();
    }

    /** A customer or a supplier in the books, in a country or with none recorded. */
    private function party(?string $country, string $name = 'Synthetic Counterparty', bool $isACompany = true, ?Company $of = null): Partner
    {
        $of ??= $this->company;
        $id = ++$this->nextMoveId;

        return Partner::query()->withoutCompanyScope()->create([
            'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $id, 'commercial_partner_odoo_id' => $id,
            'company_id' => $of->id, 'name' => $name, 'display_name' => $name, 'is_company' => $isACompany,
            'country_code' => $country, 'is_customer' => true, 'is_supplier' => true, 'active' => true,
        ]);
    }

    /**
     * A posted document in the mirror and one line on it.
     *
     * @param  array<string, mixed>  $more  columns of `invoices`
     */
    private function document(?Partner $party, string $date = '2026-11-10', string $type = 'out_invoice', array $more = [], ?Company $of = null, ?int $productId = null): int
    {
        $of ??= $this->company;
        $id = ++$this->nextMoveId;
        $stamps = ['synced_at' => now(), 'created_at' => now(), 'updated_at' => now()];

        $invoice = (int) DB::table('invoices')->insertGetId([
            'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $of->id,
            'name' => 'SYN/'.$id, 'move_type' => $type, 'state' => 'posted', 'payment_state' => 'not_paid',
            'partner_id' => $party?->id, 'partner_odoo_id' => $party?->odoo_id,
            'commercial_partner_odoo_id' => $party?->commercial_partner_odoo_id, 'partner_name' => $party?->name,
            'invoice_date' => $date, 'date' => $date, 'currency_code' => $of->currency_code,
            'amount_untaxed' => '100', 'amount_tax' => '0', 'amount_total' => '100', 'amount_residual' => '100',
            'company_currency_code' => $of->currency_code, ...$stamps, ...$more,
        ]);

        DB::table('invoice_items')->insert([
            'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $id, 'invoice_id' => $invoice,
            'move_odoo_id' => $id, 'company_id' => $of->id, 'product_id' => $productId ?? $this->product->id,
            'product_odoo_id' => $this->product->odoo_id, 'name' => 'A line', 'quantity' => '1', 'price_unit' => '100',
            'discount' => '0', 'price_subtotal' => '100', 'price_total' => '100', 'currency_code' => $of->currency_code,
            'move_type' => $type, 'move_state' => 'posted', 'invoice_date' => $date, 'sign' => 1,
            'display_type' => 'product', ...$stamps,
        ]);

        return $invoice;
    }

    /**
     * An invented rule that answers one cross-border question in one country.
     *
     * @param  array<string, mixed>  $more  the named arguments of `approvedRule`
     */
    private function treatmentRule(Jurisdiction $country, string $question, string $answer, array $more = [], ?string $names = null): int
    {
        static $sequence = 0;
        $sequence++;

        $id = (int) $this->approvedRule($country, RuleOutcome::CROSS_BORDER_TREATMENT, [
            'question' => $question, 'answer' => $answer, ...($names === null ? [] : ['names' => $names]),
        ], ...[
            'key' => 'fixture.treatment.rule_'.$sequence,
            'packCode' => 'FIX.treatment_'.$sequence,
            'topic' => match ($question) {
                CrossBorderVocabulary::PLACE_OF_SUPPLY => 'value_added_tax',
                CrossBorderVocabulary::PERMANENT_ESTABLISHMENT => 'corporate_tax',
                CrossBorderVocabulary::DATA_TRANSFER_BASIS => 'data_and_privacy',
                default => 'customs_and_trade',
            },
            ...$more,
        ])->id;

        app(LegalEntityContext::class)->resolve($this->reader);

        return $id;
    }

    /** @return array{expression: array<string, mixed>, inputs: array<string, mixed>} a rule about goods, or about one kind of supply */
    private function onlyFor(string $supplyKind): array
    {
        return [
            'expression' => ['compare' => ['input' => 'kind', 'op' => '=', 'value' => $supplyKind]],
            'inputs' => ['kind' => ['type' => 'string', 'source' => 'record', 'record_key' => 'supply_kind']],
        ];
    }

    private function crossings(string $path = ''): string
    {
        return "entities/{$this->entity->id}/crossings".($path === '' ? '' : '/'.$path);
    }

    private function presencesPath(string $path = ''): string
    {
        return "entities/{$this->entity->id}/presences".($path === '' ? '' : '/'.$path);
    }

    /**
     * Say what is known about a document, as somebody who may.
     *
     * @param  array<string, mixed>  $said
     */
    private function describe(int $invoice, array $said): void
    {
        $this->ask($this->clerk, 'POST', $this->crossings("documents/{$invoice}/description"), $said)->assertCreated();
    }

    /** @return array<string, mixed> the answer to one question about a document */
    private function answered(int $invoice, string $question): array
    {
        $answers = $this->ask($this->clerk, 'POST', $this->crossings("documents/{$invoice}/determination"))->assertOk()->json('data.answers');

        return collect($answers)->firstWhere('question', $question) ?? [];
    }
}
