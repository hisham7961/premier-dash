<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Products and the markets they are sold in
|--------------------------------------------------------------------------
|
| What the product screens say: why something could not be saved, what a market's rule found in a
| file, and what is known about a product's batches. Each sentence is one a person acts on, so it
| says what to do and never names the check that refused.
|
*/

return [
    'not_saved' => 'This was not saved. The reasons are listed.',
    'not_found' => 'That record was not found among the ones you can open.',
    'nothing_was_sent' => 'Approving a text lets a person use it. This platform sends nothing.',

    'problems' => [
        // The product, its company and its file
        'the_company_is_not_one_you_hold' => 'You do not have access to that company.',
        'the_company_is_not_linked_to_this_entity_by_a_verified_link' => 'That company is not linked to this legal entity, or the link has not been verified yet.',
        'the_product_is_not_in_this_company_s_books' => 'That product is not in this company\'s books.',
        'the_market_is_not_on_record' => 'That country is not on record. Add it under countries first.',
        'another_company_keeps_this_file' => 'This product already has a file for that country in that role, kept by another company of the same legal entity. Open it from that company, or ask somebody who can.',
        'the_role_is_not_one_of_ours' => 'Choose a role from the list.',
        'the_document_is_not_in_this_entity_s_file' => 'That document does not belong to this legal entity.',
        'the_authority_is_not_on_record' => 'That authority is not on record. Add it under the country first.',
        'the_end_is_before_the_start' => 'The end date is before the start date.',

        // What was found out about a market
        'the_finding_is_not_one_of_ours' => 'Choose a finding from the list.',
        'a_finding_that_nothing_is_required_needs_a_note' => 'Say where you read that no registration is needed. The next person has nothing else to check it against.',
        'a_classification_is_a_scheme_and_a_code_together' => 'Give the classification scheme and the code together.',
        'a_classification_needs_the_accepted_text_it_was_read_in' => 'Choose the accepted source the classification was read in. A classification from memory cannot be saved.',
        'the_product_already_has_that_class' => 'The product already has that class for those days, read in the same text.',
        'say_from_when_the_new_class_holds' => 'The product already has a class in that scheme. Say from when the new one holds, or put the other one right.',
        'another_class_of_that_scheme_holds_on_those_days' => 'The product has another class in that scheme for some of those days. A scheme has one class on any day, so end the other one or put it right first.',
        'that_class_no_longer_counts' => 'That class was put right or taken back already.',
        'that_class_has_already_ended' => 'That class already has a last day.',

        // Registrations, licences and certificates
        'the_kind_of_paper_is_not_one_of_ours' => 'Choose the kind of document from the list.',
        'the_standing_of_the_paper_is_not_one_of_ours' => 'Choose the standing of the document from the list.',
        'a_submission_needs_its_date' => 'Give the date it was submitted.',
        'an_approval_needs_its_number_its_authority_and_its_date' => 'An approval needs its number, the authority that gave it and the date it was given.',
        'a_conformity_certificate_names_its_standard' => 'Name the standard the certificate was issued against.',
        'this_paper_is_already_in_the_file' => 'That document is already in the file under the same number.',
        'the_formulation_is_not_this_product_s' => 'That formulation belongs to another product.',

        // Parties, sites and site certificates
        'a_party_needs_a_name' => 'Give the party a name.',
        'the_contact_is_not_in_your_books' => 'That contact is not in the books you can see.',
        'the_party_is_not_on_record_here' => 'That party is not on record for this legal entity.',
        'only_a_manufacturer_has_a_site_here' => 'A production site can only be named for a manufacturer.',
        'the_site_does_not_belong_to_this_party' => 'That site belongs to another party.',
        'this_party_already_holds_this_role' => 'This party already holds that role here. End it first to change its dates.',
        'this_role_has_already_ended' => 'This role has already ended.',
        'a_site_needs_a_name' => 'Give the site a name.',
        'the_premises_are_not_this_entity_s' => 'Those premises belong to another legal entity.',
        'the_kind_of_certificate_is_not_one_of_ours' => 'Choose the kind of certificate from the list.',
        'a_site_certificate_needs_its_standard_its_number_and_its_issuer' => 'A site certificate needs its standard, its number and who issued it.',
        'this_certificate_is_already_withdrawn' => 'This certificate is already recorded as withdrawn.',
        'the_certificate_is_not_on_record_here' => 'That certificate is not on record for this legal entity.',
        'the_product_is_not_recorded_as_made_at_that_site' => 'This product is not recorded as made at that site. Name the manufacturer and its site first.',

        // Composition and labels
        'a_formulation_needs_its_ingredients' => 'List at least one ingredient.',
        'an_ingredient_needs_a_name' => 'Every ingredient needs a name.',
        'an_ingredient_is_listed_twice' => 'An ingredient is listed twice.',
        'an_ingredient_share_is_not_a_percentage' => 'A share must be a percentage from 0 to 100 with at most six decimals. Leave it empty if it is not known.',
        'the_ingredients_add_up_to_more_than_the_whole' => 'The shares add up to more than 100 percent.',
        'a_reformulation_needs_a_reason' => 'Say why the composition changed.',
        'a_label_edition_follows_the_last_one' => 'Add a language to the current edition, or start the next one.',
        'the_language_is_not_a_language_code' => 'Give the language as a two-letter code, such as en or ar.',
        'a_label_element_is_not_one_of_ours' => 'Choose label elements from the list.',
        'say_what_the_label_shows' => 'Tick what the label shows or type its words.',
        'this_edition_already_has_that_language' => 'This edition already has a label in that language.',

        // Claims
        'a_claim_needs_its_words' => 'Type the claim as it appears to a buyer.',
        'the_claim_is_about_another_product' => 'That claim is about another product.',
        'the_claim_is_no_longer_made' => 'That claim is no longer made.',
        'the_verdict_is_not_one_of_ours' => 'Choose a verdict from the list.',
        'a_verdict_needs_a_rule_about_claims_in_force_in_this_market' => 'Choose an approved rule about claims that is in force in this market.',
        'the_verdict_is_not_what_the_rule_says' => 'The rule you chose says something else about claims of this kind.',
        'the_rule_behind_it_is_no_longer_in_force' => 'The rule behind this verdict is no longer in force. Propose it again under the current one.',
        'this_verdict_is_already_settled' => 'This verdict has already been decided.',

        // Safety and the border
        'the_kind_of_safety_document_is_not_one_of_ours' => 'Choose the kind of safety document from the list.',
        'a_safety_document_needs_a_title' => 'Give the safety document a title.',
        'a_safety_document_needs_its_reviewer_and_the_date' => 'Say who reviewed it and when.',
        'a_restriction_needs_a_rule_about_imports_in_force_in_this_market' => 'Choose an approved import rule that is in force in this market.',
        'the_restriction_is_not_what_the_rule_says' => 'The rule you chose states another kind of restriction.',
        'say_what_the_restriction_is' => 'Say what the restriction is.',
        'a_quota_is_a_quantity_and_a_unit_together' => 'Give the quota as a quantity with its unit.',
        'the_quota_is_not_a_quantity' => 'The quota is not a quantity.',

        // Reports of harm and recalls
        'say_who_reported_it_and_how_serious_it_was' => 'Say who reported it and how serious it was. Not known is an answer.',
        'it_was_reported_before_it_happened' => 'The report is dated before the event.',
        'a_report_does_not_move_from_there_to_there' => 'A report cannot move to that step from where it is.',
        'an_assessment_needs_its_conclusion' => 'Write the conclusion first, or why the report is being closed without one.',
        'the_report_is_closed' => 'This report is closed. Record a new one if there is news.',
        'nothing_was_changed' => 'Nothing is different from what is on record. Change what was wrong first.',
        'these_words_say_something_about_the_person' => 'These words repeat something the report keeps about a person. Leave out the name, the contact details and what was said about their health.',
        'say_whether_it_is_a_recall_or_a_field_action' => 'Say whether the product is being taken back or corrected where it is.',
        'a_recall_needs_a_title_and_a_reason' => 'Give the case a title and a reason.',
        'the_report_is_about_another_product' => 'That report is about another product.',
        'a_recall_does_not_move_from_there_to_there' => 'The case cannot move to that step from where it is.',
        'say_why' => 'Say why.',
        'somebody_still_has_work_to_do_on_it' => 'Somebody still has an open task on this case. Finish or cancel it first.',
        'the_recall_is_settled' => 'This case is settled. Open a new one if it has come back.',
        'this_person_cannot_open_the_case' => 'This person cannot open the case. Choose somebody who has this company and the legal center.',
        'this_person_cannot_open_the_file' => 'This person cannot open the file of this product. Choose somebody who has this company and the legal center.',
        'say_which_markets_or_batches' => 'Name the countries or batches to add.',
        'say_who_the_text_is_for' => 'Say who the text is for.',
        'the_text_is_empty' => 'Write the text.',
        'this_text_is_no_longer_a_draft' => 'This text is no longer a draft.',
    ],

    // What a rule in force found when it was held against the file.
    'findings' => [
        'the_file_does_not_say_whether_the_rule_applies' => 'The file does not say enough to tell whether this rule applies.',
        'the_rule_does_not_apply_to_this_product' => 'This rule does not apply to the product as it is classified.',
        'the_paper_is_not_in_the_file' => 'The document it asks for is not in the file.',
        'the_paper_is_in_the_file_and_in_force' => 'The document it asks for is in the file and in force.',
        'the_paper_was_granted_for_another_version_of_the_product' => 'The document in the file was granted for another version of the product.',
        'the_file_does_not_show_that_the_paper_covers_what_is_sold' => 'The file does not show that the document covers the composition and label in use.',
        'the_paper_has_run_out' => 'The document in the file has expired.',
        'the_paper_is_in_the_file_and_not_approved' => 'A document is in the file and has not been approved.',
        'no_site_is_recorded_as_making_it' => 'No production site is recorded for this product.',
        'the_site_has_no_certificate_on_record' => 'The production site has no certificate on record.',
        'the_site_has_no_certificate_for_that_standard' => 'The production site has no certificate for that standard.',
        'no_certificate_is_recorded_as_reaching_this_market' => 'The site has a certificate, and nobody has recorded that its scope reaches this product here.',
        'a_certificate_in_force_reaches_this_market' => 'A site certificate in force covers this product here.',
        'the_certificate_that_reached_this_market_has_lapsed' => 'The site certificate that covered this product here has expired or been withdrawn.',
        'somebody_holds_this_role' => 'Somebody is recorded in this role.',
        'nobody_holds_this_role_any_more' => 'Whoever held this role no longer does.',
        'nobody_is_recorded_in_this_role' => 'Nobody is recorded in this role.',
        'no_label_is_recorded' => 'No label is recorded for this market.',
        'the_label_carries_that_language' => 'The label carries that language.',
        'the_label_does_not_carry_that_language' => 'The label does not carry that language.',
        'the_label_shows_it' => 'The label shows it.',
        'the_label_does_not_show_it' => 'The label does not show it.',
        'the_label_shows_something_prohibited' => 'The label shows something this rule prohibits.',
        'the_label_does_not_show_what_is_prohibited' => 'The label does not show what this rule prohibits.',
        'the_label_says_a_prohibited_phrase' => 'The label carries a phrase this rule prohibits.',
        'the_words_on_the_label_are_not_recorded' => 'The words on the label are not recorded in every language, so the phrase cannot be ruled out.',
        'the_label_does_not_say_the_prohibited_phrase' => 'The recorded words do not contain the prohibited phrase.',
        'no_formulation_is_recorded' => 'No formulation is recorded for this product.',
        'the_formulation_does_not_list_it' => 'The formulation does not list that ingredient.',
        'the_formulation_lists_something_prohibited' => 'The formulation lists an ingredient this rule prohibits.',
        'the_share_of_that_ingredient_is_not_recorded' => 'The formulation lists that ingredient and not how much of it there is.',
        'the_formulation_goes_over_the_limit' => 'The formulation is over the limit for that ingredient.',
        'the_formulation_is_within_the_limit' => 'The formulation is within the limit for that ingredient.',
        'the_safety_document_is_absent' => 'The safety document it asks for is not held.',
        'the_safety_document_is_past_its_review' => 'The safety document is held and past its review date.',
        'the_safety_document_is_held' => 'The safety document is held and current.',
        'a_person_decides_which_claims_this_reaches' => 'A person decides which claims this rule reaches.',
        'the_restriction_is_recorded_against_this_product' => 'This import rule is recorded as reaching the product.',
        'a_person_decides_whether_this_restriction_reaches_the_product' => 'A person decides whether this import rule reaches the product.',
        'the_rule_says_something_this_platform_does_not_read' => 'This rule says something that cannot be checked here.',
    ],

    'batches' => [
        'tracked' => 'Batches are tracked for this product.',
        'batch_tracking_is_not_enabled_for_this_account' => 'Batch tracking is not enabled for this account in Odoo, so no batch can be shown.',
        'no_batch_has_been_read_from_this_account' => 'No batch has been read from this account yet.',
        'this_product_has_no_batches' => 'This account tracks batches and has none for this product.',
        'the_moves_of_a_batch_are_not_mirrored' => 'Where a batch has been is not copied here. This is where it is now.',
    ],

    // What the people responsible are told at once. It says which case and how serious. The product, the
    // country and the person are read on the page.
    'notice' => [
        'report' => [
            'title' => 'Serious harm was reported',
            'body' => ':whose: report :reference of :on. Severity: :how. A law can leave little time to tell an authority. Open the report, give the work to somebody and see whether a duty follows from it.',
        ],
        'recall' => [
            'title' => 'A recall was opened',
            'body' => ':whose: case :reference, opened on :on. What is to be done: :kind. A law can ask for an authority to be told. Open the case, give the work to somebody and see whether a duty follows from it.',
        ],
    ],

    // What follows from a case, where there is no duty to show
    'follows' => [
        'it_is_still_being_worked_out' => 'What follows from this is still being worked out. Look again in a few minutes.',
        'a_case_found_not_needed_begins_nothing' => 'This case was found not to be needed, so no duty begins with it.',
        'the_rules_that_speak_of_it_do_not_reach_it' => 'The approved rules that speak of such a case do not reach this one. The list of duties says why.',
        'no_approved_rule_names_an_authority_or_a_day' => 'No approved rule names an authority or a number of days for this. That does not mean nobody has to be told. Have it checked for the countries concerned.',
    ],

    // What can be put right about a report of harm
    'report_field' => [
        'severity' => 'Severity',
        'jurisdiction_id' => 'Country',
        'reported_on' => 'Reported on',
        'occurred_on' => 'Happened on',
        'source' => 'Who reported it',
        'batch' => 'Batch',
    ],

    'source' => [
        'consumer' => 'Consumer',
        'healthcare_professional' => 'Healthcare professional',
        'distributor' => 'Distributor',
        'authority' => 'Authority',
        'other' => 'Other',
    ],

    'severity' => [
        'not_serious' => 'Not serious',
        'serious' => 'Serious',
        'life_threatening' => 'Life-threatening',
        'fatal' => 'Fatal',
        'not_known' => 'Not known',
    ],

    'recall_kind' => [
        'recall' => 'Take back',
        'field_corrective_action' => 'Correct where it is',
    ],

    // Whose missing paper comes first
    'first' => [
        'sales_withheld' => 'What sells most is not shown to you here.',
        'purchases_withheld' => 'What is running low and what should be ordered is not shown to you here.',
        'sales_never_read' => 'Sales orders have not been read from Odoo yet, so what sells is not known.',
        'stock_never_read' => 'Stock has not been read from Odoo yet, so what is running low is not known.',
        'not_ranked' => 'The products could not be put in order of what they sell.',
        'low_too_many' => 'More than :count products are at or below their stock threshold, too many to look at here. What has to be ordered is not taken into account.',
    ],

    // What each paper, role and limit of a product is called away from its file
    'paper' => [
        'market_registration' => 'Market registration',
        'health_licence' => 'Health licence',
        'conformity_certificate' => 'Certificate of conformity',
        'safety_assessment' => 'Safety assessment',
        'safety_data_sheet' => 'Safety data sheet',
        'stability_report' => 'Stability report',
        'challenge_test' => 'Preservation test',
        'clinical_evidence' => 'Clinical evidence',
        'hazard_and_warning_data' => 'Hazards and warnings',
        'product_information_file' => 'Product information file',
        'manufacturer' => 'Manufacturer',
        'importer' => 'Importer',
        'distributor' => 'Distributor',
        'authorised_representative' => 'Authorised representative',
        'classification' => 'Classification',
        'prohibited' => 'Import prohibited',
        'restricted' => 'Import restricted',
        'quota' => 'Import quota',
        'pre_import_approval' => 'Approval before import',
        // Of a site where products are made
        'good_manufacturing_practice' => 'Good manufacturing practice',
        'quality_management' => 'Quality management',
        'factory_licence' => 'Factory licence',
        'halal_site' => 'Halal production',
        'other' => 'Certificate of a production site',
    ],

    // What a label can be asked to carry
    'element' => [
        'product_name' => 'Product name',
        'manufacturer' => 'Manufacturer',
        'importer' => 'Importer',
        'authorised_representative' => 'Authorised representative',
        'country_of_origin' => 'Country of origin',
        'ingredients' => 'Ingredients',
        'net_quantity' => 'Net quantity',
        'batch_number' => 'Batch number',
        'production_date' => 'Production date',
        'expiry_date' => 'Expiry date',
        'directions_for_use' => 'Directions for use',
        'warnings' => 'Warnings',
        'storage_conditions' => 'Storage conditions',
        'registration_number' => 'Registration number',
        'conformity_mark' => 'Conformity mark',
        'nutrition_facts' => 'Nutrition facts',
        'allergens' => 'Allergens',
        'age_limit' => 'Age limit',
        'contact_details' => 'Contact details',
    ],

    // What is sold and held of a product, beside its files
    'trade' => [
        'sales_withheld' => 'How much is sold in each country is not shown to you here, nor whether it is sold where nothing is on file.',
        'stock_withheld' => 'What is in stock is not shown to you here.',
    ],
];
