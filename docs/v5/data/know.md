# The tables of what is known about a company

| What | Tables |
|---|---|
| Everything that was said about a company, by whom and on what; the database refuses a change of what was said | `strategy_profile_facts` |
| Its brands, and what it is to each, where, for how long and by which paper | `strategy_brands`, `strategy_brand_roles` |
| What it offers, with the numbers it has in each account | `strategy_offers` |
| Its public addresses, names and words | `strategy_assets` |
| What was changed in those registers, by whom and why | `strategy_register_changes` |
| Tables it brought as evidence, row by row until they are taken in or dropped | `strategy_evidence_imports` |

The versions of the profile are in `strategy_profile_versions` and what a row rests on in `strategy_evidence`,
both in [core.md](core.md). Files are in the one store of documents.

## Who may open what

| What has to hold | Tests |
|---|---|
| A record of another company is not there, whatever is sent and before anything is said about it | `ProfileOfACompanyTest::another_company_is_not_there_whatever_is_sent`, `RegistersOfACompanyTest::the_same_brand_has_another_role_in_another_company`, `EvidenceOfACompanyTest::what_is_no_table_and_what_is_of_another_company_is_refused` |
| Two companies with the same brand and item code each have their own rows | `WhatTheBooksSayTest::two_companies_with_the_same_brand_and_code_each_have_their_own` |
| Reading is not deciding; the profile and the addresses are two permissions | `ProfileOfACompanyTest::reading_is_not_deciding`, `RegistersOfACompanyTest::an_address_is_put_away_and_taken_back_and_is_read_when_somebody_asks` |
| A limit is read only by whoever may read finance, and nobody makes a version of what is hidden from them | `ProfileOfACompanyTest::limits_are_read_only_by_whoever_may_read_finance` |
| What was found in figures somebody may not read is not shown to them | `WhatTheBooksSayTest::who_may_not_read_purchases_is_not_shown_that_suppliers_were_found` |
| The paper behind a right to a brand is named only to whoever may open it | `RegistersOfACompanyTest::a_role_is_said_by_a_person_and_shown_by_a_paper` |
| Goals, limits, exclusions and how the company works are never used in public searches | `ProfileOfACompanyTest::only_what_may_be_named_outside_can_be_marked_so` |
| A word leaves as long as its mark stands on the name it was put on, whatever a version says | `WhatMayLeaveTest` |
| Whoever may not read what is on record is told the same whatever they say of it, one by one and by a table | `WhoseWordItIsTest::whoever_may_not_read_limits_is_told_the_same_whatever_they_say_of_them` |
| Nobody ends what another voice says by saying something else, nor what they may not see | `WhoseWordItIsTest::a_word_stands_beside_what_the_books_offered_until_somebody_who_sees_both_decides` |
| A share of revenue stays behind its own permissions when a segment is confirmed | `WhatTheBooksSayTest::a_segment_is_confirmed_without_the_share_it_was_concluded_from` |
| A paper, a role and an address show something as long as they hold | `WhatHasEndedTest` |
