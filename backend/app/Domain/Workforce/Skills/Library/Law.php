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
        $place = ['place' => ['type' => 'string', 'pattern' => '^[A-Z]{2}(-[A-Z0-9]{1,3})?$'], 'as_of' => Fields::day()];

        return [
            self::skill('legal_research', 'research_public', ['legal'], [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS], [new LooksForTheLaw],
                instead: ['rule_lookup'], data: 'public', reach: 'public', effect: 'draft', review: 'qualified', cost: 'research'),

            self::skill('rule_lookup', 'find_knowledge', ['legal', 'finance'], $view, [
                self::tool('legal_law', AsksATool::OFFICE, takes: $place + ['topic' => Fields::words(60), 'about' => Fields::words(200)], requires: ['place', 'as_of']),
            ], instead: ['legal_research'], data: 'public', review: 'qualified'),

            self::skill('compliance_review', 'read_records', ['legal', 'operations', 'audit'], $view, [
                self::tool('legal_standing', AsksATool::COMPANY), self::tool('legal_obligations', AsksATool::COMPANY, takes: ['horizon_days' => Fields::number(1, 366)]), self::tool('legal_remediation_proposals', AsksATool::COMPANY),
            ], opens: $more, instead: ['rule_lookup'], review: 'qualified'),

            self::skill('product_rules', 'find_knowledge', ['legal', 'products'], $view, [
                self::tool('legal_law', AsksATool::OFFICE, ['topic' => 'sector_specific'], $place + ['about' => Fields::words(200)], ['place', 'as_of', 'about']),
            ], instead: ['rule_lookup', 'legal_research'], data: 'public', review: 'qualified', fits: ['trading', 'retail', 'wholesale', 'ecommerce', 'cosmetics', 'food_supplements', 'import_export']),

            self::skill('legal_risks', 'read_records', ['legal', 'strategy', 'audit'], $view, [
                self::tool('legal_risks', AsksATool::COMPANY), self::tool('legal_missing_documents', AsksATool::COMPANY),
            ], opens: $more, instead: ['compliance_review'], review: 'qualified'),

            self::skill('tax_position', 'read_figures', ['legal', 'finance'], [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW_TAX], [
                self::tool('legal_tax_due', AsksATool::COMPANY, takes: ['from' => Fields::day(), 'to' => Fields::day()], requires: ['from', 'to']),
            ], opens: $more, instead: ['tax_facts', 'rule_lookup'], review: 'qualified'),

            self::skill('new_country_rules', 'find_knowledge', ['legal', 'strategy'], $view, [
                self::tool('legal_expansion', AsksATool::COMPANY, takes: ['places' => Fields::several(['type' => 'string', 'pattern' => '^[A-Z]{2}(-[A-Z0-9]{1,3})?$'], 5), 'study' => Fields::number()]),
            ], opens: $more, instead: ['rule_lookup'], review: 'qualified'),

            self::skill('contract_review', 'read_records', ['legal'], $view, [
                self::tool('legal_contract_review', AsksATool::COMPANY, takes: ['document_id' => Fields::number()], requires: ['document_id']),
            ], opens: $more, instead: ['read_document'], data: 'restricted', review: 'qualified'),

            self::skill('contract_draft', 'draft_document', ['legal'], $view, [
                self::tool('legal_contract_draft', AsksATool::COMPANY, takes: ['contract_type' => Fields::words(60), 'record_id' => Fields::number(), 'language' => Fields::oneOf(['ar', 'en'])]),
            ], opens: $more, instead: ['contract_review'], review: 'qualified'),

            // Papers for whoever files. Nothing is filed, signed or paid from here.
            self::skill('filing_papers', 'draft_document', ['legal', 'finance'], $view, [
                self::tool('legal_workpaper_pack', AsksATool::COMPANY, takes: ['purpose' => Fields::oneOf(['tax_review', 'audit', 'legal_review']), 'from' => Fields::day(), 'to' => Fields::day()], requires: ['purpose', 'from', 'to']),
            ], opens: [...$more, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX], instead: ['tax_position', 'compliance_review'], review: 'qualified'),
        ];
    }
}
