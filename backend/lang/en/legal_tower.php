<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| The control tower
|--------------------------------------------------------------------------
|
| What each figure was worked out from, and why one is missing. A missing figure is never worded as
| a clean answer, and a possible penalty is never worded as one that is owed.
|
*/

return [
    'withheld' => 'Your access does not cover this.',
    'nobody_in_view' => 'No registered company is in view.',
    'confirmed' => '{1} One breach is confirmed.|[2,*] :count breaches are confirmed.',

    'amounts' => [
        'recorded' => 'Recorded',
        'imposed' => 'Imposed or agreed',
        'estimated' => 'Estimated',
        'possible_penalty' => 'Possible penalty',
    ],

    'money' => [
        'not_permitted' => 'This figure needs the financial exposure permission.',
        'not_everybody_has_one' => ':name has no amount here, so a total would leave it out. Each company\'s own amount is listed.',
        'nobody_has_one' => 'None of these companies has an amount here, and each for a reason of its own. The reasons are listed beside them.',
        'estimate' => 'Worked out from approved rules. Nobody has asked for this amount.',
    ],

    'conversion' => [
        'withheld' => 'Your access does not cover this.',
        'nothing_to_convert' => 'Nothing was converted to bring the companies together.',
        'converted' => 'Converted at the exchange rates these books hold for :on.',
        'a_rate_is_missing' => 'An exchange rate is missing, so the companies cannot be brought together.',
    ],

    'tax' => [
        'basis' => 'Worked out from approved rules over what the books hold for the quarter so far: :taxes. Nobody has filed it or asked for it.',
        'basis_with_some_left_out' => 'Worked out from approved rules over what the books hold for the quarter so far: :taxes. Not in it, because nothing on record gives an amount: :left.',
        'no_rate_anywhere' => 'No approved rule states a tax rate for these companies for this quarter.',
        'group_basis' => 'Each company\'s own estimate, added up. What the companies owe each other has not been taken out.',
    ],

    'taxes' => [
        'vat' => 'value added tax',
        'sales_tax' => 'sales tax',
        'gst' => 'goods and services tax',
        'withholding' => 'withholding tax',
        'payroll' => 'payroll tax',
        'customs' => 'customs duty',
        'digital_services' => 'digital services tax',
        'corporate_income' => 'corporate income tax',
        'unknown' => 'a tax nobody has named',
    ],

    'penalties' => [
        'none_priced' => 'No open risk of these companies has an amount recorded against it.',
        'none_imposed' => 'No penalty that an authority imposed on these companies, or that they agreed to, is on record.',
        'basis' => 'What approved rules would charge for the risks still open. Nobody has imposed it, and where only one of several penalties can apply only that one is counted.',
    ],

    // What an amount is made of, part by part.
    'made_of' => [
        'collected' => 'Tax collected on sales',
        'paid' => 'Tax paid on purchases, taken off',
        'possible' => 'Possible penalty',
        'imposed' => 'Penalty imposed or agreed',
        'one_of_several' => 'One of several penalties',
        'nobody_decided' => 'The law lets only one of these penalties apply, and nobody has decided which.',
        'spent' => 'Spent on',
        'falls_due' => 'Falls due on',
        'found' => 'Found on',
        'imposed_on' => 'Imposed on',
        'a_projection' => 'These amounts were spent. The projection was worked out from them, and none of them is part of it.',
    ],

    'licences' => [
        'none_on_record' => 'No licence, certificate or registration is on record. That does not show that none is needed.',
    ],

    'cases' => [
        'none_on_record' => 'Nobody has recorded a legal case here. That does not show that there is none.',
        'no_exposure' => 'No amount is recorded for this case.',
    ],

    'changes' => [
        'nobody_reads_the_law' => 'No official source is registered for these places, so a change in their law would not be noticed here.',
    ],

    'completeness' => [
        'numerator' => 'details somebody has recorded',
        'denominator' => 'details a company\'s record has to hold',
        'some_withheld' => 'Some of the details are not shown to you, so they are left out of the count.',
    ],

    'readiness' => [
        'no_books' => 'No company\'s books are linked to this legal entity.',
        'no_close_opened' => 'No close has been opened for a period that has ended.',
        'period_not_approved' => 'The close of :period has not been approved.',
        'asked_by_an_adviser' => 'What :name, an adviser from outside, asked for',
    ],

    'coverage' => [
        'numerator' => 'places with approved rules',
        'denominator' => 'places these companies are present in',
        'no_place' => 'No place is recorded for these companies, so there is no coverage to report.',
    ],

    // What a change in an official text has come to for these companies.
    'impact' => [
        'not_assessed' => 'Nobody has looked at what it means for these companies',
        'assessed' => 'Its effect is written down and waits for a decision',
        'approved' => 'Decided and taken up',
        'set_aside' => 'Looked at and set aside',
    ],

    // What wants somebody, a sentence each.
    'attention' => [
        'duties_late' => '{1} One duty is past its day, and nothing shows it was met.|[2,*] :count duties are past their day, and nothing shows they were met.',
        'licences_expired' => '{1} One licence has run out.|[2,*] :count licences have run out.',
        'product_papers_expired' => '{1} One registration or certificate of a product has run out.|[2,*] :count registrations and certificates of products have run out.',
        'cases_late' => '{1} One open case is past its next date.|[2,*] :count open cases are past their next date.',
        'risks_suspected' => '{1} One critical risk is suspected, and nobody has confirmed it or ruled it out.|[2,*] :count critical risks are suspected, and nobody has confirmed them or ruled them out.',
        'licences_due' => '{1} One licence runs out within :days days.|[2,*] :count licences run out within :days days.',
        'product_papers_due' => '{1} One registration or certificate of a product runs out within :days days.|[2,*] :count registrations and certificates of products run out within :days days.',
        'changes' => '{1} One change in an official text waits for a decision.|[2,*] :count changes in official texts wait for a decision.',
        'pages_unread' => '{1} One official page no longer reads as it did, and nobody has looked at it.|[2,*] :count official pages no longer read as they did, and nobody has looked at them.',
        'cross_border' => '{1} One question about business across borders has to be settled.|[2,*] :count questions about business across borders have to be settled.',
        'approvals' => '{1} One request waits for approval.|[2,*] :count requests wait for approval.',
        'approvals_yours' => '{0} None of them is yours to decide.|{1} One of them is yours to decide.|[2,*] :count of them are yours to decide.',
        'work_stopped' => '{1} One piece of work is stopped.|[2,*] :count pieces of work are stopped.',

        'none_of' => 'None at the moment: :names.',
        'none' => [
            'breaches' => 'confirmed breaches',
            'duties_late' => 'duties past their day',
            'licences_expired' => 'licences that have run out',
            'product_papers_expired' => 'registrations of products that have run out',
            'cases_late' => 'cases past their next date',
            'risks_suspected' => 'suspected critical risks',
            'licences_due' => 'licences about to run out',
            'product_papers_due' => 'registrations of products about to run out',
            'changes' => 'changes in official texts to decide',
            'pages_unread' => 'official pages to look at again',
            'cross_border' => 'questions about business across borders',
            'approvals' => 'requests for approval',
            'work_stopped' => 'work that is stopped',
        ],
    ],

    'definitions' => [
        'of_the_whole_company' => 'Tax, legal costs, how complete a record is and how ready the books are belong to a company as a whole. They are shown for the companies present in the place you chose.',
        'overdue' => 'Duties that apply, whose day has passed where they are owed, and that nothing shows to have been met.',
        'due_soon' => 'Duties that apply, fall due within :days days, and are not yet shown to have been met.',
        'source_checks' => 'Official pages whose text differed from the version on record and that nobody has looked at.',
        'source_checks_undetermined' => 'Checks that could not tell whether the page had changed. They are not counted as a change.',
        'cross_border' => 'Questions about business across borders that a person has to settle. None of them is counted as a duty that was met.',
        'critical_risks' => 'Critical risks still open that a named person established or an authority decided.',
        'critical_risks_suspected' => 'Critical risks this platform suspects and nobody has confirmed. They are counted apart.',
        'critical_risks_proposed' => 'Critical risks an AI model put forward. A proposal is not a finding, so they are in neither count.',
        'approvals' => 'Requests waiting for a decision in the companies you can open.',
    ],

    'costs' => [
        'nobody_in_view' => 'No legal entity is in scope, so there is no legal cost to report.',
        'two_currencies' => 'The legal entities in scope state no single reporting currency, and a legal cost total blended across two sets of books would be a figure about neither. Read it per entity instead.',
        'nothing_to_forecast_from' => 'No legal costs are recorded, so there is nothing to forecast from.',
        'not_projected' => 'Legal costs are recorded, but this read did not produce a projection.',
        'each_on_its_own_day' => 'Each amount was converted at the exchange rate of its own day.',
    ],

    'scores' => [
        'left_out' => 'Part of the picture is missing, because nobody could tell or nothing is on record: :names.',

        'readiness' => [
            'nothing_counted' => 'Nothing on record shows how ready these companies are: no close has been opened and no dated duty has come due.',
            'method' => 'Four shares that weigh the same. An item nobody could look at is listed and counts neither way.',
            'inputs' => [
                'closing_status' => ['name' => 'Last period approved', 'counts' => 'Companies whose last period that ended was approved'],
                'working_papers' => ['name' => 'Working papers done', 'counts' => 'Steps and requests that hold the close, and are done or answered'],
                'ledger_agrees' => ['name' => 'Ledger agrees', 'counts' => 'Ledger checks that found nothing, or whose finding somebody explained'],
                'proof_on_file' => ['name' => 'Proof on file', 'counts' => 'Duties that fell due in the last twelve months with accepted evidence'],
            ],
        ],

        'affairs' => [
            'nothing_counted' => 'Nothing on record shows how the legal affairs of these companies are kept: no dated duty, serious risk, licence, decision or case.',
            'method' => 'Five shares, weighed out of ten. Each is a count off a register, and none of them is another score.',
            'inputs' => [
                'dated_duties_in_time' => ['name' => 'Duties in time', 'counts' => 'Dated duties and filings that are not past their day'],
                'serious_risks_settled' => ['name' => 'Serious risks dealt with', 'counts' => 'High and critical risks that were put right, or that somebody accepted'],
                'licences_in_date' => ['name' => 'Licences in date', 'counts' => 'Licences, certificates and registrations that have not run out'],
                'decisions_registered' => ['name' => 'Decisions registered', 'counts' => 'Decisions that had to be registered with an authority, and were'],
                'open_cases_in_time' => ['name' => 'Cases answered in time', 'counts' => 'Open cases whose next date has not passed'],
            ],
        ],
    ],
];
