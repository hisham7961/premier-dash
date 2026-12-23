# The rule engine, and the texts it rests on

How a rule is written, answered and put in force, and how the official text behind it is kept. What is
held of each country's law is a different question and is answered in
[COUNTRY_RULE_COVERAGE.md](COUNTRY_RULE_COVERAGE.md). The tables are in
[DATA_MODEL_AND_MIGRATION.md](DATA_MODEL_AND_MIGRATION.md).

The code is in six folders of `backend/app/Domain/Legal`: Rules, Packs, Obligations, Derived, Fetch and
Monitoring.

---

## 1. What it holds to

- **Unknown is not no.** A question without evidence is answered `unknown`, and an unknown one is never
  shown as met.
- **The platform ships no law.** What comes with it is places with empty packs (`FirstPlaces`) and
  examples that are invented and say so.
- **A figure in a rule was read in a text by somebody and approved by somebody else.** The engine works
  no rate, limit or day out by itself.
- **A verdict is the same whoever asks.** It is a function of the rule, the evidence and the day. What a
  reader may see of the evidence is settled afterwards.

## 2. The condition

A rule's condition is a small tree, `RuleExpression`. One node has exactly one operator:

| Operator | Asks |
|---|---|
| `all`, `any`, `not`, `always` | combines the others |
| `compare` | one value against a figure: `=`, `!=`, `<`, `<=`, `>`, `>=` |
| `in` | whether one value is on a list |
| `known` | whether there is evidence at all |
| `any_in`, `all_in` | whether any or all of a set are on a list, such as the licensed activities |
| `any_ranked_in`, `all_ranked_in` | the same about the first few of an order, such as the three largest holdings |

There is no arithmetic, no search by pattern and no rule that is always false. A figure that has to be
worked out is an input with a name of its own, so that it can be explained. Depth and size are limited,
because a rule may come from a file or from a model. `RuleExpression::digest()` hashes the tree with its
keys in order: what was approved is that digest, and an order of keys changes nothing.

**A set is only what is on record.** `any_in` over an incomplete list can say yes and not no, and a
question about the largest few can say neither. `SetCompleteness` decides when a list is known to be whole.

**Answering** (`RuleEvaluator`) knows three values. An `unknown` stays one through `not`, and through
`all` and `any` unless another branch settles them. The answer comes with the tree as it was walked, what was missing, what
was refused and what was handed over and never asked for. A malformed rule throws. Malformed evidence is
named and leaves the answer open.

## 3. What a rule can ask

Every input is declared with a type, a unit where it is a decimal, and a source. Decimals are strings
and never floating point numbers. Units are compared and never converted.

| Source | What it reads | Declared in |
|---|---|---|
| `fact` | a dated fact somebody recorded about the entity | `LegalFactKey` |
| `entity` | what the company itself is: its form, the day it was formed, what it is registered for and where, its branches and warehouses | `EntityAttribute` |
| `derived` | a figure worked out of the books over a stretch of days | `DerivedFigure`, `DealingFigure`, `OwnershipFigure` |
| `sale` | one line of a sale | `SaleAttribute` |
| `record` | one record kept here, such as a product's file in one market or one shipment | `RecordAttribute` |
| `supplied` | whatever the caller hands over, as a simulation does | nothing beyond type and unit |

**The figures out of the books** cover turnover, sales to a country or a state with their number and
whether the customer is a business or a person, purchases, imports, purchases whose tax the buyer owes,
goods, services, services supplied online, one category of products, expenses, orders, subscriptions
and dealings with the owner's other companies. `DerivedFigures` first settles whose books they are,
whether they may be added and how far back they were read. One it cannot answer comes back unavailable
with a reason. A figure that is only a least or a most settles a comparison where both ends agree and
otherwise leaves it open (`KnownAmount`).

**A fact is about a place where it was recorded for one.** `RulePlace` reads what was recorded for the
rule's own place, else for the nearest place around it, else for none. What is known only of elsewhere
leaves the question open. Lists of countries are read whole.

