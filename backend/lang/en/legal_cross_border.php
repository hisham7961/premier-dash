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
        'say_what_it_was_checked_against' => 'Say which paper you checked it against.',

        // Related parties
        'the_basis_is_not_one_of_ours' => 'Choose why the two are related from the list.',
        'give_its_name_in_law' => 'Give the name as it is written on its papers.',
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
        'the_other_side_is_not_open' => 'The two sides can be put together only while the two entities have an approved link and you can open both of them.',
        'the_period_holds_too_many_documents' => 'There are too many documents in this period to compare at once. Choose a shorter one.',
        'that_row_is_not_between_these_two' => 'One of these is not between the two entities.',
        'they_are_not_two_ends_of_one_movement' => 'These are not two ends of one transaction. A sale is matched with a purchase, and money paid with money received.',
        'one_of_them_is_already_paired' => 'One of these is already matched. Undo that first.',

        // A conclusion on a permanent establishment
        'this_is_not_about_an_establishment' => 'This answer is not about an establishment abroad.',
        'a_newer_answer_has_replaced_it' => 'The records or the rules have changed since, and there is a newer answer.',
        'it_already_has_a_conclusion' => 'This already has a conclusion.',
        'the_conclusion_is_not_one_of_ours' => 'Choose a conclusion from the list.',
        'a_conclusion_needs_its_reasons' => 'Give the reasons for the conclusion.',
    ],

    'notes' => [
        'same_country' => 'Documents between two parties in one country are not listed. If the goods on one were sent abroad, record it on the document.',
        'not_a_conclusion' => 'This is what the approved rules say of what is on record. It is not a legal opinion.',
        'asked_of_a_document' => 'Read from the document and from what somebody recorded about it. Nothing is written to the books.',
        'declared_by_people' => 'Every party here was declared by somebody. The platform does not guess a relationship from a name.',
        'as_declared_on_the_day' => 'A transaction is listed when its counterparty was declared a related party on the day of the transaction.',
        'two_ledgers' => 'Each side is read from its own books and nothing is written to either. The two are compared and never netted.',
        'one_ledger' => 'This is this entity\'s own side. The other side is shown only while the two entities have an approved link and you can open both of them.',
        'what_a_link_allows' => 'A link lets somebody who can open both entities read them side by side. It does not join their accounts or give anybody access to either.',
    ],

    /** What one side's silence means before anything is made of it. */
    'ledgers' => [
        'ours_has_no_books' => 'No company\'s books are linked to this entity, so there is nothing of its own to compare.',
        'theirs_has_no_books' => 'No company\'s books are linked to the other entity, so there is nothing of its own to compare.',
        'ours_names_nobody' => 'Nobody has said which contact in this entity\'s books is the other one, so its side cannot be read.',
        'theirs_names_nobody' => 'Nobody has said which contact in the other entity\'s books is this one, so the other side cannot be read.',
        'ours_was_read_before_the_end' => 'This entity\'s books were last read on :date, before the end of the period.',
        'theirs_was_read_before_the_end' => 'The other entity\'s books were last read on :date, before the end of the period.',
        'kept_in_two_accounts' => 'One side is kept in more than one Odoo account. Each account is totalled on its own, so there is no single difference.',
    ],
];
