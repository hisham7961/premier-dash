# fixtax: what is owed on a tax, and who signs a close or a return

Everything the brief asks for is built, on the server, the web and the phone. Branch `wt/fixtax`, last commit `8bb7748d`, which takes in `wt/int`.

## What holds now
- **Who signs.** Only somebody who holds the permission to review can be named as the reviewer of a close. In books kept here, whoever read or accepted the figures neither reviews nor approves. Whoever set an amount of a tax on profit does not approve its return. The words and the documents of an explanation are part of what is signed.
- **An entry of the books that is a tax.** It counts at once where it comes to the tax, is posted on a tax account by a journal entry, or has a document. Any other waits for a document or a second person, through the approval that changes of a liability already use. One entry can carry several taxes, each with its part, never more than it holds; until all of it is paid none of them counts as paid by it.
- **A payment without a document** is kept and told beside the balance. It is taken off once a document or the books show it. Whoever may not see what is owed records none. Both clients say so before it is sent.
- **A refused return** goes on stating what is owed. For what a delay costs it counts as not handed in.
- **A penalty on an estimated tax** is listed among what stays owed. **What an authority owes back** is a kind of its own and is in no total.
- **The cash statement** keeps fines and committed costs whatever is turned off, and warns where an open entry may be a tax counted beside it. The ledger offers the entry; nobody but a person ties it.

## Decided where the brief left it open
- The first tax tied to an entry may have named no part. It then takes what the others leave.
- An entry is offered for a tax where it is of the period or later, untied, open, and either of the same amount or, for a recorded tax, on a tax account. Three at most.
- A line on a tax account shows something only in a journal entry. A bill carries one for its own tax.
- `TaxBalancesTest::a_return_the_authority_turned_down_states_nothing` expected the opposite of the decision. It is now `what_a_return_declared_stays_owed_when_the_authority_turns_it_down`.
- Tests that record a payment now name a receipt, and one in `TaxSettlementTest` expects a refusal where the person may not see the amount.

## Not built
Nothing of the brief.

## Tests not run
None of those written or changed. The classes named in the rows, the ones of closing and of tax, the isolation test and four architecture tests passed, one class at a time. No whole suite was run, and nobody looked at the pages.

## Shared files touched
`routes/api.php`, `GenerateOpenApi.php`, `CapabilityRegister.php`, `en.js`, `ar.js`, `strings.dart`, `lang/*/legal_requests.php`, `endpoints.js`, `RequestsInAList.php`, `RecordPage.php`, `docs/UPGRADE.md`, `docs/v4/SECURITY_TEST_MATRIX.md`, `docs/v4/ISOLATION_AND_PERMISSIONS.md`, `docs/v4/AI_CLCO_AND_APPROVALS.md`.

## Seen outside this piece
Nothing that is still so: three classes that failed before `wt/int` was taken in pass with it.
