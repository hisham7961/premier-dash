<?php

declare(strict_types=1);

/** The books of a company that is not on Odoo: files of entries, and entries somebody typed. */
return [
    'not_saved' => 'Nothing was taken in. Some of this needs another look.',
    'not_found' => 'That was not found in this company\'s books.',
    'what_this_is' => 'Entries from this company\'s own books, as its files gave them. They are kept apart from everything read from Odoo and are never added to it.',

    // Which books an entity's figures come from, and what is left out of them.
    // What the books on Odoo do not hold of some days, with the day or the number it names.
    'lack' => [
        'the_lines_of_these_documents_were_never_read' => 'The lines of these documents have never been read from Odoo, so what they came to may be more.',
        'some_documents_have_no_lines_here' => 'Documents of this period with an amount and none of their lines here: :count. There may be more than this.',
        'a_credit_note_has_no_lines_here' => 'Credit notes of this period with none of their lines here: :count. What the documents come to is not known without them.',
        'the_books_begin_after_the_company' => 'The books on Odoo begin on :day, after the company was formed. Until somebody records that nothing was sold in the months before, there may be more than this.',
        'the_books_begin_and_no_formation_date_is_recorded' => 'The books on Odoo begin on :day and no formation date is recorded for the company, so it may have sold something before that day.',
        'nothing_was_ever_posted_in_the_books' => 'The books on Odoo were read and nothing was ever posted in them, and nobody has said that nothing was sold.',
        'a_company_proposed_for_it_is_not_confirmed' => 'Companies proposed as this entity\'s and not confirmed yet: :count. What they sold and bought is left out, so there may be more than this.',
        'the_books_were_not_read_to_the_end_of_it' => 'The books on Odoo were last read on :day. What was posted after that day is not here, so there may be more than this.',
    ],

    'read_from' => [
        'odoo_and_not_own' => 'Every figure about this company is read from Odoo. The entries of its own books are left out, so that nothing is counted twice.',
        'own_entries' => 'This company is not on Odoo. Its figures are read from the entries of its own books, as far as an entry says anything.',
        'neither' => 'There are no books to read: no company on Odoo is linked to this legal entity with a verified link, and no entries of its own books were brought in.',
        'out_of_view' => 'The company whose books these figures come from is not open to you or was taken out of view, so nothing is read from it.',
        'nothing_to_compare' => 'No company on Odoo is confirmed as this entity\'s, so there is nothing there to set beside what is on record here.',
    ],

    // What stands with a figure made of them.
    'figures' => [
        'from_entries' => 'From the entries of this company\'s own books, dated :days.',
        'nothing_was_booked' => 'Somebody recorded that nothing was booked in this company\'s own books in :period.',
        'before_the_company' => 'Nothing is booked in :period, which is before this company was formed.',
        'all_income_counts' => 'All of their income is counted, because an entry does not say which of it is a sale.',
        'nothing_of' => 'The entries of its own books say nothing of :months.',
        'nothing_of_many' => 'The entries of its own books say nothing of :count of these :of months, the first of them :first.',
        'several_currencies' => 'The entries of its own books are in more than one currency and this company states none of its own, so they are not added together.',
    ],

    // What an entry has no place for.
    'do_not_say' => [
        'taxes' => 'This company is not on Odoo, and an entry of its own books does not say what tax was charged on a sale or paid on a purchase.',
        'dealings' => 'This company is not on Odoo, and an entry of its own books does not say whom it was with or where they are.',
        'purchases' => 'This company is not on Odoo, and an entry of its own books says that something was an expense and not that it was bought.',
        'traded' => 'This company is not on Odoo, and an entry of its own books does not say what was sold or bought.',
        'taxable' => 'This company is not on Odoo, and an entry of its own books does not say whether an amount was taxable.',
        'journals' => 'This company is not on Odoo, so there is no journal or bank line there to read this from.',
        'costs' => 'This company is not on Odoo, and an entry of its own books does not say whether an expense was a cost of what was sold.',
        'kinds' => 'This company is not on Odoo, and an entry of its own books says that an account is income, an expense, an asset, a liability or equity, and nothing finer than that.',
    ],

    // What the entries draw, and where they cannot.
    'statements' => [
        'income' => 'Income',
        'total_income' => 'Total income',
        'expenses' => 'Expenses',
        'total_expenses' => 'Total expenses',
        'net_profit' => 'Net profit',
        'assets' => 'Assets',
        'total_assets' => 'Total assets',
        'liabilities' => 'Liabilities',
        'total_liabilities' => 'Total liabilities',
        'equity' => 'Equity',
        'total_equity' => 'Total equity',
        'result_before' => 'Profit or loss of the periods before, not distributed',
        'result_of_period' => 'Profit or loss of this period',
        'claims' => 'Total liabilities and equity',
        'total' => 'Total',
        'difference' => 'Books out of balance by',
        'difference_note' => 'Something that was brought in has two sides that do not come to the same. The checks of the books name it.',
        'since' => 'Built from entries since :day',
        'since_note' => 'What the company owned and owed before that day is in it only where somebody booked it.',
        'carried_unknown' => 'What each account carried in is left out',
        'compared_with' => 'Compared with :period',
        'not_compared' => 'The entries of its own books do not cover those days.',
        'nothing_by' => 'Nothing was booked in this company\'s own books up to :day.',
        'one_currency' => 'These books are kept in more than one currency, and one column cannot hold both.',
        'entries_only' => 'From the entries of this company\'s own books. No tax return, invoice or bank statement was read for it.',
    ],

    // On a return of these books.
    'returns' => [
        'typed' => 'Typed by hand. :why',
        'typed_lines' => 'Typed by hand, because the entries of these books do not say it: :lines.',
        'net' => 'The tax charged less the tax paid, as they were typed by hand.',
    ],

    // The checks of the books of a company that is not on Odoo.
    'checks' => [
        'booked_as' => 'Booked as',
        'times' => 'Times it was brought in',
        'rests_on' => 'It rests on',
        'not_asked' => [
            'nothing_in_it' => 'Nothing was booked in these days, so there is nothing to look at.',
            'no_such_record' => 'An entry of its own books has no invoice, no tax line, no payment and no bank line, so what is asked of those for a company on Odoo is not asked here.',
        ],
        'own_entries_balance' => [
            'title' => 'What was brought in balances',
            'method' => 'Every file and every typed entry with something dated in these days is added up on both sides, one currency at a time. One whose debits and credits differ is named with the difference.',
            'found' => 'The two sides of this do not come to the same.',
            'remediation' => 'Look at the file. If it is part of a longer ledger, bring in the rest of it. If a line is missing, take the file back, put it right and bring it in again.',
        ],
        'own_entries_paper' => [
            'title' => 'Typed entries rest on a paper',
            'method' => 'Every entry somebody typed in these days is asked for the paper it was booked from. One that rests on words alone is named with those words. A reversed entry is left out.',
            'found' => 'This entry rests on words and on no paper.',
            'remediation' => 'If there is a paper, keep it with the company\'s documents and say in the explanation which one it is. If there is none, say why.',
        ],
        'own_entries_kinds' => [
            'title' => 'Each account is of one kind',
            'method' => 'Accounts are told apart by their code, or by their name where they have none. One that was booked under two kinds up to the last of these days is named with both.',
            'found' => 'This account was booked under more than one kind.',
            'remediation' => 'Decide which kind is right. Take back the file that has the other one, put it right and bring it in again, or reverse the typed entry and book it under the right kind.',
        ],
        'own_entries_repeated' => [
            'title' => 'Nothing is booked twice',
            'method' => 'Debits to one account with the same day, amount and currency that came in more than once are named. An entry that was reversed is left out.',
            'found' => 'The same amount was booked to this account on the same day more than once.',
            'remediation' => 'Compare the papers. If it is one thing booked twice, reverse the typed entry or take the file back. If they are two, say so in the explanation.',
        ],
        'own_entries_days' => [
            'title' => 'Entries are dated when the company was there',
            'method' => 'An entry dated before the day the company was formed, or on a day that has not come yet, is named.',
            'found' => 'This entry is dated before the company was formed, or on a day that has not come yet.',
            'remediation' => 'Check the day against the paper. If it is wrong, reverse the entry or take the file back and bring it in again. If the company was formed on another day, correct that on its page.',
        ],
        'own_entries_documents' => ['title' => 'Invoices, taxes, payments and bank lines'],
    ],

    // Closing a period of them.
    'closing' => [
        'never' => 'No entry of this company\'s own books was ever brought in, so there are no books to close.',
    ],

    // What is known of one month of them.
    'months' => [
        'booked' => 'Booked',
        'quiet' => 'Nothing was booked',
        'running' => 'Still running',
        'unknown' => 'Nothing recorded',
    ],

    'columns' => [
        'date' => 'Date',
        'reference' => 'Reference',
        'account_code' => 'Account code',
        'account_name' => 'Account name',
        'account_type' => 'Account type',
        'description' => 'Description',
        'debit' => 'Debit',
        'credit' => 'Credit',
        'currency' => 'Currency',
    ],

    'types' => [
        'income' => 'Income',
        'expense' => 'Expense',
        'asset' => 'Asset',
        'liability' => 'Liability',
        'equity' => 'Equity',
    ],

    'states' => [
        'read' => 'Read, not taken in',
        'accepted' => 'Taken in',
        'discarded' => 'Discarded',
        'withdrawn' => 'Taken back',
    ],

    'problems' => [
        'missing' => 'This is needed.',
        'unknown' => 'This was not found.',
        'not_a_table' => 'This could not be read as a table. Save it as csv or xlsx and choose it again.',
        'letters_cannot_be_read' => 'The letters in this file cannot be read. Save it as xlsx, or as csv in UTF-8, and choose it again.',
        'too_large' => 'This file is larger than 10 MB. Split it by month or by quarter.',
        'too_many' => 'This file has more than 20,000 lines. Split it by month or by quarter.',
        'nothing_in_it' => 'There are no entries in this file.',
        'no_such_column' => 'The file has no column for this. Its first line has to name its columns.',
        'not_a_date' => 'Write the date as 2026-01-31.',
        'not_an_amount' => 'Write the amount as 1234.50, with no more than four decimals.',
        'not_a_kind_of_account' => 'Write one of these: asset, liability, equity, income, expense.',
        'no_amount' => 'This line has no amount on either side.',
        'on_both_sides' => 'This line has an amount on both sides. Put each side on a line of its own.',
        'not_a_currency' => 'Write the currency as its three letters.',
        'too_long' => 'This is longer than what is kept here.',
        'this_file_is_already_in' => 'This same file has already been taken in.',
        'some_lines_cannot_be_read' => 'Some lines cannot be read, and a file is taken in whole or not at all. Put them right in the file and choose it again.',
        'nothing_new_in_it' => 'Every line in this file is already here.',
        'say_where_the_books_are_first' => 'Say first where this company\'s books are kept.',
        'not_the_next_state' => 'This file has already been answered.',
        'not_here_yet' => 'This day has not come yet.',
        'more_decimals_than_the_currency_has' => 'This currency has fewer decimals than that.',
        'say_what_it_rests_on' => 'Choose the paper it comes from, or say where it comes from.',
        'same_account_twice' => 'Both sides are the same account. Name the account the amount came from.',
        'this_account_is_of_another_kind' => 'This account was booked under another kind before. Choose that kind, or name another account.',
        'already_here' => 'The same amount between the same accounts is already booked on this day. Say here if this is another one.',
        'only_a_typed_entry_is_reversed' => 'Only an entry somebody typed is reversed. A file is taken back as a whole.',
        'a_reversal_stays' => 'This entry reverses another one, and stays. Book the right entry instead.',
        'already_reversed' => 'This entry has already been reversed.',
        'before_the_entry' => 'A reversal is not dated before the entry it reverses.',
        'a_typed_entry_is_reversed' => 'An entry somebody typed is never taken away. Reverse it with a second one.',
        'not_a_month' => 'Write the month as 2026-01.',
        'ends_before_it_starts' => 'The last month comes before the first.',
        'the_last_day_comes_first' => 'The last day comes before the first.',
        'more_than_three_years' => 'Choose three years or less.',
        'that_month_is_not_over' => 'This month is not over, so something can still be booked in it.',
        'something_was_booked_then' => 'Something is booked in one of these months.',
        'that_period_is_closed' => 'That day is in a period somebody approved as closed. Ask for the period to be opened again, or use a later day.',
        'some_of_it_is_in_a_closed_period' => 'Some of this is dated in a period somebody approved as closed. Ask for that period to be opened again first.',
    ],
];