**What is masked.** A value that is protected, a figure out of the books and what the company is
registered for never enter a stored trace, for nobody (`ProtectedEvidence`). Whoever may read it finds it
on its own page.

## 4. What a rule says

`RuleOutcome` has a closed list of kinds, and each kind a closed list of fields. A field that is not on
it is refused. `RuleGrammar` gives the forms of both clients the same list with its words.

| Kind | Says |
|---|---|
| `applicability` | nothing further: the answer is all of it |
| `registration_threshold` | a limit, over which stretch, which figure it is compared with, at which exchange rate of which day, and which rule counts the time to register |
| `rate`, `exemption`, `deductible_cost` | a share or a relief, of which tax, and what a percentage is a share of |
| `loss_relief`, `profit_division`, `double_tax_relief` | how a loss is carried, how a profit is divided between places, how a profit taxed twice is relieved |
| `due_date`, `renewal_cycle` | how a last day is counted, and what happens when it falls on a day off |
| `filing_requirement`, `record_keeping`, `event_duty` | what has to be handed in and how often, kept, or told when something happens |
| `penalty` | an amount or a share, for which breach |
| `product_requirement`, `cross_border_treatment` | what a market asks of a product, how a supply over a border is treated |
| `entity_form`, `meeting_quorum` | what a form of company asks for, how many owners have to be present |

- **What a percentage is a share of** is chosen from a list with words (`ShareOf`). A rate in other words
  is refused when it is written. A rule on file that has such words keeps them and is named on the page
  of its place.
- **`first_period_after_registration`** is read wherever a return is asked for (`FirstPeriod`): the first
  period is the one the registration began in, and the one it ended in is still filed for.
- **A band of a rate** has a figure at each end. `ProfitBands` reads them, as
  [TAX_CALCULATION_AND_RECONCILIATION.md](TAX_CALCULATION_AND_RECONCILIATION.md) describes.

## 5. From a draft to a rule in force

A **pack** is one subject in one place, because the law on each subject changes by itself and a reviewer
knows a subject. It has versions, a version carries rules, and a rule has versions too. A pack is
written on a screen, on the web and on the phone, or read in from a file (`PackFile`), which always
arrives as a draft.

| Step | What is asked |
|---|---|
| Write | Every field is checked before it is stored, and the digest is worked out here |
| Cite | The article of an accepted official text |
| Compare the text | Somebody has held the text on file beside the original (`TextComparisons`). A text from another source than the authority also names the official place, the day and the person |
| Cases | At least one invented case with the answer the text gives. Every case has to pass (`RuleCases`) |
| Review | Somebody with `legal.manage_jurisdictions` |
| Try out | `PackDryRuns` puts the whole version to its cases and says what differs from today. `PackImpact` says which duties of which companies it would change |
| Approve | A second person with `legal.approve_rules`, their own password, and exactly this wording |

`PathToForce` tells on the page of a rule what comes next and whose step it is. The database refuses the
same things by itself: see section 6 of [DATA_MODEL_AND_MIGRATION.md](DATA_MODEL_AND_MIGRATION.md).

- **What is in force is not edited.** `NextVersion` starts a new version with every rule of the last one,
  because a version that does not carry a rule has dropped it.
- **What is invented stays invented.** A pack marked `test_only` is another pack and can never become a
  real one. It needs no citation, and no page counts it as law.
- **A rule that was in force before a check existed** keeps standing and is listed as resting on a text
  nobody compared. Its next version needs everything above.

**A model may draft.** `PlaceResearch` has one read the official texts on file for a place and a subject
and write drafts. Each draft quotes the passage it stands on, and the database refuses a passage that is
not in the stored text. A draft of a model cannot be put in force: a person takes responsibility for it
first, and then it goes the way above.

## 6. Which version speaks on a day

`RulesInForce::governingOn()` is the one answer, and every engine asks it.

- There are two clocks: the day the law speaks about, and the day this platform is asked. Given a moment
  in the past, the answer is the one it would have given then.
- A version speaks until the day before the one that follows it, or until its pack no longer carries it.
  A withdrawn version still replaces what it took over from, and answers nothing itself.
