# The area of connected systems (`center`)

What a person sees and does with the systems of a company, on web and phone. It keeps no table of its own: accounts, sources, streams, runs and stops are those of `wire`, `runs` and `life`, and the accounts of Odoo those that stand in the administration.

| Page | Web and phone |
|---|---|
| Overview | the area `integrations` of the center, its view `integrations.connected`: what is connected by company and area, each with its state, how fresh it is, how far back it reaches, what is missing and one next step |
| Catalogue, one provider | `/enterprise/integrations/catalogue`, `/enterprise/integrations/catalogue/{provider}`: what it tells, what it asks of the owner, how far it is proven, what a file brings instead |
| Connecting, step by step | `/enterprise/integrations/accounts/{account}/connect` |
| One account | `/enterprise/integrations/accounts/{account}`: what is read, readings, rows not taken in, right and limits, what was changed |
| A source of an account another company holds | `/enterprise/integrations/sources/{source}` |
| Servers of our own | `/enterprise/integrations/hosts` |
| Stop reading, how long it is kept, who holds which right | `/enterprise/settings/stops`, `/enterprise/settings/keeping`, `/enterprise/settings/holders` |

Files (`files`), written connectors (`builder`) and messages (`hub`) are pages of the same area and are led to from it. Two things stay with a browser: the page a provider sends a person back to after consent, and the file for support.

## How a state comes about

- `Enterprise\Connecting\ConnectedSystems` puts the accounts of providers, what was brought by file and the accounts of Odoo into one list of `ConnectedSystem`. Those of Odoo are told by `AccountHealth` through `ProvenanceLine`, and lead to where they stand. Nothing of Odoo is copied and nothing is written there.
- Nobody is called well without a reading that worked. An account that is on and has read nothing is *not known yet*; one whose mirror of the stock is late says which records are.
- A right that ends within seven days is said a week before, also of an account that has read nothing yet, with the step that renews it.
- Of an account another company holds a company sees its own source and how that does. The account, its name and its right are not named.

## The way of connecting

`Enterprise\Connecting\StepsOfConnecting` says in `steps` of `GET accounts/{account}/life` where an account stands: `described`, `server` (only where a person names it), `right`, `looked`, `whose`, `tried`, `chosen`, `on`. Each has a state (`done`, `now`, `waits`, `later`) and one sentence on what it proves or what is missing. It is worked out from what is on record, so the way can be left anywhere and gone on with by another person. A right is typed once, goes out in one request, and stands in no form, no address and no answer afterwards.

## Who may what

| | Permission |
|---|---|
| See states, readings and rows that were refused | `enterprise.view` |
| Connect, change, read, pause, stop, go on | `enterprise.connect`, and a password for whatever moves a right |
| Play a refused row again or leave it out | `enterprise.reprocess` |
| Say to which company a source belongs, take it back | `enterprise.assign_sources` |
| How long it is kept, forgetting a person | `enterprise.administer` |
| Let a server through | `enterprise.administer`, by a second person |

`may` of every answer names what is open to whoever asks, and the pages draw their buttons from it. `GET holders` tells who holds which right, to whoever administers the center.

## Held by

`WhatIsConnectedTest::a_company_sees_its_own_and_of_an_account_of_another_only_the_source_it_was_given`, the other tests of `tests/Feature/Enterprise/Center`, `connect.test.mjs` on the web and `enterprise_connect_test.dart` on the phone. The last two run over the same answers of the server, `resources/js/testing/enterpriseConnect.json`, which hold an account in every state.
