# sim: the simulator and the expansion studies, on the server, the web and the phone

All five gaps are closed (S16.3, S16.4, S16.6, S16.7, S16.13), in both languages. **No test was run, no page of the phone was opened, and there was no web build and no picture.** Last commit `eeeace85`, no migration. Checked: `php -l` and `pint` on what I changed, `dart analyze` and `dart format`, `vuecheck.mjs`, words in both languages, the rows and the gaps file. Invented examples of all twelve kinds, and most of what the older simulator tests expect, were looked at with one-off scripts on `pd_sim`, each rolled back; the web pages were read as text in both languages.

## What was built
- **What a scenario pays stands in the cash flow (S16.3).** Profits paid out take the whole amount from the balance, not only the tax. Salaries and employer contributions are counted every month and yearly fees on their day, from the days the form asks for. What has no day, and what the scenario gives no payment for (the goods of an import), is named with its amount, and the statement says that its balances are too high without it.
- **What each of the twelve kinds does to sales, profit, tax and what is left (S16.6).** For the company, and for the companies together with `reports.view_combined`. A cost nobody stated leaves the profit unsaid, is named and is asked for in the form. Side by side compares profit and what is left, and ranks nothing.
- **Moving revenue, an activity, a market (S16.7).** The tax of both sides by the approved rules of each, or which side has none. The form asks for the licence, its renewal, and what entering and selling in each market costs.
- **What to find out or do next about each place compared (S16.4).** Each remark names the question, the finding with its text, or the approved rule it rests on. It is there for a company nobody has formed, and approves of no place.
- **A finding keeps what it assumes and its official text (S16.13).** Both forms ask for them, both pages show and open them, a correction keeps them.

## Decided where the brief left it open
- Between two currencies a rate somebody typed goes first. One kept in Odoo counts as stated and is shown with its day.
- "The companies together" are those in view of one Odoo account. Sales between them are not taken out, and their tax is given only as what changes. Both are said on the page.
- Whether a shareholder is one of them is asked for. A branch is taxed by its own place, and what the home country charges as well is said not to be worked out.
- Half of a typed profit is not used, and that is said. What winding up costs is listed and not taken off.
- Nothing is reasoned from what a model proposed. A run kept before answers said this much is not called different.

## Not built
Nothing of the brief is open.

## Existing tests I changed
- `StudyRecommendationTest`: `a_verified_market_fact_settles_the_market_recommendation` is now `a_verified_market_fact_settles_its_own_market_and_no_other`. One market that was looked up used to silence the others.
- `legal_expansion_test.dart`: `a place nobody has reviewed is named as that and never set beside the others` counts the country above "What to find out or do next" only, because it is named there again.

## Written or changed and never run
Server: `ScenarioPaymentsInFullTest`, `ScenarioEffectTest`, `PlaceRemarksTest` (new), `StudyRecommendationTest`, `WordsOfCodesTest` (one row). Web: `simulatorPages.test.mjs`, `expansionPages.test.mjs`. Phone: `legal_simulator_test.dart` with `legal_scenarios.dart`, `legal_expansion_test.dart`.

## Shared files touched
`GenerateOpenApi.php` (three descriptions), `Intelligence/CashFlow/{CashFlowEngine,DatedPayments,SupposedCashSchedule,SupposedOutflows}.php`, `Intelligence/WhatIf/SimulationEngine.php`, `Legal/Rules/RuleCitation.php`, `Http/Support/{LegalSimulation,ScenarioCash}.php`, `lang/{en,ar}/legal.php`, `routes/api.php` (a comment), `api/endpoints.js`, `i18n/{en,ar}.js`, `planning_repository.dart`, `strings.dart`.

## Seen outside my piece
- `LegalRuleRegistry.php` uses `RulePlace` without importing it, on the shared branch at `f28e6fc6` and so in `wt/sim`. No rule with a registration limit can be drafted there. `wt/int`, `wt/ask` and `wt/taxes` have the import.
