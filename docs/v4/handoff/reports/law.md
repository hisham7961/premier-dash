# law: where the law comes from, and what may put a rule in force

Five gaps are closed (S6.13, S1.6, S6.19, S6.20, S11.4). S6.11 is built on all three sides and recorded as `outside`: it works only with a model that searches the web, and only the owner can connect one. **No test was run, no guard was asked, and nobody has looked at a rendered screen.** Last commit `811eb09d`, with the integration branch joined at `f28e6fc6`. Checked on the merged tree: every migration on `pd_law`, `php -l` and `pint` on what I changed, every class named in `app/` exists, `vuecheck.mjs`, `dart analyze` of the legal screens and my tests, doubled words, routes, the rows and the gaps file. What the new services do was called once each with invented records that were rolled back, with an imitated model; not every address was asked over HTTP.

## What was built
- **A rule goes in force only on texts somebody compared with the original (S6.13).** The service says what is wrong and the database refuses the same by itself, for a rule and for a pack that holds one. A text from an authority's own source is verified by whoever compares it. One a user brought or one from a secondary source also names the official place, the day and the person. Nothing in force was switched off: it is listed as resting on a text nobody compared, in coverage and monitoring, and each text becomes work.
- **Reading and looking (S6.11, S1.6).** A source is read when somebody asks, through the one fetcher. A model whose provider searches the web looks for where a law is published and which authorities a place has. It is told a place, a subject and a language, only pages the provider returned are kept, and none is opened. The officer has texts on file read, and looks where there is none.
- **Fields no page had (S6.19, S6.20).** Day of publication, conditions, exceptions, translation, how sure a machine was; the authority of a source; the activities a change concerns; the tax year of a place; a place switched off with a reason, which then brings no new duty and says so.
- **What is worth researching for an activity (S11.4)**, never as a duty, with the places where an approved rule speaks on it.

## Decided where the brief left it open
- An authority's own source is one marked official or semi-official. Everything else needs the official place named.
- Where a model answers without having searched, its addresses are not kept and the page says that it did not search. The gateway drops the search silently for models that lack it (`drop_params: true`), so this happens.
- The tax year of a place is shown beside the company's own and moves no duty. A translation is refused where a source's terms allow no copy.

## Not built, and why
- On the phone, marking a version of rules: it belongs in `pack_screen.dart` and `rule_version_screen.dart`, which the brief leaves to `lawphone`. The server sends what it needs. The phone's page of a rule says at its head how far its texts were checked; with what and when stands on the page of each source.
- Not tried: a real provider's search, a real authority's page, a phone.

## Existing tests changed
Because of the owner's "Only real authoritative sources and qualified approval may activate real packs" the texts behind rules in force are now recorded as compared in `LegalRuleHarness`, `BuildsAnApprovedRule`, `LegalRuleRegistryTest`, `CountryPack{Api,Schema}Test`, `LegalRuleApiTest`, `DeadlineResolverTest`. No expectation was weakened. The new tables, jobs and `SourceFinder` stand on the lists of `EveryTableIsIsolatedTest`, `Legal{Boundary,MonitoringBoundary,ControllersAreThin}Test`, `OneAssistantTest`, `SharedServicesAreNotCopiedTest`, `JurisdictionRetentionTest`, `LegalEntityIsolationTest`.

## Written or changed and never run
Server, new: `ComparedTextsTest`, `PlaceSwitchedOffTest`, `SourcesLookedForTest`, `SourceReadOnRequestTest`; changed: the thirteen named above with two helpers. Web: `sourcePages.test.mjs`. Phone: `legal_{sources,industries,outsider}_test.dart`.

## Shared files touched
`routes/{api,console}.php`, `GenerateOpenApi.php`, `GenerateCoverageDoc.php`, `LegalServiceProvider.php`, `CapabilityRegister.php`, `Prerequisite.php`, `ObligationEngine.php`, `EntityTwin.php`, `Task.php`, `WorkHolder.php`, the assistant's `BudgetKeeper`, `AiChat`, `AiAnswer`, `AiStatus`, `AiAdminController`, `AiModel` and `AiPage.vue`, `i18n/{en,ar}.js`, `endpoints.js`, `strings.dart`, `formats.dart`, demo section `h1.php`, `docs/{LIMITS,UPGRADE,V4_THREAT_MODEL,LEGAL_CAPABILITIES}.md`.

## Defects met on the way
- The page of a second version of a rule, beside one in force that it does not replace, ended in an error everywhere but in production: the two were compared without the texts of the first. Mended in `RuleSheet.php`.
- A merge had lost the import of `RulePlace` in `LegalRuleRegistry.php`, so recording a version of a rule ended in an error. Mended here with the same line as `99f47818` on `wt/int`.
- The model form of AI Core emptied the recorded prices at every save. Mended.
- `_Source` and `_Change` on the phone are longer than the 520 lines allowed. `c2cfca2e`, by now in `wt/int`, has shortened both, so I left them.
