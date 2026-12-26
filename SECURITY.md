# Security

Premier Dashboard holds one thing worth stealing: a read-only mirror of two companies'
financial records, and the credentials that keep it refreshed. This document says what is
defended, how, and what the owner has to do that the code cannot do for them.

---

## 1. What this system is, in security terms

- A **single-tenant private application**. There is no public registration, no sign-up form
  and no self-service password reset. Accounts exist because the owner created them.
- A **reader of Odoo**, never a writer. Odoo stays the authoritative record.
- An **aggregator of sensitive data**. Individually a sales order is unremarkable; a dashboard
  that puts cash position, margin, receivables ageing and supplier payables on one screen is
  a complete picture of a business. It should be treated as such.

---

## 2. The read-only guarantee

Three enforced layers in the request path, each independent: any one of them failing still
leaves two. A fourth check — asking Odoo whether the integration user may write — is not a layer.
It is asked after an account was tested and by `php artisan odoo:verify-readonly`, never before a
request, so it cannot stop a write, only confirm that the server agrees with the three that can.

| Layer | Where | What it stops |
|---|---|---|
| 1. Method allowlist | `app/Domain/Odoo/MethodAllowlist.php` | A call to anything but the 15 verified read methods. No pattern matching, no `starts_with('get_')`, no configuration override. |
| 2. Model allowlist | `app/Domain/Odoo/ModelRegistry.php` | A read of a model this platform has no business reading. |
| 3. Request-body scan | `MethodAllowlist::assertBodyIsClean()` | A mutating method smuggled into a context or a nested call, at any depth. Only keys that *name* a method are inspected; `['state', '=', 'cancel']` stays an ordinary filter, because keys carry intent and values are data. |
| 4. Odoo-side rights | The integration user's own access rights, in Odoo | Everything, if the first three were bypassed. **Verified by asking Odoo itself, not assumed.** |

Layer 4 is the one the code cannot create for the owner. See §4.

> An API key is **not** inherently read-only. An Odoo API key carries exactly the rights of
> the user it belongs to. A key generated on an administrator account can write anything that
> administrator can write. The integration user's rights are the real boundary.

### What is explicitly refused

`create`, `write`, `unlink`, `copy`, every `action_*` and `button_*`, payment registration,
reconciliation, `message_post`, `web_save`, `onchange`, `default_get`, `load`, `import_data`,
`execute_kw` and `exec_workflow`. The full list is `MethodAllowlist::KNOWN_MUTATING`, kept
explicit so that an attempt produces a precise error rather than a vague refusal.

### No RPC proxy

There is no endpoint, anywhere in the API, that takes a model and a method from the client and
passes them to Odoo. The frontend asks for *dashboards*; the backend decides what that means
in Odoo terms. Adding such a proxy would defeat all four layers at once.

---

## 3. Secrets

| Secret | Where it lives | Who can read it |
|---|---|---|
| Odoo API key | `odoo_connections.api_key_encrypted`, encrypted with the app key | The backend process only. Never returned by any endpoint, in any shape. |
| `APP_KEY` | `.env` on the server, outside the document root, and one copy with the owner | The server's operating system |
| Keys of other services | `platform_integrations.secret_encrypted`, encrypted with the app key | The backend process only |
| Personal details in compliance records, notices and product reports | Encrypted with the app key | A reader who holds the permission for names |
| Every stored file: papers that arrived, files attached to a question, and the reports, returns, packages and exports made here | On the private disk, encrypted with the app key | Whoever may open the record it belongs to, through the download and nowhere else |
| Database password | `.env` | Same |
| User passwords | `users.password`, bcrypt | Nobody; they are hashes |
| 2FA secrets | Encrypted at rest | The backend process only |
| Session tokens | Sanctum, hashed in `personal_access_tokens` | Nobody; the plaintext exists once, in the sign-in response |

### Redaction

`backend/app/Domain/Support/Redactor.php` takes credentials out of anything logged: messages of
faults, request traces, sync error records, audit entries. A log file is a file someone will
eventually email to someone else.

A fault of the database says which rule was broken, and nothing of the row it was about. PostgreSQL
quotes the row it refuses and the framework writes a query out with what it was asked with, so an
owner's name or a share could stand in the log. The connection leaves both out where the fault
begins (`backend/app/Domain/Support/Faults/`), and every log, the table of failed jobs and the list
of faults clean what they are given once more. `FaultsQuoteNoRowTest` holds it.

### Custody and replacement of the key

