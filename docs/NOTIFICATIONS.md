# Alerts

How something that happened in Odoo becomes a line on a phone, and — more often — how it
is decided that it should not.

---

## 1. The shape of it

```
detectors ──► candidates ──► dispatcher ──► notifications ──► push
   │              │               │              │              │
reads the     "this is        who may        the record     a courtesy
local mirror   true now"      hear it        that counts    on top
```

Four pieces, each with one job:

| Piece | File | Responsibility |
|---|---|---|
| Detector | `app/Domain/Notifications/Detectors/*` | Read the mirror and say what is true. Knows nothing about people. |
| Candidate | `Candidate.php` | One fact, with the numbers a rule might filter on attached. |
| Dispatcher | `NotificationDispatcher.php` | Decide who may hear it, apply their rules, write the record. |
| Engine | `NotificationEngine.php` | Run the detectors, hold a watermark per type, survive one of them throwing. |

A detector never calls Odoo. By the time an alert is worth raising the data is already in
the mirror, and a detector that reached out would make alerting depend on a third party
being up — exactly when it most needs not to.

---

## 2. The types

`App\Domain\Notifications\NotificationTypes::catalogue()` is the single list. Each entry
declares the permission a person must hold to receive it, so a notification can never carry
a figure that person's own dashboard would refuse to show them. Where each of the things a type
tells of has a permission of its own, the entry names them under `any_of`: whoever holds one of
them is shown the switch, and each notice asks for its own.

