# Owner operations tasks — OPS1 to OPS8

The owner's operational batch, raised alongside V4 and interleaved with it. This file records
what each delivered, what it deliberately did not, and what cannot be verified from this
container — kept apart from the V4 tracker because these are the owner's own requests rather
than specification sections.

Every claim here names code or a test. Where something is unverified, it says so in those words.

---

## OPS1 — the integration vault and the error store · **done** · `d4719ee`

`platform_integrations` and the `platform_error_groups` / `platform_error_events` pair, with
the secret encrypted at rest and never read back: a screen shows the last four characters and
the day the key was set, which is what answers *which key is stored* without defeating the
encryption.

Three constraints carry the design rather than documenting it:
`platform_integrations_somebody_turned_this_on` refuses an enabled row that records neither who
enabled it nor when — it caught a test fixture of OPS5's that had left both out.

## OPS2 — every fault captured, scrubbed before storage · **done** · `2712dac`

`ErrorCapture` groups by shape rather than by message, so a thousand occurrences of one fault are
one row with a count. Identifiers, figures, hostnames and names are removed **before** the row is
written, not before it is displayed: a store that scrubs on read is a store that holds the
unscrubbed value.

## OPS3 — Sentry receives only what the owner allowed · **done** · `2712dac`, `ea76a87`

Six privacy switches, every one of them defaulting to **off**, and each that widens what leaves
the platform says what it would send in business terms — not "request body" but "customer names,
quantities and prices on a saved order". The owner is the person who has to make that decision,
and a field name is not enough to make it with.

`SentryForwarder::parse()` refuses a DSN pointing anywhere the host allowlist has not approved.
A self-hosted Sentry on an internal address is a legitimate wish and a decision for that
allowlist, not one the parser makes quietly.

The browser and handset reporters post to this platform's own endpoint, never to a provider
directly, so the scrubbing cannot be skipped by a client.

## OPS4 — the fault explorer on both clients · **done** · `cbe92da`

Two counts: how much is broken, and how much was declared fixed and has been seen since. The
second is the one somebody acts on, because a fault nobody is being told about is worse than one
on a list. Both are computed over the whole store rather than the page.

A fault that came back outranks the state it sits on, on both clients. Neither client recomputes
`is_regressed` or `is_widespread`: a second opinion about when a fault counts as returned is two
surfaces disagreeing.

The handset can triage and cannot configure. Triage changes a state and a note on this platform's
own row and contacts nothing outside; configuring a provider stays on the web for the reason the
Odoo screen is read-only there — a handset should not be the thing that first sends a credential
to a third party.

## OPS5 — Google and Apple sign-in · **partly done** · `b78a6c7`

**Built and tested (22 tests, negative checks 221–228):** ID-token verification against the
providers' published keys, with the signature checked rather than the payload read; `aud` pinned
to this installation's own client ID; `alg: none` and HMAC algorithms refused; the hosted-domain
restriction failing an absent claim rather than passing it; sign-in resolving only through
`federated_identities` with no email fallback and no account creation; the deactivation, lockout
and second-factor gates applying exactly as they do on the password path; linking behind
password reconfirmation and revocation deliberately not.

**NOT built:** the native provider flow that obtains an ID token. It needs a platform plugin the
Flutter app does not depend on, native signing configuration for both stores, and a device or
simulator to verify on — none of which exist in this container. So both sign-in screens offer no
provider button: a button that cannot produce a token is a worse answer than no button.

**What this means in practice:** the server is ready and the clients can list and revoke a link,
but nobody can sign in with Google or Apple until the plugin is added and configured against real
provider credentials. That is a deliberate stopping point, not an omission — and it is the
honest state of the feature.

## OPS6 — a language added in the dashboard reaches both clients · **done** · `054337a`

A language is data. The compiled Arabic and English tables stay in the binary so the app renders
a complete screen before it has reached the server, and no row the owner deletes can empty one;
anything the owner adds is served as a layer over them.

## OPS7 — the clients hear what the dashboard changes · **done** · `054337a`

## OPS8 — performance · **not started**

Two parts, and they are not equally doable here:

- **Measurable from this container:** query counts, N+1 detection, index coverage, payload sizes,
  bundle size, and the cost of the heaviest endpoints under a seeded database.
- **NOT measurable from this container:** anything compared against the original benchmark
  figures. Those were taken on different hardware, and a number from this machine placed beside
  them would be a comparison between two machines dressed up as a change over time. The owner's
  rule applies directly: *"Do not fabricate deployment verification or performance results."*

So OPS8 will deliver the first list with its method stated, and will report the second as
requiring a run on the benchmark hardware rather than producing a figure.

---

## Still owed to the owner, and not producible here

1. **Deployment verification of the updated image.** Needs the owner's authorization; this
   container does not deploy.
2. **The performance comparison against the original benchmark.** Needs that hardware.
3. **The native provider sign-in flow.** Needs the plugin, store configuration and a device.

## Decisions that were owed by the owner

All three were taken on 22 December 2026 and stand in [OWNER_DECISIONS.md](OWNER_DECISIONS.md). These are
the questions as they stood.

1. The cross-Odoo consolidation methodology and its authorization policy. Until it is given, no
   consolidation across independent connections happens — the figures stay separate, which is
   the safe default and not an answer.
2. Account recovery when a colleague loses both their phone and their recovery codes. No
   insecure administrative bypass of MFA will be built for this; the shape of the answer is an
   owner-authorized, audited re-enrolment, and it needs the owner's decision on who may perform
   it.
3. Who may read tax settings. The page asks for `admin.view` plus `admin.manage_settings`; the
   read API asks for `finance.view` plus `finance.view_tax`. One of the two is wrong and the
   owner's answer decides which.
