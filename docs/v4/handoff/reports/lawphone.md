# lawphone: writing the law on the phone

Built (phone only; server and web untouched, no migration):
- Places: add, add the suggested ones, correct (name, parent, currency, clock, tax year), remove where nothing refers to it; authorities entered, corrected, removed; a subject nobody began is begun. `place_acts.dart`
- Weekend and a year's holidays recorded and changed on the calendar. `working_days.dart`
- A version: begun empty or from another, corrected, marked, tried out, sent for approval, published, withdrawn, held against any other, saved as a file, brought in from one. `version_acts.dart`, `bring_pack.dart`, `pack_screen.dart`
- A rule in seven short steps from the server's grammar, with conditions nested to four levels and its cases; nothing is sent before the last step. `write_rule_screen.dart`, `rule_asks.dart`, `condition_editor.dart`, `models/rule_writing.dart`
- On the page of a rule: answer for a model's draft, name a text or take it off, how each text was checked, every step to force. `rule_version_screen.dart`
- Two rules that are one: raised, asked, merged, kept apart, taken back. `rule_pairs.dart`

Not built: nothing of the brief is open. The tax settings named in S6.16 are run's and stand.

Assumptions: approving stays on the page of approvals, which shows what is approved and asks for the password. Saving a version as a file is offered only with `reports.export`, as the server asks.

Checks made: `dart analyze` over `mobile` without a finding, formatter, strings compared in both languages, `gaps.py --check`, `record.py --check`. Not made: no test run, no screen opened, nothing sent to a server from the phone.

Test files written and not run: `mobile/test/legal_rule_writing_test.dart`. Worth running first besides it: `legal_shared_parts_test`, `legal_frame_test`, `legal_calendar_test`, `legal_published_rates_test`, `strings_parity_test`, `legal_outsider_test`.

Shared files touched: `l10n/strings.dart`, `data/downloads.dart` (keep), `paper_pieces.dart` (shareKept), `act_sheet.dart` (FormAsk.isChoice), `law_pieces.dart` (PathCard takes acts), `models/law.dart` (evidenceHeld), `legal_modules.dart` (a comment). `legal.law.atADesk` is gone from both languages.

For docs/v4/LEGAL_NAVIGATION_AND_PARITY.md:
- § 6, 7 and 25: empty the last column ("writing the law").
- line 116: `| \`/legal/rules/packs/:pack/write\` | \`WriteRulePage.vue\` | \`write_rule_screen.dart\` | \`legal.view\`, \`legal.manage_jurisdictions\` |`
- table "Only on the web": delete the row "writing the law".

Defects seen outside: none.
