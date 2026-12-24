<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Domain\Legal\Derived\FigureName;
use App\Domain\Legal\Derived\PartOfTrade;
use App\Domain\Legal\Obligations\FilingCycles;
use App\Domain\Legal\Obligations\Happenings;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\FirstPeriod;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\WindowOfBooks;
use App\Models\LegalEntity;
use App\Models\LegalObligation;

/**
 * What nobody has told this platform, and what to do about each piece of it.
 *
 * An obligation that cannot be decided is not a result, it is a question, and a list of unknowns
 * with no way to answer them trains a reader to ignore it. So each missing piece says what it is,
 * why it could not be read and who has to do what, and links to where that is done.
 */
final class MissingFacts
{
    /** It stops anybody saying whether the duty applies. */
    public const APPLICABILITY = 'applicability';

    /** The duty applies, and it stops anybody saying when it is due. */
    public const DATE = 'date';

    public const RECORD = 'record_it';

    public const VERIFY = 'verify_it';

    public const COMPLETE = 'complete_it';

    public const LINK_COMPANY = 'link_a_company';

    public const STATE_CURRENCY = 'state_the_currency';

    public const ADD_RATE = 'add_the_rate';

    public const CORRECT_RULE = 'correct_the_rule';

    public const APPROVE_RULE = 'approve_a_rule';

    public const STATE_TIMEZONE = 'state_the_time_zone';

    public const ASK_FOR_ACCESS = 'ask_for_access';

    public const WAIT_FOR_ODOO = 'wait_for_odoo';

    public const CHECK_TAXES = 'check_the_taxes';

    public const READ_APART = 'read_them_apart';

    public const ANSWER = 'answer_it';

    public const ADD_AGAIN = 'add_it_with_its_date';

    public const COMPLETE_IN_ODOO = 'complete_it_in_odoo';

    public const CHECK_THE_BANK = 'check_the_bank';

    public const NAME_THE_PARTY = 'name_the_party';

    /** For a company that is not on Odoo: its books are here once somebody brings them. */
    public const BRING_ENTRIES = 'bring_in_its_entries';

    public const ASK_WHO_KEEPS_THEM = 'ask_who_keeps_its_books';

    public const ASK_THE_AUTHORITY = 'ask_the_authority';

    public const SAY_WHAT_IT_SELLS = 'say_what_it_sells';

    public const DESCRIBE_THE_DOCUMENTS = 'describe_the_documents';

    public const FILE_THE_PRODUCTS = 'file_the_products_in_odoo';

    public const COMPLETE_SUPPLIERS = 'complete_the_suppliers_in_odoo';

    public const ASK_WHO_OWES_THE_TAX = 'ask_who_owes_the_tax';

    public const COMPLETE_THE_CASE = 'complete_the_case';

    public const LOOK_AT_ITS_REGISTRATIONS = 'look_at_its_tax_registrations';

    /** For the months before its books on Odoo begin: a person knows whether it sold anything in them. */
    public const SAY_WHAT_CAME_BEFORE = 'say_what_came_before_the_books';

    /** For a limit that was passed and left again. */
    public const SETTLE_THE_LIMIT = 'register_or_have_it_decided';

    public const SETTLE_THE_PROPOSED = 'settle_the_proposed_company';

    public const LOOK_AT_THE_READING = 'look_at_the_reading_of_odoo';

    /** @var list<string> */
    public const REMEDIES = [
        self::RECORD, self::VERIFY, self::COMPLETE, self::LINK_COMPANY, self::STATE_CURRENCY,
        self::ADD_RATE, self::CORRECT_RULE, self::APPROVE_RULE, self::STATE_TIMEZONE,
        self::ASK_FOR_ACCESS, self::WAIT_FOR_ODOO, self::CHECK_TAXES, self::READ_APART, self::ANSWER,
        self::ADD_AGAIN, self::COMPLETE_IN_ODOO, self::CHECK_THE_BANK, self::NAME_THE_PARTY,
        self::BRING_ENTRIES, self::ASK_WHO_KEEPS_THEM, self::ASK_THE_AUTHORITY,
        self::SAY_WHAT_IT_SELLS, self::DESCRIBE_THE_DOCUMENTS, self::FILE_THE_PRODUCTS, self::COMPLETE_SUPPLIERS,
        self::ASK_WHO_OWES_THE_TAX, self::COMPLETE_THE_CASE, self::LOOK_AT_ITS_REGISTRATIONS,
        self::SAY_WHAT_CAME_BEFORE, self::SETTLE_THE_PROPOSED, self::SETTLE_THE_LIMIT, self::LOOK_AT_THE_READING,
    ];

