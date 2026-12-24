# The API contract handshake

A shipped phone build and this backend must not disagree in silence.

The web dashboard ships inside the Laravel application, so it cannot drift: whatever is
deployed is what the browser downloads. A phone can. The owner can be carrying a build from
three months ago while the server has moved on, and when a response shape changes that old
build does not crash. It reads a field that is no longer there, renders a dash, and the owner
sees a dashboard that looks fine and is wrong. A wrong figure presented calmly is the worst
failure this system has, so a mismatch is made loud instead.

## The number

One integer, `premier.api.contract`, with `premier.api.oldest_supported_client` naming the
furthest-back build the server still answers. Both live in `backend/config/premier.php`. The
app compiles its own copy into `Env.contract` in `mobile/lib/core/env.dart`.

Bump it **only** for a change an existing client cannot survive:

| Change | Bump? |
|---|---|
| A field removed or renamed | yes |
| A field's type changed (string → object, number → string) | yes |
| The envelope reshaped, or a metric's `state` values changed | yes |
| A field added | no — a client that does not know a field ignores it |
| A new endpoint | no |
| A permission or a translation added | no |

`ApiContractTest::the_shipped_app_agrees_with_the_shipped_server` reads `env.dart` and fails
if the two numbers have drifted apart, so the pair is bumped together or not at all.

## Both sides check

**The server** reads `X-Premier-Contract` on the request. Below `oldest_supported_client` it
answers **426 `client_outdated`**; above `contract` it answers **409 `server_outdated`**. Either
way the body carries `contract.server`, `contract.oldest_supported_client` and `contract.client`,
and carries no `data` — a refusal must not hand over the figures it refused to serve. The check
runs before authentication, so an old build whose token also expired is told to update rather
than to sign in again, which on that build would land in the same place.

**The app** reads `X-Premier-Contract` on the *response*. Every answer states the contract it
was built to, and `ApiClient._contractMismatch` compares it with `Env.contract`, raising the
same `client_outdated` / `server_outdated` condition the server would have. This is not
belt-and-braces: the server can only check a header it can *read*, and the section below is
about everything that happens to one on the way.

Both paths end in the same place — `onContractMismatch` sets `AuthStage.contractMismatch`, and
`UpdateScreen` shows both numbers and a retry. Nothing signs the owner out: the token is fine
and the account is fine, so it is left in the Keychain and an updated build opens straight into
the session that was already signed in.

## How the header gets spelled

Anything between a phone and this middleware is free to rewrite the header. A proxy folds a
repeated header into one comma-separated value (`1, 1`); PHP folds it the same way before any
application code runs. A balancer pads it. An SDK pads it differently. Each of those produced a
value that did not parse as an integer, and an unparseable value was read as *no header sent* —
which meant the compatibility check did not run and an outdated build was served in full.

Measured against a server on contract 4 with 3 as the oldest supported build, **5 of 28
spellings were refused**. After the parser was rewritten to read every value, split folded
comma lists, and require `/^\d{1,9}$/` per piece: **10 are refused with 426 and one more with
409**. `ContractHeaderSpellingTest` pins the whole matrix.

Two groups:

- **Read and checked** — anything the network can plausibly produce from an honest client:
  plain, space- or tab-padded, leading zeros, folded duplicates (`1, 1`, `1,1`, `2, 2, 2`),
  stray leading or trailing commas, and padding and commas together.
- **Read as absent, and logged** — anything no honest client emits: two *different* folded
  values, zero, negatives, decimals, `+1`, `v1`, quotes, `; q=1` parameters, Arabic-indic or
  full-width digits, hexadecimal, bare words, injection attempts, and numbers past nine digits.

The second group is served rather than refused, deliberately. A request with **no** header is
not checked at all — the web dashboard, `curl` and anything reading `docs/openapi.json` send
none — so refusing a mangled header would lock the owner out of their own dashboard over a
proxy's behaviour while an empty-handed caller sailed past. The compatibility check exists to
catch drift, not to be a second authorisation layer. What it must not do is pass unnoticed, so
every unreadable header is logged as `api.contract_header_unreadable` with the reason, up to
four of the offending values (a version number, not a secret) and the path. A check that
silently did not run is the one thing worse than a check that refused.

An empty or whitespace-only header carries no claim to misread, so it is treated as absent and
**not** logged — logging it would bury the spellings that matter.

A nine-digit number is still a number, so it is answered with 409, not waved through.

## Releasing a contract bump

1. Bump `premier.api.contract` and `Env.contract` in the same commit.
2. Leave `oldest_supported_client` alone unless you are deliberately cutting off old builds;
   raising it is what forces an App Store update on the owner's phone.
3. Ship the app build before raising `oldest_supported_client` past the build in the field.

# Which pages a reader has

`GET /auth/me` names every page that is open to its reader in `user.pages`, by an id that is the name of
the web's route. A page that is not theirs is not named, and no client keeps a list of permissions for it.
The table is `app/Domain/Navigation/PageRegistry.php`; `PageRegistryTest` holds each row to what the
addresses of that page ask for.

```json
"pages": {
  "orders": { "state": "open" },
  "sales": { "state": "partial", "parts": [ { "part": "analysis", "name": { "en": "…", "ar": "…" },
             "needs": [ { "permission": "dashboard.view", "name": { "en": "…", "ar": "…" } } ] } ] },
  "legal.taxPosition": { "state": "open", "companies": [3] },
  "legal.risks": { "state": "off" }
},
"authority": "9f2c…"
```

| | |
|---|---|
| `state` | `open`; `partial`, where a section stays closed; `off`, where the owner has turned the part off |
| `companies` | Held for these companies only. Absent where it is held for all of theirs |
| `entities` | For an adviser from outside: the legal entities whose engagement opens it |
| `resting` | Turned off, and still read |
| `parts` | Each section that stays closed, by its name, and what it needs. `companies` in it are those it is open for |

An engagement names its own in `open_pages`, by area, and in `closed_pages` those of its areas that were not
given or that ended with it. `permissions`, `legal_parts_off` and
`legal_parts_resting` are answered as before, for the phone app of the release before.

**`X-Authority`** stands on every signed-in answer, refusals included, and is `user.authority`. It changes when
what somebody may see changes: a role, a permission, a company, an engagement that runs out. It is a
mark and not a secret, and nothing is granted by it. A client that reads another value than its own drops the
answer, asks `/auth/me` again, draws its menus anew and asks for what it was reading once more. What was
written is not sent twice.

**`GET /auth/pages/{page}`** is asked where a link led to a page that is closed. It answers what is missing
in plain words, whether one of them is enough, and the names of up to three owners who can give it. A name
that is no page is a 404, and an adviser from outside is refused.

None of this is the lock. Each address asks for its permission as it always did, and `PageRegistryTest`
holds that nothing which decides whether an act is allowed asks the table.
