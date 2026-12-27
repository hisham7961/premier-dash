# The tables of a connection

An account at a provider is held by one company, and what is found in it (a store, an ad account, a bank account, a project) is given to one company by a person. Every fact read from it is that company's: a fact points at the pair of the source and its
company, so the database itself refuses one that names another. Every row names its company, never null, and is found only while that company is in scope; with none there is nothing.

| What | Tables |
|---|---|
| An account at a provider: who holds it, which reader reads it and in which version, where it stands and why, and how asking it goes. No secret is in it. `lock_version` counts every change, so a form that was opened before is known | `connect_accounts` |
| What was found in an account, and whose it is. `held_by` is the company of the account, `legal_entity_id` the one the facts belong to: the same until a person gives it to another. One thing stands with one company at a time; given to another one, this row ends and a new one begins, and what was read stays where it was. Given to a company that had it before, it is the row of then again, read on from where it ended, or from the beginning where its zone, its currency or its tax is told in another way (`AStoreGivenAgainIsTheSameStoreTest`); the days it was that company's before stay in `held_before`, so that what it sold for another one in between is never counted here. `held_back_at` and `held_back_why` say that nothing is read from it for now: the account got other settings or another right and it was not seen in it since, it was not there when somebody looked, or its amounts are told in another currency. Seen again as it was, it is read on. What a person gave to a company keeps its zone, its currency and whether tax is inside; what the provider says otherwise is written into `connect_changes` | `connect_sources` |

## Who may see what, and the tests that hold it

| What is held | Test |
|---|---|
| The same number at the same provider in two companies is two things, and with no company in scope there is nothing | `WhoseASourceIsTest::a_reader_finds_the_accounts_and_sources_of_their_companies_and_of_no_other` |
| An account of one company can hold a source of another, and each sees its own | `WhoseASourceIsTest::an_account_of_one_company_can_hold_a_source_of_another_and_each_sees_its_own` |
| A source nobody gave to a company, or one that ended, brings nothing in | `WhoseASourceIsTest::a_source_nobody_gave_to_a_company_brings_nothing_in` |
| An account pointed at another shop, or given another right, brings nothing in for a source before it was seen there | `WhenAnAccountIsChangedTest::an_account_pointed_at_another_shop_brings_nothing_in_for_what_stood_in_the_first` |
| What a source means stays as it was given | `WhenAnAccountIsChangedTest::what_a_source_means_stays_as_it_was_given_and_what_the_provider_says_now_is_written_down` |
| The database takes no source that says something else about whose it is, and none twice at a time | `WhoseASourceIsTest::the_database_takes_no_source_that_says_something_else_about_whose_it_is` |
| No table of the three modules without a company, no module that reaches further than it may, no amount through a binary fraction | `EnterpriseBoundaryTest` |