    /** Where a rule reads something that no record of the entity holds. */
    private const ASKED_OF_A_PERSON = [RuleInputs::FROM_SUPPLIED, RuleInputs::FROM_SALE, RuleInputs::FROM_RECORD];

    /** Where a rule may name the country or the state it asks about. */
    private const OF_A_PLACE = [RuleInputs::FROM_DERIVED, RuleInputs::FROM_ENTITY];

    /** The remedies with no page of their own: put right in Odoo, by somebody else, or beside the question. */
    private const ELSEWHERE = [self::LOOK_AT_THE_READING,
        self::ADD_RATE, self::ASK_FOR_ACCESS, self::WAIT_FOR_ODOO, self::CHECK_TAXES, self::READ_APART, self::ANSWER,
        self::ADD_AGAIN, self::COMPLETE_IN_ODOO, self::CHECK_THE_BANK, self::ASK_WHO_KEEPS_THEM, self::ASK_THE_AUTHORITY,
        self::FILE_THE_PRODUCTS, self::COMPLETE_SUPPLIERS, self::ASK_WHO_OWES_THE_TAX, self::COMPLETE_THE_CASE,
    ];

    /** What was missing, and whose move it is. A code not listed here is a fault in the rule. */
    public const GAPS = [
        'nobody_recorded_it' => self::RECORD,
        'recorded_but_not_verified' => self::VERIFY,
        'it_is_recorded_only_for_another_place' => self::RECORD,
        'the_recorded_fact_does_not_answer_this_input' => self::COMPLETE,
        'the_recorded_figure_is_not_exact' => self::COMPLETE,
        'the_entity_has_several_and_the_rule_reads_one' => self::CORRECT_RULE,
        'the_record_states_no_order_for_this_kind' => self::CORRECT_RULE,
        'this_kind_records_one_state_and_not_a_set' => self::CORRECT_RULE,
        'no_recorded_fact_answers_this_type' => self::CORRECT_RULE,
        'no_recorded_fact_states_this_unit' => self::CORRECT_RULE,
        'input_declares_no_known_fact_key' => self::CORRECT_RULE,
        'the_rule_does_not_say_which_figure_it_means' => self::CORRECT_RULE,
        'the_rule_does_not_say_over_what_window' => self::CORRECT_RULE,
        'no_computed_figure_answers_this_type' => self::CORRECT_RULE,
        'this_platform_does_not_compute_that_figure' => self::CORRECT_RULE,
        'this_platform_cannot_place_that_window_on_a_date' => self::CORRECT_RULE,
        'this_question_is_not_asked_of_a_sale' => self::CORRECT_RULE,
        'this_question_is_asked_of_a_record' => self::CORRECT_RULE,
        'nobody_supplied_it' => self::CORRECT_RULE,
        'nobody_answered_it' => self::ANSWER,
        'what_was_read_does_not_fit_the_rule' => self::CORRECT_RULE,
        RuleVerdict::COULD_NOT_BE_EVALUATED => self::CORRECT_RULE,
        'no_company_is_linked_to_this_entity_with_a_verified_link' => self::LINK_COMPANY,
        'not_every_company_of_this_entity_is_open_to_the_reader' => self::ASK_FOR_ACCESS,
        'the_books_of_this_entity_are_in_several_odoo_accounts' => self::READ_APART,
        'this_entity_states_no_currency_and_its_companies_do_not_agree' => self::STATE_CURRENCY,
        'the_figures_could_not_be_stated_in_one_currency' => self::ADD_RATE,
        'part_of_the_window_has_not_been_read' => self::WAIT_FOR_ODOO,
        WindowOfBooks::LINES_NEVER_READ => self::LOOK_AT_THE_READING,
        WindowOfBooks::WITHOUT_LINES => self::LOOK_AT_THE_READING,
        WindowOfBooks::CREDIT_WITHOUT_LINES => self::LOOK_AT_THE_READING,
        WindowOfBooks::READ_UP_TO => self::LOOK_AT_THE_READING,
        WindowOfBooks::BEGIN_LATER => self::SAY_WHAT_CAME_BEFORE,
        WindowOfBooks::BEGIN_AND_NO_FORMATION => self::SAY_WHAT_CAME_BEFORE,
        WindowOfBooks::NOTHING_POSTED => self::SAY_WHAT_CAME_BEFORE,
        WindowOfBooks::NOT_CONFIRMED => self::SETTLE_THE_PROPOSED,
        'no_document_of_this_side_carries_a_tax' => self::CHECK_TAXES,
        'some_months_have_no_entry_in_its_own_books' => self::BRING_ENTRIES,
        'its_own_books_are_not_known_to_be_complete' => self::BRING_ENTRIES,
        'its_own_entries_are_in_several_currencies' => self::STATE_CURRENCY,
        'an_entry_of_its_own_books_does_not_say_this' => self::ASK_WHO_KEEPS_THEM,
        'no_fiscal_period_is_recorded_for_this_entity' => self::RECORD,
        'no_formation_date_is_recorded_for_this_entity' => self::RECORD,
        // What the entity itself is.
        'no_legal_form_is_recorded' => self::RECORD,
        'it_is_recorded_only_for_a_wider_place' => self::COMPLETE,
        'its_registration_is_suspended' => self::ASK_THE_AUTHORITY,
        'its_tax_registrations_do_not_settle_it' => self::LOOK_AT_ITS_REGISTRATIONS,
        'no_rule_in_force_names_the_forms_of_company' => self::APPROVE_RULE,
        'no_rule_in_force_names_this_form' => self::APPROVE_RULE,
        'two_rules_on_forms_claim_the_day' => self::CORRECT_RULE,
        'two_forms_answer_to_that_name' => self::CORRECT_RULE,
        'it_was_formed_under_the_law_of_another_country' => self::CORRECT_RULE,
        'nothing_on_record_answers_this_of_a_company' => self::CORRECT_RULE,
        // Who owns the entity, and from where.
        'this_entity_records_no_country' => self::RECORD,
        'nobody_has_recorded_who_owns_it' => self::RECORD,
        'a_holder_has_no_country_on_record' => self::COMPLETE,
        'the_recorded_holdings_do_not_come_to_a_hundred' => self::COMPLETE,
        'the_holdings_are_in_several_classes' => self::CORRECT_RULE,
        // Whom it dealt with. Some of these stand beside a figure that may be more than what is certain.
        'the_reader_may_not_see_this_part_of_the_books' => self::ASK_FOR_ACCESS,
        'the_rule_does_not_say_which_country' => self::CORRECT_RULE,
        'the_rule_does_not_say_which_state' => self::CORRECT_RULE,
        'the_state_is_not_on_the_register_of_places' => self::CORRECT_RULE,
        'some_customers_have_no_country_on_record' => self::COMPLETE_IN_ODOO,
        'some_customers_have_no_state_on_record' => self::COMPLETE_IN_ODOO,
        'odoo_does_not_say_of_some_customers_whether_they_are_businesses' => self::COMPLETE_IN_ODOO,
        'only_payments_recorded_in_odoo_are_counted' => self::CHECK_THE_BANK,
        'odoo_does_not_say_which_payments_are_transfers' => self::CHECK_THE_BANK,
        'the_statement_lines_do_not_say_where_a_transfer_came_from' => self::CHECK_THE_BANK,
        'no_other_entity_is_named_among_the_related_parties' => self::NAME_THE_PARTY,
        'only_entities_named_among_the_related_parties_are_counted' => self::NAME_THE_PARTY,
        // What it sold and bought.
        'some_lines_do_not_say_what_was_traded' => self::DESCRIBE_THE_DOCUMENTS,
        'nobody_said_which_services_are_supplied_online' => self::SAY_WHAT_IT_SELLS,
        'some_lines_have_no_product_category' => self::FILE_THE_PRODUCTS,
        'nobody_said_where_some_goods_were_sent_from' => self::DESCRIBE_THE_DOCUMENTS,
        'some_suppliers_have_no_country_on_record' => self::COMPLETE_SUPPLIERS,
        'some_purchases_from_abroad_carry_no_tax_in_the_books' => self::ASK_WHO_OWES_THE_TAX,
        'some_documents_are_missing_their_tax_lines' => self::WAIT_FOR_ODOO,
        'only_subscriptions_kept_in_odoo_are_counted' => self::ASK_WHO_KEEPS_THEM,
        'this_odoo_account_keeps_no_subscriptions' => self::ASK_WHO_KEEPS_THEM,
    ];

