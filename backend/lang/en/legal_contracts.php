<?php

declare(strict_types=1);

/** Drafting contracts: the names of open places, what a draft's paper says and what is refused. */
return [
    'not_saved' => 'Nothing was saved.',
    'not_found' => 'That does not exist, or it is not yours to open.',

    // Written in square brackets in a clause, in either language, and filled from what is on record.
    'places' => [
        'our_name' => 'Our name',
        'our_number' => 'Our registration number',
        'our_address' => 'Our registered address',
        'our_country' => 'Where we are registered',
        'other_party' => 'The other party',
        'value' => 'Contract value',
        'value_basis' => 'What the value covers',
        'starts_on' => 'Start date',
        'ends_on' => 'End date',
        'governing_law' => 'Governing law',
        'renewal' => 'Renewal',
        'premises' => 'Premises',
    ],

    'filled_from' => [
        'entity' => 'The company\'s own file',
        'fact' => 'A confirmed fact in the company\'s file',
        'record' => 'The contract\'s entry in the register',
        'typed' => 'Typed by a person',
    ],

    'types' => [
        'supply' => 'Supply',
        'customer' => 'Customer',
        'service' => 'Service',
        'lease' => 'Lease',
        'distribution' => 'Distribution or agency',
        'loan' => 'Loan or facility',
        'intercompany' => 'Between our own companies',
        'confidentiality' => 'Confidentiality',
        'other' => 'Other',
    ],

    'kinds' => [
        'template' => 'Template',
        'draft' => 'Draft of one contract',
    ],

    'languages' => [
        'en' => 'English',
        'ar' => 'Arabic',
        'both' => 'English and Arabic, side by side',
    ],

    'states' => [
        'in_work' => 'In work',
        'awaiting_approval' => 'Waiting for approval',
        'approved' => 'Words approved',
        'refused' => 'Sent back',
        'signed' => 'Signed paper on file',
        'put_aside' => 'Put aside',
    ],

    'how' => [
        'written' => 'Written by a person',
        'composed' => 'Put together from the template and what is on record',
        'filled' => 'Places filled',
        'worded' => 'One clause put in a model\'s words',
        'taken_over' => 'A model\'s words taken over by a person',
    ],

    'by' => [
        'template' => 'From the template',
        'person' => 'Written by a person',
        'model' => 'Worded by a model, not taken over yet',
    ],

    // Headings only. What stands under one is the business's to write, and nothing is suggested for it.
    'headings' => [
        'parties' => 'Parties',
        'subject' => 'Subject of the contract',
        'term' => 'Duration and renewal',
        'price' => 'Price and payment',
        'duties' => 'What each side undertakes',
        'delivery' => 'Delivery and acceptance',
        'warranty' => 'Warranty',
        'premises' => 'The premises and their use',
        'upkeep' => 'Upkeep and repairs',
        'deposit' => 'Security deposit',
        'territory' => 'Territory and products',
        'drawing' => 'Amount of the loan and how it is drawn',
        'repayment' => 'Repayment',
        'services' => 'The services and how they are priced',
        'secret' => 'What is confidential',
        'use' => 'Who may use it, and for what',
        'confidentiality' => 'Confidentiality',
        'liability' => 'Liability',
        'ending' => 'Ending the contract early',
        'law' => 'Governing law and disputes',
        'notices' => 'Notices',
        'signatures' => 'Signatures',
    ],

    'paper' => [
        'draft' => 'Draft',
        'foot' => 'Draft, version :version, written on :day. Not signed.',
        'by_a_model' => 'In a model\'s words. Nobody has taken them over yet.',
        'rests_on' => 'Rests on the rule ":rule", version :version',
        'open' => 'Still open in this draft',
        'nothing_here' => 'Not written yet',
        'signed_since' => 'The contract has been signed, and the signed paper is on file.',
    ],

    'offer' => [
        'from' => 'From the template ":title", version :version',
        'about' => 'A draft for ":contract"',
        'holds_open' => 'What is not on record stays open in the text, under its name.',
        'holds_review' => 'It is read and approved here before anybody takes it outside. Nothing is sent and nothing is signed.',
        'why_not' => [
            'no_template' => 'There is no approved template for this kind of contract yet. Write one on the page of contract drafts and have it approved.',
            'cannot_write' => 'You may read here and not write, so somebody who looks after the documents has to begin it.',
            'names_kept' => 'A draft names the other party, and who the other parties are is not shown to you.',
        ],
    ],

    'problems' => [
        'unknown' => 'What this names is not here, or is not yours to open.',
        'unknown_text' => 'The text this was asked about is not here, or is not yours to open.',
        'needs' => 'Your role does not include something this text says, so you cannot change it.',
        'needs:legal.view_sensitive_parties' => 'A draft names the other party, and who the other parties are is not shown to you.',
        'needs:finance.view' => 'This draft gives an amount you may not see, so you cannot change it.',
        'no_clause' => 'Write at least one clause.',
        'too_many_clauses' => 'That is more clauses than one text can hold.',
        'empty_clause' => 'One of the clauses has neither a heading nor words. Write it or take it out.',
        'clause_too_long' => 'One of the clauses is too long. Divide it into two.',
        'unknown_rule' => 'The rule named on a clause is not in force where this company is registered.',
        'name_missing' => 'Give it a name.',
        'template_not_in_use' => 'No version of this template has been approved, or it is no longer used.',
        'template_not_in_that_language' => 'This template is not written in that language.',
        'template_is_for_another_kind' => 'This template is for another kind of contract than the one in the register.',
        'unknown_contract' => 'That contract is not in this company\'s register.',
        'contract_not_live' => 'That contract is no longer in force in the register, so nothing is drafted for it.',
        'a_template_keeps_its_places' => 'A template keeps its places open. They are filled in a draft.',
        'nothing_changed' => 'Nothing was changed, so there is no new version.',
        'unknown_clause' => 'That clause is no longer in the text.',
        'nothing_asked' => 'Say in a sentence what the clause should say.',
        'names_somebody' => 'What you asked for names somebody or repeats something on record. Leave names and particulars out: the model never sees them, and their places stay open.',
        'gives_a_figure' => 'What you asked for holds a figure. Leave amounts, days and numbers out, and fill them in afterwards.',
        'no_model' => 'No model can be asked now.',
        'at_the_limit' => 'The money set aside for models is used up for now.',
        'no_answer' => 'The model gave no answer. Try again later.',
        'answer_unreadable' => 'What the model answered could not be used. Try again, or write the clause yourself.',
        'model_gave_a_figure' => 'The model wrote a figure nobody gave it, so its answer was thrown away. Ask again, and say that amounts and periods stay open.',
        'model_named_a_law' => 'The model named a law nobody gave it, so its answer was thrown away. Ask again, or write the clause yourself.',
        'not_in_the_words_of_a_model' => 'That clause is not in a model\'s words, so there is nothing to take over.',
        'open_places' => 'Some places are still open. Fill them first.',
        'unwritten' => 'A clause is not written in every language of this text yet.',
        'by_a_model' => 'A clause is still in a model\'s words. Read it, and change it or take it over.',
        'rule_not_in_force' => 'A clause rests on a rule that is no longer in force. Look at it again.',
        'already_approved' => 'These words have been approved already.',
        'already_asked' => 'These words are waiting for approval already.',
        'why_missing' => 'Say why.',
        'not_a_draft' => 'Only a draft ends in a signed contract.',
        'not_approved' => 'The words of this draft have not been approved.',
        'unknown_paper' => 'That is not a contract among this company\'s papers, or it is no longer in use.',
        'no_paper_of_it' => 'No paper is made of this text.',
        'ended' => 'This text has ended and cannot be changed.',
        'erased' => 'The words of this text were erased when the time to keep them was over.',
        'changed_meanwhile' => 'Somebody saved another version in the meantime. Open it and make your change there.',
        'paper_not_made' => 'The words are saved. Their paper could not be made now. Try again later.',
        'state_moved' => 'The text has changed since it was put up for approval. Ask for approval again.',
        'not_permitted' => 'Your role does not allow you to decide this.',
    ],

    'note' => [
        'draft_on_every_page' => 'Its paper says "draft" on every page and stands with the company\'s papers.',
        'nothing_leaves' => 'Nothing is sent and nothing is signed from here. Once the words are approved, a person takes them outside, and the signed contract is filed as a paper of its own.',
        'approved_is_one_version' => 'What is approved is this version. A change after it needs approval again.',
    ],
];
