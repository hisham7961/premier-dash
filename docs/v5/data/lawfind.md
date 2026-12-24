# Law that is found by itself

The first five are public knowledge and name no company. The last two belong to one company.

| What | Tables |
|---|---|
| A site somebody named: one of a public body, of which place, or one that is never read for law | `legal_host_rules` |
| One walk through the sites of the public bodies of a place, for one subject: when, how far it came, which sites it read and which not, how many pages it left for a later one, and why it stopped | `legal_discoveries` |
| One page such a walk came by: kept, known already or refused, and why | `legal_discovery_finds` |
| What is known of a page kept as observed: the walk or the search it came from, how it was last found, when it is looked at next, who took it up or set it aside, and since when its own reading is decided on | `legal_observed_sources` |
| What looking for law took on one day where no company asked: pages, bytes, pictures of pages, searches. No money, because none is spent | `legal_research_usage` |
| That a company asked for a walk or a search, and who asked. Its cost is in its own budget | `legal_research_errands` |
| What a company leaves out: a place, a subject, or what is read for it by itself | `legal_research_preferences` |

The page itself is a row of `legal_sources` with the standing `observed`. Such a row has no reviewer, no trust and
no text in force: the database refuses them. Its words are those of the reader's version of the page, which
`legal_source_texts` points to and does not copy.

Three days are kept apart: when a text was published, when it takes effect, and when it was read here. A day the
text does not name is left empty. A day of effect is kept only where the text says it plainly. Where it is counted from
another day, denied, or one of several, the sentence is kept with the reason and no day.

Who asked for a company stands on the trail of that company, and the shared walk or search has no entry of its own.

A site that sends its reader on is followed within the public bodies of the same place and of those it lies in, and only
where the operator lets the law be read. This is asked before the other site is.

## Who may open what

| What has to hold | Tests |
|---|---|
| Nothing observed is law, and nothing observed reaches a draft, the rules in force or an answer without that standing | `LawFoundByItselfTest::an_observed_text_reaches_no_draft_no_rule_and_no_answer_without_its_standing` |
| A company's asking and its preferences are found by nobody else | `LawFoundByItselfTest::a_company_asks_on_its_own_account_and_no_other_company_reads_that_it_did` |
| What a site sends on to is read only where the law of the same place is published | `LawStaysWithItsPlaceTest` |
| Who asked for a company is told on that company's trail alone | `LawWalksComeRoundTest::who_asked_for_a_company_stands_on_the_trail_of_that_company_alone` |
| A company that took back its leave to pay is charged for nothing that still waited | `SourcesLookedForTest::a_company_that_took_back_its_leave_to_pay_is_charged_nothing_for_what_still_waited` |
| A search made for a company is on that company's budget, and the shared row does not say what it cost | `SourcesLookedForTest::a_search_for_a_company_is_charged_to_its_budget_for_the_law` |