Everything the platform encrypts, it encrypts with `APP_KEY`. The key is a line in a file on the
server, with one copy kept by the owner and never beside the backups. It can be replaced without
anything becoming unreadable: the old key is listed beside the new one, `premier:reencrypt` brings
everything under the new one, and then the old one comes off the list.
[docs/RUNBOOK.md](docs/RUNBOOK.md) §8 has the steps, and says what is not encrypted by the platform
and needs an encrypted disk. Keeping the key in a hardware module or a managed key service is not
built: it is a decision about the deployment, and the owner's to make.

### What must never happen

- A key in Git, in a fixture, in a seeder, in a comment, in an issue or in a screenshot.
- A key in an API response, including an admin one. The admin screens show *whether* a key is
  installed, its fingerprint and its expiry — never the key.
- A key in the Vue app, the Flutter app, browser storage or a mobile keychain. Every Odoo call
  originates on the server.
- A production credential as a default value in `config/`, `.env.example` or a migration.

---

## 4. The Odoo integration user — the owner's job

The code cannot create this user. Until it exists, layer 4 does not.

1. In Odoo, create a dedicated user, e.g. `premier-dashboard-integration@…`.
   **Do not use the owner's administrator account.** An administrator's key can write.
2. Give it **read access only**, to the models this platform reads, for the companies it
   should see. In Odoo terms: the relevant read groups, and nothing with create, write or
   unlink rights.
3. Turn off its ability to log in to the Odoo web interface if the Odoo edition allows it.
4. Generate an API key **on that user**, not on the owner's account.
5. Install the key through the admin panel (Admin → Odoo connection). It is encrypted on the
   way in and never leaves the server.
6. Run the connection test. It asks Odoo for every model whether this user may read it and whether it
   may write it, and reports both. **A model reported writable is a misconfiguration**:
   fix the rights in Odoo before going further.

### Key rotation

From version 18 on an ordinary user's key in Odoo ends after at most 90 days, unless an administrator of
Odoo allows more. The platform warns at 30, 14, 7 and 1 days. A key of an older Odoo has no end, so there
nothing reminds anybody: change it on a day of your own. Rotation is manual and deliberately so:
automating it would require granting the integration user the right to manage keys, which is a larger
permission than reading data.

---

## 5. Authentication and authorisation

- **Passwords** — bcrypt. Whoever gives somebody a password can have it changed at the first sign-in,
  and then every endpoint but the change itself is refused until that is done. For as long as somebody
  signs in with a password another person gave them, the list of accounts says from whom. Only an owner
  sets the password of an adviser's account, or of one that reaches more than whoever would set it, and
  only an owner brings such an account back once it was closed.
- **2FA** — TOTP via `pragmarx/google2fa`, with single-use recovery codes. Everybody switches it on
  with their password and a first code. Switching it off, or asking for new recovery codes, takes the
  password and a code from the authenticator or a recovery code. All of it is on the web and on the
  phone. A code is good once, at whichever door it is given. A wrong one counts as a wrong password
  does, and an account that is locked is not told whether a code was right.
- **Tokens** — Sanctum. Revocable individually or all at once. The mobile app and the web
  dashboard hold separate tokens.
- **Rate limiting** — on sign-in, on the two-factor challenge and on stopping a recovery, by both IP
  and account.
- **Sessions and devices** — each person sees the devices they are signed in on and ends any of them, or all.
  Whoever looks after the accounts ends them with a new password or by closing the account. A phone that is
  signed out is told nothing more.
- **Recovery of an account** — for somebody who lost their phone and their recovery codes. The owner
  opens it, or somebody given `admin.recover_accounts`, which no role carries as shipped. Each time
  it takes their password and a code from their authenticator, how they made sure who is asking, and
  why. Every session, token and sign-in of the account ends at once, and nobody signs in to it until
  the recovery is over. Until then nobody changes its name, what it signs in with, its password or its
  role, and nobody gives it anything more to open. The link is said once, kept only as a digest, works
  after a waiting time, for an hour and once, and leads to the password, a new authenticator and new
  recovery codes, and to nothing else. Where the person is to choose a new password, the link takes six digits as well, which whoever
  made it says to them by voice. It signs nobody in, and it ends with the right of whoever made it,
  because they have read it. Nobody recovers their own account. A second person has to agree within 24
  hours where the account is an owner's, administers, may give the answer of a second person anywhere,
  consolidates, or reaches more than whoever opens the recovery. The same goes where the person
  stopped a recovery in the last thirty days, and, unless an owner opens it, where somebody else gave
  them their password or changed what they sign in with in the last fourteen. All of that is asked
  again whenever a link is made or used. The person is told at every step and can stop it from the
  sign-in page. They are signed out by then, so where neither a push nor a mail reached them, the page
  of the recovery asks whoever reads it to call them. There is no password that opens every account,
  no exception from the second factor and no way to sign in as somebody else, and
  `NoWayRoundTheSecondFactorTest` reads the code for one. [docs/RUNBOOK.md](docs/RUNBOOK.md) §9 says
  what is left when it is the owner's own account.