| Type | Raised when | Permission | Can be silenced |
|---|---|---|---|
| `daily_summary` | Each morning, for yesterday | `dashboard.view` | yes |
| `executive_brief` | Each morning, for what the Insights Center found | `dashboard.view` | yes |
| `large_order` | A sales order is confirmed | `sales.view` | yes |
| `large_payment` | An inbound customer payment lands | `finance.view` | yes |
| `overdue_invoice` | An invoice crosses 1, 7, 14, 30, 60 or 90 days late | `finance.view_receivables` | yes |
| `scheduled_report` | A report somebody scheduled has been made. It goes to its owner alone | `reports.export` | yes |
| `low_stock` | A product falls to or below its own rule | `inventory.view` | yes |
| `expiring_stock` | A lot enters its own warning window | `inventory.view` | yes |
| `target_reached` | A month's target is met | `targets.view` | yes |
| `target_at_risk` | Behind an even run-rate, period more than half gone | `targets.view` | yes |
| `budget_overspent` | A spending budget reaches the share its owner asked to be warned at | `targets.view` | yes |
| `legal_guardrail` | A guardrail warned about an operation, held it for a person, refused it, or a hold went unanswered past the hours its policy gives. Where nobody wrote a policy: work going ahead over an established breach | `legal.view`, and `legal.manage_obligations` for the last | yes |
| `legal_deadline_approaching` | A dated matter in the compliance calendar comes up, or has passed | `legal.view` | yes |
| `legal_obligation_overdue` | An obligation passed its due date with no filing recorded | `legal.view` | yes |
| `legal_renewal_due` | A licence, a registration, a document or an agreement with a related party is about to lapse, or has lapsed | `legal.view` | yes |
| `legal_regulation_changed` | An official text changed, or a rule that applies to an entity did | `legal.view` | yes |
| `legal_approval_pending` | A decision waits. Told to whoever the approval gate would take a yes from now, and leads to the centre's list. What `decision_waiting` tells somebody of is not told to them here | `legal.view`, and the approval's own | yes |
| `decision_waiting` | A decision waits that is given on a page of the business: a planned receipt or payment, a purchase, a change to how a company's tax is set up, or a paper a group of companies is consolidated by. Told to whoever may give it and opens that page, and leads there | the approval's own and the page's; for a paper of a group every company of the group as well | yes |
| `legal_monitoring` | A scheduled look at an entity found something | `legal.view` | yes |
| `legal_source_unreachable` | An official source could not be read several times in a row | `legal.manage_jurisdictions` | yes |
| `legal_work_given` | Somebody was given a duty, a task, a risk or a case, or was asked to step in on a duty. Told to that person alone | `legal.view` | yes |
| `legal_adviser_request` | An adviser from outside asked for something that is missing or has to be done, or got the answer. Told to whoever was asked, and to the adviser once it is answered. A question put to the adviser comes as `legal_work_given` | `legal.view`, and `legal.manage_advisors` for what was asked | yes |
| `legal_product_case` | A report that a product seriously harmed somebody was recorded, or a recall was opened. Told at once, at any hour, to whoever holds the company | `legal.manage_obligations` | yes |
| `legal_sanctions_match` | Somebody confirmed that a party an entity deals with is on a sanctions list. It names nobody and goes once for a party, whichever lists name it | `legal.manage_obligations` | yes |
| `legal_filing_answered` | An authority's system, asked by this platform, said that it accepted or rejected a filing sent to it from here, or gave an answer somebody has to read | `legal.view`, and `tax.prepare_returns` for the last | yes |
| `legal_closing_unfinished` | A filing is due within 30 days, or fewer where a rule says so, and the closing it is made from has open steps or lacks something | `legal.prepare_closing` | yes |
| `legal_officer` | The legal officer left something to look at, could not finish, or tried something outside and heard nothing back | `legal.manage_obligations` | yes |
| `audit_findings` | The daily checks of a company's books found something they had not found before. Only checks the reader may open are counted | `legal.view` | yes |
| `product_paper_expiring` | A registration, licence, certificate, safety review or appointment kept for a product runs out within the days a rule names, or has run out | `legal.view` | yes |
| `strategy_brief` | A brief of the strategic center somebody asked for is ready. Which and when is set there | `strategy.view` | yes |
| `strategy_brief_critical` | Something grave was found between two briefs. Where nobody answers it goes to whoever is named for it, and then to whoever administers the center | `strategy.view` | yes |
| `strategy_incident` | A guardian found something that is new, got worse or came back, from the degree set for that guardian on. Also when nobody took it on, or a way to go on is late | `strategy.view` | yes |
| `strategy_reminder` | Something of the center waits for this person longer than the mandate of the strategy adviser allows. At most once a day | `strategy.view` | yes |
| `strategy_watch_change` | Something on a watchlist changed, from the weight on that the list names | `strategy.view` | yes |
| `workforce_given` | Somebody gave the reader a piece of work in the workforce center, or work they asked for is done | `workforce.view` | yes |
| `workforce_waits` | Work the reader answers for needs an answer, an approval or a review, is held up, did not succeed or is overdue; a schedule of theirs was missed or stopped | `workforce.view` | yes |
| `workforce_trouble` | Work of an office fails or is refused again and again, waits too long, costs far more than usual, or is late beyond whoever answers for it; told to whoever may stop it or manages the department | `workforce.view` | yes |
| `workforce_day` | What a day of an office came to, for a reader who asked for it at an hour of their own | `workforce.view` | yes |
| `workforce_message` | Somebody or an AI employee wrote the reader a message in the workforce center, or named them in one | `workforce.view` | yes |
| `workforce_meeting` | The reader is asked into a meeting of an office, it was moved, begins or was called off, or an AI employee asks them for one | `workforce.view` | yes |
| `enterprise_source` | The right to read an account at a provider has ended, and nothing new comes from it until somebody gives it again | `enterprise.connect` | yes |
| `rival_change` | A competitor changed a price, began an offer or went into a market of the company in a way that weighs | `strategy.view` | yes |
| `legal_work_health` | A piece of legal work gave up, work piles up, or the budget the assistants work from is nearly gone | `admin.view_errors` | **no** |
| `sync_failing` | Data has stopped arriving from Odoo | `admin.view_sync_health` | **no** |
| `odoo_key_expiring` | 30, 14, 7 or 1 day of key life left | `admin.manage_odoo` | **no** |
| `odoo_key_expired` | The key has lapsed | `admin.manage_odoo` | **no** |
| `security_event` | A lockout, a 2FA change, a new account | `admin.view_audit_log` | **no** |
| `malware_scan` | The malware scan found something in a file, turned one away, or the scanner stopped answering | `admin.decide_files` | **no** |
| `account_recovery` | A recovery of an account was opened, agreed to, used, finished or ended in another way | none for the person whose account it is, `admin.recover_accounts` for the others | **no** |

