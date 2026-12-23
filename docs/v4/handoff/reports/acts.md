# acts: what people do with a company, on the phone (R35.21, my half)

Every act of the brief stands on the phone. **No test was run.** Last commit `4b0a8dba`; the shared branch (`3da30074`) holds it already, each file of mine unchanged. R35.21 is `partial`, because its other half is still being built. Checked: `dart analyze lib test` and `dart format` clean, no key twice or missing in `strings.dart`, the classes of these files within the limit (longest 302 lines), every address and verb against `routes/api.php`, `record.py --check`.

## What was built (`mobile/lib/ui/screens/legal/`)
- **Forming and closing** (`company_life_acts.dart`): open the work with its steps, give a step to somebody, say that it is held up, end it with what shows it, correct a finished one with a reason, give the work up, enter a planned company as registered.
- **Takeovers and mergers** (same file): entered with the decision behind them, set aside with a reason.
- **Banks** (`bank_requests.dart`): ask with the documents the bank wants, change the request, enter its answer.
- **Shares** (`share_transfer.dart`): moved to a new owner or to one who holds already; what the server says it changed is shown.
- **Decisions** (`decision_forms.dart`, `decision_acts.dart`): write one, a meeting with its lines too; change and delete a draft; ask a second person and put it on record; enter and take back what an authority did; take back, replace, say what it led to.
- Each act is offered only where this reader may. A refusal stands beside its box in the reader's language. The password is asked for where the server asks. No page asks the server for more when it opens.
- Parity document: section 18 says `yes`, "Not on the phone yet" is gone. `onboarding` had left `legalWebOnly` with `add`, so its reason needed no change.

## Where the phone differs from the web, on purpose
- The kind of a decision is chosen first, then its form opens. One that replaces another opens without the earlier one's days and minute number.
- What the server demands is marked before it is sent: the day of filing, the English title, the reason where a step was not needed or was refused.
- A correction opens with what was said before. It is offered after the work is finished too, and not where it was given up.
- A step shown by a tax registration offers only those in force. A takeover without its decision leads on to writing it, as a transfer does.
- Carrying out an authority's proof, asking to take one back and doing so are offered only with `legal.approve_actions`, as the server demands.

## Not built
Nothing of the brief is open. Not checked: a running app, a real phone, larger text or a dark page of the new forms by eye.

## Written and never run (`mobile/test/`)
`legal_company_life_test` (13 new), `legal_company_forms_test` (8 new), `legal_governance_test` (16 new). Their fixtures, `legal_company.dart`, also serve `legal_{entities,entity_access,outsider,onboarding,workspace}_test`. Two older tests said that nothing can be done from here; they now hold who may do it.

## Shared files touched
`strings.dart` (135 new keys in English, 137 in Arabic with its plural forms), `company_repository.dart`, `form_asks.dart`, `company_{forms,pieces,words,signers}.dart`, and the screens of a company, its parts, its life, its decisions and the list of companies.

## Seen outside my piece (read, not run)
- `legal_shared_parts_test` should fail: `answer_offer.dart:128` and `workspace_screen.dart:574` draw a spinner it forbids.
- `parityDocument.test.mjs` should fail until the document follows `add`: `onboarding` has left `legalWebOnly` and still stands as web only (section 5, both `/legal/onboarding` rows, "Only on the web").
- Web, steps (`useLifecycleActs.js`, `CaseSection.vue`): a correction opens empty with today as its day, so the earlier day and an extra document go unless given again; none is offered once the work is finished; a tax registration that is over is offered.
- Web, decisions (`useDecisionActs.js`, `ProofSection.vue`): what needs `legal.approve_actions` is offered to every writer and then refused; the day of filing is not marked as needed; a title in Arabic alone is sent and refused; the notice about the last proof of existence is not shown.
- Server: a bank request takes `legal.manage_entities` alone, while both clients ask for `legal.view_sensitive_parties` as well. For shares the server asks for both.
- Server: that notice says "This was the last proof" also while the withdrawal is only asked for (`legal_governance.php`).