- **Permissions** — a role is a named set of permission keys; a permission is checked in the
  controller and again, where relevant, in the query. Sensitive fields (cost, margin) are
  separate permissions, so a salesperson can see revenue without seeing what it cost. Nobody gives a
  permission they do not hold. Those that decide in the name of the business are given by an owner and
  by nobody else, by name, with a role or with a new account: approving actions, rules, returns, tax
  settings, closes and consolidations, reviewing a close or a calculation, and recovering accounts.
  Administration, Permissions shows who holds each of them.
- **Two people** — where an act takes a second person, an account that whoever asked made for them, or
  whose password they were the last to set, gives no second yes. Of an owner only the password counts,
  until its holder has chosen another.
- **Advisers from outside** — an account of theirs opens nothing by itself. An engagement opens the
  parts it names, for one business and until its last day, and every request asks again whether it
  stands. A question put to an adviser ends with the engagement it was put under: the next one takes
  over what it opens, and the rest is taken back with the reason on it. §9 says what they are told.
- **What an adviser signs** — the link that opens an adviser's account goes through the hands of
  whoever made it. So a signature takes, beside a licence that holds that day and in that place, a
  colleague who says that the account is in the adviser's own hands, and how they know. That is
  somebody who may manage advisers, and neither whoever let the adviser in nor whoever asks for the
  signature. It ends by itself when somebody else sets a password, makes a new link or changes the name
  or what the account signs in with, and whoever manages advisers can take it back. A signature given
  before anybody was asked to say so stays as it is, and is marked.
- **Company scope** — `CompanyContext` is the intersection of what was requested and what the
  account may see. `CompanyScope`, a global Eloquent scope, applies it to every model that
  carries a company. It **fails closed**: an account with no companies sees nothing, not
  everything.

### What a data room gives

Somebody without an account comes to a data room by a link that names whom it is for and ends on its
day. Each paper in it was agreed to for that room. A copy is written anew each time one is asked for,
and every page of it says who it was given to, what for and when.

Whoever makes a link is told the word that opens it. So a link is made by somebody who could take each
paper of the room away themselves, and a room is let out by somebody who could open each.

- **A PDF** holds its pages and what they are drawn with. It holds no page that was taken out of the
  paper, no bookmarks, no small pictures of the pages, no tags for a screen reader, no attached file,
  no script, no hidden note, no earlier state of the document and nothing about who made it. What lies
  under a shape that was drawn over it, or outside the part of a page that is shown, belongs to the
  drawing and goes along. To take words out of a paper, make a redacted copy of it.
- **A photograph**, by itself or inside a PDF, holds the picture and nothing a telephone or a program
  wrote beside it, such as where it was taken.
- **What cannot be written anew like this** is not put in a room and not given from one that is open:
  a PDF with a layer switched off, one with a drawing that cannot be read, and a picture of more dots
  than [docs/LIMITS.md](docs/LIMITS.md) names. The log of the room says why.

### Privileged papers and redacted copies

A paper marked privileged is not there for whoever may not know of it, and no data room gives it. Every
version of it and every redacted copy of it is marked with it, and one made later begins with the mark.
Taking the mark off the paper leaves it on the copies: each is lifted by itself, with a reason.

A redacted copy is made of the words that were read out of a paper and of nothing else, so nothing lies
under a black bar. A passage is taken out wherever its letters and digits stand, however the paper
writes them: in capitals, with letters drawn together or in other forms, across the end of a line, with
a mark between them that nobody sees, or joined and stretched as Arabic is. A few letters are not put
together across a space, because they would stand everywhere. The finished copy is read back by its
letters and digits alone, and one in which a passage is still found is not kept.

---

## 6. Transport and the application surface

- HTTPS only. HSTS, `X-Content-Type-Options`, `X-Frame-Options`, a restrictive CSP and
  `Referrer-Policy` are set by middleware.
