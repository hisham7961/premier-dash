# Security and privacy of what is connected

Who may do what, what is kept and for how long, what leaves and to whom, how everything or one thing is stopped, and where it is written down. The tests that hold each sentence stand in [the matrix of what was asked to be tried](../v4/SECURITY_TEST_MATRIX.md), the threats in [the design](ARCHITECTURE_AND_REUSE.md).

## Nothing outside is changed

The platform reads and never writes at a provider. There is no address, no button, no tool and no work in the queue for an act at one: no refund, price, campaign, message, order or deployment. An approval inside the platform decides what is believed, counted or written down here, and never opens a way out.

- Each connector is a list of questions (`resources/connect`). A question is a get, or a post whose own documentation says that it only reads, with the page named beside it.
- One class asks a provider (`App\Domain\Connect\Way\Gate`). It asks what the connector names, at the host the connector names, and refuses everything else before anything leaves.
- Rights are asked for that read. Where a provider tells what a key may do, one that writes is refused when it is entered. Where a provider does not tell, the page says that it is not proven, and a key that only reads has to be made there.
- What reads the public web is another program without an account, a source or a secret.

## Who may do what

Whoever opens the center holds the company whole and has the right `enterprise.view`. Each area asks for its own right beside it, and money, cost, customers and the words of a bank for theirs. An adviser from outside opens none of it. A right is asked for at every request, again when work is done that waited, and again when a file is collected.

| Act | Right | A second person |
|---|---|---|
| Enter, renew, pause or disconnect the right to read an account, bring in a file, stop reading | `enterprise.connect` | no |
| Say whose a store, an advertising account or a bank account is | `enterprise.assign_sources` | no |
| Write a connector or say what its fields mean | `enterprise.build_connectors` | `enterprise.approve_connectors` |
| Say which source is believed, how whole and fresh it has to be | `enterprise.set_authority` | the same right, somebody else |
| Read a span again or work off again what was set aside | `enterprise.reprocess` | no |
| Say that two records are one | `enterprise.match` | no |
| Settle a difference | `enterprise.reconcile` | above what was agreed |
| Confirm what was won | `enterprise.verify_value` | it is the second one |
| Turn the center on or off, stop everything, choose how long things are kept, forget a person | `enterprise.administer` | no |

Somebody who holds two companies sees them side by side only with the right to view companies together. Without it each is opened by itself, and no page says anything of both.

## What another company is told

Nothing, not even that something is there. A number of another company is answered as one that never was, in the same words and after the same questions to the database. This holds for every address, form, filter, view, figure, file, tool and work in the queue. Every row says whose it is, every kept answer and lock names its company, and an answer that was kept is made anew when a source, a version or a right moves.

## What is kept, and how long

| What | How long |
|---|---|
| What the providers told: orders, payments, parcels, costs | as long as the books, until somebody chose a shorter time for one kind of data and one company (`enterprise.administer`, never under thirty days). What a closed period or an open case rests on stays |
| The right to read an account | sealed, until it is replaced or taken back; then it is deleted. No answer of the platform holds it |
| A file that is brought in | an hour while somebody looks at it and a day while it is taken in, then deleted. Its name, digest and what came of each row stay |
| The words of a message from a provider | sealed, until they are worked off; fourteen days where the message was set aside. That it came is kept a hundred and twenty days |
| The text and the reference of a bank | sealed beside the movement, opened with `enterprise.view_bank_details` |
| What an example of the builder says | nowhere |
| The trail | as long as the trail of the platform |

No fact has a place for the name, address, telephone number or mail address of a customer. Where a source counts customers, a digest stands in their place that is made for one company alone, so that no two companies can find out that they share somebody. The key of these digests is made for each company and kept sealed. `Fabric\Keep\Forget` takes one person out of everything a company holds, and the trail says how many rows it was and not who.

A name that somebody wrote into the middle of a sentence cannot be recognised. A connector leaves out the fields in which that is usual, and whoever writes a connector is asked about it.

## What leaves

