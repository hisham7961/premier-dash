# `tax`: places, law in force, entities, expansion, tax, deadlines, risk, product rules

L is `backend/app/Domain/Legal`, classes in `App\Domain\Legal\`. Addresses stand under `/api/v1/legal` and cost `legal.view` first.

## Rules for whoever builds on it
- `Legal` imports only `Access`, `Approvals`, `Money`, and only `Ai` imports `Legal`. **`Strategy` asks through ports answered in `app/Providers/Strategy`** (`ReadsTheLaw`, `OwnBooksFigures`, `BooksOfACompany` for `EntityBooks`). A reference that comes through a port carries its link (`RecordPage`). The day of a company is `Access\EntityClock`.
- No place is ranked or scored in `Legal` (`ExpansionBoundaryTest`), no rate and no country is written in code (`NoHardcodedCountryRuleTest`). A score of V5 takes legal readiness as a state with its reason; unknown lowers coverage and is never nought or "compliant".
- `EntityBooks::verifiedCompanies($entity)` are the only books that speak for it. Before a sum `whyNotReadable($companies)`, `whyKeptApart($companies)`, `whyNothingCanBeAdded($companies, $currency, $from)`: a `Metric` with the reason, or null.
- Day: `app(EntityClock::class)->today($entity)`, `date($entity)`, `asked($entity, ?$day)`; never `now()`.
- Link: `RecordPage::about($record)`, `::of($path, $entityId)`; never written by hand (`RecordPagesTest`).
- A part can be switched off: `Capabilities\CapabilityRegister`; "off" is an answer of its own.
- An adviser from outside: `sec` §6.

## 1. Places
- `Jurisdiction` (level, country_code, parent, currency, timezone) is the one register of countries, zones and regions, shared by all. GET `jurisdictions`. **A second list of countries is refused** (`OneRegisterOfPlacesTest`): a market of V5 keys on `jurisdictions.id`.
- How far the law of each place is known: `Capabilities\PlaceSupport::ofAll()`, GET `/legal/jurisdictions/coverage`: `nothing_held, software_tested, texts_held, rules_approved, certified`, each with what earned it. `NamedPlaces::covered($ids)`: those with a reviewed pack.

## 2. Rules in force
- `Rules\RulesInForce::governingOn($place, $date, $kinds): ['governing' => [[LegalRule, LegalRuleVersion]], 'ambiguous' => …]`. Give it `LawOfAPlace::reaching($placeId)` for a zone, or the country above is not asked. Nothing is picked from `ambiguous`. `covers($placeId, $date)` tells "no approved pack" from "a pack that is silent". Kinds: `RuleOutcome::KINDS`.
- To read: `Workspace\LawReading::on(Jurisdiction, $date, $kinds, ?$topic)`. How sure: `Monitoring\RuleProvenance::of($versionIds)` (approver, source, age). Keep `legal_rule_version_id`, never the wording. The evaluator is one class (`OneRuleEvaluatorTest`).
- Pages `/legal/rules/versions/{id}`, `/legal/rules/packs/{id}`. Who reads law in force is listed in `WhoReadsTheLawInForceTest`.

## 3. Entities and their profiles
- GET `entities/{entity}/twin|completeness|footprint|calendar|registrations`. `Profile\EntityOnADay::read($entity, $date)`, `Profile\Completeness::of(EntityOnADay, $mayReadParties)`: gaps and what each blocks. `Profile\FiscalCalendar::of($entity)`: `yearOf($day)`, null where nobody said when the year begins.
- Places it deals with: `EntityJurisdictions::on($entity, $date)`, `dealtWith(…)`.
- Facts (activities, markets, headcount) are `LegalEntityFact`; an activity or a market counts for the law only when verified. The business profile of the dashboard and the profile of V5 are no evidence for the law.
- Owners and parties cost `legal.view_sensitive_parties`, registration numbers `tax.view_registrations`.

## 4. Expansion
- What is on record about going somewhere: `Expansion\ExpansionReading::places($placeIds, $currency, ?User $reader)`, or `study(ExpansionStudy, $placeIds, ExpansionProfile, ?User)`: each dimension with figure as `Metric`, statement, source, `authoritative`, day, and what is unknown and why. **Pass the reader**: null shows amounts.
- 16 dimensions (`ExpansionDimension`): formation, operating and renewal costs, dissolution, foreign ownership, permitted activities, residence, audit, taxes and reliefs (from approved rules only), banking, payment gateways, import and export, domestic and international sales, warehouses and employment, restrictions, risks.
- `CostTotals::for($fact, $currency)`: once, each year, low and high; a cost without a rate makes the total unavailable, not smaller. `StudyRecommendations::for($study, $profile)`: each with what it rests on.
- A finding on these dimensions is written there: `Expansion\PlaceResearch::record($placeId, $dimension, $given, $user)` (`legal.manage_jurisdictions`), a `proposal` until reviewed. Demand, prices, channels, competitors are V5's own. Page `/legal/expansion/{id}`.

## 5. Simulations
- `App\Http\Support\LegalSimulation::answer($legal, $financial, ?$entity, $reader, $context)` joins What-if with the law. Types in `Simulation\LegalScenarioType`: threshold crossing, new entity, branch, activity, market, import, relocation, hiring, dividends. All estimated. There is one place a baseline is measured (`SimulationBoundaryTest`).
- Kept: `Simulation\LegalScenarioLibrary::save(…)`, `replay($scenario)`; runs `ScenarioRuns::keep|find|cameToTheSame`. V5 keeps scenario id and run id as "assumptions of law and tax". Page `/legal/simulator/{id}`.
- Asks `finance.view`, `finance.view_simulations`, `legal.view_financial_exposure`; what is missing comes back as `not_permitted`.

## 6. Tax
- `Tax\TaxPosition::for($entity, $from, $to, TaxDisclosure::visibleTo($user))`; abroad `PositionAbroad::in|statedTo`, `RegisteredPlaces::abroad($entity, $tax, $from, $to)`.
- **A sale under a registration abroad** is settled by the home country's approved rule on the sale's day (`Tax\SalesUnderAnotherTax`): it leaves the tax at home or stays in it; without such a rule it stays in, is told as unsettled and becomes a question on the return. Tax here and tax there are never added.
- Limits of registration: `Derived\ThresholdPosition::for($entity, $asOf, $mayReadFigures)`: `below, approaching, crossed, unknown`. Page `/legal/thresholds`.
- Tax owed is in the cash flow already (`Intelligence\CashFlow`): do not add it again.

## 7. Deadlines
- **Everything dated**: `Calendar\LegalCalendar::between(CalendarSpan, ?$kinds)`, `withoutADate(…)`, GET `calendar`. A guardian reads this, not five registers. A date of V5 is a task or a new source of the calendar.
- One duty: `Obligations\DueDatesAhead::of($duty, $entity, $howMany)`; no date without a rule. Working days: `Calendar\WorkingDays::nextWorkingDay($place, $date)`.

## 8. Fees, penalties, risks
- `Risk\PenaltyExposure::for($entity, $from, $to, RiskDisclosure)`, GET `entities/{id}/penalty-exposure`: `potential` and `imposed` are never added, a band stays a band, likelihood is a word. `Modules\Cost\LegalCostLedger::recorded($currency, $from, $to, $entityIds)`: what being lawful has cost.
- A legal risk of an opportunity is written by `Risk\RiskRegister::record($attributes, $user)` and referred to; risks of market and execution are V5's own.

## 9. Licences, contracts, modules
- 27 modules in `Modules\ComplianceModuleRegistry`. What the law asks and whether we hold it: `Modules\Requirements\RequiredVersusHeld::of($entity, $module)`, `Industries\ActivityRequirements::of($entity, $asOf, $held, $markets)`.
- `Workspace\ContractReading::find($id)`, `clauses($document)`; null for what a reader may not open. "Exclusive" is only what a clause with its page says.

## 10. Product compliance
- May it be sold there: `Products\ProductMarketMatrix::squares($products, $markets, $asked)`, `MarketStatusResolver::resolve($profile, $asOf)`; `not_researched` is not "no".
- What the market asks **before a file is open**: `Products\ProductRequirements::governing($placeId, $asOf)`. Sales by country: port `ProductTrade::soldAcross(…)`. A file belongs to one company: link with `?company=`.

## 11. How ready are we
`ControlTower::figures(…)`, `inShort($reader)`, GET `control-tower/brief`: the state of each entity and place with its reason. The executive office reads it and links to it.

## 12. V5 asks, V4 answers
| Asked | There is |
|---|---|
| register of countries | `jurisdictions` |
| legal readiness of a market | `PlaceSupport`, `RulesInForce::covers` |
| law, tax, licence, registration for an entry | `ExpansionReading`, `RequiredVersusHeld`, `ThresholdPosition` |
| product in the market | `ProductMarketMatrix`, `ProductRequirements::governing` |
| cost of entry and staying | the cost dimensions with `CostTotals` |
| case of a new market, import, hiring | `LegalSimulation` |

**V5's own**: demand and size, segments, competitors, price bands, channels, logistics, partners, people and stock a step needs, revenue and margin of the step, its arithmetic over time, stages and score.