- Two versions that claim one day with nothing to say which follows are returned as `ambiguous`. Nothing
  is concluded from them.
- An empty first day is not "always". It is unknown, and the rule speaks on no day.
- A company in an emirate answers to the emirate and to the country (`LawOfAPlace`).

A record keeps the version it was worked out with. A return of last year stays under the law of then.

## 7. What it gives rise to

- **Duties.** `ObligationEngine` puts every rule in force to every entity: at night, and when a fact, a
  registration, a place or a rule changes. Two rules that ask for the same filing stay two duties until
  a person says they are one (`RuleMergeReviews`).
- **Last days** come from `DeadlineResolver` alone. Where a weekend or a holiday would decide and is not
  on record, the day is given as not known. A year of holidays is on record where the place or one above it
  has a list and none of those lists is marked as not complete (`LegalHolidayYear::areWhole`). The end of a
  month is `last_day_of_month`, counted after the months and before the days.
- **How often an authority wants a return** is kept with the registration, and goes before what the rule
  says (`FilingCycles`).
- **Earlier periods** are placed once, by the law and the record of their own days, back as far as
  `LEGAL_LOOK_BACK_MONTHS` says and never before the company was formed. They say that nothing is
  recorded about them, and count neither as met nor as missed (`EarlierPeriods`).
- **Limits.** `LimitPassages` reads out of the documents on which day a limit was passed, by the law of
  each day. The last day to register counts from the oldest passing that no registration followed
  (`LimitPassage::unanswered`), for the duty, the page, the watch and the look back alike. An entity that is
  under the limit again keeps an open duty until a registration, a person or a rule that says
  `ends_when_below` ends it. `ThresholdCrossing` looks ahead.
- **What the books do not hold.** `WindowOfBooks` answers for the days of a window which of them the books on
  Odoo cannot speak for: days before the first document, a company nobody confirmed, records not read or not
  read to the end. A condition that turns on such a figure is left open and names each of them. What is known
  is at least that much, so a limit it passes is passed.
- **Supposing a change** works the same code out twice, once under each wording (`SupposedLaw`), and
  writes nothing.

## 8. The official texts

| Step | What happens |
|---|---|
| A place where law is published | Recorded with its authority and how far it is trusted. A source marked official or semi-official counts as the authority's own |
| Leave to read it | A decision of its own (`legal.manage_settings`, with the password), and the server has its own list of addresses. Without both nothing is fetched |
| Reading | `SourceFetcher` is the only way out: it reads, never writes, and checks what a name resolves to before it connects. It runs on a schedule or when somebody asks |
| A change | Is kept as it was found, beside the text before, article by article. A person decides what it means. Lines in a text that speak to an assistant are defused and shown |
| A version of the text | Has the day it was published, the day it begins, and who recorded, accepted and compared it. One accepted text for each day one begins. An accepted one is never edited |
| Looking for a source | A model whose provider searches the web can propose where a law is published. Only pages the provider returned are kept, none is opened, and none is trusted until somebody says so |

## 9. What it does not do

- It does not read what it cannot name. A condition no input answers is written as text beside the rule
  and shown, and moves nothing.
- Nobody here has tried it on a real authority's page or with a real provider's search. Every rule in the
  tests is invented.
- A rule that the platform cannot put into fields is not in force here, and the coverage of its place
  says so.

## 10. The tests

`backend/tests/Feature/Legal` holds one file for each part: `RuleInputsTest`, `RuleExpressionTest`,
`RuleEvaluatorTest`, `RuleOutcomeTest`, `CountryPackSchemaTest`, `PlaceRuleResearchTest`,
`SourceChangeTest`. `DerivedFigureCoverageTest`, `NoHardcodedCountryRuleTest`,
`WhoReadsTheLawInForceTest` and `RuleTraceReasonCoverageTest` in `backend/tests/Architecture` hold that
every figure has its words, that no program holds a rate or a limit of a country, and that nobody reads
the law past `RulesInForce`. How many there are and what they said last is said by the run and by no
document.