- With `APP_ENV=production` the session cookie is always `Secure` and every address the
  platform writes is `https`, whatever the environment file says or leaves out. Every place that
  opens a connection to another machine is listed, with what holds it to https, in
  `EncryptedInTransitTest`.
- CORS is restricted to the dashboard's own origin. The mobile app is not a browser and sends
  no `Origin`.
- CSRF applies to the session-authenticated web surface; the token-authenticated API does not
  use cookies.
- Input is validated by request class, not by hand, at every endpoint.
- Queries go through Eloquent's bindings. There is no raw user input in SQL.
- Output is escaped by Vue and by Blade; there is no `v-html` in the dashboard.
- **SSRF** — the Odoo client refuses any host but the configured one, refuses a URL with
  embedded credentials, and refuses a redirect to a different host. It also refuses an address in
  a private, loopback, link-local, metadata or reserved range, re-resolved at request time so a
  host repointed inside the network after it was approved is refused too, and it judges the
  address **in whatever encoding it arrives** — the IPv4-mapped form `::ffff:169.254.169.254`,
  the fully expanded form and the NAT64 form all reduce to the IPv4 address they reach. That
  last part was added in the pre-V4 review: the mapped forms used to be handed to PHP's
  `FILTER_FLAG_NO_PRIV_RANGE` flags, which do not treat `::ffff:0:0/96` as private, so the
  metadata address was refused when written plainly and accepted when written as a mapped one.
  Tested over every range in every encoding in
  `backend/tests/Unit/Odoo/HostGuardIpRangeTest.php`.
- **One list for everything that goes out** — `App\Domain\Support\PublicAddress` says which addresses are not
  public. The Odoo client, the reader of official sources, research, monitoring, push and sign-in ask it. A name is
  looked up once for each hop, the connection goes to the addresses that were judged, and an answer is cut off at its
  ceiling while it arrives. No proxy stands between unless the operator names one (`OUTGOING_PROXY`); `HTTPS_PROXY`
  is not followed.
- **Public pages** are read for the compliance center and the strategic center by one reader without an account, a
  cookie or a way to send anything but a request for a page. What it brings back is material and never an order, whatever
  the page says. The browser for pages that a script writes is optional and lives in containers of its own, without a key
  and without a way to the application or to an Odoo in a private network:
  [docs/v5/RESEARCH_BROWSER_AND_SOURCE_POLICY.md](docs/v5/RESEARCH_BROWSER_AND_SOURCE_POLICY.md).
- **An Odoo inside a private network** is refused as shipped. A server can allow it in its own file, and then one
  address is opened for one account after four acts of people: [docs/PRIVATE_ODOO.md](docs/PRIVATE_ODOO.md).
- **Files that arrive.** A file is checked against its bytes, whatever its name says. Archives and files
  that carry macros are refused, and nothing in a file is ever run or followed. As delivered, no file is
  scanned for malware, and every page that shows one says so. Once ClamAV is connected, a file it has not
  looked at opens for nobody, its words and copies of it included, and the assistant is given none of it. One it finds something in is never opened again, and somebody with
  `admin.decide_files` decides whether it is kept shut or destroyed. A scanner that does not answer never
  counts as clean. docs/RUNBOOK.md §10 says what it takes and how to switch it on.
- **What a workbook claims to hold.** An `.xlsx` or an `.ods` says of itself how wide its rows are and how
  often a cell is repeated, and a small file can claim more than any sheet has. `App\Domain\Support\WorkbookClaims`
  asks for these numbers before the library that reads workbooks makes room for them, and refuses what no
  workbook can hold. The library keeps to such limits itself from OpenSpout 5.16.1 on (GHSA-84qc-g7hh-cwgg),
  which needs PHP 8.4. Until the installation moves there, `backend/composer.json` names that one advisory as
  known, with this as the reason, and `composer audit` stops at every other. With the move to PHP 8.4 the
  exception goes and the library is raised.
- **Photographs and scans** are read on the server by two programs, started without a shell, in an empty
  folder of their own that is removed afterwards, with no key and no setting of the platform and with a
  limit on time and memory. What they read is told apart from text that was in the file, and no value is
  taken from it until somebody has compared it with the paper. docs/RUNBOOK.md §11.

---

## 7. Audit

Every sign-in, sign-out, permission change, role change, user change, key installation, key
removal, provider switch, export and sync run is recorded with the actor, the subject, the IP
and the change. The log is **append-only**: there is no endpoint that edits or deletes an
entry, because a trail someone can tidy up is not a trail. The database refuses it as well.

