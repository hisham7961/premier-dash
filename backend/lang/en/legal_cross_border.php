<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Business across borders, and between the owner's own companies
|--------------------------------------------------------------------------
|
| What the cross-border screens say: why something was not saved, why a question is still open, and
| what each figure was worked out from. An open question is never worded as a clean answer.
|
*/

return [
    'not_saved' => 'This was not saved. The reasons are listed.',
    'not_found' => 'That record was not found among the ones you can open.',

    /** What was asked, as a sentence names it. */
    'fields' => [
        'supply_kind' => 'whether it is goods, a service or supplied online',
        'supplier_country' => 'the supplier\'s country',
        'customer_country' => 'the customer\'s country',
        'storage_country' => 'where the goods are stored',
        'dispatch_country' => 'where it was sent from',
        'destination_country' => 'where it was sent to',
        'customer_is_a_business' => 'whether the customer is a business',
        'data_category' => 'what kind of data it is',
        'place_of_supply_country' => 'the country it was settled to fall under',
        'is_registered_there' => 'whether the company was registered there',
        'presence_kind' => 'what kind of presence it is',
        'has_premises' => 'whether there are premises there',
        'personnel_count' => 'how many people work there',
        'days_present' => 'how many days somebody was there',
        'agent_concludes_contracts' => 'whether an agent signs contracts there',
        'payment_kind' => 'what the payment is for',
        'payer_country' => 'the country of whoever pays',
        'recipient_country' => 'where the recipient is resident for tax',
        'recipient_shareholding_percent' => 'how much of the paying company the recipient holds',
        'recipient_is_beneficial_owner' => 'whether the income is really the recipient\'s own',
    ],

    /** Why a question is not settled. */
    'reasons' => [
        'something_is_not_recorded' => 'Not recorded yet: :names.',
        'a_record_is_not_verified' => 'Recorded, and nobody has checked it: :names.',
        'no_country_is_recorded' => 'No country is recorded for this, so there is nobody\'s law to ask.',
        'the_country_is_not_on_the_register' => 'These countries are not on the register of countries: :names.',
        'no_approved_rule_in_that_country' => 'No approved rule on this question for :names.',
        'no_approved_rule_covers_it' => 'The approved rules were asked and none of them covers this case.',
        'a_rule_could_not_be_run' => 'An approved rule could not be read. Whoever looks after the rules has to repair it.',
        'two_versions_of_a_rule_both_claim_the_date' => 'Two versions of one rule both claim this date: :names.',
        'the_rules_name_different_countries' => 'The rules point to different countries: :names.',
        'the_country_named_has_no_approved_rule' => 'The rules point to :names, and no rule of that country has been approved.',
        'the_recorded_place_is_another_one' => 'The place on record and the place the rules give are not the same: :names.',
        'nothing_is_recorded_there' => 'Nothing is recorded in this country any more.',
        'nobody_has_approved_a_rule_on_establishments_there' => 'There is something on record in this country, and no approved rule says what it amounts to.',
        'a_rule_indicates_exposure' => 'An approved rule indicates exposure. Whether an establishment exists is for a qualified adviser to say.',
        'no_rule_says_there_is_no_exposure' => 'No rule indicated exposure, and none says there is none either.',
        'the_paying_country_is_not_known' => 'The country of whoever pays is not confirmed.',
        'no_approved_rate_in_the_paying_country' => 'No withholding rate has been approved for the paying country.',
        'the_rules_state_different_rates' => 'The approved rules state different rates: :names.',
        'more_than_one_treaty_version_governs_the_date' => 'More than one version of a treaty claims this date.',
        'no_treaty_between_the_two_is_on_record' => 'No approved treaty between the two countries is on record for this date.',
        'a_rule_indicates_it' => 'An approved rule indicates it. Whether it is so is for a qualified adviser to say.',
        'the_rules_asked_indicate_nothing' => 'The approved rules asked do not indicate it. That is not a conclusion: a qualified adviser gives one.',
        'nobody_has_approved_a_rule_on_this' => 'No approved rule speaks to this here, so a qualified adviser has to look at it.',
        'there_is_no_contract_on_file' => 'There is no signed agreement on file.',
        'nothing_shows_a_stranger_would_pay_that_rate' => 'Nothing on file shows that a stranger would have agreed to this rate.',
        'nothing_shows_the_service_was_rendered' => 'Nothing on file shows that the service was rendered.',
        'nothing_shows_how_the_shares_were_counted' => 'Nothing on file shows how the shares were counted.',
        'its_price_has_no_approved_workpaper' => 'No approved transfer pricing file covers its price.',
        'no_approved_rule_gives_it_back' => 'No approved rule of this entity\'s own country says what comes back of tax held back abroad on money it receives.',
        'the_treaty_leaves_it_out_and_no_rule_says_how' => 'The treaty names an exemption, and no approved rule of this entity\'s own country says what that leaves out of its profit.',
        'what_is_given_back_is_not_settled' => 'The approved rules of this entity\'s own country do not settle what comes back. The page of the tax on profit says why.',
        'no_approved_rate_on_profit_at_home' => 'No approved rule states a rate on profit in this entity\'s own country.',
        'the_rate_on_profit_is_not_settled' => 'The rate on profit in this entity\'s own country is not settled. The page of the tax on profit says why.',
        'the_rate_turns_on_the_whole_profit' => 'The tax on profit in this entity\'s own country is charged in bands, so what is due on one payment turns on how large the whole profit is.',
        'the_costs_of_earning_it_are_not_given' => 'The approved rule counts what is left after costs. Give what this payment cost to earn, and work it out again.',
        'the_treaty_names_an_exemption_and_the_rule_a_credit' => 'The treaty names an exemption, and the approved rule gives a credit for tax held back on money received. The credit is what is worked out here. Have somebody check that the exemption does not cover this payment.',
        'a_rule_keeps_some_income_out' => 'Some income is kept out of the profit here: :names. Where that covers this payment, no tax is due on it here and nothing comes back.',
    ],

    'problems' => [
        // Documents, classes of supply and presences
        'the_record_is_not_one_of_ours' => 'Choose a supply or a transfer of data.',
        'name_the_document_or_the_class' => 'Choose a document from the books, or give the class of supplies a name.',
        'a_transfer_of_data_is_described_as_a_class' => 'A transfer of data is described on its own, not on a document.',
        'a_transfer_of_data_has_no_kind_of_supply' => 'A transfer of data is neither goods nor a service. Leave that empty.',
        'only_a_transfer_of_data_has_a_data_category' => 'The kind of data is only for a transfer of data.',
        'say_something_about_it' => 'Fill in at least one answer.',
        'the_kind_of_supply_is_not_one_of_ours' => 'Choose goods, a service or supplied online.',
        'say_what_the_classification_rests_on' => 'Say what the classification rests on.',
        'the_source_is_not_one_to_rely_on' => 'That source has not been accepted, so nothing can rest on it yet.',
        'the_product_is_not_in_these_books' => 'That product is not in the books you can open for this legal entity.',
        'the_document_is_not_in_these_books' => 'That document is not in the books you can open for this legal entity.',
        'the_supplier_is_not_in_these_books' => 'That supplier is not in the books you can open for this legal entity.',
        'the_country_is_not_on_the_register' => 'That country is not on the register. Add it under countries first.',
        'the_kind_of_presence_is_not_one_of_ours' => 'Choose the kind of presence from the list.',
        'the_premises_are_not_this_entity_s' => 'Those premises belong to another legal entity.',
        'the_document_is_not_in_this_entity_s_file' => 'That document does not belong to this legal entity.',
        'say_from_when' => 'Give the date it holds from.',
        'the_end_is_before_the_start' => 'The end date is before the start date.',

        // Checking and ending a record
        'it_is_already_confirmed' => 'This is already confirmed.',
        'it_has_been_replaced' => 'A newer record has replaced this one.',
        'it_has_already_ended' => 'This has already ended.',
        'a_document_is_corrected_and_not_ended' => 'What is recorded about a document is about its own date. Correct it instead of ending it.',
        'say_what_it_was_checked_against' => 'Say which document you checked it against.',

        // Related parties
        'the_basis_is_not_one_of_ours' => 'Choose why the two are related from the list.',
        'give_its_name_in_law' => 'Give the name as it is written on its documents.',
        'the_counterparty_is_not_in_these_books' => 'That contact is not in the books you can open for this legal entity.',
        'the_other_entity_was_not_found' => 'Choose another legal entity that you can open.',
        'it_is_already_on_the_register' => 'This party is already on the register for part of that time. Correct that entry instead.',
        'the_fact_is_not_one_of_ours' => 'Choose what you are recording from the list.',
        'give_the_country_it_is_resident_in' => 'Give the country it is resident in for tax.',
        'say_whether_the_income_is_its_own' => 'Say whether the income is really its own.',

        // Two of the owner's entities read together
        'choose_two_entities_you_hold' => 'Choose two different legal entities that you can open, with all their companies.',
        'say_what_it_is_for' => 'Say what the link is for.',
        'the_two_are_already_linked' => 'These two are already linked.',
        'a_request_is_already_waiting' => 'A request to link these two is already waiting for an answer.',
        'this_is_not_waiting_for_an_answer' => 'This request is no longer waiting for an answer.',
        'it_was_already_taken_back' => 'This link was already taken back.',
        'say_why_it_is_taken_back' => 'Say why the link is being taken back.',
        'this_part_of_the_books_is_not_open' => 'You do not have access to this part of the books.',
        'the_other_side_is_not_open' => 'The two sides can be put together only while the two entities have an approved link and you can open both of them.',
        'the_period_holds_too_many_documents' => 'There are too many documents in this period to compare at once. Choose a shorter one.',
        'that_row_is_not_between_these_two' => 'One of these is not between the two entities.',
        'they_are_not_two_ends_of_one_movement' => 'These are not two ends of one transaction. A sale is matched with a purchase, and money paid with money received.',
        'one_of_them_is_already_paired' => 'One of these is already matched. Undo that first.',

        // Agreements between related parties
        'choose_who_it_is_with' => 'Choose the related party it is with.',
        'the_party_is_not_on_the_register' => 'That party is not on this legal entity\'s register of related parties.',
        'fill_in_the_terms_of_this_kind' => 'Fill in the terms an agreement of this kind has.',
        'a_percentage_goes_with_a_price_that_is_one' => 'Give the percentage the price is worked out with. A fixed price has none.',
        'it_is_paid_before_it_is_declared' => 'It cannot be payable before the day it was declared.',
        'the_shareholding_is_not_on_this_entity_s_record' => 'That shareholding is not on this legal entity\'s record.',
        'something_was_recorded_outside_those_dates' => 'Something was already recorded under this agreement outside those dates.',
        'this_is_not_recorded_under_that_kind' => 'That is not something this kind of agreement has.',
        'it_is_outside_the_dates_of_the_agreement' => 'That day is outside the dates of the agreement.',
        'more_is_repaid_than_was_owed' => 'More would be repaid than was owed on that day.',
        'more_is_drawn_than_was_agreed' => 'More would be drawn than was agreed.',
        'say_who_shares_it_and_how_much' => 'Name at least two who share the cost, and how much of the basis each one has.',
        'somebody_is_listed_twice' => 'Somebody is listed twice.',
        'the_paper_is_not_in_that_file' => 'That document is not one you can open there, or it is not between the two.',
        'it_is_already_there_for_that' => 'That document is already attached for the same purpose.',
        'nothing_is_paid_across_a_border_under_it' => 'Sharing a cost is not a payment that tax is withheld from.',
        'there_is_no_amount_to_withhold_from' => 'There is no amount to work from. Give the payment, or a period in which something was recorded.',

        // Transfer pricing files
        'that_agreement_is_not_on_this_entity_s_record' => 'That agreement is not on this legal entity\'s record.',
        'say_what_was_priced' => 'Say what was priced.',
        'it_is_not_on_odoo_so_choose_an_agreement' => 'This company is not on Odoo, so what it sold to them or bought from them cannot be read. Choose an agreement with them instead: what was done under it is recorded there by hand.',
        'there_is_already_a_draft_of_it' => 'There is already a draft for the same subject and period.',
        'it_is_no_longer_a_draft' => 'This version is no longer a draft. Start a new one to change it.',
        'a_range_has_two_ends_and_a_unit' => 'Give both ends of the range, the lower first, and what it is measured in.',
        'say_which_method_and_why' => 'Say which method was used, why, and which side was tested.',
        'it_rests_on_no_benchmark' => 'Name the comparison the price was tested against, or attach it.',
        'it_has_no_conclusion' => 'Write the conclusion.',
        'it_cites_no_approved_rule' => 'No approved rule of this entity\'s country asks for it yet, so there is nothing to approve it under.',
        'there_is_nothing_in_it_to_price' => 'The books hold nothing between the two in this period.',
        'a_file_of_several_companies_needs_combined_reporting' => 'It covers several companies, and saving it needs the permission for combined reporting.',
        'the_books_have_changed_since' => 'The books have changed since it was drawn up. Save it again to read them afresh.',

        // Tax treaties
        'a_treaty_binds_at_least_two_countries' => 'Choose at least two countries from the register.',
        'that_treaty_is_already_on_record' => 'A treaty with that code is already on record.',
        'it_has_left_draft' => 'This version has left draft and cannot be changed. Record a new one.',
        'that_version_is_already_on_record' => 'This treaty already has a version with that name.',
        'relief_abroad_names_its_article' => 'Give the method of relief and the article it is in, or neither.',
        'it_states_no_rate' => 'This version states no rate.',
        'it_cites_no_accepted_text' => 'It has to cite an official text that somebody has accepted.',
        'it_has_not_been_checked_against_the_text' => 'It has not been checked against the official text yet.',
        'one_in_force_starts_on_or_after_it' => 'The version in force starts on the same day or later. Withdraw that one first.',
        'it_was_already_withdrawn' => 'This version was already withdrawn.',

        // A conclusion on a permanent establishment
        'this_is_not_about_an_establishment' => 'This answer is not about an establishment abroad.',
        'a_newer_answer_has_replaced_it' => 'The records or the rules have changed since, and there is a newer answer.',
        'it_already_has_a_conclusion' => 'This already has a conclusion.',
        'the_conclusion_is_not_one_of_ours' => 'Choose a conclusion from the list.',
        'a_conclusion_needs_its_reasons' => 'Give the reasons for the conclusion.',
    ],

    'notes' => [
        'same_country' => 'Documents between two parties in one country are not listed. If the goods on one were sent abroad, open its invoice and record it from there.',
        'not_a_conclusion' => 'This is what the approved rules say of what is on record. It is not a legal opinion.',
        'asked_of_a_document' => 'Read from the document and from what somebody recorded about it. Nothing is written to the books.',
        'declared_by_people' => 'Every party here was declared by somebody. The platform does not guess a relationship from a name.',
        'as_declared_on_the_day' => 'A transaction is listed when its counterparty was declared a related party on the day of the transaction.',
        'two_ledgers' => 'Each side is read from its own books and nothing is written to either. The two are compared and never netted.',
        'one_ledger' => 'This is this entity\'s own side. The other side is shown only while the two entities have an approved link and you can open both of them.',
        'worked_out_and_posted_nowhere' => 'Figures here are worked out from the agreement and what was recorded under it. Nothing is posted, invoiced or paid.',
        'a_paper_changes_no_figure' => 'A transfer pricing file explains a price the books already hold. Approving one changes no figure anywhere.',
        'a_treaty_is_read_and_not_supplied' => 'Each treaty here was entered by somebody from its official text. The platform supplies none.',
        'none_on_record_is_not_none' => 'A country with nothing on record is one nobody has looked at here. It does not mean that there is no treaty.',
        'each_owes_its_own' => 'Each entity owes what stands under its own name. There is no total, because nobody owes one, and what they owe each other has not been taken out.',
        'one_entity_alone' => 'This is what one entity owes. Where you can open several, each stands beside the others with its own.',
        'an_estimate_is_not_owed_yet' => 'What is called an estimate was worked out from the books and the approved rules. No return says it, and nobody has assessed it.',
        'a_country_as_odoo_has_it' => 'The country is the one on the contact in Odoo. A party without one stands on a line of its own and is counted with no country.',
        'what_a_line_was' => 'What a line was is what somebody said of its document or of its product, or else the kind of product it is in Odoo. Odoo does not say whether a service is supplied online.',
        'some_companies_are_closed' => 'Some companies of this legal entity are not open to you or were taken out of view, so what is in their books is not listed.',
        'what_a_link_allows' => 'A link lets somebody who can open both entities read them side by side. It does not join their accounts or give anybody access to either.',
    ],

    /** How a figure under an agreement was arrived at, or why there is none. */
    'figures' => [
        'nothing_was_asked' => 'Nobody has asked the approved rules anything about its business across borders.',
        'nothing_was_drawn' => 'Nobody has recorded that any of it was drawn.',
        'nothing_was_recorded' => 'Nothing was recorded under it in this period.',
        'interest_actual_365' => 'Simple interest at :rate% a year on what was owed each day, over a year of 365 days.',
        'interest_actual_360' => 'Simple interest at :rate% a year on what was owed each day, over a year of 360 days.',
        'interest_thirty_360' => 'Simple interest at :rate% a year on what was owed, counting every month as 30 days and the year as 360.',
        'still_owed_after_the_last_day' => 'Money was still owed after the last day of the agreement. No interest is worked out for those days, because nothing on record says what was agreed for them.',
        'price_cost_plus' => 'The recorded cost plus :rate%.',
        'price_share_of_revenue' => ':rate% of the recorded revenue.',
        'price_share_of_sales' => ':rate% of the recorded sales.',
    ],

    /** What the tax at home on one payment was worked out from. */
    'at_home' => [
        'before_costs' => 'Taken as part of a profit taxed at one rate, before any cost of earning it.',
        'after_costs' => 'Taken as part of a profit taxed at one rate, after the costs that were given.',
    ],

    /** The words of a transfer pricing file when it is saved. */
    'workpaper' => [
        'title' => 'Transfer pricing file, :entity',
        'range' => ':low to :high',
        'columns' => ['part' => 'Part', 'item' => 'Item', 'on' => 'Date', 'text' => 'Detail', 'amount' => 'Amount', 'currency' => 'Currency'],
        'parts' => ['argument' => 'The argument', 'rules' => 'Rules relied on', 'transactions' => 'What was priced'],
        'items' => [
            'counterparty' => 'Related party', 'category' => 'What was priced', 'arrangement' => 'Agreement', 'method' => 'Method',
            'method_reason' => 'Why that method', 'tested_party' => 'Side tested', 'benchmark' => 'Compared with', 'range' => 'Range found',
            'tested_result' => 'Result tested', 'conclusion' => 'Conclusion',
        ],
        'categories' => [
            'goods' => 'Goods', 'services' => 'Services', 'loan' => 'Loan', 'shared_expense' => 'Shared cost',
            'management_fee' => 'Management fee', 'royalty' => 'Royalty',
        ],
        'methods' => [
            'comparable_uncontrolled_price' => 'Comparable uncontrolled price', 'resale_price' => 'Resale price', 'cost_plus' => 'Cost plus',
            'transactional_net_margin' => 'Transactional net margin', 'profit_split' => 'Profit split', 'other' => 'Another method',
        ],
        'tested' => ['ours' => 'This entity', 'theirs' => 'The other side'],
        'flows' => [
            'sold' => 'Sold', 'bought' => 'Bought', 'credit_sold' => 'Credit note given', 'credit_bought' => 'Credit note received',
            'draw' => 'Drawn', 'repayment' => 'Repaid', 'pooled_cost' => 'Cost shared', 'price_base' => 'Base of the price', 'fixed_fee' => 'Fee',
            'interest' => 'Interest worked out', 'service_fee' => 'Fee worked out', 'royalty' => 'Royalty worked out', 'shared_expense' => 'Cost shared in the period',
        ],
        'states' => [
            'draft' => 'Version :version, a draft by :by on :on. Nobody has approved it.',
            'approved' => 'Version :version, approved by :by on :on.',
            'superseded' => 'Version :version, approved by :by on :on and since replaced by a later one.',
        ],
        'nothing_was_posted' => 'It explains a price the books already hold. No figure in the books was changed.',
        'the_books_moved' => 'The books have changed since it was drawn up.',
        'rows_left_out' => ':count transactions of companies you cannot open are left out.',
        'withheld' => 'Withheld',
        'not_stated' => 'Not stated',
    ],

    /** What the reports on related parties say about a dealing, and about how it was priced. */
    'dealings' => [
        // What each figure of a page is read from.
        'source' => [
            'sales' => 'Posted customer invoices less credit notes, before tax.',
            'payments' => 'Payments recorded in Odoo. The bank account itself was not examined.',
            'own_entities' => 'Posted invoices, bills and credit notes in this entity\'s own books, before tax. An entity is listed once it is named among the related parties, and only to somebody who can open it.',
            'purchases' => 'Posted supplier bills less their credit notes, before tax.',
            'imports' => 'Posted supplier bills for goods, with where the goods were sent from and where they arrived, as somebody recorded it.',
            'taxes' => 'Posted supplier bills whose tax Odoo booked as owed by the buyer, before tax.',
            'orders' => 'Confirmed purchase orders, before tax. What was ordered is not what was received or billed.',
            'expenses' => 'Posted entries on expense accounts, without the cost of what was sold.',
            'subscriptions' => 'Subscriptions in Odoo that are live now and had begun by the last day.',
            'own_entries' => 'All the income in the entries of its own books.',
        ],
        'withheld' => 'Name withheld (entry :entry on the register)',
        'somebody' => 'a related party whose name is withheld',
        'nobody_declared' => 'Nobody was declared as a related party for this period, so there is nothing to list. That does not mean there were none: somebody has to add them to the register.',
        'no_contact_chosen' => 'No contact is chosen for this party in this company\'s Odoo account, so what was done with it cannot be listed.',
        'nothing_posted' => '{1}Nothing was posted in this period with one of the declared related parties.|[2,*]Nothing was posted in this period with :count of the declared related parties.',
        'bases' => [
            'common_ownership' => 'Common ownership', 'control' => 'Control',
            'common_key_management' => 'The same people run both', 'group_membership' => 'Same group',
        ],
        'kinds' => [
            'sold' => 'Sold', 'bought' => 'Bought', 'credit_sold' => 'Credit note given', 'credit_bought' => 'Credit note received',
            'received' => 'Received', 'paid' => 'Paid',
        ],
        'priced' => ':what with :party',
        'totals' => [
            'sold' => 'Total sold', 'bought' => 'Total bought', 'draw' => 'Total drawn', 'repayment' => 'Total repaid',
            'pooled_cost' => 'Total cost shared', 'price_base' => 'Total base of the price', 'fixed_fee' => 'Total fees',
            'received' => 'Total received', 'paid' => 'Total paid',
        ],
        'for_a_period' => ':what, :period',
        'no_file' => 'No transfer pricing file covers these',
        'without_a_file' => ['sold' => 'Sold to :party', 'bought' => 'Bought from :party'],
        'documents' => '{1}One document|[2,*]:count documents',
        'agreement' => 'Agreement: :title',
        'document' => 'Document: :title',
        'tested' => 'Result tested: :result.',
        'range' => 'Range found: :low to :high.',
        'estimate_withheld' => 'Your permissions do not include figures worked out here.',
    ],

    /** What one side's silence means before anything is made of it. */
    'ledgers' => [
        'ours_has_no_books' => 'No company\'s books are linked to this entity, so there is nothing of its own to compare.',
        'theirs_has_no_books' => 'No company\'s books are linked to the other entity, so there is nothing of its own to compare.',
        'ours_is_not_on_odoo' => 'This entity is not on Odoo, and an entry of its own books does not say whom it was with, so there is nothing of its own to compare.',
        'theirs_is_not_on_odoo' => 'The other entity is not on Odoo, and an entry of its own books does not say whom it was with, so there is nothing of its own to compare.',
        'ours_names_nobody' => 'Nobody has said which contact in this entity\'s books is the other one, so its side cannot be read.',
        'theirs_names_nobody' => 'Nobody has said which contact in the other entity\'s books is this one, so the other side cannot be read.',
        'ours_is_read_in_part' => 'Part of this entity\'s books has not been read from Odoo to the end, so some of what they hold may be missing here.',
        'theirs_is_read_in_part' => 'Part of the other entity\'s books has not been read from Odoo to the end, so some of what they hold may be missing here.',
        'ours_was_read_before_the_end' => 'This entity\'s books were last read on :date, before the end of the period.',
        'theirs_was_read_before_the_end' => 'The other entity\'s books were last read on :date, before the end of the period.',
        'kept_in_two_accounts' => 'One side is kept in more than one Odoo account. Each account is totalled on its own, so there is no single difference.',
    ],
];