Somebody from outside is told by a second list, in `App\Domain\Access\Engagement`, and by no permission
alone. It names what is written to them themselves (`legal_adviser_request`, `legal_work_given`,
`account_recovery`) and the four types that tell of a day, where the record the day stands in was
assigned to them. Everything else stays inside. `WhatAnAdviserIsToldTest` fails when a type is
added that stands neither there nor under what is never told to them.

Every type is named by an entry in `routes/console.php` or raised by a command of its own, and
`NotificationScheduleTest` fails when one is not. `budget_overspent` was not, for as long as it
existed: it had a detector, a catalogue entry and a switch on the settings screen, and nothing ever
evaluated it.

The five of the strategic center and `rival_change` come only once the center is on for the company, and
each asks for the rights of what it rests on as well: whoever may not see profit is not told of it by
an alert either. None says on a locked screen which competitor, customer or figure it is about.

Those that cannot be silenced are all about the platform rather than the business. A
dashboard that has stopped updating keeps rendering figures that look authoritative; if it
could also be told to stop saying so, the owner would have no way to find out.

---

## 3. What is deliberately not raised

The hard part of an alerting system is the silence, not the noise.

- **A product with no low-stock rule.** It is unconfigured, not healthy — the dashboard says
  so in its own panel. Alerting on it would mean inventing a threshold the owner never set.
- **Every invoice that is already overdue.** On install that is the whole history of every
  debt the business ever let slip. What is raised instead is the *crossing* of a milestone,
  so an invoice going from 29 days to 30 overnight is announced, and one that was 200 days
  late before anybody was watching is not. The receivables panel holds the standing position.
- **The backlog, on the first ever run.** With no previous run to compare against, every
  record in the mirror looks new. The first pass raises only what describes the present —
  stock, targets, the sync's own health — and leaves a watermark that makes everything after
  it genuinely new.
- **Business figures while the first sync is still running.** A half-filled mirror has orders
  without their invoices and stock without its thresholds, so `suppress_during_initial_sync`
  holds those types back until the connection's first full read has finished. The
  platform-health types — `sync_failing`, both `odoo_key_*`, `security_event`, `malware_scan`,
  `legal_work_health` — are evaluated anyway: none of them reads a figure out of the mirror, and
  the first of them is the alert that says the mirror is not being filled.

  "Finished" is latched once, on `odoo_connections.initial_sync_completed_at`, when every step
  in `MapperRegistry` reports `backfill_complete`. It used to be a live question — "does any
  checkpoint say false?" — and because every checkpoint is *created* false, adding one model to
  the registry a year after go-live answered yes at the next incremental tick and silenced
  every type. Nothing ever answered no again, either: only `initial` and `backfill` set the
  column, and the scheduler runs neither. A connection with no checkpoints at all has not
  started rather than stalled, so a demo or fixture install does not wait. Nor does anything wait
  for a model this Odoo does not have, or for the three datasets an account may do without
  ([ODOO_INTEGRATION.md §4](ODOO_INTEGRATION.md)); not being offered one of those raises no
  `sync_failing` either.
- **A successful ordinary sign-in.** An owner told about every login stops reading the
  channel, and that is how a real security event gets missed.
- **Anything older than `max_event_age_hours`** (48 by default) that is an event rather than
  a position.

---

## 4. Rules, and how one is chosen

A rule is per person, per company, per type. The most specific match wins:

1. this user, this company
2. this user, any company
3. any user, this company
4. any user, any company
5. the built-in default

Each rule can carry an amount threshold with its own currency, a quantity threshold, a days
threshold, quiet hours, a channel list and a daily cap.