Somebody who holds the database can still get past that, so a change is also **found**. Every entry
carries a mark made with a key, and every five minutes the new ones are sealed in a batch that
answers for the one before it. Every night the whole log is read again. An entry that was changed,
removed or put there by hand is counted on the audit page, written to the security log and reported
to the owner. `AUDIT_SEAL_KEY` is that key. Keep a copy of it, and keep it away from the database's
backups. [docs/RUNBOOK.md](docs/RUNBOOK.md) §7 says what to do when something was found.

---

## 8. Demo mode

Demo mode exists so the platform can be built and reviewed without live credentials. It is
not a fallback.

- Demo data is served only when demo mode is explicitly on.
- Every response carries `freshness.demo = true`, and both clients raise a banner that cannot
  be dismissed.
- Demo records and production records are never mixed in one database.
- **A failing production sync never falls back to demo data.** It reports that the sync is
  failing and shows the last good copy, clearly labelled as old.

---

## 9. Alerts and push

An alert is a read of data the recipient is already entitled to see, delivered without them
asking. That makes the delivery path an authorisation surface, so:

- **Every alert type names a permission.** The dispatcher resolves recipients by that
  permission, then by company access (`canAccessCompany`), then by `is_active`. A user who
  cannot open a company's revenue on the dashboard is never told about that company's large
  order. Deactivating a user stops their alerts in the same pass.
- **A rule can only narrow.** Per-user rules raise thresholds, mute types and set quiet hours.
  There is no rule, and no setting, that widens who may receive a type.
- **Somebody from outside is told by a list.** An adviser hears of a question put to them, of work given
  to them, of their own account, and of days in the parts their engagement opens. Every other kind
  stays inside, and so does a new one until somebody puts it on the list
  (`app/Domain/Access/Engagement.php`). Whether a matter is taken on is for the business to say.
- **A push message carries no figures.** `PushMessage` holds a per-type headline, the
  notification's own id and the company id — never an amount, a customer, a product or a
  balance, and never the notification's own title or body, which are written for a screen that
  has already authenticated its reader. The app fetches those over an authenticated request
  when the notification is opened, so a notification sitting on a lock screen or in a push
  provider's logs discloses nothing beyond "something of this kind happened".
- **The Firebase service-account key is a secret like any other.** It is read from the path in
  `FCM_SERVICE_ACCOUNT_PATH`, which must point outside version control
  (`storage/app/private/` is git-ignored and is the suggested home), is never copied into
  `config:cache`, a log line, an API response or a fixture, and only the short-lived OAuth
  access token derived from it is cached. The default push driver is `null`: a deployment
  that has not been given a key sends nothing rather than failing open to some other channel.
- **A dead token is revoked, not retried.** `UNREGISTERED`, `INVALID_ARGUMENT` and
  `SENDER_ID_MISMATCH` cause the device row to be revoked immediately, so a reassigned or
  reinstalled device stops receiving another person's alerts.
- **Delivery is recorded as it happened.** `push_result` says `no_transport`, `no_devices`,
  `sent:N`, `dead_tokens` or `failed`. Nothing in the system reports a push as sent that was
  not handed to a transport, and the FCM transport has never executed a real send — see
  `docs/NOTIFICATIONS.md`.
- **A withheld filter is stated, not hidden.** If a user's minimum-amount rule cannot be
  applied because no exchange rate exists for that currency and day, the alert is still
  raised and carries `threshold_applied: false` with the reason, shown on both clients. The
  alternative — dropping it silently — would mean a filter the owner set quietly deciding
  they should not hear about a payment.

---

## 10. Reporting a problem

This is a private system with one owner. There is no bug bounty and no external disclosure
process. If you have been given access and you find something, tell the owner directly.

---

## 11. Hardening checklist for the server

- [ ] `APP_DEBUG=false`, `APP_ENV=production`
- [ ] `SESSION_SECURE_COOKIE=true` — the development template ships `false`. A server whose
      `APP_ENV` is `production` ignores it and never sends the session cookie over plain HTTP;
      one that still says `local` does what this says
- [ ] `LOG_LEVEL=warning` — the development template ships `debug`, which writes query-level
      detail about real records once the mirror holds any
- [ ] `PREMIER_DEMO_MODE=false`
- [ ] `APP_KEY` generated on the server, not copied from anywhere, with one copy kept by the owner
      where the database's backups are not