    /** Whether something that happened is what the rule means. The words are those told with what happened. */
    private const DOUBTS = [
        Happenings::BOOKS_DO_NOT_GO_BACK => self::ASK_WHO_KEEPS_THEM,
        ObligationEngine::NOTHING_ENDED_IT => self::SETTLE_THE_LIMIT,
        Happenings::A_SALE_WITH_NO_COUNTRY => self::COMPLETE_IN_ODOO,
        Happenings::A_CASE_WITH_NO_MARKET => self::COMPLETE_THE_CASE,
        Happenings::NOBODY_SAID_HOW_SERIOUS => self::COMPLETE_THE_CASE,
    ];

    /** Why an obligation that applies has no date, and whose move that is. */
    public const NO_DATE = [
        'the_filing_rule_names_no_dating_rule' => self::CORRECT_RULE,
        'the_dating_rule_has_no_version_in_force' => self::APPROVE_RULE,
        'the_dating_rule_does_not_cover_this_entity' => self::CORRECT_RULE,
        'the_dating_rule_is_undecidable' => self::RECORD,
        'the_anchor_is_not_one_this_platform_can_place' => self::CORRECT_RULE,
        'the_anchor_date_is_not_on_record' => self::RECORD,
        'no_jurisdiction_in_the_chain_states_a_timezone' => self::STATE_TIMEZONE,
        'the_obligation_has_no_period_end' => self::CORRECT_RULE,
        'the_obligation_has_no_period_start' => self::CORRECT_RULE,
        'the_entity_has_no_recorded_fiscal_period' => self::RECORD,
        'no_registration_in_this_jurisdiction_states_a_date' => self::RECORD,
        'the_entity_has_no_recorded_formation_date' => self::RECORD,
        self::NOBODY_GAVE_ONE => self::ADD_AGAIN,
        FilingCycles::NO_FIRST_DAY => self::RECORD,
        // Of a limit to register at: the last day is counted from the day it was passed.
        'the_limit_names_no_dating_rule' => self::CORRECT_RULE,
        'the_limit_does_not_say_what_it_is_measured_on' => self::CORRECT_RULE,
        'the_books_do_not_show_the_limit_as_passed' => self::ASK_WHO_KEEPS_THEM,
        'the_day_it_was_passed_is_in_books_not_read_yet' => self::WAIT_FOR_ODOO,
        'the_day_it_was_passed_may_be_before_the_books_begin' => self::SAY_WHAT_CAME_BEFORE,
        'the_day_it_was_passed_turns_on_a_company_not_confirmed' => self::SETTLE_THE_PROPOSED,
        'the_day_it_was_passed_turns_on_months_without_entries' => self::BRING_ENTRIES,
        'the_day_it_was_passed_turns_on_customers_without_an_address' => self::COMPLETE_IN_ODOO,
        'the_day_it_was_passed_turns_on_an_exchange_rate' => self::ADD_RATE,
        'the_day_it_was_passed_turns_on_sales_without_a_tax' => self::CHECK_TAXES,
        'the_law_of_the_days_before_is_not_settled' => self::APPROVE_RULE,
        'its_registrations_leave_the_first_day_open' => self::ASK_WHO_KEEPS_THEM,
    ];