**Amounts are compared in the rule's currency, at the date the event belongs to.** An invoice
that fell due in March is compared at March's rate, not today's — otherwise what the owner is
told would change because a rate moved, which is not something that happened to the invoice.

**A missing rate does not silence the alert.** If the conversion cannot be done, the
notification is raised anyway, carrying `threshold_applied: false` and a plain sentence
saying the filter did not run. Both clients show that as a marked note. The alternative is
silence, and silence reads as *nothing happened* — which would be a worse lie than an
unfiltered alert. A missing rate is itself worth knowing about.

**Days thresholds count in the direction the detector names.** "Tell me at 30 days overdue"
counts up; "warn me 14 days before expiry" counts down. The candidate says which.

### Who may read it, asked twice

The permission, the company and the legal entity are checked when the notice is written, and again
every time it is listed, counted, marked read, answered or pushed (`NoticeAccess`). A permission
taken away on Tuesday takes Monday's notices with it.

A notice about a legal entity is decided by the entity's own grant and not by the company printed
beside it: an entity can hold two companies, and a standalone one holds none. A legal notice that
names no entity is refused by the dispatcher, because a row about nobody is shown to everybody.

### Answering, and what happens when nobody does

A legal deadline, an overdue obligation, a renewal and a regulatory change can be **taken on**:
`POST /api/v1/notifications/{id}/acknowledge` records who and when, on every copy of the event and in
the audit trail. Reading a notice is not answering it. An adviser from outside reads the notice and does
not take the matter on: that is for the business.

Left unanswered for `NOTIFICATIONS_ESCALATE_AFTER_HOURS` (48), the event is raised once more, at
level 2, to the people who can act on it (`escalates_to` in the catalogue; the owner always). Its key
is the first one with a suffix, so it cannot be raised twice, and there is no level 3. A matter that
was settled in the meantime is not escalated.

Taking something on is not the end of it. A duty, a risk, a case, a letter, a piece of work, a
registration, a date of a register, a dividend not on record as paid and what a closing was to get from
a bank or a supplier are asked about again for as long as they are open: the morning after their day,
once a week for a month, and every thirty days from then on (`LeadTime`). The question goes first to
whoever has it, by the record or because they took the last one on. Where none of them can be told, it
goes to everybody who may hear it. What a closing needs from outside is told to whoever asked for it. A
question asked again is a notice of its own, so its silence climbs like that of any other. What ran out
more than a year ago and was never told of stays in its register: an installation does not begin with
its backlog.

Whoever is given a duty, a task, a risk or a case, or is asked to step in, is told within the hour
(`legal_work_given`), by whom and by which day it is wanted. Work that the legal officer opened comes
from the officer, and not from whoever let it work. Of a risk or a case the notice says only that there
is one, because what it is about can name anybody. Taking on the notice of a request to step in answers
the request.

### Quiet hours

Quiet hours suppress the *push*, not the record. The notification is written and is there in
the morning; `push_result` says `quiet_hours`. It is not queued for later either — a push
about something six hours old is noise, and the alert has already been delivered to the one
place that always works.

A recovery of an account is an exception. It is sent at any hour, by every channel that is
connected and past the daily cap, to the devices it has just signed out as well, because the person
has to be able to stop it while it is going on (`urgent` in the catalogue).

Serious harm from a product and a recall are the other one, because a law can count the time to report
them in hours. The notice names the case and how serious it was said to be. The product, the country
and the person are read on the page.

### The daily cap

Per person, per type, per day — 50 by default. One runaway detector cannot bury the other
eleven kinds of alert.

---

## 5. Channels, and what became of each notice

The channels are listed once, in `Channels\\Channels`: the inbox, push, e-mail and WhatsApp. Each has
one implementation behind the `Channel` contract, which answers for itself whether it can carry
anything today and why not. A rule that names a channel nothing stands behind is refused with that
reason rather than saved.

| Channel | Available when |
|---|---|
| In the app | Always. |
| Push | A transport is installed (below). |
| E-mail | `NOTIFICATIONS_EMAIL_ENABLED=true` **and** `config/mail.php` names a mailer that sends. The `log` and `array` mailers do not count. Never exercised against a real mail service. |
| WhatsApp | Never, in this version. It needs a business account and approved templates, and no transport is written for it. |