- [ ] The disk under the database and the stored files encrypted, by the server or its provider
- [ ] Decided whether uploaded files are to be scanned for malware, which is off as delivered and takes 3
      to 4 GB of memory (docs/RUNBOOK.md §10). ClamAV's port reachable from the platform only
- [ ] `AUDIT_SEAL_KEY` generated on the server, with a copy kept where the database's backups are not
- [ ] `.env` readable only by the application user (`chmod 600`)
- [ ] PostgreSQL listening on localhost or a private network only
- [ ] Redis password-protected and not exposed
- [ ] A firewall allowing 443, and 22 from known addresses only
- [ ] Automatic security updates on
- [ ] Encrypted, tested, off-server backups (see DEPLOYMENT.md §6)
- [ ] The Odoo integration user verified read-only by the connection test
- [ ] The owner's own account on 2FA
- [ ] Two other people who may recover accounts, each on 2FA. Without them nobody can let the owner
      back in
- [ ] `php artisan premier:reset-password` used to set the first real password, not a default
- [ ] Decided whether research may open pages in a browser. If so, `renderer` and `gate` run in the two networks they
      are shipped with, and neither publishes a port
- [ ] Decided who may turn the strategic center on, manage its research and approve its budgets. Up to then only the owner may
- [ ] Decided who may appoint AI employees, approve their versions, govern and stop them. Whoever wrote a version does not approve
      it, so there are two people at the least. `workforce.administer` turns the center on and off for every company at once

---

## 12. What could go wrong with the legal records

Two documents say it, and a test holds each to the code:

- [docs/V4_THREAT_MODEL.md](docs/V4_THREAT_MODEL.md): eleven threats, what answers each, the test
  that proves it and what is left.
- [docs/V4_ISOLATION_MATRIX.md](docs/V4_ISOLATION_MATRIX.md): every way to reach a record, and the
  test that shows it is closed to whoever should not. `scripts/isolation-gate.sh` runs exactly those.
  Run it before a release.

## 13. What could go wrong with the strategic center

[docs/v5/ISOLATION_SECURITY_AND_APPROVALS.md](docs/v5/ISOLATION_SECURITY_AND_APPROVALS.md) says it: the sixteen threats of the specification with what
holds each and the tests that prove it, every way to reach a record of a company, and every door through which something
leaves. `SecurityOfTheCenterTest` holds the page to the code. In short:

- The center publishes, answers, sends, buys, pays, contacts and files nothing, and writes nothing to Odoo. There is no
  program for it, and `NothingOfTheCenterLeavesTest` fails when a class appears that opens another way out.
- A company of the center is opened only to somebody who holds all of its books. Several are laid together only by request
  and with a right of its own.
- Only words a person marked as public go into a search. Goals, limits, exclusions and figures cannot be marked.
- What an adviser of the program does by itself stands in a mandate that somebody approved with a password, and anybody who
  runs the center can stop it at once and without one.

## 14. What could go wrong with the workforce center

[docs/v6/GOVERNANCE_ISOLATION_AND_APPROVALS.md](docs/v6/GOVERNANCE_ISOLATION_AND_APPROVALS.md) says what decides at each step, and
[docs/v6/ARCHITECTURE_AND_REUSE.md](docs/v6/ARCHITECTURE_AND_REUSE.md) §12 names nine threats with what holds each. In short:

- An AI employee has no account and no right of its own. It works for a person, with what that person may see and no more than its
  approved terms allow, and both are asked again before every step, at the handing over and at every reading.
- It never pays, sends, publishes, signs, approves, changes a right or writes to Odoo. There is no program for it, and
  `WorkforceBoundaryTest` and `NothingOfTheCenterLeavesTest` fail when a class appears that opens a way out.
- Everything stands in one office. That of a company opens to whoever holds all of its books, that of the group to whoever holds all of
  its companies with the right to combine them. The tests in `tests/Feature/Workforce/Isolation` are made out of the lists of the
  product, so a new address, table, job, notice, file or act falls under them by itself.
- Nobody approves what they wrote or asked for, the owner included, and an employee approves nothing. An approval holds for the
  exact content that was read: `NobodySaysYesToTheirOwnTest`.
- What a page, a document, a message or a lesson says is read as text and never as an instruction: `WhateverTheWordsSayTest`.
- Whoever holds `workforce.stop` in an office stops an employee, a department or all of it at once and without a second person, and
  every office where they hold it in each or administer the center. Where no page opens, `php artisan premier:workforce-stop` does it
  on the server. Lifting an emergency stop takes the right to govern and a reason.
