# pages: shorter pages, and what the last looks left on them

Branch `wt/pages`, last commit `3ca63676`, takes in the shared branch at `e8c265fd`. The brief names no rows, so `rows/pages.json` is empty.

## Heights, before and after (the tour's own tool, Arabic, light)

Web, desk then phone. Sources 11976 to 3193, 32047 to 6433. Review 11559 to 4288, 18769 to 6260. Calendar 10861 to 4423, 17065 to 5983. Settings 9760 to 1725, 10122 to 2087. Inbox 9446 to 4695, 12146 to 6854. Definitions 8103 to 1409, 14259 to 1517. Permissions 8045 to 2196, 14462 to 2468. Place 8031 to 3561, 17537 to 6431. Expansion study 8000 to 4499, 13544 to 7143. Legal settings 7338 to 3147, 10188 to 4298. Notifications 5645 to 3184, 7556 to 4163. Everybody's work 5179 to 4575, 8187 to 7249. Approvals 4866 to 1910, 9240 to 3615. Officer 4799 to 3097, 8185 to 4884. Products 4717 to 3344, 10728 to 7097. Sync 4549 to 2832, 18021 to 7182. Insights 4433 to 3152, 7175 to 4913. Cash flow 3517 to 2641, 9169 to 5193. Benchmarks 3241 to 1925, 8522 to 3671. Audit log 2951 to 1726, 12172 to 6447. A company's day (own probe) 4268 to 3608, 5101 to 4342.

Phone, as opened, without a press. Review 18253 to 6123. Calendar 16052 to 6954. Inbox 14397 to 7993. Place 13373 to 5190. Center settings 9739 to 7075. Everybody's work 8690 to 4380. Approvals 9285 to 3581.

Above 4,000 at a desk still: study, inbox, everybody's work, calendar, review. What is late or open is never folded there, and each list ends in a press with its number. The officer's run (4052) and `/legal/privacy` (5739, 8079; a paper for the app stores) stay whole.

## Built

- Lists show their first rows and say how many there are; sections fold; late, refused and failing rows stay in sight. A long comparison of places folds by part and says what is missing in it.
- The page of a place, the withdrawal of a rule pack, links back with a capital, the file's columns on a phone, one way to write a day.
- The phone's main button says what it waits for. Guardrails call a rule by its title. A scenario says beside its figure that no relief is taken off. Earlier events are counted. "Saved" is said only while a company is being entered.
- From q3's list: a check of the books names the records instead of the table; a two-line title on the phone was given one pixel of width so its last figures are not cut (not looked at again).
- Met already, looked at: data-quality words, wave5 i1.3 to i1.5 and a1.2.

## Not built, and why

- The policy form still shows key and version beside a rule's title: rules of one title cannot be told apart without them.
- q3's table of doors that ask for less than the server: who may open what is the owner's decision.
- "Goes on waiting" on the phone's way back: the look at the phone's own store has no answer in the tour's device. No fault of the page found by reading; not tried on a phone.
- A product group's English name in the phone's sales ranking is data of the demonstration.

## Not run

- No PHP test. Touched: page sizes of `Inbox`, `ReportController`; `GuardrailPresenter` (new `rule_called`, `called`); `UnresolvedCompanyRelationships`. No changed PHP test file.
- Phone: 22 test files of the pages touched, 481 pass. Web tests that my changes touch: 610 pass, 1 fails: `auditPages.test.mjs`, "a finding shows the record", expects an address without its company; `wt/q3` has the correction in `0129af79`. No whole suite on web or phone.

## Shared files

`i18n/en.js`, `i18n/ar.js`, `strings.dart`, `lib/format.js`, `lib/bilingual.js`, `DataTable.vue`, `UiButton.vue`, `compliance_pieces.dart`, `primitives.dart`. To regenerate: `locale-keys.json` (a dictionary test fails until then) and `docs/openapi.json`.
