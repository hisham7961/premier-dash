<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Library;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Skills\Ways\AsksATool;
use App\Domain\Workforce\Skills\Ways\Fields;
use App\Domain\Workforce\Skills\Ways\LooksForTheLaw;

/**
 * What the legal center knows, as it says it: with the rule it rests on, and with what nobody has reviewed yet. None
 * of these comes to a legal conclusion of its own, and all of them are read by somebody qualified before they are used.
 */
final class Law extends Shelf
{
    public static function skills(): array
    {
        $view = [Permissions::LEGAL_VIEW];
        $more = [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_PRIVILEGED, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE];

        return [
            self::skill('legal_research', 'research_public', ['legal'], [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS], [new LooksForTheLaw],
                instead: ['rule_lookup'], data: 'public', reach: 'public', effect: 'draft', review: 'qualified', cost: 'research'),

            self::skill('rule_lookup', 'find_knowledge', ['legal', 'finance'], $view, [
                self::tool('legal_law', AsksATool::OFFICE, takes: ['place', 'as_of', 'topic', 'about'], requires: ['place', 'as_of']),
            ], instead: ['legal_research'], data: 'public', review: 'qualified'),

            self::skill('compliance_review', 'read_records', ['legal', 'operations', 'audit'], $view, [
                self::tool('legal_standing', AsksATool::COMPANY), self::tool('legal_obligations', AsksATool::COMPANY, takes: ['horizon_days']), self::tool('legal_remediation_proposals', AsksATool::COMPANY),
            ], opens: $more, instead: ['rule_lookup'], review: 'qualified'),

            self::skill('product_rules', 'find_knowledge', ['legal', 'products'], $view, [
                self::tool('legal_law', AsksATool::OFFICE, ['topic' => 'sector_specific'], ['place', 'as_of', 'about'], ['place', 'as_of', 'about']),
            ], instead: ['rule_lookup', 'legal_research'], data: 'public', review: 'qualified', fits: ['trading', 'retail', 'wholesale', 'ecommerce', 'cosmetics', 'food_supplements', 'import_export']),

            self::skill('legal_risks', 'read_records', ['legal', 'strategy', 'audit'], $view, [
                self::tool('legal_risks', AsksATool::COMPANY), self::tool('legal_missing_documents', AsksATool::COMPANY),
            ], opens: $more, instead: ['compliance_review'], review: 'qualified'),

            self::skill('tax_position', 'read_figures', ['legal', 'finance'], [Permissions::LEGAL_VIEW, Permissions::TAX_VIEW_EXPOSURE], [
                self::tool('legal_tax_due', AsksATool::COMPANY, takes: ['from' => Fields::day(), 'to' => Fields::day()], requires: ['from', 'to']),
            ], opens: [...$more, Permissions::FINANCE_VIEW_TAX], instead: ['tax_facts', 'rule_lookup'], review: 'qualified'),

            self::skill('new_country_rules', 'find_knowledge', ['legal', 'strategy'], $view, [
                self::tool('legal_expansion', AsksATool::COMPANY, takes: ['places', 'study']),
            ], opens: $more, instead: ['rule_lookup'], review: 'qualified'),

            self::skill('contract_review', 'read_records', ['legal'], $view, [
                self::tool('legal_contract_review', AsksATool::COMPANY, takes: ['document_id' => Fields::number()], requires: ['document_id']),
            ], opens: $more, instead: ['read_document'], data: 'restricted', review: 'qualified'),

            self::skill('contract_draft', 'draft_document', ['legal'], $view, [
                self::tool('legal_contract_draft', AsksATool::COMPANY, takes: ['contract_type', 'record_id', 'language']),
            ], opens: $more, instead: ['contract_review'], review: 'qualified'),

            // Papers for whoever files. Nothing is filed, signed or paid from here.
            self::skill('filing_papers', 'draft_document', ['legal', 'finance'], $view, [
                self::tool('legal_workpaper_pack', AsksATool::COMPANY, takes: ['purpose', 'from' => Fields::day(), 'to' => Fields::day()], requires: ['purpose', 'from', 'to']),
            ], opens: [...$more, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE], instead: ['tax_position', 'compliance_review'], review: 'qualified', version: 2),
        ];
    }
}
