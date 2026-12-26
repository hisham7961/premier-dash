<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Library;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Skills\OfficeNeeds;
use App\Domain\Workforce\Skills\Ways\AsksATool;
use App\Domain\Workforce\Skills\Ways\Fields;
use App\Domain\Workforce\Skills\Ways\MakesAFile;
use App\Domain\Workforce\Skills\Ways\ReadsAStatement;
use App\Domain\Workforce\Skills\Ways\ReadsHowModelsDo;

/**
 * What keeps the work going: how good the data is, where something is written, files, and what goes to colleagues in
 * the office. Several of these are done by other parts of the workforce, which answer for them by `AnswersASkill`.
 */
final class Everyday extends Shelf
{
    private const EVERYBODY = ['finance', 'strategy', 'legal', 'operations', 'commercial', 'marketing', 'products', 'data', 'audit'];

    public static function skills(): array
    {
        $health = [Permissions::ADMIN_VIEW_SYNC_HEALTH];
        $odoo = [OfficeNeeds::BOOKS_IN_ODOO];

        return [
            self::skill('odoo_coverage', 'read_records', ['data', 'audit'], [Permissions::DASHBOARD_VIEW], [
                self::tool('data_freshness', AsksATool::BOOKS), new ReadsAStatement(['sync_completeness']), new ReadsAStatement(['odoo_reconciliation']),
            ], opens: [...$health, Permissions::REPORTS_VIEW, ...self::rightsOf(['sync_completeness', 'odoo_reconciliation'])], needs: $odoo, instead: ['data_quality'], version: 2),

            self::skill('data_quality', 'read_records', ['data', 'audit'], $health, [
                self::tool('data_quality', AsksATool::BOOKS, twice: true),
            ], opens: [Permissions::REPORTS_VIEW], needs: $odoo, instead: ['odoo_coverage']),

            self::skill('business_signals', 'read_records', ['strategy', 'finance', 'commercial', 'data'], [Permissions::DASHBOARD_VIEW], [
                self::tool('business_insights', AsksATool::BOOKS, twice: true),
            ], opens: [
                Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS, Permissions::SALES_VIEW_SUBSCRIPTIONS, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_RECEIVABLES,
                Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_SIMULATIONS, Permissions::DASHBOARD_VIEW_FORECASTS, Permissions::INVENTORY_VIEW,
                Permissions::INVENTORY_VIEW_VALUATION, Permissions::PURCHASES_VIEW, Permissions::PURCHASES_VIEW_SUPPLIER_PRICING, Permissions::ADMIN_VIEW_SYNC_HEALTH,
            ], needs: $odoo, instead: ['financial_analysis']),

            self::skill('model_benchmark', 'read_records', ['data', 'audit'], [Permissions::WORKFORCE_VIEW], [new ReadsHowModelsDo], opens: [Permissions::WORKFORCE_VIEW_COSTS], instead: ['data_quality'], data: 'internal', version: 2),

            self::skill('find_evidence', 'find_knowledge', self::EVERYBODY, [Permissions::STRATEGY_VIEW, Permissions::STRATEGY_USE_AI], [
                self::tool('strategy_find', AsksATool::COMPANY, takes: ['words'], requires: ['words']),
            ], opens: [Permissions::STRATEGY_VIEW_SOURCES, Permissions::STRATEGY_VIEW_FINANCE, Permissions::LEGAL_VIEW], needs: [OfficeNeeds::STRATEGY], instead: ['read_document']),

            self::skill('read_document', 'read_records', self::EVERYBODY, [Permissions::LEGAL_VIEW], [
                self::tool('legal_documents', AsksATool::COMPANY, takes: ['document_id' => Fields::number(), 'part' => Fields::number(1, 1000)]),
            ], opens: [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_PRIVILEGED, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE], instead: ['find_evidence'], data: 'restricted'),

            // The same shelf. Its pages become text by the recognition of the platform, and only where that is set up.
            self::skill('read_scan', 'read_records', self::EVERYBODY, [Permissions::LEGAL_VIEW], [
                self::tool('legal_documents', AsksATool::COMPANY, takes: ['document_id' => Fields::number(), 'part' => Fields::number(1, 1000)], requires: ['document_id']),
            ], opens: [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_PRIVILEGED, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE], needs: [OfficeNeeds::RECOGNITION], instead: ['read_document'], data: 'restricted'),

            self::skill('report_file', 'make_report', self::EVERYBODY, [Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT], [new MakesAFile],
                opens: self::rightsOf(MakesAFile::reports(), asFiles: true), needs: $odoo, instead: ['financial_reports', 'product_analysis'], effect: 'draft', review: 'checks', version: 2),

            self::skill('open_task', 'open_task', self::EVERYBODY, [Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_USE_AI], [], opens: [Permissions::WORKFORCE_ASSIGN], instead: ['decision_draft'], data: 'internal', effect: 'task', piece: 'board',
                takes: ['title' => Fields::words(200, 3), 'what' => Fields::words(4000), 'due_on' => Fields::day()], requires: ['title'], version: 2),

            self::skill('schedule_work', 'draft_document', ['strategy', 'operations'], [Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_SCHEDULE], [], instead: ['open_task'], data: 'internal', effect: 'draft', review: 'person', piece: 'ops',
                takes: ['what' => Fields::words(1000, 3), 'every' => Fields::oneOf(['day', 'week', 'month']), 'from' => Fields::day()], requires: ['what', 'every'], version: 2),

            // A question to a colleague is work for them, and giving work takes a right of its own.
            self::skill('message_a_colleague', 'send_message', self::EVERYBODY, [Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_USE_AI], [], opens: [Permissions::WORKFORCE_ASSIGN], instead: ['open_task'], data: 'internal', effect: 'notice', piece: 'talk',
                takes: ['to' => Fields::number(), 'words' => Fields::words(4000, 2)], requires: ['to', 'words'], version: 2),

            self::skill('notify', 'notify', self::EVERYBODY, [Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_USE_AI], [], instead: ['message_a_colleague', 'open_task'], data: 'internal', effect: 'notice', piece: 'talk',
                takes: ['words' => Fields::words(500, 2)], requires: ['words']),

            self::skill('ask_for_a_meeting', 'open_meeting', self::EVERYBODY, [Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_USE_AI, Permissions::WORKFORCE_ASSIGN], [], instead: ['message_a_colleague', 'ask_approval'], data: 'internal', effect: 'notice', piece: 'talk',
                takes: ['about' => Fields::words(200, 3), 'why' => Fields::words(2000, 3)], requires: ['about', 'why']),

            self::skill('ask_approval', 'ask_approval', self::EVERYBODY, [Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_USE_AI], [], instead: ['decision_draft'], data: 'internal', effect: 'notice', piece: 'gov',
                takes: ['what' => Fields::words(1000, 3), 'why' => Fields::words(4000)], requires: ['what']),

            self::skill('review_work', 'review_work', ['audit', 'finance', 'legal', 'strategy', 'data'], [Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_USE_AI], [], instead: ['own_figures_check', 'data_quality'], effect: 'draft', review: 'person', piece: 'quality',
                takes: ['work' => Fields::number()], requires: ['work']),

            self::skill('listen', 'read_records', self::EVERYBODY, [Permissions::AI_USE, Permissions::AI_USE_VOICE], [], needs: [OfficeNeeds::VOICE], instead: ['read_document'], cost: 'model', piece: 'talk',
                takes: ['recording' => Fields::number()], requires: ['recording']),

            self::skill('speak', 'draft_document', self::EVERYBODY, [Permissions::AI_USE, Permissions::AI_USE_VOICE], [], needs: [OfficeNeeds::VOICE], instead: ['message_a_colleague'], effect: 'draft', cost: 'model', piece: 'talk',
                takes: ['words' => Fields::words(4000, 1), 'language' => Fields::oneOf(['ar', 'en'])], requires: ['words']),
        ];
    }
}