    /** No rule describes the duty, and whoever added it named no day. */
    public const NOBODY_GAVE_ONE = 'nobody_gave_its_date';

    /** A duty of this kind runs on and is not missing a date. */
    public const RUNS_ON = 'this_kind_of_obligation_does_not_fall_due_on_a_date';

    /**
     * Nor is one to register for a tax, where no last day is counted: the limit asks nothing of the entity,
     * or it is registered. Which of the two is told where registrations are, and a duty is read by more people.
     */
    public const NO_LAST_DAY = 'no_last_day_to_register_is_counted';

    /** What the audit of earlier years says of a limit in a year the entity was registered in. */
    public const REGISTERED = 'it_is_registered_for_this_tax_there';

    /** Why a duty has no date, where nobody has to do anything about that. */
    public const NOTHING_IS_MISSING = [self::RUNS_ON, self::NO_LAST_DAY, self::REGISTERED];

    private const ON_THE_ENTITY = [
        self::RECORD, self::VERIFY, self::COMPLETE, self::LINK_COMPANY, self::STATE_CURRENCY, self::LOOK_AT_ITS_REGISTRATIONS,
        self::SETTLE_THE_PROPOSED, self::SETTLE_THE_LIMIT,
    ];

    /**
     * What one obligation is waiting for.
     *
     * @return list<array<string, mixed>>
     */
    public static function of(LegalObligation $obligation): array
    {
        $reason = is_array($obligation->applicability_reason) ? $obligation->applicability_reason : [];
        $gaps = is_array($reason['gaps'] ?? null) ? $reason['gaps'] : [];
        $declared = is_array($obligation->determinedByVersion?->inputs) ? $obligation->determinedByVersion->inputs : [];
        $entity = (int) $obligation->legal_entity_id;
        $found = [];

        if ($obligation->isUnknown()) {
            $found = self::forARule($entity, $declared, $obligation->unreadInputs(), $gaps, is_array($reason['refused'] ?? null) ? $reason['refused'] : [], (array) ($reason[LegalObligation::BOOKS_LACK] ?? []));
        }

        $undated = is_string($reason['deadline'] ?? null) ? $reason['deadline'] : null;

        if ($obligation->appliesTo() && $obligation->due_on === null && $undated !== null && ! in_array($undated, self::NOTHING_IS_MISSING, true)) {
            [$code, $input] = [...explode(':', $undated, 2), null];
            $found[] = self::entry(self::DATE, $input, null, 'no_date', $code, self::NO_DATE, $entity);
        }

        return $found;
    }

