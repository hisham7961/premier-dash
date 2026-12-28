<?php

declare(strict_types=1);

/**
 * Messages from the Legal & Compliance Center.
 *
 * `entity_not_found` is the answer to an entity that does not exist **and** to one the caller may
 * not reach. The two are deliberately indistinguishable: V4 §29 asks to "Prevent cross-company
 * disclosure via ... error messages", and a refusal that said "you may not see entity 41" would
 * confirm that entity 41 is real and belongs to somebody — which is the fact worth protecting.
 */
return [
    'entity_not_found' => 'That legal entity was not found.',
    'entity_rejected' => 'That legal entity could not be saved.',
    'fact_rejected' => 'That fact could not be recorded.',
    'scenario_name_taken' => 'You already have a scenario with this name. It may be about a legal entity you can no longer open.',

    // §8's source registry. A source that does not exist and one that has simply not been
    // registered yet are the same answer here, because neither is a fact about anybody's business:
    // these two tables hold public legal knowledge, and there is nothing to disclose by saying so.
    'source_not_found' => 'That legal source was not found.',
    'source_rejected' => 'That legal source could not be saved.',
    'source_version_not_found' => 'That version of the source was not found.',
    'source_version_rejected' => 'That version could not be saved.',
    'source_registry_is_not_coverage' => 'A source listed here is a place the law is published, not '
        .'a country this platform supports. Coverage is decided per jurisdiction, and a source with '
        .'no accepted version supports nothing.',
    'source_fetch_withdrawn_with_host' => 'Permission to read this source over the network was '
        .'withdrawn because its address changed. The allowlist is a permission for a host, so the '
        .'new one has to be authorised in its own right.',
    'source_fetch_is_read_only' => 'This permits reading only. Nothing is ever written to a source, '
        .'and the fetch obeys the allowlist, size limits and redirect controls in its own right.',
    'source_version_awaits_approval' => 'Nothing is in force yet. This is the request; a person '
        .'holding the authority to activate reviewed rules decides it, and the approval is bound to '
        .'this exact text — if the words change, the approval stops matching.',
    'source_version_is_now_frozen' => 'This version is in force and its content can no longer be '
        .'changed. To correct it, record a new version that supersedes it; the history stays '
        .'readable either way.',
    'source_version_withdrawal_is_recorded_not_erased' => 'The version was withdrawn, not deleted. '
        .'Anything already filed under it still cites it; what changes is that nothing new may.',
    'source_normalisation_is_syntactic' => 'This flattens typography — spacing, letter case, digit '
        .'sets, Arabic diacritics and quotation marks — and nothing else. Two texts that say the '
        .'same thing in different words are still reported as different, because deciding they are '
        .'equivalent is a reading and a reading needs a person.',
    'jurisdiction_registry_is_not_coverage' => 'A jurisdiction in this registry is a place this '
        .'platform knows the name of, not a place whose law it holds. Coverage is tracked per '
        .'jurisdiction and starts at unknown; only a sourced, reviewed and approved compliance pack '
        .'moves it, and until one does there is no legal content behind this row at all.',
    'jurisdiction_not_found' => 'That jurisdiction does not exist.',
    'jurisdiction_rejected' => 'The jurisdiction was not saved.',
    'jurisdiction_is_in_use' => 'This jurisdiction cannot be removed while other records name it. '
        .'Removing it would quietly detach every one of them: child jurisdictions would become '
        .'top-level, authorities and their registrations would lose the body that issued them, and '
        .'any approval granted for this jurisdiction would stop saying which jurisdiction it was '
        .'granted for. Reassign or remove those records first.',
    'jurisdiction_coverage_is_not_set_by_hand' => 'Coverage cannot be typed in. It says how much of '
        .'this jurisdiction\'s law is actually held, sourced and reviewed, so only a published '
        .'compliance pack moves it.',
    'authority_not_found' => 'That authority does not exist in this jurisdiction.',
    'authority_rejected' => 'The authority was not saved.',
    'authority_is_in_use' => 'This authority cannot be removed while other records name it. '
        .'Each of them would be left with no issuing body at all. Reassign them first.',
    'in_use_by_records_out_of_reach' => 'Some of them belong to companies you cannot open, so they are not counted here.',
    // --- §6 compliance packs -------------------------------------------------------------------
    'rule_merge_review_not_found' => 'No such merge review in this pack.',
    'rule_merge_review_rejected' => 'This merge review was refused.',
    'rule_merge_needs_a_review' => 'Two rules are merged because a reviewer decided they are the same filing, never because they look alike.',
    'country_pack_not_found' => 'That compliance pack does not exist.',
    'country_pack_rejected' => 'The compliance pack was not saved.',
    'country_pack_holds_nothing_yet' => 'The pack exists but holds nothing. It carries no law until '
        .'a version is recorded under it, its rules are cited and reviewed, and somebody with the '
        .'authority to do so publishes it. Until then this country\'s coverage for this topic stays '
        .'exactly where it was.',
    'country_pack_coverage_is_derived' => 'Coverage is read from the packs that exist, never typed '
        .'in. A topic with no published pack reads as unknown, which means nobody has researched it '
        .'— not that there is nothing to comply with. Packs marked for testing are never counted.',
    'country_pack_version_not_found' => 'That version does not exist in this pack.',
    'country_pack_version_rejected' => 'The version was not saved.',
    'country_pack_version_is_a_draft' => 'The version was recorded as a draft. Nothing in it is '
        .'shown to anybody as law, and it carries no rules until they are written under it.',
    'country_pack_version_awaits_approval' => 'This is a request, not a publication. The approval is '
        .'bound to a checksum of the rules this version actually carries, so if any of them is '
        .'edited before it is used, it stops matching and the publication is refused — the rules a '
        .'reviewer saw are the rules that go live, or none do.',
    'country_pack_version_is_now_live' => 'The pack is published and its rules are in force. The '
        .'country\'s coverage for this topic was re-derived from what is now held.',
    'country_pack_version_withdrawal_is_recorded_not_erased' => 'The version was withdrawn, not '
        .'deleted. Anything already computed from it still cites it; what changes is that nothing '
        .'new may, and the reason you gave is stored so a reader who notices the coverage drop gets '
        .'an answer rather than a gap.',

    // --- §7 rules ------------------------------------------------------------------------------
    'legal_rule_not_found' => 'That rule does not exist in this pack.',
    'legal_rule_rejected' => 'The rule was not saved.',
    'legal_rule_version_not_found' => 'That version does not exist for this rule.',
    'legal_rule_version_rejected' => 'The version was not saved. Every problem found is listed: the '
        .'expression, the inputs it declares and the outcome it states are all checked together, so '
        .'you are not asked to fix one and resubmit to learn about the next.',
    'legal_rule_version_is_a_draft' => 'The version was recorded as a draft. It answers nothing to '
        .'anybody until it cites an accepted text, is reviewed, and is activated on an approval.',
    'legal_rule_version_is_a_proposal' => 'This was recorded as a proposal, written by a model and '
        .'signed for by nobody. It is marked as such everywhere it appears and it cannot be put in '
        .'force: a person has to read it and take responsibility for it first. The confidence score '
        .'is how sure the model was, not how likely the law is to say this.',
    'legal_rule_version_responsibility_is_a_persons' => 'You have taken responsibility for this '
        .'reading of the law. It is no longer marked as a proposal, the confidence score has been '
        .'removed with it, and it can now be submitted for approval.',
    'legal_rule_version_awaits_approval' => 'This is a request, not an activation. The approval is '
        .'bound to a checksum of the expression, so if the rule is edited before it is used, it '
        .'stops matching and the activation is refused.',
    'legal_rule_version_is_now_frozen' => 'The rule is in force and its content can no longer be '
        .'changed. To change what it says, supersede it with a new version: a figure already '
        .'computed from this one must still read as having been computed from it.',
    'legal_rule_simulation_is_not_a_determination' => 'This is what the rule would answer on the '
        .'evidence you supplied. It is not a determination, nothing was recorded, and it says '
        .'nothing about whether anybody actually owes anything. An answer of unknown means the rule '
        .'could not be settled on what it was given — the evidence it lacked is listed — and it is '
        .'never the same as no.',
    'legal_rule_grammar_is_closed' => 'These are the only operators, input types and outcome fields '
        .'a rule may use. The grammar is deliberately small and has no arithmetic, no loops and no '
        .'way to call anything: a rule is a statement that can be read by a reviewer who does not '
        .'write software, and checked by one who does.',

    /*
     * How each step of a verdict was reached, for the trace a reviewer reads.
     *
     * Named rather than numbered, because the trace exists to be read by somebody deciding whether
     * to trust a figure. `no_evidence` and `incomparable` are the two that matter most: both are
     * reasons an answer is unknown, and a client that rendered either as "does not apply" would be
     * making exactly the mistake the three-valued logic exists to prevent.
     */
    'rule_trace_compared' => 'Compared against the stated figure.',
    'rule_trace_unknown_comparison' => 'The two could not be compared, so this step is unknown.',
    'rule_trace_no_evidence' => 'No evidence was supplied for this input, so this step is unknown. '
        .'It is not a no.',
    'rule_trace_incomparable' => 'The evidence was supplied but could not be compared with the '
        .'stated figure — a different unit, or a value of the wrong kind — so this step is unknown.',
    'rule_trace_membership' => 'Checked whether the value is one of those listed.',
    'rule_trace_knowledge' => 'Checked only whether the evidence exists at all, not what it says.',

    // The rule itself could not be run. Not a gap in the evidence — a gap in the rule.
    'rule_trace_the_stored_rule_could_not_be_evaluated' => 'This rule could not be run at all: what '
        .'is stored for it is no longer a valid rule, so nothing about this obligation has been '
        .'decided. It is unknown rather than settled, and a curator has been told.',

    // A row count is a lower bound too, so a comparison against one has the same asymmetry. So has a
    // sum that something unrecorded could add to.
    'rule_trace_an_unrecorded_row_would_change_this' => 'This compares what is recorded with the '
        .'stated number, and something that nobody recorded could give the opposite answer. So this '
        .'step is unknown rather than settled.',

    // The six set-question reasons. The pair that answers from what we hold alone, and the pair
    // that withholds — a reader is owed the difference between "we checked and the answer is no"
    // and "we checked what we have, and nobody has told us it is all of it".
    'rule_trace_a_member_is_in_the_list' => 'At least one of the recorded entries is in the list, '
        .'which settles this however much else may be unrecorded.',
    'rule_trace_a_member_is_outside_the_list' => 'At least one of the recorded entries is not in '
        .'the list, which settles this however much else may be unrecorded.',
    'rule_trace_no_member_is_in_the_list_and_the_record_is_closed' => 'None of the entries is in '
        .'the list, and the list of entries was stated to be complete.',
    'rule_trace_every_member_is_in_the_list_and_the_record_is_closed' => 'Every entry is in the '
        .'list, and the list of entries was stated to be complete.',
    'rule_trace_no_member_is_in_the_list_but_the_record_is_open' => 'None of the recorded entries '
        .'is in the list — but nobody has stated that these are all of them, so an unrecorded '
        .'entry could be. This step is unknown rather than no.',
    'rule_trace_every_member_is_in_the_list_but_the_record_is_open' => 'Every recorded entry is in '
        .'the list — but nobody has stated that these are all of them, so an unrecorded entry need '
        .'not be. This step is unknown rather than yes.',
    /*
     * The ordered questions. "The three largest shareholders" names a part of a set by rank, and
     * all three of these sentences are about the two ways that part can fail to be stated: the
     * order may rest on rows nobody promised were all of them, or it may run out at exactly the
     * place the rule cuts it. Neither is answered by picking.
     */
    'rule_trace_the_selection_is_settled' => 'The entries were put in the stated order and the '
        .'places the rule asks for were taken from the stated end. Nothing was tied where the rule '
        .'cuts, so there is only one such selection.',
    'rule_trace_every_admissible_selection_agrees_despite_the_tie' => 'Entries were tied at exactly '
        .'the place the rule cuts, so which of them is selected is not stated — but every selection '
        .'that is consistent with the record gives this same answer, so the tie does not change it.',
    'rule_trace_the_order_is_tied_where_the_rule_cuts_it' => 'Entries were tied at exactly the '
        .'place the rule cuts, and the answer depends on which of the tied entries is counted as '
        .'selected. Nothing in the record states an order among equals, so this step is unknown '
        .'rather than decided by picking one.',
    'rule_trace_the_order_rests_on_rows_nobody_promised_were_all_of_them' => 'An order over the '
        .'recorded entries is not an order over all of them: a single unrecorded entry could rank '
        .'above any of these and change which ones the rule reaches. Nobody has stated that these '
        .'are all of them, so this step is unknown in both directions.',
    'rule_trace_always' => 'This branch always holds.',
    'rule_trace_negated' => 'The answer below was reversed. An unknown stays unknown.',
    'rule_trace_settled_by_a_child' => 'One branch settled this on its own.',
    'rule_trace_a_child_is_unknown' => 'No branch settled it and at least one is unknown, so this '
        .'is unknown.',
    'rule_trace_every_child_agrees' => 'Every branch agreed.',
    'rule_trace_unknown_operator' => 'The stored expression uses something this engine does not '
        .'know. Nothing was computed from it.',
    // Why a rule's question could not be answered from what is recorded.
    'rule_gap_nobody_recorded_it' => 'Nobody has recorded this yet.',
    'rule_gap_recorded_but_not_verified' => 'It is recorded, and nobody has verified it yet.',
    'rule_gap_it_is_recorded_only_for_another_place' => 'It is recorded for another place only, and not for the one this rule belongs to.',
    'rule_gap_nobody_supplied_it' => 'It was not given with the question.',
    'rule_gap_this_question_is_not_asked_of_a_sale' => 'This asks about a single sale, and there is no sale here to read it from.',
    'rule_gap_this_question_is_asked_of_a_record' => 'This asks about a single record, and there is no record here to read it from.',
    'rule_gap_the_rule_does_not_say_which_figure_it_means' => 'The rule does not say which computed figure it means.',
    'rule_gap_the_rule_does_not_say_over_what_window' => 'The rule does not say over which period to compute the figure.',
    'rule_gap_no_computed_figure_answers_this_type' => 'No figure this platform computes answers the rule in the form it asks for.',
    'rule_gap_the_figure_could_not_be_computed' => 'The figure could not be computed from the records held here.',
    'rule_gap_input_declares_no_known_fact_key' => 'The rule names a fact this platform does not record.',
    'rule_gap_the_record_states_no_order_for_this_kind' => 'The records do not say which of these comes first.',
    'rule_gap_the_recorded_fact_does_not_answer_this_input' => 'What is recorded does not answer the question the rule asks.',
    'rule_gap_no_recorded_fact_answers_this_type' => 'No recorded fact answers the rule in the form it asks for.',
    'rule_gap_the_entity_has_several_and_the_rule_reads_one' => 'Several are recorded and the rule reads only one.',
    'rule_gap_this_kind_records_one_state_and_not_a_set' => 'One value is recorded at a time, and the rule asks for a list.',
    'rule_gap_no_recorded_fact_states_this_unit' => 'The recorded figure is in another unit from the one the rule uses.',
    'rule_gap_the_recorded_figure_is_not_exact' => 'The recorded figure is not exact enough to compare.',
    'rule_gap_this_platform_does_not_compute_that_figure' => 'This platform does not compute that figure.',
    'rule_gap_this_platform_cannot_place_that_window_on_a_date' => 'The period the rule names cannot be placed on a calendar.',
    'rule_gap_this_entity_records_no_country' => 'This entity records no country, so nothing can be told to be abroad.',
    'rule_gap_nobody_has_recorded_who_owns_it' => 'Nobody has recorded who owns this entity.',
    'rule_gap_the_holdings_are_in_several_classes' => 'The holdings are in several classes of shares, and each percentage is of its own class.',
    'rule_gap_a_holder_has_no_country_on_record' => 'One of the holders has no country on record.',
    'rule_gap_the_recorded_holdings_do_not_come_to_a_hundred' => 'The recorded holdings do not come to 100%.',
    'rule_gap_no_company_is_linked_to_this_entity_with_a_verified_link' => 'No company on Odoo is linked to this legal entity by a verified link, and no entries of its own books were brought in.',
    'rule_gap_some_months_have_no_entry_in_its_own_books' => 'The entries of its own books say nothing of some of these months, so there may be more.',
    'rule_gap_its_own_books_are_not_known_to_be_complete' => 'Nothing on record says yet that its own books are complete for these months, so there may be more.',
    'rule_gap_its_own_entries_are_in_several_currencies' => 'The entries of its own books are in more than one currency, and it states none of its own.',
    'rule_gap_an_entry_of_its_own_books_does_not_say_this' => 'It is not on Odoo, and the entries of its own books do not say this.',
    'rule_gap_not_every_company_of_this_entity_is_open_to_the_reader' => 'The figure adds up every company of the legal entity, and you do not hold all of them.',
    'rule_gap_the_books_of_this_entity_are_in_several_odoo_accounts' => 'The books of this legal entity are in more than one Odoo account, and their amounts are not added together.',
    'rule_gap_this_entity_states_no_currency_and_its_companies_do_not_agree' => 'This entity states no currency and its companies keep theirs in different ones.',
    'rule_gap_the_figures_could_not_be_stated_in_one_currency' => 'The figures could not all be stated in one currency.',
    'rule_gap_the_lines_of_these_documents_were_never_read' => 'The lines of these documents have never been read from Odoo, so what they came to may be more.',
    'rule_gap_some_documents_have_no_lines_here' => 'Some documents of this period have an amount and none of their lines is here, so there may be more.',
    'rule_gap_a_credit_note_has_no_lines_here' => 'A credit note of this period has none of its lines here, so what the documents come to is not known.',
    'rule_gap_the_books_begin_after_the_company' => 'The books on Odoo begin after the company was formed, and nobody has said that nothing was sold before, so there may be more.',
    'rule_gap_the_books_begin_and_no_formation_date_is_recorded' => 'The books on Odoo begin inside this period and no formation date is recorded, so it may have sold something before them.',
    'rule_gap_nothing_was_ever_posted_in_the_books' => 'The books on Odoo were read and nothing was ever posted in them, and nobody has said that nothing was sold.',
    'rule_gap_a_company_proposed_for_it_is_not_confirmed' => 'A company is proposed as this entity\'s and not confirmed, so its sales and purchases are left out.',
    'rule_gap_the_books_were_not_read_to_the_end_of_it' => 'The books on Odoo were last read before the end of this period, so there may be more.',
    'rule_gap_part_of_the_window_has_not_been_read' => 'Part of the period the rule looks back over has not been read from Odoo.',
    'rule_gap_no_document_of_this_side_carries_a_tax' => 'Nothing in the books carries a tax, so how much of it is taxable is not known.',
    'rule_gap_the_reader_may_not_see_this_part_of_the_books' => 'You do not have access to this part of the books.',
    'rule_gap_the_rule_does_not_say_which_country' => 'The rule does not say which country it means.',
    'rule_gap_the_rule_does_not_say_which_state' => 'The rule does not say which state it means.',
    'rule_gap_the_state_is_not_on_the_register_of_places' => 'The state the rule names is not among the places on record.',
    'rule_gap_some_customers_have_no_country_on_record' => 'Some of the customers have no country in Odoo, so part of these sales may have been there.',
    'rule_gap_some_customers_have_no_state_on_record' => 'Some of the customers in that country have no state in Odoo, so part of these sales may have been there.',
    'rule_gap_odoo_does_not_say_of_some_customers_whether_they_are_businesses' => 'Of some of the customers Odoo does not say enough to tell a business from an individual, so part of these sales may belong here.',
    'rule_gap_only_payments_recorded_in_odoo_are_counted' => 'Only payments recorded in Odoo are counted. The bank account itself was not examined.',
    'rule_gap_odoo_does_not_say_which_payments_are_transfers' => 'Odoo does not say which of these payments are transfers between the company\'s own accounts.',
    'rule_gap_the_statement_lines_do_not_say_where_a_transfer_came_from' => 'The bank statement lines read from Odoo do not say from which bank or country a transfer came.',
    'rule_gap_no_other_entity_is_named_among_the_related_parties' => 'None of the owner\'s other legal entities is named among this one\'s related parties.',
    'rule_gap_only_entities_named_among_the_related_parties_are_counted' => 'Only the entities named among the related parties are counted, and there may be others.',
    'rule_gap_some_lines_do_not_say_what_was_traded' => 'Some of the lines name no product and nobody described their document, so part of this amount may belong here.',
    'rule_gap_nobody_said_which_services_are_supplied_online' => 'Nobody has said of some of the services whether they are supplied online, so part of this amount may belong here.',
    'rule_gap_some_lines_have_no_product_category' => 'Some of the lines have no product category in Odoo, so part of this amount may belong here.',
    'rule_gap_nobody_said_where_some_goods_were_sent_from' => 'Nobody has said where some of the goods were sent from and where they arrived, so more of them may be imports.',
    'rule_gap_some_suppliers_have_no_country_on_record' => 'Some of the suppliers have no country on record, so part of these purchases may belong here.',
    'rule_gap_some_purchases_from_abroad_carry_no_tax_in_the_books' => 'Some purchases from abroad carry no tax in the books, and nobody has said whether the buyer owes any on them.',
    'rule_gap_some_documents_are_missing_their_tax_lines' => 'Some of the documents charged a tax and its lines have not arrived from Odoo, so what was taxed is not known.',
    'rule_gap_only_subscriptions_kept_in_odoo_are_counted' => 'Only subscriptions kept in Odoo are counted, so there may be more.',
    'rule_gap_this_odoo_account_keeps_no_subscriptions' => 'No subscriptions were found in this Odoo account, and that does not mean that the company sells none.',
    'rule_gap_no_formation_date_is_recorded_for_this_entity' => 'No formation date is recorded for this legal entity.',
    'rule_gap_nothing_on_record_answers_this_of_a_company' => 'This is not something the record of a company answers.',
    'rule_gap_no_legal_form_is_recorded' => 'No legal form is recorded for this entity.',
    'rule_gap_it_was_formed_under_the_law_of_another_country' => 'The entity was formed under the law of another country, so its form is none of those this law names.',
    'rule_gap_two_forms_answer_to_that_name' => 'Two rules use the name on its record for two different forms.',
    'rule_gap_two_rules_on_forms_claim_the_day' => 'Two versions of a rule on forms of company are in force on that day.',
    'rule_gap_no_rule_in_force_names_the_forms_of_company' => 'No approved rule describes the forms of company where it was formed, so its form cannot be matched to one.',
    'rule_gap_no_rule_in_force_names_this_form' => 'No approved rule describes the form on its record.',
    'rule_gap_its_registration_is_suspended' => 'Its registration is suspended, and nobody has said what is still asked of it.',
    'rule_gap_its_tax_registrations_do_not_settle_it' => 'What is on record of its tax registrations does not settle this. Whoever may see them finds them on the page of the entity.',
    'rule_gap_it_is_recorded_only_for_a_wider_place' => 'It is recorded for a wider place than the one asked about, so nobody can say it of this one.',
    'rule_gap_no_fiscal_period_is_recorded_for_this_entity' => 'No financial year is recorded for this legal entity.',
    'rule_gap_the_rule_asks_for_a_field_this_record_does_not_have' => 'The rule asks for something this record has no place for.',
    'rule_gap_this_record_is_not_the_kind_the_rule_asks_about' => 'The rule asks about another kind of record.',
    'rule_gap_the_product_has_no_class_in_the_scheme_the_rule_names' => 'The rule asks how the product is classed under a scheme it has no class in yet. The class it has under another scheme does not answer that.',
    'rule_gap_the_product_has_several_classes_and_the_rule_names_no_scheme' => 'The product is classed under several schemes and the rule does not say which one it means. They give different answers.',
    'rule_gap_the_recorded_value_is_not_readable' => 'What is recorded here cannot be read as an answer to the rule.',
    'rule_gap_the_recorded_figure_is_in_another_unit' => 'The recorded figure is in another unit from the one the rule uses.',

    /*
     * §8's monitoring. Every one of these sentences is holding the same line: a check is an
     * observation, a difference is a candidate, and neither is a finding that the law changed.
     */
    'source_check_not_found' => 'No such check of this source.',
    'source_check_rejected' => 'That acknowledgement cannot be recorded.',
    'source_check_is_an_observation' => 'Each row is one look at this source and what came back. '
        .'A check records evidence; it does not accept any text, and it does not put anything in '
        .'force. Where no change is reported, the question may simply not have been answerable.',
    'source_change_is_a_candidate_not_a_finding' => 'These are differences between the text served '
        .'and the version in force, found by comparing normalised hashes. A difference is a '
        .'candidate amendment for a person to read — it is not a finding that the law changed, and '
        .'no obligation, deadline or figure has been altered by it.',
    'source_change_acknowledgement_is_not_acceptance' => 'Recorded as read. The text that differed '
        .'has not been accepted and is not in force: that needs a version, an approval and '
        .'re-authentication.',

    'obligation_not_found' => 'No such obligation, or none this reader may see.',
    'obligation_list_is_what_is_known' => 'This is what the rules on record say these entities owe — not everything they owe. A '
        .'jurisdiction with no compliance pack contributes nothing to this list, and an empty list '
        .'is not a clean bill. Where an obligation reads unknown, the rule applies but something '
        .'it needs has not been recorded.',
    'obligation_trace_explains_the_rule' => 'The trace is how the rule reasoned, not a conclusion about this company. An input listed '
        .'as missing means nobody has recorded it, which is different from it being zero or absent '
        .'in fact.',
    'obligation_evidence_rejected' => 'That evidence cannot be recorded.',
    'obligation_recorded_but_status_unchanged' => 'The evidence was recorded. The obligation was not marked compliant, for the reason given.',
    'obligation_closure_rejected' => 'This obligation cannot be closed.',
    'obligation_closure_is_not_compliance' => 'Closed records that the work has stopped, not that the duty was met. The compliance '
        .'status is unchanged: an obligation closed without an answer still reads unknown, which '
        .'is the truth about it.',
    'tower_no_coverage_is_not_compliance' => 'These figures cover only the jurisdictions a compliance pack has been published for. A country with no pack contributes nothing — it is not counted as compliant.',
    'tower_score_publishes_its_denominator' => 'Every score shows what it was divided by and what it left out. A partial score is marked as an estimate rather than presented as the whole picture.',
    'tax_position_needs_a_figure_permission' => 'A tax position holds recorded tax and modelled '
        .'tax, and this account may read neither. Reading what Odoo posted needs permission to '
        .'view tax; reading what an approved rule says it should have been needs permission to '
        .'view estimated liability and exposure.',
    'tax_position_recorded_is_what_odoo_posted' => 'The recorded figures are tax Odoo posted on '
        .'documents in this period. Nothing here is written back to Odoo and nothing here changes '
        .'an amount it recorded.',
    'tax_position_estimate_is_not_a_filing' => 'The estimate is the sales in this period at the '
        .'rate an approved rule states for each of them. It is this platform’s arithmetic over '
        .'approved rules, not a return, not an assessment, and not advice.',
    'other_taxes_estimate_is_not_a_filing' => 'The estimate is supplier documents of this period at '
        .'the rate an approved rule states on the date of each. It is this platform’s arithmetic over '
        .'approved rules, not a return, not an assessment, and not advice.',
    'other_taxes_some_bases_are_not_mirrored' => 'Payroll tax and customs duty are not '
        .'available because this platform holds no record of what each is charged on: no payroll '
        .'records and no import declarations. Not because a sync has failed. The rules in force for '
        .'them are still listed, so that a rate this platform cannot apply can be seen.',
    'tax_domains_not_covered_is_not_not_required' => 'Not covered means that nobody has approved a rule on it here. It does not mean that nothing is required.',
    'tax_standing_is_for_a_person_to_conclude' => 'The approved rules may indicate where this entity is resident or answerable. Whether it is so is for a qualified adviser to conclude, and until somebody has, it is not known.',
    // What a sale is waiting for before digital services tax can be worked out on it.
    'digital_services_waiting' => [
        'nobody_has_said_what_was_sold' => '{1} One document sells a service nobody has classified, so whether it was supplied online is not known.|[2,*] :count documents sell a service nobody has classified, so whether they were supplied online is not known.',
        'the_customers_country_is_not_recorded' => '{1} One document names a customer whose country is not recorded.|[2,*] :count documents name customers whose country is not recorded.',
        'the_place_of_supply_has_not_been_asked' => '{1} For one document, nobody has asked the approved rules where it is taxed.|[2,*] For :count documents, nobody has asked the approved rules where they are taxed.',
        'the_place_of_supply_is_not_settled' => '{1} Where one document is taxed is not settled.|[2,*] Where :count documents are taxed is not settled.',
    ],
    'other_taxes_residence_is_approximated_by_country' => 'The withholding base is supplier '
        .'documents whose partner’s recorded country differs from this entity’s. Country is a '
        .'proxy for tax residence and not the legal test: a supplier incorporated abroad with a '
        .'permanent establishment here is a resident this platform cannot see. Suppliers whose '
        .'country is not recorded are excluded from the base and counted separately, rather than '
        .'assumed to be resident or foreign.',
    'tax_position_two_bases_two_sources' => 'There are two bases and they are not the same figure. '
        .'The taxable base is what Odoo’s own tax rows were computed on, which exists only where a '
        .'tax applied. The sales base is read from the sale lines and covers the sale whether a '
        .'tax was charged on it or not, which is why a difference between them is a finding rather '
        .'than an error.',
    'taxes_abroad_note' => 'Each place is worked out by its own approved rules and in its own currency, from the '
        .'documents that fall under it. What no approved rule and no record places is counted as not settled and is in none '
        .'of these figures. A sale that falls under another place leaves the figures of this entity\'s own country only where '
        .'an approved rule of that country says so. A purchase stays in them. Nothing here is added to them.',
    /** Sales that fall under a registration in another country, and what the law of the entity's own makes of them. */
    'sales_abroad' => [
        'home' => 'this entity\'s country',
        'treatment' => [
            'leaves' => 'Left out of this estimate',
            'stays' => 'In this estimate by rule',
            'unsettled' => 'Not settled, and still in',
            'place_open' => 'Place not settled, and still in',
        ],
        'because' => [
            'leaves' => 'An approved rule of :home takes sales taxed under your registration in :place out of what is taxed at home. They are in neither the estimate nor the recorded tax beside it.',
            'stays' => 'An approved rule of :home keeps sales taxed under your registration in :place among those taxed at home.',
        ],
        'why' => [
            'no_rule' => 'No approved rule of :home says whether sales taxed under your registration in :place stay in this estimate. They are still in it.',
            'not_covered' => 'The approved rules of :home on sales abroad do not cover these ones under your registration in :place. They are still in this estimate.',
            'two_versions' => 'Two approved versions of one rule of :home claim the same days, so neither is used. The sales under your registration in :place are still in this estimate.',
            'contradicted' => 'Approved rules of :home answer differently for these sales under your registration in :place. They are still in this estimate.',
            'not_recorded' => 'The rule of :home asks something that is not recorded for these sales in :place: :names. They are still in this estimate.',
            'not_read' => 'These sales in :place could not be read again, so no rule was asked. They are still in this estimate.',
            'too_many' => 'There are too many sales in :place to put to the rules at once, so they are still in this estimate. Ask about a shorter period.',
            'several_places' => 'What is on record does not say which of your registrations these sales fall under, :place or another. They are still in this estimate.',
            'place_not_settled' => 'Whether these sales fall under :place at all is not settled, so the rules of :home were not asked. They are still in this estimate.',
        ],
        'both' => 'The same sales are in the estimate of both countries. The law of both may ask for it. An adviser can say whether one gives relief.',
        'still_in' => 'Some of these sales are taxed under a registration abroad, and no approved rule settles whether they stay.',
        'kind' => [
            'goods' => 'Goods', 'service' => 'Services', 'electronically_supplied' => 'Supplied online', 'nobody_said' => 'Not classified',
        ],
        'filing' => [
            'label' => 'Sales taxed under a registration abroad',
            'why' => 'This return still holds sales taxed under a registration in :place, and no approved rule settles whether they belong here. Write what was decided and who decided it.',
        ],
    ],
    'tax_position_period_is_too_long' => 'A tax position covers a filing period. Longer than three '
        .'years is almost always a mistyped year, so it is refused rather than answered slowly.',
    'threshold_crossing_is_not_an_obligation' => 'A figure over a limit means the figure is over '
        .'the limit. Whether this business must register depends on its residency, its activities '
        .'and the exemptions that apply to it, which are decided from evidence this screen does '
        .'not gather.',
    'threshold_has_no_forecast' => 'These figures are measured, not projected: each is what the '
        .'books record for the window the rule states. A projection of when a limit would be '
        .'reached is published separately and is labelled an estimate, because a date a business '
        .'would plan a registration around must be read as the extrapolation it is.',
    'threshold_near_is_our_own_mark' => 'A limit is called near once :share% of it is used. That mark '
        .'is this platform\'s own and is written in no law.',
    'threshold_registration_is_not_said' => 'Whether the company is registered already for one of these taxes, and since when, is not said here.',
    'threshold_forecast_is_an_estimate' => 'A projected crossing is an estimate, not a legal date '
        .'and not a filing deadline. It extends the shape of measured history and knows nothing of '
        .'a won tender, a lost customer or a change of activity. The month is given because a '
        .'monthly history cannot locate a crossing to a day; a precise day would be a false '
        .'precision, and the figures the projection was fitted to are published beside it.',
    'threshold_forecast_needs_finance_view' => 'A projected crossing may only be read by someone '
        .'who may read this business\'s own figures. The limits themselves are public legal '
        .'knowledge and are readable on the threshold screen without this permission.',
    'threshold_forecast_needs_closed_accounts' => 'A projected crossing is worked out from accounts of these books that are closed to this account. Reading it takes the permission for sensitive accounts of the books.',
    'threshold_forecast_needs_every_company' => 'A projected crossing is worked out from every '
        .'company of this legal entity, and you do not hold all of them. The limits themselves are '
        .'readable on the threshold screen.',
    'threshold_crossed_so_the_trajectory_is_shown' => 'This limit has already been reached, so no '
        .'date is projected for reaching it. What is projected is where the window is heading: this '
        .'window drops a month as it gains one, so a business over the limit today can be under it '
        .'within months, and the totals below say whether this one is.',
    'threshold_already_crossed_so_no_forecast' => 'This limit has already been reached, so there '
        .'is no date to project. What the books record, and when it was reached, is on the '
        .'threshold screen.',
    'threshold_known_in_part' => 'What the entries come to is less than the limit, and some of these months have none, so whether it was passed is not known.',
    'threshold_known_apart_from_what_is_missing' => 'What the books hold is less than the limit, and they may not hold all of it, so whether it was passed is not known.',
    'limit_passed_before_and_again' => 'It was first passed on :day and stayed so until :until. No registration followed, so the time to register counts from then.',
    'limit_passed_and_under_it_again' => 'It was passed on :day and stayed so until :until. No registration followed, and no approved rule says that falling back under it ends the duty.',
    'threshold_known_apart_from_some_sales' => 'What is certain is less than the limit. With the sales nobody can place it may be more, so whether it was passed is not known.',
    'threshold_is_in_another_unit' => 'One of the two is a number of sales and the other an amount, so they are not compared.',
    'limits_may_be_missing' => 'A limit of a place this company only sells into may be missing here. :because',
    'limits_on_file_are_all_left_out' => 'None of the limits on file is held against this company. Those left out are named with the reason.',
    'limit_place_the_entity_answers_to_it' => 'The company answers to this place.',
    'limit_place_a_branch_or_a_registration_is_there' => 'A branch or a registration on record is there.',
    'limit_place_it_is_recorded_as_dealing_there' => 'It is on record as dealing there.',
    'limit_place_its_books_show_customers_there' => 'Its books show customers there.',
    'limit_left_out_the_place_is_switched_off' => 'The place is switched off, so its limits are not watched.',
    'limit_left_out_the_limit_reads_nothing_of_what_is_sold_there' => 'The company is not there, and this limit does not go by what is sold into the place, so there is nothing to hold it against.',
    'limit_passed_the_limit_began_that_day' => 'The limit began to apply on that day, and the figure was over it already.',
    'limit_passed_two_versions_of_the_limit_claim_the_days_before' => 'Two approved versions of the limit claim the days before, and which of them was the law is not settled.',
    'limit_passed_the_limit_does_not_say_what_it_is_measured_on' => 'The version of the limit that was the law on the days before does not say what it is measured on.',
    'limit_passed_nobody_looked_further_back' => 'The figure was over the limit on the first day looked at, and nobody looked further back.',
    'limit_passed_the_limit_is_in_another_unit' => 'On the days before, the limit was in another unit from the figure, and the two are not converted.',
    'limit_passed_the_window_cannot_be_placed_on_those_days' => 'The period the limit is measured over cannot be placed on the days before.',
    'threshold_is_in_another_currency' => 'This limit is in :limit and the books are in :figure, and the rule does not say at which day\'s exchange rate the two are compared. A limit passed at a rate nobody named would be an answer this platform made up, so they are not compared. Once the rule names the rate, they are.',
    'threshold_not_comparable_so_no_forecast' => 'This limit could not be compared against the '
        .'books, so nothing can be projected from them either. The reason the comparison was '
        .'refused is given on the threshold screen and applies here unchanged.',
    'threshold_forecast_has_no_series' => 'A month-by-month history could not be built for this '
        .'figure, so there is nothing to project. The coverage that was available is given '
        .'alongside, and a projection fitted to months nobody has read would be a line drawn '
        .'through a gap.',
    'provision_is_an_estimate' => 'A provision is what this business expects to owe for a period no '
        .'authority has settled. It is asserted, not measured: nothing in the accounting mirror '
        .'holds it and no approved rule computes it, which is why each one carries the basis '
        .'somebody wrote for it, and why it is never added to tax actually recorded.',
    'provision_was_refused' => 'This provision could not be recorded. The reasons are listed.',
    'credit_reduces_nothing_until_it_is_settled' => 'A credit reduces a computed liability only '
        .'while it is approved and its eligibility is settled. One whose eligibility is uncertain '
        .'stays on the register, reduces nothing, and is listed for somebody to review. The basis '
        .'beside each credit is what somebody wrote for it, not a finding by any authority.',
    'credit_was_refused' => 'This credit could not be recorded. The reasons are listed.',
    'period_result_is_not_accounting_profit' => 'A taxable result is what somebody recorded for a '
        .'period, with the basis they wrote for it. It is not accounting profit: a tax law makes '
        .'its own adjustments to that, no approved rule here states them, and nothing on this '
        .'register is taken from the books. It is recorded before any loss brought forward is taken '
        .'off it: the loss schedule does that, and a result recorded after it would have the same '
        .'loss taken twice.',
    'loss_schedule_is_not_a_return' => 'These balances are worked out from results somebody '
        .'recorded and approved rules that were in force. No authority has agreed them, and what a '
        .'return may claim is for whoever files it to settle.',
    'period_result_was_refused' => 'This result could not be recorded. The reasons are listed.',
    'approval_is_necessary_but_not_sufficient' => 'Approving a request grants the authority to '
        .'carry it out. It does not carry it out: the act is performed separately and spends the '
        .'approval, and the payload is checked again at that moment.',
    'approval_about_number' => ':what, number :number',
    'approval_rejected' => 'This decision could not be recorded. The reasons are listed.',
    'approval_operation' => [
        'legal.rule_version.activate' => 'Put a reviewed rule version in force',
        'legal.source_version.accept' => 'Accept a source version as the text a rule may cite',
        'legal.source_change.accept' => 'Accept a difference in an official text as a change in the law',
        'legal.jurisdiction.certify' => 'Sign for what is on record for a jurisdiction',
        'legal.country_pack.publish' => 'Publish a country pack version',
        'legal.obligation.close' => 'Close an obligation',
        'legal.risk.close' => 'Close a risk',
        'legal.risk_fine.lower' => 'Lower a fine that counts as imposed',
        'legal.obligation_evidence.accept' => 'Accept evidence that an obligation was met or was not',
        'legal.obligation_status.override' => 'Replace a worked-out compliance status with a judgement',
        'legal.filing.submit_external' => 'Submit a filing to an authority',
        'legal.correspondence.send' => 'Send correspondence to an authority',
        'legal.contract_text.approve' => 'Approve the words of a contract',
        'legal.document.share_external' => 'Share a document outside this installation',
        'legal.advisor.engage' => 'Engage an outside adviser for one legal entity',
        'legal.advisor.rule_sign_off' => 'An adviser\'s sign-off on a rule version',
        'legal.advisor.report_approval' => 'An adviser\'s approval of a report',
        'legal.payment.authorise' => 'Authorise a payment',
        'legal.contract.sign' => 'Sign a contract',
        'legal.procedure.perform' => 'Do something outside for the company',
        'legal.policy.enforcement_activate' => 'Turn a guardrail refusal on or off, or change it',
        'legal.policy.change' => 'Change a guardrail policy that refuses nothing',
        'legal.guardrail.release' => 'Release a held operation, once',
        'legal.ai_proposal.accept' => 'Accept a proposal the assistant drafted',
        'finance.consolidation_structure.approve' => 'Approve who belongs to a group and how',
        'finance.consolidation_policy.approve' => 'Approve the policy of a group\'s consolidation',
        'finance.consolidation_chart.approve' => 'Approve the accounts of a group and what goes to each',
        'finance.consolidation_adjustment.approve' => 'Approve an entry of a group\'s consolidation',
        'strategy.plan.approve' => 'Approve a strategic plan',
        'strategy.decision.approve' => 'Approve a strategic decision',
        'strategy.opportunity.advance' => 'Take an opportunity to its next stage',
        'strategy.guardian.change' => 'Change what a guardian looks for',
        'strategy.remedy.approve' => 'Go ahead with a remedy',
        'strategy.score_model.change' => 'Change what each part of a score weighs',
        'strategy.officer.mandate' => 'Set what the strategy adviser may do',
        'research.budget.approve' => 'Approve a budget for research',
        'enterprise.case.accept' => 'Let a difference stand',
        'enterprise.tie.decide' => 'Say whether two records of money belong together',
        'enterprise.tolerance.change' => 'Change what difference may pass',
        'enterprise.price_rule.change' => 'Say something of a price',
        'enterprise.term.verify' => 'Verify what a contract promises in numbers',
        'enterprise.supply_rule.change' => 'Change how supply is reckoned',
        'workforce.budget.raise' => 'Approve what an office of the workforce may spend',
        'workforce.version.approve' => 'Approve the terms of an AI employee',
        'workforce.grant.give' => 'Give an AI employee more permissions for a time',
        'workforce.work.approve' => 'Let work of an AI employee go on',
        'workforce.plan.start' => 'Begin the plan of a project',
        'workforce.lesson.adopt' => 'Adopt a lesson the workforce learned',
        'workforce.deliverable.accept' => 'Accept a result of an AI employee',
        'enterprise.plan.approve' => 'Agree to a plan for the day something is gone',
        'enterprise.procedure.approve' => 'Agree to how something is done here',
        'enterprise.authority.approve' => 'Decide which source is believed, or what is expected of it',
        'enterprise.connector.approve' => 'Approve a version of a connector written here',
        'enterprise.asking.budget' => 'Let asking a provider cost up to a sum in a month',
        'enterprise.process.agree' => 'How a process is meant to go, or what it should come to',
        'enterprise.improvement.approve' => 'Do an improvement as it was recommended',
        'enterprise.leak.accept' => 'Let go of money that is missing',
        'enterprise.project_plan.approve' => 'Approve what a project is measured against',
        'enterprise.budget.approve' => 'Approve a version of a budget',
        'enterprise.cost_rule.change' => 'Say whose a cost of a service is',
        // The two claims §18 keeps apart, named apart here too: one is what a body here decided,
        // the other is what an authority did about it.
        'legal.governance_act.record' => 'Record a governance decision',
        'legal.governance_registration.attest' => 'Record that an authority registered an act',
        'legal.governance_act.withdraw' => 'Withdraw a recorded governance decision',
        'legal.governance_registration.withdraw' => 'Withdraw a record that an authority registered an act',
        'legal.rule.merge' => 'Treat two rules as one question',
        'legal.tax_provision.approve' => 'Carry a tax provision',
        'legal.tax_credit.approve' => 'Put a tax credit on the register',
        'legal.tax_period_result.approve' => 'Accept the taxable result of a period',
        'legal.tax_ledger.release' => 'Take an approved tax figure off its register',
        'legal.own_books.record' => 'Count something in the books kept here',
        'legal.own_books.complete' => 'Say that the books kept here are complete for a month',
        'legal.tax_liability.resolve' => 'Change what is owed on a tax without a payment',
        'legal.tax_settings.change' => 'Change how a company’s tax is set up',
        'legal.tax_registration.change' => 'Change a registration with a tax authority',
        'legal.tax_register.switch' => 'Turn a tax register off or on',
        // §12's two closing stages. Two entries because they are two claims: one says an
        // accountant looked at the close, the other that somebody signed it off.
        'legal.closing_period.review' => 'Record an accountant review of a closing period',
        'legal.closing_period.approve' => 'Approve a closing period',
        'legal.closing_period.countersign' => 'Put a second name to a decision about a close',
        'legal.closing_period.reopen' => 'Open an approved closing period again',
        'legal.closing_exception.accept' => 'Accept that something is missing from a close',
        'legal.compliance_record.decide' => 'Decide on a compliance record',
        'legal.compliance_notice.release' => 'Approve the exact text of a notice',
        'legal.workflow_step.approve' => 'Approve a finished workflow step',
        'legal.filing.review' => 'Record a review of a filing',
        'legal.filing.approve' => 'Approve a filing',
        'legal.filing_form.adopt' => 'Take a description of an authority’s form into use',
        'legal.taxonomy.adopt' => 'Take a reporting taxonomy into use',
        'legal.filing_layout.adopt' => 'Take an authority’s own layout for a file into use',
        'legal.planning_scenario.approve' => 'Approve a planning scenario as a basis for planning',
        'legal.product_claim.decide' => 'Decide what a market makes of a marketing claim',
        'legal.product_recall_text.approve' => 'Approve words drafted about a recall for a person to use',
        'legal.intercompany_relationship.approve' => 'Allow two of your own entities to be read side by side',
        'legal.transfer_pricing_workpaper.approve' => 'Approve a transfer pricing file',
        'legal.treaty_version.activate' => 'Put a verified treaty version in force',
        'legal.exchange_rates.approve' => 'Use the exchange rates an authority published',
        'legal.permanent_establishment.conclude' => 'Record a conclusion on a permanent establishment',
        'legal.tax_standing.conclude' => 'Record a conclusion on residence, nexus or a treaty claim',
        'admin.account.recover' => 'Let somebody back into their account',
        'finance.planned_cash.approve' => 'Approve a planned receipt or payment',
        'finance.expense_kind.approve' => 'Approve the kind of an expense account',
        'inventory.reorder.approve' => 'Approve what to buy and how much',
    ],
    'closing_is_not_a_filing' => 'A completed closing checklist is not a legally compliant filing and not an audited financial statement.',
    'closing_period_rejected' => 'This closing period could not be changed. The reasons are listed.',
    'closing_period_not_found' => 'No such closing period.',
    'closing_export_refused' => 'This export was refused because a figure it needs is unavailable. The figures and their reasons are listed.',

    /*
     * §16's product-market statuses, reasons and caveats.
     *
     * Every sentence here is holding one line: an unresearched market is not a compliant one, and
     * a document nobody recorded is not evidence that one is required. The reasons say which of
     * those a reader is looking at, because `not_researched` and `no_record_held` render
     * identically on a screen that shows only a status.
     */
    'product_market_nobody_has_researched_this_market' => 'Nobody has established what this market '
        .'requires for this product in this role. This is not a finding that the product is '
        .'compliant, and it is not a finding that it is not.',
    'product_market_this_market_requires_no_registration_for_this_role' => 'Somebody researched '
        .'this market and recorded that no product registration is required in this role. That is '
        .'a finding with an author and a date, not an absence.',
    'product_market_researched_and_no_registration_is_recorded' => 'This market was researched and '
        .'no registration is recorded against the product. Nothing here says the product may be '
        .'marketed.',
    'product_market_a_registration_is_with_the_authority_and_undecided' => 'A registration has been '
        .'submitted and the authority has not decided. A submission is not an approval.',
    'product_market_the_registration_has_lapsed' => 'The registration was approved and its validity '
        .'period has ended. It is not in force on the date asked.',
    'product_market_the_registration_is_recorded_as_expired' => 'The registration is recorded as '
        .'expired.',
    'product_market_the_authority_has_suspended_the_registration' => 'The authority has suspended '
        .'this registration.',
    'product_market_the_registration_has_been_withdrawn' => 'This registration has been withdrawn.',
    'product_market_a_registration_is_recorded_as_not_submitted' => 'A registration is recorded for '
        .'this market and has not been submitted to the authority.',
    'product_market_an_approved_registration_is_in_force' => 'An approved registration is in force '
        .'on the date asked, with the authority and the registration number recorded.',
    'product_market_the_approval_was_granted_against_another_formulation_or_label' => 'The approval '
        .'in force was granted against a different formulation or label version from the one this '
        .'product now carries. An approval does not carry over to a reformulation.',
    'product_market_the_approval_does_not_say_which_formulation_or_label_it_covers' => 'This '
        .'product states a formulation or label version and the approval does not say which one it '
        .'was granted against, so it cannot be shown to cover the current one.',
    'product_market_the_recorded_registration_states_nothing_this_engine_knows' => 'The recorded '
        .'registration carries a decision this engine does not know. Nothing has been concluded '
        .'from it.',

    // The caveats: true, owed to a reader, and not the status.
    'product_market_no_formulation_or_label_version_is_recorded_on_either_side' => 'Neither the '
        .'product nor the approval records a formulation or label version, so the approval is not '
        .'bound to a composition.',
    'product_market_a_recorded_health_licence_is_not_in_force' => 'A health or marketing licence is '
        .'recorded for this market and none of the recorded licences is in force. This does not say '
        .'the market requires one.',
    'product_market_a_recorded_conformity_certificate_is_not_in_force' => 'A conformity certificate '
        .'is recorded for this market and none of the recorded certificates is in force. This does '
        .'not say the market requires one.',
    'product_market_the_document_behind_an_approval_is_not_held' => 'No copy of the approval '
        .'document is filed against this record. The registration stands on what was recorded about '
        .'it.',
    'product_market_the_regulatory_classification_is_not_researched' => 'The regulatory '
        .'classification for this market is not researched. It is not the Odoo product category, '
        .'which is a commercial grouping and says nothing about which rules apply.',
    'product_market_the_regulator_behind_a_recorded_document_is_unknown' => 'The competent '
        .'regulator for a recorded document is not on file. The document is recorded; who issued it '
        .'is not.',

    'task_deadline_belongs_to_the_obligation' => 'A task carries the team’s own target. The statutory deadline belongs to the obligation and is shown as the obligation states it.',
    'task_rejected' => 'This task could not be changed. The reasons are listed.',
    'task_not_found' => 'No such task.',

    /*
    |--------------------------------------------------------------------------
    | §11's continuous financial audit
    |--------------------------------------------------------------------------
    |
    | Every sentence a reader of a historical sweep is owed, and three of them are refusals.
    | `audit_is_not_an_audit_opinion` travels on every response from the controller: the single
    | most likely misuse of this feature is somebody forwarding a clean sweep to a bank as
    | assurance, which owner §11 forbids in as many words.
    */
    'audit_is_not_an_audit_opinion' => 'This is a set of checks against recorded data and approved '
        .'rules, not an audit opinion, an assurance conclusion, a certification or a sign-off. It '
        .'establishes no fact about anyone’s conduct, and a period with no finding is a period in '
        .'which these particular checks found nothing — not a period that has been cleared.',

    'audit_judges_each_period_on_its_own_law' => 'Each period is judged against the approved rule '
        .'version that was in force during that period, not against the rules in force today. The '
        .'version used is named beside every period and every finding, so a conclusion about a past '
        .'period can be checked against the law that applied to it.',

    'audit_reads_the_source_and_never_writes' => 'The audit reads the accounting source and never '
        .'writes to it. Nothing here corrects a document, and a remediation is a note recorded in '
        .'this platform for a person to act on.',

    'audit_figures_need_both_grants' => 'The figures in a finding put tax the accounting source '
        .'posted beside tax an approved rule states. To see them you still need: :permissions. The '
        .'finding, its periods, its evidence and the rule versions behind it are shown without them.',

    'audit_remediation_is_a_request_only' => 'This was recorded in this platform only. Nothing was '
        .'sent to the accounting source and no document was changed.',

    'audit_remediation_rejected' => 'This request could not be recorded. The reasons are listed.',
    'audit_review_task_title' => 'Look at what the checks found in the books of :company',
    'audit_review_task_detail' => 'The daily checks found something that should not wait and that the run before had not seen. Open the audit page to see which records it is about and what to do in Odoo.',
    'audit_step_refused' => 'This could not be done. The reasons are listed.',
    'audit_run_rejected' => 'This audit could not be opened. The reasons are listed.',
    'audit_run_not_found' => 'No such audit run for this legal entity.',
    'audit_period_not_found' => 'This audit has no such period.',
    'audit_finding_not_found' => 'No such audit finding for this legal entity.',
    'audit_window_ends_before_it_starts' => 'The end of the audit window is before its start.',

    // §24's additional compliance modules, and §4's legal cost outlook.
    'modules_absence_is_not_compliance' => 'An area with nothing in it says so. An empty register does not show that there is nothing to record.',
    'modules_unknown_is_not_not_applicable' => 'An area nobody has looked into reads as not known. That is not the same as having looked and found that it does not apply.',
    'screening_needs_the_parties_key' => 'The screening position is withheld: it needs permission to view sensitive parties.',
    'screening_is_never_clear_without_a_dated_list' => 'A screening run against a list of unknown age is reported as stale, never as clear. This platform publishes no identity conclusion of its own.',
    'controls_incomplete_is_not_ineffective' => 'A control missing part of its definition is counted as neither effective nor failing. It is reported as incomplete, with the parts it is missing.',
    // Why an amount about an entity has no currency to stand in.
    'no_one_currency' => [
        'of_its_companies' => 'This entity states no functional currency and its companies do not agree on one, so there is no one currency to say this in.',
        'of_its_own_entries' => 'This entity states no functional currency and the entries of its own books do not settle on one, so there is no one currency to say this in.',
        'no_books' => 'This entity states no functional currency and has no books to take one from: no company on Odoo is linked to it with a verified link, and no entries of its own were brought in.',
    ],
    'costs_are_never_one_number' => 'Money already spent, money still owed and a projection are three figures. They are published separately and never added into one total.',
    'cost_budget' => [
        'no_books' => 'A budget is measured against the books a company keeps on Odoo. No company there is linked to this legal entity with a verified link, so none can be set yet.',
        'out_of_reach' => '{1} One more company keeps books for this legal entity, and you may not open them. Its budget is not shown.|[2,*] :count more companies keep books for this legal entity, and you may not open them. Their budgets are not shown.',
        'withheld' => 'What is still to be paid needs the permission to see legal amounts.',
        'nothing' => 'The legal register holds nothing that falls due by the end of the year. That is not to say that nothing is owed.',
        'basis' => 'On the legal register with the day it falls due. A bill for it may be in the books already, so it is not added to what was spent.',
        'no_day_known' => '{1} One fine is owed and the day to pay it by is not on record. It is not counted.|[2,*] :count fines are owed and the day to pay them by is not on record. They are not counted.',
        'payment_not_recorded' => '{1} One cost or fine fell due before today and nobody recorded whether it was paid. It is not counted.|[2,*] :count costs or fines fell due before today and nobody recorded whether they were paid. They are not counted.',
    ],

    // §19's recommendations (R19.19).
    'recommendations_are_about_the_record' => 'Each of these is about what is on file here: something stated and not checked, a market with nothing recorded, a number that differs from the one on file. None of them says what a law requires. The comparison answers that from published rules, or says it cannot.',
    'recommendations_exclude_proposals' => 'What the assistant put forward and nobody has reviewed is left out and listed apart.',

    // Why an answer that rested on a rule is not given again. `:rules` are their titles.
    'scenario_stopped' => [
        'replaced' => 'A rule has been replaced since this was worked out: :rules. The rule in force now may say something else, so the question is put to it only when you ask.|:count rules have been replaced since this was worked out: :rules. The rules in force now may say something else, so the question is put to them only when you ask.',
        'withdrawn' => 'A rule this rests on is no longer in use, and nothing on file replaces it: :rules.|:count rules this rests on are no longer in use, and nothing on file replaces them: :rules.',
        'gone' => 'A rule this rested on is no longer on file.|:count rules this rested on are no longer on file.',
        'silent' => 'A rule this rests on says nothing about :date, the day the question asks about: :rules.|:count rules this rests on say nothing about :date, the day the question asks about: :rules.',
        'changed' => 'A rule was changed after it was approved, so nothing may rest on it until it is approved again: :rules.|:count rules were changed after they were approved, so nothing may rest on them until they are approved again: :rules.',
        'treaty' => 'The text of a treaty this rests on no longer applies on :date: :treaties. The one in force now may say something else, so the question is put to it only when you ask.',
    ],

    // The compliance registers, sanctions lists and notices.
    'notice_is_never_delivered_from_here' => 'Nothing is delivered from here. Once the exact text is approved, a person gives it to whoever it is for and records that they did.',
    'sanctions_lists_come_from_people' => 'No sanctions feed is connected. Names are compared only with lists somebody has downloaded from the publisher and uploaded here.',
    'sanctions_list_has_no_names' => 'This list is on record without its names, so nothing can be compared with it.',

    // The withholding schedule: how a document stands, and where a treaty's rate stands for its supplier.
    'withheld_abroad' => [
        'note' => 'What the documents of customers in other countries show as tax held back. Tax a customer took off only when paying is in no document: record it on the register by hand. Nothing here comes off a tax until it is on the register with its paper and somebody else has approved it.',
    ],
    'withholding' => [
        'note' => 'Worked out on each supplier\'s document, not on the day it was paid. A supplier is taken to be resident in the country recorded for it, which is not the legal test. Nothing is withheld or paid from here.',
        'state' => [
            'withheld' => 'Tax to hold back',
            'nothing_is_withheld' => 'Covered, with nothing to hold back',
            'not_covered' => 'Not covered by any approved rule',
            'not_settled' => 'Not settled',
            'country_not_recorded' => 'The supplier\'s country is not recorded',
        ],
        'treaty' => [
            'applied' => 'The treaty\'s lower rate is used',
            'waiting' => 'The treaty\'s rate is waiting for a review, and the whole rate stands until then',
            'refused' => 'Reviewed: this supplier may not claim the treaty\'s rate',
            'not_asked' => 'There is a treaty with this country, and nobody has asked whether this supplier may claim its rate',
            'kind_not_recorded' => 'The supplier may claim the treaty, but what it is paid for is not recorded, so its rate is not known',
            'does_not_reach' => 'A review was made, and it does not reach this date, this country or this text of the treaty',
            'no_lower_rate' => 'The supplier may claim the treaty, and it allows no lower rate for this payment',
        ],
        'paid_for' => ['dividend' => 'Dividend', 'interest' => 'Interest', 'royalty' => 'Royalty', 'service_fee' => 'Service fee'],
    ],
    // The line a scenario's answer opens with.
    'scenario_says' => [
        'label' => [
            'left_after_tax' => 'Change in what is left after tax',
            'profit_before_tax' => 'Change in profit, before tax',
            'change_in_sales' => 'Change in sales',
            'change_in_profit' => 'Change in profit',
            'change_in_tax' => 'Change in the tax on it',
            'profit_in_a_year' => 'Profit in its first year, before tax',
            'left_in_a_year' => 'Left after tax in its first year',
            'tax_together' => 'Change in tax, companies together',
            'left_together' => 'Change in what is left, companies together',
            'employing' => 'What employing them would cost in a year',
            'salaries' => 'Salaries',
            'employer_contributions' => 'Paid on top by the employer',
            'employee_deductions' => 'Taken from their pay',
            'at_the_border' => 'What would be charged at the border',
            'received' => 'What would reach the shareholder',
            'withheld' => 'Withheld first',
            'against_the_limit' => 'Against the registration limit',
            'limit' => 'The limit',
            'supposed' => 'Sales supposed',
            'above_it' => 'Above it by',
            'below_it' => 'Room left below it',
            'registering' => 'Registering there',
            'branch_or_company' => 'A branch or a separate company',
            'what_would_change' => 'What would change',
            'asked_for' => 'What would be asked for',
        ],

        'each_place_costs' => 'Each place has its own cost',
        'each_place_charges' => 'Each place charges on its own',
        'each_place_withholds' => 'Each place withholds on its own',

        'no_limit' => 'No approved rule states a registration limit here',
        'passes' => 'This passes the registration limit',
        'passes_in' => 'This passes the registration limit in :month',
        'passes_some' => 'This passes :yes of :all registration limits',
        'below' => 'This stays below the registration limit',
        'below_every_limit' => 'This stays below every registration limit on file',
        'limit_does_not_apply' => 'The registration limit on file does not apply to this',
        'limit_not_known' => 'Whether this passes a registration limit is not known',
        'limit_may_not_apply' => 'Whether that limit applies to this business is not settled',

        'register_there' => 'Registration would be needed there',
        'no_registration_there' => 'Registration would not be needed there',
        'registration_not_known_there' => 'Whether registration is needed there is not known',
        'register_in' => 'Registration would be needed in :yes of :count place|Registration would be needed in :yes of :count places',
        'no_registration_in' => 'Registration would not be needed in :no of :count place|Registration would not be needed in :no of :count places',
        'register_nowhere' => 'Registration would not be needed in any of them',
        'registration_not_settled' => 'Whether registration is needed is not settled for any of them',
        'places_not_known' => 'For :count of them it is not known|For :count of them it is not known',

        'duties_apply' => ':count duty would apply|:count duties would apply',
        'activity_brings' => ':count duty would come with it|:count duties would come with it',
        'activity_brings_nothing' => 'No rule on file asks for anything because of it',
        'licence_not_known' => 'Whether it needs a licence is not known',
        'activity_not_named' => 'No approved rule names the activity :activities|No approved rule names these activities: :activities',
        'owed_whatever_the_activity' => ':count duty is owed whatever the activity|:count duties are owed whatever the activity',
        'duties_begin' => ':count duty would begin|:count duties would begin',
        'duties_end' => ':count duty would end|:count duties would end',
        'duties_differ' => ':count duty is not the same for both|:count duties are not the same for both',
        'duties_not_settled' => ':count duty is not settled yet|:count duties are not settled yet',
        'only_a_branch' => 'On a branch only: :n',
        'only_a_company' => 'On a separate company only: :n',
        'same_either_way' => 'The same duties either way',
        'no_difference_settled' => 'No difference between them is settled yet',
        'nothing_changes' => 'No duty on file would begin or end',
        'no_change_settled' => 'What would change is not settled yet',
        'nothing_settled' => 'Nothing is settled yet',
        'no_rule_speaks' => 'No approved rule says anything about this',
    ],

    'tax_working_not_permitted' => 'This tax working is shown to people who may open the report of the same name.',

    // Books in more than one Odoo account. Said by whatever would otherwise have added them up, with
    // what is left to do where it is said.
    'books_kept_apart' => [
        'why' => 'These books are kept in :count Odoo accounts, and amounts from different accounts are not added together.',
        'choose' => 'Choose one company to read its own figures.',
        'listed' => 'Each company\'s own amount is listed.',
        'apart' => 'Read each company\'s books by themselves, and have an accountant say what they come to together.',
    ],

    // Stands in the preview of an authority's own layout, where a file says what it is.
    'layout_preview' => 'Every value is invented, to show what the file looks like. It is nobody’s filing.',

    'advisor_pack_period' => 'One pack covers at most three years.',
    'executive_review_period' => 'One review looks back over at most two years.',
    'advisor_pack_not_permitted' => 'The pack names people and holds tax figures, so it goes only to somebody who may see both and may export.',
    'evidence_package_not_permitted' => 'The evidence package holds every area, so it goes only to somebody who may see names and amounts as well.',
];
