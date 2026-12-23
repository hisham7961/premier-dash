# when: the day a duty falls

All six gaps are closed on the server, the web and the phone: S6.8, S6.9, S6.10, S6.5, S11.1 and S11.13. **No test was run, neither client was built, and nobody has opened one of the new pages.** Last commit `6e69f9a6`, tree clean, with the shared branch taken in four times, last at `4ce74b0c`. Checked on that joined tree: `php -l` on the 411 PHP files the last merge changed, `vuecheck` (798 files), `dart analyze` over `lib` and `test`, all migrations on `pd_when`, and `openapi.json` and `locale-keys.json` against this piece. Each gap was tried in `tinker` over invented law and rolled back, and again after the last merge, with the same answers.

## What was built
- **S6.8** How often an authority wants returns, or every how many days, and from which day, is kept with the registration as it stood on each day. It places the duties, the returns and their last days wherever a period is placed (`Obligations/FilingCycles`). A rule can also ask for a quarter or a half of the company's own financial year.
- **S6.9** Periods that were over before anybody looked are placed once, by the law and the record of their own days, back to a stated horizon (24 months, `LEGAL_LOOK_BACK_MONTHS`) and never before the company was formed. They say "nothing is recorded about it": neither met nor missed, in neither number of the score, with one notice a company.
- **S6.10** The day a limit was passed is read out of the documents by the law of each day, and the last day to register is counted from it by the rule the limit names. Both stand in the duty, the calendar, the notice and on the limits page.
- **S6.5** Nearness, warning and forecast come for every place with a branch or a registration, and for every country or state the books show customers in.
- **S11.1** From the day of formation: what the law of each year asked for beside what is on record, and the tax on purchases, the tax held back and the tax on profit of each period beside the rules of then.
- **S11.13** The address stays. "What applies" shows the grid on both clients, a line for each company, place and activity, and a line opens its duties.

## Decided where the brief left it open
- S6.8: what the authority gave goes before the rule. A length without a first day is placed on the calendar year, shown as supposed, and gets no last day unless it is as long as the rule's own period. Registrations that disagree conclude nothing. An open period that gives way is closed with its reason; one that was filed or has evidence stays.
- S6.9: nothing is placed where neither the day of formation nor that of a registration is known. The look is taken again when a rule, a fact, a registration or a place changed, or a month went by.
- S6.10: a limit is passed when it is reached. A day that is not certain is "on that day or before" and gives no last day, and whoever is registered gets none. The duty names the day to everybody who may read duties, never the figure.
- S6.5: a place known only from the sales is asked only about what is sold there; its other limits are named with the reason. Two Odoo accounts are read one after the other and never added.
- S11.1: one run is about one subject, and the running year is not judged. Only records of exactly the same days are compared, less than one unit of the currency for each return is rounding, and two currencies are named, not converted. A purchase without posted tax is not judged. Passed limits are told to whoever holds `finance.view` and every company. For a company that is not on Odoo only the duties and the tax on profit are judged, because an entry does not say what was taxed.
- S11.13: a duty stands under every confirmed activity its rules name, so the lines can add up to more than there are duties. The page says so.

## Not built or not tried, and why
- None of the six gaps is open. What a purchase should have borne is not worked out, only held against the rates of its day, because the books do not say what kind of sale it was.
- How long looking back and an audit take over large books was not measured, and the bench was not run. Over small invented books the limits page with twenty limits asks 281 statements (780 before `d803b910`), and the nightly walk of that company about 1,050.

## Existing tests changed because the words ask for the opposite
- `ThresholdPositionTest`: a limit now carries its place, the day it was passed and the last day to register (S6.5, S6.10). `auditPages.test.mjs` and `legal_audit_test.dart`: a run now names its subject, and the tab is "Law of past periods" (S11.1). The others below know new codes, words or addresses; `FindingVocabularyTest` and `WordsOfCodesTest` read more than before. Nothing was weakened, and S11.13 changed none.

## Written or changed and never run
New, 42 cases, three of them by `proof`: `Feature/Legal/{FilingPeriods,EarlierPeriods,DayALimitWasPassed,LimitsElsewhere,AuditOfEarlierYears,DutiesByActivity}Test`. Changed: `Feature/Legal/{ThresholdPosition,LegalEntityApi,FindingVocabulary}Test`, `Unit/Legal/ComplianceScoreTest`, `Architecture/{LegalStatusVocabulary,WordsOfCodes,HttpCompanyScope}Test`, `resources/js/lib/legalDuty.test.mjs`, `resources/js/pages/legal/{entitiesScreen,statusPages,taxPages,auditPages}.test.mjs`, `mobile/test/legal_{status,thresholds,audit}_test.dart`.

## Shared files touched
`ObligationEngine`, `DeadlineResolver`, `MissingFacts`, `StatusJudgement`, `DutyDates`, `ObligationReading`, `WhatApplies`, `LegalObligation`, `RuleReach`, `RulePlace`, `LegalRuleRegistry`, `PackImpact`, `EntityBooks`, `EntityJurisdictions`, `StateInTheBooks`, `Dealings`, `DerivedFigures`, `ThresholdPosition`, `TaxRegistrations`, `TaxesOnRecord`, `PostedTax`, `CorporateTaxComputation`, `ClosingDeadlines`, the watchers of duties, filings, limits and audits, `FoundNotices`, `DatedNotices`, the calendar, `EvaluateLegalObligations`, `LegalObligationsTool`, `GenerateOpenApi`, `premier.php`, `.env.example`, `LIMITS.md`, `router.js`, `endpoints.js`, `useLegalScope.js`, `format.js`, `formats.dart`, both dictionaries, `strings.dart`, `lang/*`.

## Defects found outside my piece, all mended
- A join had lost the import of `RulePlace` in `LegalRuleRegistry`, so recording any version of a rule ended in an error (`99f47818`). An exemption could be written on another period's row. A registration that had ended was left out of the days it was in force. A limit over a year was counted as an annual filing, as a return of its tax and in a closing. The phone had no words for half years.
- Not mine to edit and no longer true: `IMPLEMENTATION_TRACKER.md` line 4089 (no history is placed), and `TAX_CALCULATION_AND_RECONCILIATION.md` line 113 (a past period is held only against the posted tax lines; tax held back and tax on profit are now held against what is on record of them).