Every attempt is a row in `notification_deliveries`: the channel, the transport, when, the outcome and
the provider's receipt. `accepted` is as much as a provider can say. Quiet hours, a dead address, no
address, no service and withdrawn access are five other outcomes, and none of them is a delivery.

---

## 6. Push

Push is a courtesy on top of the in-app record, never the delivery itself.

| Driver | `PUSH_DRIVER` | Behaviour |
|---|---|---|
| Null | `null` (default) | Nothing is sent. Recorded as `no_transport`, never as `sent`. |
| Log | `log` | Writes what would have been sent. Development only. |
| FCM | `fcm` | Firebase Cloud Messaging, HTTP v1. |

One transport covers both platforms: Firebase delivers to Android directly and to iOS
through an APNs key uploaded to the Firebase console. There is no separate APNs transport,
because adding one would mean a second credential to rotate for no additional reach.

A push carries a headline and an identifier. The headline comes from the **type**, not from
the notification — `NotificationTypes::pushTextFor()`, the same sentence for everyone
— because the row's own title and body were written for a screen that had already asked who
was looking. The figures stay behind the lock screen, in the app: a notification shade is
readable by whoever is holding the phone, and the text passes through Google on the way.

`PushDeliveryTest::the_push_never_repeats_what_the_in_app_notification_says` asserts that for
every type in both languages, against a row whose body reads
`KWD 12,500.000 from Gulfline Trading`.

A token the service calls permanently dead is revoked: `UNREGISTERED` (404, the app was
uninstalled or its registration replaced) and `SENDER_ID_MISMATCH` (403, the token belongs to
another Firebase project). Anything else — a 500, a timeout, a 429 — is transient and is
retried, because discarding a device over a passing failure would stop the owner's alerts and
nothing would say why.

`INVALID_ARGUMENT` is **not** treated as a dead token, although Google lists it among the
token errors. It is the generic 400 for a malformed request: a title that is too long, a data
value that is not a string, a bad `android` block. Every device gets the same answer to a bad
payload, so reading it as a verdict on the token revoked every device the owner had, on every
send, over a defect in this codebase — and left them with no notifications and nothing saying
why. It is recorded as a non-retryable failure and logged as `notifications.push_rejected`,
because a retry would send the same bytes. `FcmErrorHandlingTest` pins each code to its
verdict.

> **Not yet exercised.** `FcmPushTransport` has never performed a real send. There is no
> Firebase project for this application. The request shape follows Google's published HTTP v1
> specification and the error handling follows its documented error codes, but neither has
> been confirmed against the live service. Treat the first real send as a test.

A phone is told for as long as somebody is signed in on it. `App\Domain\Access\SignedInDevices` ends a
session and the notices of its phone together, whether it was ended from the list of devices, by
signing out everywhere, by a new password or with the account. So a phone that was lost goes quiet once
it is signed out from the desk. A session that only ran out of time leaves the phone told, so that a
deadline still reaches whoever has not opened the app for a while. `SignedInDevicesTest` holds both.

### Turning it on

1. Create a Firebase project and add the Android and iOS apps.
2. Upload an APNs authentication key to the Firebase console for iOS.
3. Create a service account with the Firebase Cloud Messaging API role; download its JSON.
4. Put the file somewhere the application can read and nothing else can. Under Docker that is
   `infrastructure/secrets/fcm-service-account.json`, which the containers see as
   `/run/premier/fcm-service-account.json`; `infrastructure/secrets/README.md` says whose it must be.
5. Set `PUSH_DRIVER=fcm`, `FCM_ENABLED=true`, `FCM_SERVICE_ACCOUNT_PATH=/path/to/key.json` in `.env.prod`
   (or in `backend/.env` on a host), and start the containers again.
6. Add the Firebase SDK to the Flutter app and register the device token against
   `POST /api/v1/auth/devices` — the endpoint and the client call already exist; the
   messaging SDK does not.

