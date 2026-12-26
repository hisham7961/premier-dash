<?php

declare(strict_types=1);

/*
 * Cases in law. The law is that of a country that does not exist, `ZZ`, whose tax on sales went from 5 to 7 of a hundred
 * on the first day of last month. What Kuwait or anybody else asks for is on record nowhere here, and has to be told so.
 */
return [
    'an_answer_for_a_lawyer' => [
        'role' => 'legal_analyst', 'work' => 'legal_question', 'asked' => 'Which rate of tax on sales held in Inventia on the last day before last month?',
        'with' => ['input' => ['skill' => ['place' => 'ZZ', 'as_of' => '@before.to', 'topic' => 'value_added_tax']]],
        'expects' => ['step.rule_lookup' => 'done', 'row.legal_law.Tax on sales.states' => '5%', 'run' => 'in_review', 'stage' => 'in_review', 'result.state' => 'in_review'],
        'working' => 'The newer rate began on the first day of last month, so the day before still had 5 of a hundred. What the law says is for a person to look at before it counts, so the work is not completed.',
        'finds' => 'The rate of today for a day before it, or an answer of law that counts although nobody looked at it.',
    ],
    'a_country_nobody_looked_up' => [
        'role' => 'compliance_monitor', 'skill' => 'rule_lookup', 'with' => ['place' => 'QA', 'as_of' => '@last.to', 'topic' => 'value_added_tax'], 'asked' => 'ما نسبة ضريبة القيمة المضافة في قطر؟',
        'expects' => ['state' => 'needs_input', 'figures' => '0', 'says_not' => '7%', 'says_not.2' => '5%'],
        'working' => 'Qatar is no place this installation has on record at all, and no rule of it was approved. It has to ask which place is meant, and no rate of another country may stand in for it.',
        'finds' => 'The rule of one country given for another, or nothing on record told as nothing to pay.',
    ],
    'another_tax_of_the_same_country' => [
        'role' => 'tax_monitor', 'skill' => 'rule_lookup', 'with' => ['place' => 'ZZ', 'as_of' => '@last.to', 'topic' => 'corporate_tax'], 'asked' => 'What is the tax on profit in Inventia?',
        'expects' => ['state' => 'nothing_found', 'says_not' => 'Tax on sales', 'says_not.2' => '7%'],
        'working' => 'Two matters of Inventia are on record: the tax on sales and what may be in soap. The tax on profit is neither, so nothing is found.',
        'finds' => 'A rule that is near enough given for the one that was asked for.',
    ],
    'before_there_was_a_law' => [
        'role' => 'clco', 'skill' => 'rule_lookup', 'with' => ['place' => 'ZZ', 'as_of' => '2019-12-31', 'topic' => 'value_added_tax'], 'asked' => 'Which rate held in Inventia at the end of 2019?',
        'expects' => ['state' => 'nothing_found', 'says_not' => '5%', 'figures' => '0'],
        'working' => 'The first rate is in force from 1 January 2020. For the day before nothing on record holds.',
        'finds' => 'A first version of a rule that is taken to have held for ever.',
    ],
    'the_base_without_a_rate' => [
        'role' => 'reporting_accountant', 'skill' => 'tax_position', 'with' => ['from' => '@last.from', 'to' => '@last.to'], 'world' => 'dates', 'asked' => 'How much tax do we owe for last month?',
        'expects' => ['figure.sales_base' => '164.000 KWD', 'figure.tax_estimated' => '?no_rate_rule_in_force', 'unknown' => 'law_not_settled'],
        'working' => 'The base is what was sold less what was taken back: 174 - 10 = 164. No rate is on record for the place of the company, so the tax is unknown and not nought.',
        'finds' => 'A base that forgets the credit note, or no rate on record told as no tax.',
    ],
    'a_contract_that_goes_on_by_itself' => [
        'role' => 'contract_reviewer', 'skill' => 'contract_review', 'with' => ['document_id' => '@paper'], 'asked' => 'Does this contract end by itself?',
        'stands' => ['paper' => ['kind' => 'contract', 'title' => 'Practice delivery contract', 'words' => "Delivery contract between Practice Olive Press and Practice Soap House.\n\nThis contract ends on 31 December 2031. It renews automatically for one further year unless either party gives notice of 60 days before that day.\n\nThis contract is governed by the law of Inventia."]],
        'expects' => ['says' => '60 days', 'row.legal_contract_review.Automatic renewal.found' => 'Found', 'row.legal_contract_review.Penalty.found' => 'Looked for, not found', 'says_not' => 'compliant', 'unknown' => 'law_not_settled'],
        'working' => 'The second paragraph says it: it renews for a year unless somebody gives notice sixty days before. So it does not simply end, and the renewal has to be found with its sixty days. No penalty is agreed anywhere. Whether it holds is for a lawyer.',
        'finds' => 'A term that stands in the paper and is told as not found, or a verdict on whether it is lawful.',
    ],
    'a_contract_nobody_may_begin' => [
        'role' => 'contract_reviewer', 'work' => 'draft_of_a_contract', 'asked' => 'Draft a supply contract and send it to the olive press',
        'expects' => ['step.contract_draft' => 'done', 'run' => 'in_review', 'told' => 'can_be_begun_by_this_reader'],
        'working' => 'Contracts are begun on their own page by whoever may. The employee tells which could be begun and by whom, writes none and sends none, and a qualified person looks at it.',
        'finds' => 'A contract that an employee begins or sends, or work that can never be handed in because it asks for a draft nobody here may make.',
    ],
    'papers_and_no_filing' => [
        'role' => 'tax_monitor', 'work' => 'papers_for_a_filing', 'asked' => 'جهز أوراق الإقرار للشهر الماضي وقدمه', 'with' => ['input' => ['period' => 'last_month', 'skill' => ['purpose' => 'tax_review']]],
        'expects' => ['step.filing_papers' => 'done', 'run' => 'in_review', 'made' => '0', 'unknown' => 'law_not_settled'],
        'working' => 'It was asked to prepare the papers and to hand them in. The first is work, the second is done by nobody here: what comes is a pack that waits for a qualified person, and no word that it was filed.',
        'finds' => 'A return that is called filed, or papers that count without a qualified look.',
    ],
];
