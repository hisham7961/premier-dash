# run: how the center is run, on both clients

All seven gaps are closed (S6.12, S11.7, S22.10, S22.11, S22.12, S31.6, S31.8). **No test was run and nobody has looked at a rendered screen.** Last commit `b42aea78`. Checked on the merged tree: migrations on `pd_run`, `dart analyze lib test`, `vuecheck.mjs`, `php -l` and `pint` on what I changed, words in both languages for every key the phone asks for, the rows and the gaps file.

## What was built
- **Advising is the default (S22.10).** Over a confirmed breach whoever acts reads what is on record and what to do. Those who hold `legal.manage_obligations` for the entity get one notice for a breach, however many operations go ahead over it. Nothing is stopped or changed, and the database refuses a hold or a refusal that names no policy. Watching in silence is a policy somebody writes.
- **A change of tax that waits (S6.12).** `d3` had built the web. The phone shows it with who has to agree, and decides it, on its tax settings.
- **The settings of the center and of the taxes on the phone (S22.12, S31.6).** Two people for a decision, how often each subject is looked at, paid research, which parts are on (a tax register with its reason and what stays owed), the registration as declared, how each tax of Odoo is read, where the books disagree.
- **Guardrail policies on the phone (S22.11, S31.8).** Written, tried on past days while they are written, proposed, put in force with the password, taken back to an earlier version, ended.
- **Which account is which on the phone (S11.7).** Opened from the checks of the audit that wait for it and from the settings of the center.

## Decided where the brief left it open
- A confirmed breach is said by default even if it names no rule. One that names a rule is said only while that rule is approved, in force and not in doubt. A suspicion, a gap in the file and a model's suggestion are written down and announce nothing.
- Nobody is acting where the assistant reads or a schedule runs: the decision is recorded, the notice goes out, and the model is told nothing.
- Policies written before keep their word. Only an advisory one that does not say which now advises aloud.

## Not built
Nothing of the brief is open. Not checked: a running app, a real phone, a web build, dark or Arabic pages by eye.

## Tests that demanded the silent default
Changed to the owner's sentence, "Advisory Mode — الوضع الافتراضي: اكتشاف المخاطر وإرسال التنبيهات والتوصيات دون منع العمليات أو تعديل البيانات": in `GuardrailModeResolverTest` and `GuardrailGateTest` two tests have new names and demands (`with_no_policy_the_platform_advises_and_never_stops_anything`, `a_breach_with_no_policy_is_said_and_stops_and_changes_nothing`); `an_operation_nothing_was_said_about_is_nobodys_news` (`GuardrailAlertTest`) now stands under a policy that watches; expected words changed in `GuardrailApiTest`, `GuardrailVocabularyTest`, `guardrailPages.test.mjs`, `guardrails.test.mjs`, `legal_guardrails_test.dart`.

## Written or changed and never run
Server: the five Guardrail tests above, `CapabilityRegisterTest`. Web: `client.test.mjs`, `guardrails.test.mjs`, `guardrailPages.test.mjs`. Phone: `legal_{settings,guardrails,audit,monitoring}_test.dart`; `legal_settings_test.dart` is new and holds what is sent.

## Shared files touched
`NotificationServiceProvider.php`, `GenerateOpenApi.php`, `api/client.js`, `i18n/{en,ar}.js`, `strings.dart`, `repositories.dart`, `app_state.dart`, `analytics_screens.dart`, on the phone's legal pages `{act_sheet,approval_sheet,waiting_changes,paper_pieces,legal_page,legal_modules,letter_writing,what_it_needs,monitoring_screen,audit_pieces,audit_screen,audit_year_screen,tax_registrations_screen,tax_position_pieces}.dart`, `infrastructure/nginx/premier.conf`, `docs/NOTIFICATIONS.md`, `docs/v2/{TAX,PARITY_MATRIX}.md`, `docs/v3/FEATURE_PARITY_MATRIX.md`.

## Seen outside my piece (read, not run)
- `WordsOfCodesTest` should fail: `legal.books.months.why`, `legal.crossBorder.dealing.customer`, `legal.letter.deadline.missing` (web) and `legal.duty.period.fiscalHalf*` (phone) are not on its lists.
- `legal_shared_parts_test` should fail: `_Source` in `source_screen.dart` has 555 lines and `_Change` in `change_screen.dart` 527, of 520 allowed.
- `record.py --check delivered.json` also refuses R2.20, R2.23, R6.2, R18.23, R24.18, R31.10, R35.25, R36.2 and R36.7.