    /**
     * What one rule still has to be told about an entity, whatever asked it.
     *
     * @param  array<string, mixed>  $declared  what the rule says it reads
     * @param  list<string>  $unread  what it read and nothing answered
     * @param  array<string, string>  $gaps  why each was not there, by input
     * @param  list<string>  $refused  what was there and could not be used, and what else left the answer open
     * @param  array<string, list<array{code: string, day?: string|null, count?: int|null}>>  $lacks  everything the books lack for an input
     * @return list<array<string, mixed>>
     */
    public static function forARule(int $entity, array $declared, array $unread, array $gaps, array $refused, array $lacks = []): array
    {
        $found = [];

        foreach (array_unique([...$unread, ...array_keys($gaps)]) as $input) {
            $code = is_string($gaps[$input] ?? null) ? $gaps[$input] : 'nobody_recorded_it';

            // Several things can keep one figure from being whole, and each is settled by somebody else.
            foreach (isset($gaps[$input]) ? $lacks[$input] ?? [] : [] as $lack) {
                $isOfTheBooks = in_array($lack['code'], WindowOfBooks::CODES, true);
                $entry = self::entry(self::APPLICABILITY, (string) $input, $declared[$input] ?? null, 'gap', (string) $lack['code'], self::GAPS, $entity);
                $found[] = $isOfTheBooks ? [...$entry, 'why' => ['code' => $lack['code'], ...WindowOfBooks::sentence($lack)]] : $entry;
            }

            if (isset($gaps[$input], $lacks[$input])) {
                continue;
            }

            $found[] = self::entry(self::APPLICABILITY, (string) $input, $declared[$input] ?? FirstPeriod::declared((string) $input), 'gap', $code, self::GAPS, $entity);
        }

        foreach ($refused as $one) {
            $said = explode(':', (string) $one, 2)[0];

            // Told above, beside what it is about.
            if (in_array($said, $gaps, true)) {
                continue;
            }

            $isADoubt = isset(self::DOUBTS[$said]);
            $code = $isADoubt || isset(self::GAPS[$said]) ? $said : 'what_was_read_does_not_fit_the_rule';
            $input = is_string($one) && str_contains($one, ':') ? substr($one, (int) strrpos($one, ':') + 1) : null;
            $found[] = self::entry(
                self::APPLICABILITY, $input, $input === null ? null : ($declared[$input] ?? null),
                $isADoubt ? 'doubt' : 'gap', $code, $isADoubt ? self::DOUBTS : self::GAPS, $entity,
            );
        }

        return $found;
    }

