# What stands of V7, and how it is called

One page for whoever builds the next piece, in place of the pieces before it. The design is `../ARCHITECTURE_AND_REUSE.md`; a signature is one `python3 $S/tools/sig.py FILE` away, an address one look into `docs/openapi.json`.
What V1 to V6 have is in `docs/v6/handoff/STANDS.md` (the workforce, the shared parts of the pages) and in the sheets of `docs/v5/handoff/reuse/` (Odoo, figures, law, AI, phone): look there before you build something that could exist.
Whoever finishes a piece adds at most twelve lines here: what others call, and what surprised.

## Whose a source is
- An account at a provider is `ConnectAccount`, held by one company. What is found in it is `ConnectSource`: `legal_entity_id` is whose the facts are, `held_by` the company of the account. Only a person gives a source to a company. Given to another one, the row ends and a new one begins: once facts point at a row, its company never changes.
- `$source->asScope($provider)` is the `SourceScope` everything is taken in with. It throws where nobody gave the source, or it ended.
- Facts, records and children point at the pair (`connect_source_id`, `legal_entity_id`) with one foreign key over both.
- The words of their states are in `lang/{en,ar}/enterprise_connect.php`.

## Rights
- The 26 permissions `enterprise.*` stand, in no role, each in its half of `Workforce\Staff\RightsOfEmployees`. `PermissionCatalogueTest::ITS_PIECE_COMES` names the piece that asks for each first: ask for yours and take it out.
- A figure keeps the permission of what it rests on besides (`finance.view_profit`, `finance.view_bank_balances`, `sales.view_customers`).

## Contracts
- `Fabric\Datasets\Datasets` is the one definition of what a source can tell; `Fabric\Contracts\TakesFactsIn` the one way in; `Connect\Contracts\AsksAProvider` the one way out; `Connect\Contracts\ReadsASource` reads by manifest; `Enterprise\Views\View` with the sixteen kinds of `Enterprise\Views\Blocks` is what a page is made of.
- A contract nobody answers yet is not bound: ask with `app()->bound()` in a test only, never in the product. The lead joins the pieces that need each other.

## The way back
- What you put into `approvals`, `notifications`, `report_exports`, `tasks` or a talk begins with `enterprise.` (a key), `enterprise_` (a code) or `/enterprise` (a link). Then `premier:before-older-release` finds it by itself. Whoever puts the first such word into one of those tables takes it out of `WhatTheOlderReleaseIsNotShownTest::NOTHING_NEW_YET`.
- No migration of V7 changes a table of V6 so that V6 could not write into it: a new column is nullable or has a value of its own.

## Guards that a new thing meets
- A table: its page in `docs/v7/data/<piece>.md` (`| What | Tables |`), a model with `LegalEntityScoped`, `EnterpriseBoundaryTest`, `EveryTableIsIsolatedTest`, a word in both languages for every state, every column named outside the migrations.
- A module used for the first time: `EnterpriseBoundaryTest::MAY_USE` says whether it may be; the lead writes it into the two maps.
- A test of the release before that is renamed: `tools/release/tests_renamed.json`, with a reason.