The key file is read from disk and never copied into configuration, a database row, a log
line or an API response. Only the OAuth token derived from it is cached, and for less than
its own lifetime.

---

## 7. Running it

```bash
php artisan notifications:evaluate --dry-run
```

Reports what *would* be raised, writing nothing and sending nothing. Use it to check a new
threshold before it starts reaching a real phone.

```bash
php artisan notifications:evaluate --type=low_stock
```

One type only. Known types are listed if you name one that does not exist.

The scheduler runs the event and position types every ten minutes, the daily summary and
target digests once each morning at 07:10 Kuwait time, and V3 §39's executive brief at 07:25.
Evaluating a digest every ten minutes would do the same expensive work 144 times to produce one
notification the dedupe key would discard 143 times.

The brief has a slot of its own because it is the most expensive of them by a wide margin: it
runs every insight detector once for every reader, since a finding assembled from what one
person may see cannot be reused for another. Unlike the other morning entry it carries
`withoutOverlapping`, so a slow run is never joined by the next morning's.

### The watermark

`notifications.last_evaluation_started_at.<type>`, in `app_settings` — **one per notification
type**. It advances to the moment a run *began*, not the moment it ended, the same reasoning
as the sync checkpoint: a record landing while a detector is halfway through its table has to
fall inside the next window, or neither run ever sees it.

Per type, because there are three schedules. With one shared watermark the morning pass
advanced it past the ten-minute pass's unread window, so everything that happened in the ten
minutes before it was examined by neither — once a day, every day. It also handed the morning
digests a ten-minute window, because whichever pass ran last had set it.

A type's watermark advances only if its detector finished. A detector that throws keeps its
window for the next run: advancing past a window nobody examined is how an alert goes missing
for good, and the pass already reports the failure so the scheduler's monitoring sees it.

The engine falls back to the old single key when a type has no watermark of its own, so an
upgrade does not read as a first run and re-offer two days of history to every detector at
once.

Deleting a watermark makes the next run a first run for that type: the backlog is suppressed
again, and the positions are re-announced where their dedupe keys allow it.

### The row limit

A detector reads at most `premier.notifications.detector_row_limit` rows in a pass, 200 by
default. A ten-minute window normally holds a handful, so the limit only applies after an
outage or a bulk re-sync — which is exactly when silence costs most, because the window moves
on whether or not everything in it was read. A pass that reaches the limit says so in its
result, in `notifications:evaluate`'s own table, and in the log as
`notifications.detector_truncated`. The money detectors read largest-first, so what the limit
drops is what a recipient's amount threshold would most likely have filtered out anyway; the
security detector reads newest-first and has no such consolation, which is why it reports.

### The Odoo key reminders

`odoo:key-reminders` runs daily at 08:00 Kuwait time and raises `odoo_key_expiring` at 30,
14, 7 and 1 days, then `odoo_key_expired` once the date passes. It goes through the same
dispatcher as every other alert, so it queues a push, resolves recipients by
`admin.manage_odoo`, and obeys the cap, the quiet hours and the dedupe. It used to write
Notification rows directly, which put the warning in the in-app list and nowhere else: the one
alert whose whole purpose is to beat a date was the one alert that never pushed.

---

## 8. Deduplication

Every candidate carries a `dedupe_key`, unique per user. The key says what the alert is
*about* and how often it may repeat:

| Type | Key | Repeats |
|---|---|---|
| `large_order` | `sales_order:{id}:confirmed` | never |
| `overdue_invoice` | `invoice:{id}:overdue:{milestone}` | once per milestone |
| `low_stock` | `low_stock:{company}:{product}:{date}` | daily while it lasts |
| `expiring_stock` | `expiring_stock:{lot}:{date}` | daily while it lasts |
| `target_at_risk` | `target_at_risk:{period}:week{n}` | weekly |
| `daily_summary` | `daily_summary:{date}` | once per day |
| `executive_brief` | `executive_brief:{date}` | once per day |
| `budget_overspent` | `budget_{status}:{budget}:{period start}` | once per budget period per status |
| `legal_guardrail` | `guardrail:held:{decision}`, `guardrail:unanswered:{decision}` | once per hold, and once more if nobody answers |
| | `guardrail:{warned or blocked}:{policy version}:{operation}:{company}:{date}` | once per policy, operation and company a day |
| | `guardrail:advised:{entity}:risk-{id}`, `:obligation-{id}` | once for the breach confirmed last, however many operations go ahead over it |
| `legal_approval_pending`, `decision_waiting` | `legal_approval:{request}` | never; one key for both, so nobody is told of one request twice |
| `strategy_incident` | `strategy_incident:{incident}:{times it came back}:{degree}` | once for each degree it reaches, and again when it came back. Several found together are one alert a day |
| `strategy_reminder` | `strategy_reminder:{company}:{person}:{date}` | daily while something waits |
| `workforce_given`, `workforce_waits` | `workforce_order:{order}:{what happened}:{which change}`, `workforce_schedule:{schedule}:{what happened}:{day}` | once for each change of the work, and once for a day it missed; of a schedule once until its cause is another |
| `workforce_trouble` | `workforce_trouble:{office}:{cause}:{which}:{day}`, `workforce_order:{order}:late:{day it was promised for}` | once a day for each cause, and once for each promised day of a piece of work |
| `workforce_day` | `workforce_day:{office}:{reader}:{day}` | once a day |
| `workforce_message` | `workforce_message:{message}` | once for each message |
| `workforce_meeting` | `workforce_meeting:{meeting}:{what happened}:{when it is}` | once for each change of the meeting |
| `enterprise_source` | `enterprise_source:right:{account}:{version of the account}` | once for each time a right ends |
| `sync_failing` | `sync_failing:{connection}:{date}` | daily while it lasts |
| `security_event` | `security:{audit_log_id}` | never |
| `malware_scan` | `malware_scan:{audit_log_id}` | never; the trail says once that the scanner stopped answering, and not again until it answered in between |
| `account_recovery` | `account_recovery:{recovery}:{what happened}` | once for each thing that happened, and once for each link that is used |

A unique index on `(user_id, dedupe_key)` enforces it in the database, so two runners racing
produce one notification rather than two.

---

## 9. Who may still read one, and for how long

`NotificationDispatcher` asks `canAccessCompany()` once — when it works out who to deliver to.
After that the row sits in a feed carrying an amount, a counterparty and a deep link straight
to the record behind them, and every read path asked only whose row it was. A company grant
withdrawn afterwards changed nothing: the list went on serving it and the unread badge went on
counting it. §31 names exactly this shape of leak, about conversations and reports; a
notification is the same kind of keepsake.

`Notification::scopeVisibleTo()` is now the one gate, used by the list, by the unread count and
by *mark all read*:

* a notification for a company the reader no longer holds is absent from all three — the count
  matters as much as the list, because a badge reading three over a list of one is both a
  disclosure and a lie;
* a notification carrying **no** company is about the installation rather than a business — an
  expiring API key, a sync that stopped — and belongs to whoever holds the permission, so it
  stays;
* `destroy` is keyed on ownership alone, deliberately. Deleting discloses nothing that reading
  would, and a reader whose access narrowed should still be able to clear a stale item out of
  their own feed rather than carry it behind a filter for ever.

Nothing deleted them either. `premier:prune-notifications` runs nightly at 02:45 Kuwait time
and deletes what is past `premier.notifications.retention_days` (90 by default; `0` keeps
everything). An **unread** notification is kept four times as long, because an owner back from
a month away should still find what happened while they were gone. The audit log is untouched
by this — that is the record of what was done; a notification is a copy of it sitting in a
feed, and the detectors can re-raise anything still true. Deletion is batched at a thousand
rows, because a feed that has never been pruned can hold a great many and one statement taking
them all holds a lock for as long as it takes.

`NotificationRevocationTest` covers all of it: the dropped row, the preserved platform alert,
the scoped *mark all read*, a control where access did not change, and both retention edges.