    /**
     * What would settle one of {@see self::GAPS}, for a page that shows a figure and asks no rule.
     *
     * @return array{code: string, en: string, ar: string, path: string|null}
     */
    public static function whatToDo(string $gap, int $entity): array
    {
        return self::cure(self::GAPS[$gap] ?? self::CORRECT_RULE, $entity);
    }

    /**
     * Everything one entity's obligations are waiting for, the most-blocking piece first.
     *
     * @return array{obligations_unknown: int, obligations_undated: int, pieces_missing: int, items: list<array<string, mixed>>}
     */
    public function register(LegalEntity $entity): array
    {
        $rows = LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->where('lifecycle_state', '<>', LegalObligation::CLOSED)
            ->where(fn ($q) => $q->where('applicability', 'unknown')
                ->orWhere(fn ($q) => $q->where('applicability', 'yes')->whereNull('due_on')))
            // What an earlier period was missing is said of the look back, once for each kind.
            ->exceptUntold()
            ->with(['determinedByVersion:id,legal_rule_id,inputs', 'rule:id,key,title,title_ar', 'jurisdiction:id,code'])
            ->orderBy('id')
            ->get();

        $items = [];
        $unknown = 0;
        $undated = 0;

        foreach ($rows as $row) {
            $missing = self::of($row);
            $unknown += $row->isUnknown() ? 1 : 0;
            $undated += ! $row->isUnknown() && $missing !== [] ? 1 : 0;

            foreach ($missing as $piece) {
                // One missing headcount can hold up nine filings. It is one thing to go and find.
                // A registration for one tax and one for another are two things to find, and only their names differ.
                $about = $piece['fact_key'] ?? $piece['derived_key'] ?? ($piece['entity_key'] === null ? $piece['input'] : $piece['called']['en']) ?? '';
                $key = implode('|', [$piece['stops'], $about, $piece['country'] ?? $piece['state'] ?? '', $piece['kept_to'] ?? '', $piece['why']['code']]);
                $items[$key] ??= [...$piece, 'obligations' => []];
                $items[$key]['obligations'][] = [
                    'id' => (int) $row->id,
                    'title' => $row->called(),
                    'jurisdiction' => $row->jurisdiction?->code,
                    'period_key' => (string) $row->period_key,
                ];
            }
        }

        usort($items, static fn (array $a, array $b): int => [count($b['obligations']), $a['input'] ?? '']
            <=> [count($a['obligations']), $b['input'] ?? '']);

        return [
            'obligations_unknown' => $unknown,
            'obligations_undated' => $undated,
            'pieces_missing' => count($items),
            'items' => $items,
        ];
    }

