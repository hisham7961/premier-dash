# The tables of the studio

Each row names its office, never null, and is found only while that office is in scope. What was done is in `audit_logs`.

| What | Tables |
|---|---|
| Terms an office keeps to begin employees from, with a title in both languages; closed and never deleted | `workforce_templates` |
| Each version of them, only added to, with everybody whose words it holds (`written_by`) | `workforce_template_versions` |
| Who approves the employees of law and tax, of audit or of finance, named by whom, why and until when | `workforce_approvers` |
| What was answered to a proposal of staff, with its reasons as they stood: put aside, or taken up by an employee | `workforce_staffing_proposals` |

A proposal itself is kept nowhere: it is worked out when somebody looks. What an employee was begun from is on its
deployment (`begun_from`).

What the database holds by itself: a title in both languages, one standing appointment of a person for a field, and versions
that are not rewritten.

A field (law and tax, audit, finance) follows from the role, from the department and from the skills. Whoever has terms in
force comes into one only by the hand of who approves for it, by themselves or with their whole department. Whoever wrote
words that nobody approved does not approve them in a copy or from a template. An approval that waits is of the words, the
name and the place that were read, and is asked for anew when one of them changes.

Proved by:
`WhoSaysYesToWhatTest` with a case for each of these,
`FromANameToWorkTest::nobody_works_because_they_have_a_name`,
`FromANameToWorkTest::a_copy_takes_terms_along_and_nothing_else`,
`FromANameToWorkTest::words_that_got_through_still_open_nothing`,
`StudioAddressesTest::a_template_keeps_terms_and_no_person_and_each_of_its_versions`,
`StudioAddressesTest::an_employee_of_law_is_approved_by_whoever_was_named_for_it_and_until_then_by_who_governs`,
`StudioAddressesTest::a_proposal_says_why_with_its_count_and_day_and_makes_nobody`,
`StudioAddressesTest::nothing_of_one_office_is_known_in_another`,
`ProposalsOfStaffTest` with a case for each kind.