| To whom | What |
|---|---|
| A provider that was connected | the question its connector names, and the right to read. The hosts of a connector stand in its file under `resources/connect` and on the page of the account; what each connector asks for is told in [the page about the connectors](CONNECTORS.md). A host a person typed waits for a second person and is good in that company alone |
| The public web | the address of a page of documentation somebody wants to be read |
| A model, where one was set up and may be used | the words of a page of documentation or of a passage of a contract, as text and not as an order. What it answers is a proposal |
| A model an employee works with, where the owner chose one | the figures a tool of the center told, with references in the place of names, and never who bought something. In which mode names are replaced is decided by the rule for what may leave (`Ai\Privacy\OutboundPolicy`) |
| The scanner of the house | a file that came in |

No request follows a redirect. A name that leads to an address inside is refused, at every question anew. A right goes to the host it was given for and to no other.

## What others wrote gives no order

Names, notes, reasons, contracts, documentation and answers of providers are data. They are shown as text and never as markup, stand in a file as text also where they begin like a formula, name no path and no address that anything follows, and move no right and no approval. What they say is counted only where a field has a meaning that somebody approved.

## Stopping

| What | How | What happens |
|---|---|---|
| One reading | on its own page | it halts after the page it is at and keeps its place |
| One account, one provider, one area or the whole company | the page "Stop reading", `enterprise.connect` | nothing is asked from the next question on, whoever asks. It goes on when somebody says so or at the time they named |
| One provider or everything, for every company | the same, `enterprise.administer` | the same everywhere |
| The center, for one company or for all | its settings, `enterprise.administer` | no page has a word of it, nothing is read and nothing is worked out. Everything stays and goes on where it was |
| A right to read | "Disconnect" | it is deleted here. The page says where it has to be taken back at the provider, since the platform changes nothing there |
| A source of another company | giving it to the one it belongs to | nothing more of it is read here from that moment. What it told of the days it was here for a whole day at least stays counted here, and the page of the other company says from which day it is there. Here for no whole day, it was here by mistake and nothing of it counts here |
| A file that was wrong | taking it back | its rows are gone from every figure |
| One employee, or all of them | the office of the employees | they do no further work |

What is behind meanwhile is told before somebody lets it go on, and what waits is seen on the pages of messages, events and readings. Where it cannot be told whether something is stopped, may cost or is still allowed, nothing is asked.

## The trail

Every change says who, when, for which company and what was before, never a secret and never the words of a customer. A reading says when it began, how far it came and why it ended; a message, the event it led to and what followed carry one number, by which they are found together.

## What is not proven

- No real account was connected. Every connector was tried with invented answers.
- Nobody from outside has tried to break in.
- That a provider changes nothing when it is asked a reading is the word of its documentation.

## The threats this was built against

What could go wrong, what stands against it and which test fails if that stops being so stands in three places, and nowhere twice:

- [the design of V7](ARCHITECTURE_AND_REUSE.md), part 12, for the shape that holds each one: why one way out can be proven and three cannot, why a credential, a fact and a conclusion have different guards;
- [the matrix of what was asked to be tried](../v4/SECURITY_TEST_MATRIX.md), part 18, for the fifteen rows about what is connected, each naming the tests that hold it. `SecurityTestMatrixTest` fails where a row names no test or one that is not there;
- [the threat model](../V4_THREAT_MODEL.md) and [the list of every way in](../V4_ISOLATION_MATRIX.md) for the platform the center stands on.

The thirteen of them, in short: something is changed at a provider; an address leads inside the network, or a redirect takes the credential along; a sign-in page or an error is taken for data; one company sees another's store, bank or customer; one sale is counted four times; a platform's claims are taken for sales; a message is forged or sent twice; a document or a payload gives orders; a secret reaches a log, an answer, a file or a model; a wrong mapping turns into money; a right is taken away while work waits; a picture is better than the evidence; money is spent by asking.

## How the walls between companies are tried

Nothing here is a list somebody keeps by hand. Each walk reads a register of the thing it tries, so whatever a piece added is tried without a line being written for it, and a walk that cannot guess something says which line is missing and is red until it is there.

