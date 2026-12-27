# Code, servers, models, apps and watching (`cloud`)

Read on 2026-12-27 from official pages only; their addresses stand in `api.documents` of each manifest. Nothing was called: every connector stands on invented answers (`fixture`). What a provider does not tell stands in `gaps` of its manifest and on the page of the connector.

| Provider | State | Reads | Key | What only the owner can do |
|---|---|---|---|---|
| GitHub | built | `work_items` (issues, changes, milestones, runs, releases), `resources` | fine-grained token, read-only, chosen repositories | make the token; the organization may have to approve it |
| GitLab.com | built | the same | token of a group, Reporter, `read_api` | make the token; tokens of a group need a paid plan, a personal one does without |
| AWS | built | `cost_lines`, `resources` | a user that may only read costs and lists | make the user; release a budget, each question for costs is charged |
| Cloudflare | built | `cost_lines`, `resources` | token with four rights to read | make the token |
| Hetzner | built | `resources` with their price | token, Read | make the token; the bill comes by file, the interface tells none |
| DigitalOcean | built | `cost_lines`, `resources` | token with reading scopes | make the token |
| Google Cloud | built | `cost_lines` from the billing export, `resources` | service account that only reads | switch on the export to BigQuery, make the account; release a budget |
| Azure | built | `cost_lines`, `resources` | application with Reader and Cost Management Reader | register the application |
| OpenAI | built | `cost_lines`, `usage_days` | administrator key limited to usage; how far it reaches is not told (`wide`) | an owner of the organization makes it |
| Anthropic | in part | `cost_lines`, `usage_days` | Claude Enterprise: key with `read:analytics` alone | make the key. Claude Console offers only an administrator key that can also manage: not taken, by file |
| LiteLLM | built, own server | `cost_lines`, `usage_days` | key of a role that only looks | make the key; a second person approves the name of the server |
| Google Play | in part | `usage_days` (installs, crashes) | service account, storage read-only | invite the account; sales by file |
| App Store Connect | built | `usage_days` (downloads, purchases, refunds, proceeds) | key with the role Sales | make the key |
| Stripe subscriptions | built | `subscriptions`, `plans`, `bills` | restricted key, Read | make the key |
| Sentry | built | `service_checks` (errors), `usage_days`, `incidents`, `resources` | token of an internal integration, Read | make the integration |
| Grafana | built, own server | `incidents` | service account, Viewer or `annotations:read` alone | make the account; a second person approves the name of the server |
| Telemetry of one's own | built, own server | `service_checks` from Prometheus | a user of its own in the web configuration | add the user; a second person approves the name of the server |
| Uptime Kuma | through the above | `service_checks` | - | let a Prometheus ask it for `/metrics` |

## Rules all of them keep
- A cost is an estimate until its month is closed: the last days are asked again, and `bills` is what was charged. What LiteLLM tells is the same money as the bill of the provider behind it, and is never added to it.
- Discounts, credits, taxes and refunds are lines of their own, in the currency of the account.
- Of code only counts, states and days: no title of an issue, no words of a commit, nobody's name, no figure about a person.
- Apps: the day and the currency are those of the store and come late. Reviews and names of buyers are not taken in. Apple tells no commission.
- **Time nobody watched is neither up nor down.** `up_seconds + down_seconds = watched_seconds`, and the rest of the day is unknown. A day is asked for minute by minute; minutes an Uptime Kuma calls pending or maintenance are not watched.
- Of the address of a thing that is watched no name, password or question is kept.
- An incident of Grafana lasts from the first thing that alerts until none does any more. A step to no data is none.
- A provider that charges for being asked, or may, says so in `costs`: without a budget it is off.

## Words added to the contract
In `MANIFEST.md`: `parts` for lists read by their time, each with a time of its own · `answer` `xml` · `under` (two kinds of things that share their numbers) · `['source_key']` (the number of the source that was asked) · `one_row` `'list'` (the shape sees the whole list at once) · `days.at_once` `'month'` · `{lately}` in the probe · `costs` at a dataset · the header `X-Amz-Target`, held to words for reading. A `Link` with `results="false"` leads nowhere; a next address is asked at our own path.

## Tests
- `EveryConnectorKeepsTheContractTest::it_is_a_manifest_and_what_must_come_out_comes_out`, `EveryConnectorKeepsTheContractTest::what_is_no_answer_is_never_data`, for each of them
- `WhatSystemsSayTest::nothing_a_person_wrote_or_is_called_comes_in_from_a_repository`
- `WhatSystemsSayTest::aws_is_asked_for_costs_only_with_a_budget_and_for_what_runs_without_one`
- `WhatSystemsSayTest::an_address_that_stands_for_everything_is_asked_for_nothing_but_reading`
- `WhatSystemsSayTest::a_minute_nobody_watched_is_neither_up_nor_down_and_an_address_keeps_no_password`
