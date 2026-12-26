# `life` — an account and a connector from the first day to the last (migrations `2027_08_13`)

Paragraphs: D01.07, D01.12, D01.14, D01.15, D11.08, §4.2, §15.1, §15.2, T04, scenario E. On `wire` (`AccountDesk` leaves room for you), `runs`, `builder`, `trust`.

**Builds**
- The moves of `Connect\Life\AccountDesk`: `test, activate, pause, resume, rotate, renew, disconnect, retire, moveTo(version), back`, each with its condition, its reason, the lock that was read, password asked again where a right is touched, one line in `connect_changes` with the difference without any secret, and one on the trail. Active needs a reading that worked and a source with a company. Nothing goes from one state to another by an answer of a provider alone but to worse.
- Rights: when one ends is known (told by the provider or typed), told a month, a week and a day before; an ended one stops the reading, says so on every figure that rests on it (`trust`) and opens one incident and one task, not one a minute; renewed, the gap is read again. A new right with more scopes than the approved ones stops until somebody approves; a right that can write is refused where that can be asked.
- `Connect\Life\Proof`: the contract test of a manifest over its fixtures from inside the platform (`FixturePlayer`), a dry run over the records that were kept (`which facts would change, by how much`), a reading of one page from the real account that keeps nothing; the evidence of each kind in `connect_evidence`; sandbox and live are written only when an account of that kind answered and a person confirmed that what came is right.
- Versions: another version of a manifest is moved to by account, after proof and with its difference shown; the old one stays and one step leads back; what was read by a version is replayed only on a person's word, without doubles.
- Drift: a word nobody described, a vanished field, another type (from `wire` and `trust`): the stream goes on with what is sure, the uncertain is set aside, the manifest gets a proposal and somebody is told once.
- Diagnosis: a file without secrets, addresses with their query left out, digests and codes of persons left out, that can be handed to whoever helps; what it holds is shown before it is taken.
- Disconnecting: the right is destroyed here at once and the person told how to take it back at the provider, queued work ends, no message is read any more, what was read stays for as long as its rule says and is marked as of a source that is gone. Retiring a connector leads its accounts to another one or to an end.
- Emergency: the stop of `runs` in words, with who may lift it, and what is looked at before it goes on.

**Hold by tests**: scenario E whole; two people renew at once; a right that ends between two pages; a version that would change last month; going back after new rows came; disconnecting with 400 runs in the queue; a diagnosis searched for every secret, address and digest; the words of every refusal in both languages.