| What is walked | Out of | How many stand there now |
|---|---|---:|
| Addresses | the router | 294 of the center and one door for messages |
| Views | the tag `enterprise.views` | 102 over nine areas |
| Figures | the dictionary of the center | 148 |
| Questions of the guardians | the tag `strategy.guard.questions` | 52 |
| Tools of the employees | `Ai\Tools\Enterprise\EnterpriseTools` | 9 |
| Kinds of work in the queue | `app/Jobs/Enterprise` | 13 |
| Connectors | `backend/resources/connect` | 51 manifests |
| Tables of a company | the database itself | 117 |

Three companies are given a row in every table with the same keys, names and amounts (`Tests\Support\FillsEveryCompany`), one of them is filled so that every page has something to say (`Tests\Support\EverythingOfACompany`), and then four people ask: a reader of one company, somebody who holds two and may not see them together, somebody of the other owner, and nobody at all.

| What has to be so | Walked by |
|---|---|
| A number of another company is answered as one that never was: the same status, the same words, and the same questions to the database | `EveryWayInTest::the_number_of_another_company_is_answered_as_one_that_never_was` |
| The same in every field of every form and filter, and nothing of the other company moves | `EveryWayInTest::a_number_of_another_company_says_no_more_in_a_form_or_a_filter_than_one_that_never_was` |
| Before somebody says who they are, no address says anything | `EveryWayInTest::nobody_is_told_anything_before_they_say_who_they_are` |
| Every page really opens for whoever it is open to, so that the walk proves something | `EveryWayInTest::what_a_company_has_opens_for_whoever_it_is_open_to` |
| No page, figure, question of a guardian or tool moves for a reader of one company while the others have everything | `NothingOfAnotherCompanyIsToldTest::no_page_of_the_center_or_of_the_rest_moves_for_a_reader_of_one_company`, `NothingOfAnotherCompanyIsToldTest::no_figure_no_question_of_a_guardian_and_no_tool_counts_a_row_of_another_company` |
| A kept answer and the file made from it are handed to nobody else | `NothingOfAnotherCompanyIsToldTest::what_is_kept_of_a_view_and_its_file_are_told_to_nobody_else` |
| Work that waits in the queue reaches no record of another company, nothing of a company turned off meanwhile, and nothing for somebody who lost the right | `WhatWaitsInTheQueueTest::work_that_names_the_records_of_another_company_reaches_none_of_them`, `WhatWaitsInTheQueueTest::work_for_a_company_that_was_turned_off_meanwhile_takes_nothing_in_and_works_nothing_out`, `WhatWaitsInTheQueueTest::a_file_somebody_gave_is_carried_on_only_while_they_may_still_give_one` |
| Every door of a company, knocked on by itself | `TheDoorOfEveryCompanyTest::every_address_about_a_company_has_the_same_answer_for` |
| More than one company only by name, and what is closed is left out by name | `TheDoorOfEveryCompanyTest::several_companies_ask_for_the_right_to_see_them_together_and_what_is_closed_is_left_out_by_name` |
| Every table of a company read as another company, each kind of reading by itself | `LegalEntityIsolationTest`, `EveryTableIsIsolatedTest` |
| Whatever changed something wrote down who did it | `WhatIsDoneStandsOnTheTrailTest::every_address_that_changed_something_wrote_who_did_it` |
| What an employee reads of another owner, by a guessed number | `EnterpriseToolsTest::a_guessed_number_or_company_of_another_owner_opens_nothing` |
| One employee in two offices reads in each only what is of its company | `AByAnEmployeeTest::one_employee_in_two_offices_reads_in_each_what_is_of_its_company` |
| The other owner tries every way at once with the numbers of the first | `ATest::the_other_owner_tries_every_way_with_the_numbers_of_the_first` |

Beside the walks: every table of a company has `legal_entity_id` and its model `LegalEntityScoped`, so that a question that forgot the scope reads nothing rather than everything, and the database itself refuses a source whose two columns disagree about whose it is. A digest of a person is made with the company in its key, so the same customer in two companies is two digests and neither can be matched to the other.

### What the trying showed

The runs that found something, and what they found, stand in [the evidence of the tests](TEST_EVIDENCE.md). Nothing of one company ever reached another in any of them; what the walks did find was a page that broke for a company nobody had turned on yet, figures offered where no source could answer them, and lists told in no order of their own. Each was mended and each has a test that was red before it.
