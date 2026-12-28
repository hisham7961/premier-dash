# The right to read an account, and the one way out

What a connector may say is in `MANIFEST.md`; accounts and sources are in `connect.md`. Here is what the right to read them rests on and what holds the way out shut. Every row names its company, never null.

| What | Tables |
|---|---|
| A secret of an account, sealed, by the key its manifest gives it; `short` is the short right a lasting one was exchanged for. What the provider said it reaches (empty is "not told"), until when, who gave it. Ended, the sealed text is gone and the row says why. One of each key at a time | `connect_secrets` |
| A server a person named: the company's own shop or system, or any host of a connector written here. One asks and another approves; the database refuses the same person twice | `connect_hosts` |
| What was changed of an account, one line each time: what, by whom, from which state to which, with names of fields and codes. Never a secret, and never which other company a source went to | `connect_changes` |
| That a connector read something, in a trial account or a real one, with exactly this manifest, and who looked at it and found it right | `connect_evidence` |

## A question, in the order it is judged

1. The center is on for the company and nothing stops it. 2. The account, read anew in its own company, may be asked in its state. 3. Its manifest is there and passes its check. 4. It may cost what it costs. 5. Method, host, path, words of the query and body are those of one question of the manifest. 6. A host somebody named is approved. 7. The provider asked for no rest and the breaker of this account is closed. 8. The name leads to addresses of the open internet and to no other; the connection is tied to the one that was judged. 9. The right is put in. 10. No redirect is followed; time and size are bounded. 11. The answer is judged before anybody sees it. 12. How it went is written to the account, and one line without a value to the log.

A refusal carries one word of `Connect\Contracts\Refused` and a detail; both have their sentence in `enterprise_wire.problems`.
A private address is never asked, whoever approves it: a system inside a network needs a public name, or a file.

## Where a connector stands

`catalogued` and `blocked_external` come from `resources/connect/catalogue.php`, everything else is worked out each time: `implemented` (a manifest that passes), `fixture_tested` (its proof file names this manifest and these answers), `sandbox_verified` and `live_verified` (a row of `connect_evidence` with this manifest, in the companies in sight), `degraded` (it once read, and now every account of it meets an answer its manifest does not know), `retired`. It is told apart from how an account does: `answered_at` and `failing_since` of the account.

## Who may see what, and the tests that hold it

| What is held | Test |
|---|---|
| Nothing leaves that the manifest does not name; nothing goes inside a network, also when the name changes its mind between two questions; no redirect, no right in an error, a log or a table | `TheOneWayOutTest` |
| An account of another company cannot be asked, and each breaker, wait and quota is one account's | `TheOneWayOutTest::an_account_is_read_inside_its_own_company_whoever_stands_in_scope`, `TheOneWayOutTest::an_account_that_keeps_failing_is_left_alone_and_the_other_of_the_same_provider_is_not` |
| Nothing is asked for a company the center is off for | `TheOneWayOutTest::nothing_is_asked_for_a_company_that_is_off` |
| What is no answer is never data and never health, for every manifest there is | `EveryConnectorKeepsTheContractTest` |
| A lasting right is exchanged once, the new one takes its place in the same transaction, one too wide is not kept | `TheRightToReadTest` |
| Each step at an address asks for its right; another company's account is not there; a secret goes in and never comes out | `TheDeskOfAnAccountTest::each_step_asks_for_its_right_and_another_company_is_not_there`, `TheDeskOfAnAccountTest::nobody_gives_a_source_to_a_company_they_may_not_give_one_to` |
| One client of providers in the three modules, held by the gate and the exchange of rights and by nobody at an address, a tool or a skill | `ConnectReachesOnlyThroughTheGateTest` |
| Every question by POST is proven to read | `ReadingPostsTest`, `WhatAManifestMaySayTest` |
| Nobody can type how far a connector is proven | `HowFarAConnectorIsProvenTest` |