    /**
     * @param  array<string, string>  $remedies
     * @return array<string, mixed>
     */
    private static function entry(
        string $stops,
        ?string $input,
        mixed $declared,
        string $sentences,
        string $code,
        array $remedies,
        int $entity,
    ): array {
        $remedy = $remedies[$code] ?? self::CORRECT_RULE;
        $source = is_array($declared) ? (string) ($declared['source'] ?? '') : '';

        return [
            'stops' => $stops,
            'input' => $input,
            'fact_key' => $source === RuleInputs::FROM_FACT ? ($declared['fact_key'] ?? null) : null,
            'derived_key' => $source === RuleInputs::FROM_DERIVED ? ($declared['derived_key'] ?? null) : null,
            'entity_key' => $source === RuleInputs::FROM_ENTITY ? ($declared['entity_key'] ?? null) : null,
            // Sales to one country and sales to another are two figures, and two things to find.
            'country' => in_array($source, self::OF_A_PLACE, true) ? ($declared['country'] ?? null) : null,
            'state' => in_array($source, self::OF_A_PLACE, true) ? ($declared['state'] ?? null) : null,
            // And so are the sales of goods and those of services.
            'kept_to' => $source === RuleInputs::FROM_DERIVED ? PartOfTrade::read($declared)?->code() : null,
            'called' => self::called($declared)
                // What a person is asked has no page of its own whose words could be used instead, and
                // what is asked of the company is told apart by what it is registered for and where.
                ?? (in_array($source, [...self::ASKED_OF_A_PERSON, RuleInputs::FROM_ENTITY], true) ? RuleWords::input((string) $input, $declared) : null),
            'why' => ['code' => $code] + ($sentences === 'doubt' ? RuleWords::say('doubt.'.$code) : self::said($sentences.'.'.$code)),
            'remediation' => self::cure($remedy, $entity),
        ];
    }

    /** @return array{code: string, en: string, ar: string, path: string|null} what to do, and the page it is done on where there is one */
    private static function cure(string $remedy, int $entity): array
    {
        return ['code' => $remedy] + self::said('remedy.'.$remedy) + [
            'path' => match (true) {
                in_array($remedy, self::ON_THE_ENTITY, true) => RecordPage::PAGES[LegalEntity::class].$entity.'/who',
                in_array($remedy, [self::BRING_ENTRIES, self::SAY_WHAT_CAME_BEFORE], true) => RecordPage::PAGES[LegalEntity::class].$entity.'/money',
                in_array($remedy, self::ELSEWHERE, true) => null,
                $remedy === self::STATE_TIMEZONE => '/legal/jurisdictions',
                $remedy === self::NAME_THE_PARTY => '/legal/cross-border/related-parties',
                $remedy === self::SAY_WHAT_IT_SELLS => '/legal/cross-border/classifications',
                $remedy === self::DESCRIBE_THE_DOCUMENTS => '/legal/cross-border',
                default => '/legal/rules',
            },
        ];
    }

    /**
     * What the rule calls the thing it asks about, or what this platform calls the figure it reads.
     *
     * @return array{en: string, ar: ?string}|null
     */
    private static function called(mixed $declared): ?array
    {
        if (! is_array($declared)) {
            return null;
        }

        $figure = FigureName::read($declared);
        $label = $declared['label'] ?? $figure['en'] ?? null;

        return is_string($label) && $label !== ''
            ? ['en' => $label, 'ar' => $declared['label_ar'] ?? (isset($declared['label']) ? null : $figure['ar'] ?? null)]
            : null;
    }

    /** @return array{en: string, ar: string} */
    private static function said(string $key): array
    {
        return [
            'en' => (string) __('monitoring.'.$key, [], 'en'),
            'ar' => (string) __('monitoring.'.$key, [], 'ar'),
        ];
    }
}
