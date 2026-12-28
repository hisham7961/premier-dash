# Bringing an installation to this release

From a running installation of any earlier release to this one, and back. The same steps bring up a
new installation, which skips the parts about what it does not have yet.

One command does the work, `php artisan premier:upgrade`. It checks everything it needs before it
changes anything, it can be run again at any time, and nobody has to answer it. The `migrate`
container runs it on every `up -d`, before anything else starts.

It takes no backup and cannot see whether you have one. That is the first step below, and nothing
that follows replaces it.

This document says what the release needs, what the command does and what stays behind.
[v4/DEPLOYMENT_AND_ROLLBACK.md](v4/DEPLOYMENT_AND_ROLLBACK.md) is the same way written out for an
installation that runs `main`, with every command, what each answered here, the ways back, the Odoo
accounts and the invoice lines that have to be read again.

---

## 1. What this release needs

| What | Why | What says so if it is missing |
|---|---|---|
| PostgreSQL 15 or later, 16 recommended | Some unique indexes count two missing values as the same one | `premier:upgrade` stops |
| The extensions `btree_gist` and `pg_trgm` | Two periods of one thing are kept apart, and a search finds the middle of a word. The migrations install them where the database user may, which is so for the owner of the database. The image `postgres:16-alpine` carries both; elsewhere they are in `postgresql-contrib` | `premier:upgrade` stops, with the statement a superuser has to run |
| Room for as many locks as there are tables, indexes and sequences, about 1,700 | A backup holds one on every table until it is done. The largest migration held 495 when it was measured. PostgreSQL's own default has room for 6,400 | `premier:upgrade` stops, and names the setting |
| The `APP_KEY` this database was used with | It opens the Odoo keys, the second factors and the stored papers | `premier:upgrade` stops |
| `AUDIT_SEAL_KEY` | The audit trail is marked with it. Without one a key is made from `APP_KEY`, and whoever has the database and `APP_KEY` can change the trail and mark it again. Generate it with `openssl rand -hex 32` | `premier:upgrade` notes it and goes on. It can be set later |
| A directory for the stored files that the application can write to | Papers, receipts and exports | `premier:upgrade` notes it and goes on |
| Up to 1 GB of memory for each container that makes or reads files, while it does | What is not encrypted yet lies in memory and not on the disk. The Compose file sets it; on a host `/tmp` has to be mounted in memory, as [RUNBOOK.md](RUNBOOK.md) §8 says | A file that does not fit is not made, and its report says that it failed |

| Tesseract with Arabic and English, and poppler | They read the words on photographs and scanned pages, on the server itself. The images bring them, about 48 MB more. On a host they are installed, as section 3 says | Nothing stops. `php artisan premier:read-scans --check` says whether they are there, and without them every such file says that nobody has read it |

Uploaded files can be scanned for malware from this release on. That is off as delivered, and it takes 3
to 4 GB of memory more: [RUNBOOK.md](RUNBOOK.md) §10.

Keep a copy of `APP_KEY` and `AUDIT_SEAL_KEY` away from the backups. Neither is in one, and without
the first the papers in it do not open.

New in `.env.prod` since the release before the legal centre: `AUDIT_SEAL_KEY`,
`AUDIT_PREVIOUS_SEAL_KEYS`, `APP_PREVIOUS_KEYS`, `LEGAL_FETCH_ALLOWED_HOSTS`, `CLAMAV_ADDRESS` and
`CLAMAV_SECONDS`, `TEXT_RECOGNITION` and the three that begin with it, and the push and mail settings.
Compare your file with `infrastructure/.env.prod.example`. Empty, each leaves off what it is for, apart
from `TEXT_RECOGNITION`: scans are read unless it says `false`. The three settings of the model gateway are
another matter: with one of them empty Compose refuses every command, also where the gateway is never
started.

## 2. The order, with Docker

```bash
cd /var/www/premier
compose() { docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod "$@"; }

# 1. A backup, and proof that it can be restored. The drill's last line has to say "Restore verified".
#    Copy the five files somewhere else before you go on. The release before the legal centre leaves the
#    stored files out of its backup, so take it with the scripts of the new one, from a second checkout:
#    v4/DEPLOYMENT_AND_ROLLBACK.md, 1.1 and 1.3.
BACKUP_PUBLIC_KEY=age1... scripts/backup.sh
BACKUP_IDENTITY=premier-backup.key scripts/restore.sh infrastructure/backups/premier-<stamp>.sql.gz.age

# 2. The code and its version. Write the old version down: it is what you go back to.
grep '^APP_VERSION=' .env.prod
git fetch origin && git checkout <tag>
sed -i 's/^APP_VERSION=.*/APP_VERSION=<version>/' .env.prod
export GIT_SHA="$(git rev-parse HEAD)"

# 3. The images, while the old release goes on running.
compose build

# 4. What would be done. It changes nothing, and answers 2 where something has to be put right first.
compose run --rm --no-deps migrate php artisan premier:upgrade --dry-run

# 5. Close the door and stop the old release's workers.
compose stop nginx worker scheduler

# 6. Do it. The old containers are only stopped: where this answers anything but 0,
#    `compose start nginx worker scheduler` opens the old release again.
compose run --rm --no-deps migrate php artisan premier:upgrade; echo "answered $?"

# 7. The new release. The `migrate` container runs the upgrade again and finds nothing to do.
compose up -d
```

Step 5 is for the audit trail. From this release on each entry carries a mark made with a key, and one
without a mark that is written after the first marked one is reported as not written by this
application. The release before the legal centre marks nothing, so it has to have stopped writing.

Without step 5 the upgrade works all the same: nothing the old release reads has been renamed or
removed. `php artisan premier:check-audit-trail` will then name whatever the old release wrote in
between, and says so every time it is run. The entries' times tell which those are.

## 3. The order, on the host

```bash
cd /var/www/premier
BACKUP_PUBLIC_KEY=age1... scripts/backup.sh
BACKUP_IDENTITY=premier-backup.key scripts/restore.sh infrastructure/backups/premier-<stamp>.sql.gz.age

# What reads photographs and scans. Once, and the page can stay open meanwhile.
sudo apt-get install -y --no-install-recommends tesseract-ocr tesseract-ocr-ara poppler-utils

cd backend
php artisan down --render="errors::503"
systemctl stop premier-horizon
git fetch origin && git checkout <tag>
composer install --no-dev --optimize-autoloader
php artisan config:clear && php artisan route:clear && php artisan view:clear
php artisan premier:upgrade --dry-run
php artisan premier:upgrade
npm ci && npm run build
php artisan config:cache && php artisan route:cache && php artisan view:cache
systemctl restart php8.3-fpm premier-horizon
php artisan up
```

The page is closed and the workers are stopped before the code changes, because a worker of the old
release that goes on running loads classes of the new one as it needs them. While the platform is down,
nothing scheduled runs.

### A new installation

The same command brings up an empty database: `docker compose up -d` runs it in the `migrate`
container, and on a host it is `php artisan premier:upgrade`. Every migration runs, from the first to
the last and in the order of their names, in a few seconds on an empty database. Then come the
permissions, the roles and nothing else: no company, no country and no rule.
`php artisan premier:create-owner` makes the first account.

An installation that is brought from release to release never runs them all in one go, so it does not
show a migration that needs something a later one makes. Whoever prepares a release does this first, on
a database made for it, and tags nothing while it answers anything but 0:

```bash
createdb -O premier premier_empty
DB_DATABASE=premier_empty php artisan migrate --force
```

## 4. What the command does

It checks what section 1 lists, says what it is going to do, and then:

1. runs the migrations this database does not have yet, and leaves alone those of a later release;
2. adds the permissions and roles that are new. A role that is already here keeps what the owner left
   it with, and a new permission is given to nobody: it is named, for the owner to give. Those on books kept
   by hand are the exception: they go to the role `accountant` and to whoever could do the same until now, and it says so;
3. forgets which parts of the legal centre were kept as turned off, so that it is read again;
4. queues the first evaluation of what each company owes, when the schema changed or when a company
   was never evaluated. The night does the same by itself;
5. tells the workers to finish the job in hand and start again with the new code;
6. names what is left for a person.

| Answer | Meaning |
|---|---|
| 0 | done, or there was nothing to do |
| 1 | it stopped while changing something. What was finished before that stays and is on record; put the cause right and run it again |
| 2 | nothing was changed: something it needs is missing, the database or Redis does not answer, or another upgrade is still running |

Where the `migrate` container answers 1 or 2 during `up -d`, nothing that depends on it starts, and by
then the old containers may already have been replaced. That is why section 2 runs it by itself first.

## 5. What is left for a person

Figures and pages that read differently after this release, each with its reason, are listed in
`docs/pre-v5-review/WHAT_READS_DIFFERENTLY.md`. Read it before somebody asks why a number has changed.

- **The strategic center.** It is off, nobody but the owner may open it, and no page of the web is read until somebody turns
  it on. What it needs, its switches, its two lanes of workers, the browser for pages a script writes, its settings and what
  is kept for how long: [v5/UPGRADE.md](v5/UPGRADE.md).
- **Odoo accounts.** An account that was being read goes on being read, also where its host is named only
  in `ODOO_ALLOWED_HOSTS`. What this release wants to know of it besides, above all what its user may do
  with every kind of record, the platform asks by itself with the next readings, with the workers running.
  It stops only if Odoo refuses it. `premier:upgrade` names each account that stands still and the step
  that is left: [v4/DEPLOYMENT_AND_ROLLBACK.md](v4/DEPLOYMENT_AND_ROLLBACK.md) §5.1.
- **An outgoing proxy.** Requests to Odoo, to official sources, to monitoring, push and sign-in go straight to the
  address that was judged, and `HTTPS_PROXY` is not used for them. A server that reaches the internet only through
  a proxy names it as `OUTGOING_PROXY=http://host:port` in the server's file; it is empty as delivered. The proxy is
  asked for a tunnel (`CONNECT`) to the judged address and not to the name, so it has to allow port 443 by address,
  and the server still has to be able to look names up. An Odoo inside your own network is reached without it.
- **An Odoo inside your own network** stays refused until the server's file allows it and people open its one
  address: [PRIVATE_ODOO.md](PRIVATE_ODOO.md). Nothing is to be done where every Odoo has a public address.
- **An Odoo other than 19.** Each release is asked for what it has under the names it uses itself, from this
  release of the platform on. What an older Odoo has under another name is read again by itself with the next
  readings, and what it does not say at all is unknown and no longer nought. Its page under Administration,
  Odoo accounts lists what that is, once the account was tested: the test asks the server which Odoo it is.
  An account whose protocol was left open takes the newest one its server speaks, in that same test.
- **Keys without an end date.** Odoo 17 and older give a key none. Until now such a key needed an invented
  day, on which its account stopped being read. "Correct the end date" on the page of the account puts that
  right, without the key.
- **Another port than 443.** It can be allowed together with one host on the same page. Whatever
  `ODOO_ALLOWED_PORTS` names stays open for every host.
- **Invoice lines that were copied before quantities were corrected.** They have to be read from Odoo
  once more, account by account, and `php artisan odoo:invoice-lines --all` says for each account with
  which command. Until then every quantity counted from them is not available or an estimate, and says so
  wherever it stands. The steps are below, and `premier:upgrade` names the accounts that wait for them.
  What each step does stands in [v4/DEPLOYMENT_AND_ROLLBACK.md](v4/DEPLOYMENT_AND_ROLLBACK.md) §6. The
  lines of orders are asked about down payments by the first comparison of the night, and nobody has to
  do anything.
- **Permissions.** `premier:upgrade` names the ones that are new. The owner holds them all; everybody else
  keeps what they had and is given the new ones under Administration. Where the legal centre itself is new,
  every `legal.*` permission is one of them. Tax has permissions of its own from this release on, and those
  are the one exception: whoever worked on tax before is given what opens the same, as the table below says.
- **Companies.** `php artisan premier:bring-in-companies` says which legal record it would make for each
  company already here, and `--write` makes them. Each link waits for somebody to confirm it.
- **Places and rules.** No country, rule, rate or deadline ships with the platform. Until somebody
  qualified has approved a pack for a place, nothing is worked out for a company there, and its pages
  say so.
- **Duties that were marked as met.** Entering evidence used to be enough for that. From this release on
  somebody has to accept the evidence first, so such a duty is under review after the upgrade and says
  what it waits for. Its evidence, its owner and its history stay, and accepting the evidence on the page
  of the duty makes it met again. `premier:upgrade` says how many there are. One that was closed stays
  as it was closed.
- **Rules that were in force before.** From this release on a rule goes in force only on texts that
  somebody compared with the official original. A rule that is in force already stays in force and goes on
  deciding. Each text it rests on that nobody compared is listed under Legal, Official sources, and the
  night opens the work of comparing it. `php artisan premier:follow-uncompared-texts --dry-run` says how
  many there are.
- **Places marked as not in use.** Until now that only left a place out of some lists. From this release
  on it brings no new duty to any company, and neither does a place inside it. Its pages, the coverage and
  the companies registered there say so. Look through Legal, Countries & places before the first
  evaluation is relied on, and switch on again what is in use.
- **Looking for where a law is published.** It takes a model whose provider searches the web. Whoever
  administers the assistant marks it under Administration, AI Core, with what one search costs. Until then
  the page of a place says that this is missing. Pages that are found are proposals: a person makes a
  source of one. Where `LEGAL_FETCH_ALLOWED_HOSTS` names hosts, only those are read. Empty, it narrows nothing.
- **Law that is found by itself.** Once a day the sites of public bodies already known for a place are walked,
  free of charge, and a page that speaks of its law is kept as observed. Nothing observed is law: a person takes
  it up as a source, and the review and the approval begin there as before. Administration can switch the daily
  walk off, set its limits and refuse a site. A search that costs money needs a company's own approved budget
  for the law, or somebody who asks for it under a budget of the assistant.
- **Duties of periods that are over.** Where rules are in force, each company is looked back at once, over
  24 months unless `LEGAL_LOOK_BACK_MONTHS` says another number. What the law of then asked for and nobody
  recorded comes on its list as "nothing is recorded", which says neither that it was done nor that it was
  missed. The people of a company are told once, not once for each duty. It begins with the first
  evaluation after the upgrade.
- **Bank statements and attached files.** Two checks of the financial audit read them from Odoo, which
  no earlier release did. Whoever administers Odoo decides whether the user that reads may read them;
  [ODOO_INTEGRATION.md](ODOO_INTEGRATION.md) §4 says what is copied and what never is. Without that right
  everything goes on as before and the two checks say that they were not made. With it they answer once a
  night's full reading has gone by.
- **Planned cash and what to buy.** Both are now decided as every other approval is, by whoever could
  decide them before and still alone. Deciding asks for the password again. Where two people should
  decide, that is chosen under Legal, Settings, and from then on each decision waits for somebody else.
  A plan that waited before the upgrade goes on waiting, now also in the list of approvals.
- **Who reads a change on the audit trail.** A change of a budget, a plan, a target, a limit for stock or a
  rule for notices is filed under the company it belongs to from this release on, and so is a change of the
  company itself: what it is called here, what it does, and whether it is counted. Whoever was given that
  company reads it. What is on the trail already is not changed, and such a change names no company.
- **Groups of companies.** The release before has none. An installation that ran an earlier state of this one
  may hold some, and there four things wait for a person. A pair of documents that was verified is verified
  once more, because a pair keeps whom each of the two is with. An entry of the group that waits for approval
  is taken back and put up again, because what is approved now says what its accounts are called. A company
  that joined inside a period needs an exchange rate of that day on record, and every day of a period needs an
  approved structure. Until then a report says which of these it lacks, and it is not called complete. An entry
  that is approved already is given the names its accounts had when it was written. Where one of them is another
  account by now, the report names the entry, which is then taken back and entered again. An entry that takes
  out what one company owes another counts for that only where it names both. A report lists one that does
  not, and it is entered again as well.
- **Tax on a profit that is set in bands.** The release before works out no tax on profit. An earlier state of
  this one charged the whole profit at the rate of the band it reached, which was too much. From this release on
  each part of it is charged at the rate approved for it, and nobody has to do anything for that. A return whose
  document was made before says that its figures changed and has the document made again. One that was handed in
  shows beside each line what it comes to now, and whoever answers for it decides whether it is amended.
- **What the books on Odoo do not hold.** A figure of a limit is given for certain only where the books hold
  every day it is counted over: every sort of record was read, no company is waiting to be confirmed, and
  they begin before the days that are asked about. Where they begin later, the limit and the duty to register
  say so and stay open. Whoever knows that nothing was sold before says it on the page of the company's books,
  month by month, and the figure is certain from then on. A limit passed by what is known stays passed.
- **A limit that was passed and left again.** The time to register counts from the first time it was passed
  with no registration after it. Falling back under a limit ends that duty only where an approved rule says
  so (`ends_when_below`). Such duties come on the list as not settled with the first night. Record the
  registration that followed, or have somebody who may decide it write down why nothing is owed.
- **A relief that began or ended inside a year.** The tax on the profit of that year has no figure and names
  the day, as it did for a rate that changed. The same goes for the share of a cost. A document that was made
  before is not changed.
- **Holidays.** A year counts as whole only where no list in the line of country, state and city is marked as
  not complete. The calendar names the list that is.
- **Stored files.** Reports, returns, packages and exports, and the files attached to a question to the
  assistant, lay on the disk as they are. From this release on every stored file is encrypted. What is
  older stays readable, `premier:upgrade` says how many there are, and `php artisan premier:seal-files`
  encrypts them once a backup has been taken: [RUNBOOK.md](RUNBOOK.md) §8.
- **Photographs and scans.** From this release on the words on them are read, in Arabic and in English. What
  was kept before stays unread until somebody asks for it: `premier:upgrade` says how many there are, and
  `php artisan premier:read-scans` has them read. [RUNBOOK.md](RUNBOOK.md) §11 says what is read well and
  what is not.
- **Malware.** Nothing scans what people upload until the scanner is switched on:
  [RUNBOOK.md](RUNBOOK.md) §10. What it finds something in is decided about by whoever holds
  `admin.decide_files`. That permission is new and given to nobody, so it is the owner until somebody else
  is given it.
- **The own books of a company that is not on Odoo.** Seven permissions of their own say who prepares,
  records, reviews, approves and exports entries, who reads the statements, and who sees the accounts marked
  as sensitive. The upgrade gives them to exactly the people and roles that read or wrote these books before,
  and to nobody else. `books.approve` is given to nobody: until an owner gives it, only an owner approves.
  From this release on an entry, a file or the word that nothing was booked counts once a second person
  reviewed it and a third approved it. An owner may say, for one company and with the reason, that one person
  does both. Whoever prepared an entry never approves it. What counted before goes on counting, is marked as
  from before this rule with no approver named, and leaves its month not verified until somebody approves
  that month as complete.
- **Whether those books are complete.** Each month says one of five things: no data, partial, not verified,
  agrees with its papers, approved. A profit, a tax base or a statement over months that are not verified is
  an estimate and says so. Say on the company's page what is to be expected in its books, or approve the
  months, to have them stand as final. How many entries a month has decides nothing.
- **Work somebody could not open.** Work given out earlier stays with whoever has it. Where they may not
  open what it is about, its words are withheld from them, or it leaves their list where it is about a letter.
  Give it to somebody else.
- **Expenses whose kind Odoo does not say.** It concerns Odoo 14 and 15 where a company made account types of its
  own, and it changes figures. Such an expense no longer counts as an operating expense: it stands beside them with its
  amount, and net profit is what it was. Operating expenses, the ratio of expenses to revenue and what a budget on
  expenses has used are lower by it. The Data Quality Center says for each company how much it is. Give the accounts a
  type in Odoo, or propose a kind under Finance, Expense accounts without a kind. That takes two people and two
  new permissions, `finance.classify_accounts` and `finance.approve_classification`, which no role is given.
- **Long files.** A register of more than 3,000 lines and a package of evidence are written by a worker, on the
  lane `exports`. Whoever asks is told so at once and finds the file among the exports when it is there. While no
  worker runs on that lane it waits.
- **Alerts about a target.** One that is open on the day of the upgrade is announced once more.
- **What may not be needed.** Parts of the centre can be turned off under Legal, Settings.

### The invoice lines that have to be read again

Where Odoo values stock as it sells, an invoice holds the cost of a sale as two further lines with the
same product and the same quantity. Earlier releases copied them as if they were sales, so a quantity
could be counted several times. Amounts were never touched by it: the two halves add up to nothing.

An ordinary synchronisation does not reach these lines, because nothing about them changed in Odoo, and
neither does a historical import. The comparison of the night does read them, and stops before step 4,
which is a person's to decide.

Finish the setup of the account first: `php artisan odoo:status --connection=<id>` has to say
`Synchronises: yes`. Then, in this order:

```bash
# 1. Where each account stands, and the next command with everything filled in. It asks Odoo nothing.
php artisan odoo:invoice-lines --all

# 2. Read the lines of one account again.
php artisan odoo:sync --connection=<id> --step=invoice_items --mode=reconcile

# 3. What would go. Where it names documents whose amount would change, stop and open one of them in Odoo.
php artisan odoo:invoice-lines --connection=<id>

# 4. Allow exactly the number that step 3 named.
php artisan odoo:sync --connection=<id> --step=invoice_items --mode=reconcile --allow-large-removal --at-most=<number>

# 5. Complete? The first answers 0 once quantities can be counted, the second compares the lines with Odoo's
#    and says `complete`, with the same number under Odoo and Mirror.
php artisan odoo:invoice-lines --connection=<id>
php artisan odoo:verify-completeness --connection=<id> --step=invoice_items

# To put a pass back: which there were, what would come back, and doing it.
php artisan odoo:mirror-repair --connection=<id> --table=invoice_items
php artisan odoo:mirror-repair --connection=<id> --table=invoice_items --undo="<marked at>"
php artisan odoo:mirror-repair --connection=<id> --table=invoice_items --undo="<marked at>" --apply
```

Administration, Synchronisation shows the same for an account under "Invoice lines", with a button for
step 2 and one for step 4. The phone's page of that name shows it too, and leaves both to the web.

What to compare with Odoo afterwards stands in
[v4/DEPLOYMENT_AND_ROLLBACK.md](v4/DEPLOYMENT_AND_ROLLBACK.md) §6.4.

- **Nothing is written to Odoo, nothing is deleted, and no quantity is divided by anything.** Odoo says
  what each line is. A line it does not return is marked as gone: it stays here and no figure counts it.
- **Step 2 usually marks nothing.** It ends with a number under "Refused". The cost lines are more than a
  quarter of what is held, and so many are never marked without being told. That is why there are steps 3
  and 4. In a small account, up to 100 lines are marked at once, and step 3 says that quantities can be counted.
- **What the commands answer.** Steps 1, 3 and 5 answer 1 for as long as something is open, which is no
  error. Steps 2 and 4 answer 0 also where they marked nothing: read what stands under "Refused".
- **After a pass was put back** step 1 asks for the lines to be read again. Go on from step 2.
- **How long it takes.** One request for each page of 200 lines, and one more: 501 for 100,000 lines.
  Step 1 names the number for the account and says how long an earlier pass took. It was never measured
  on a real Odoo.
- **A company that is archived.** Odoo is not asked for its lines, so a pass takes them for gone. Step 1
  names such a company and how many lines it has.
- **An Odoo before version 16** says in a field of its own which lines are the cost. It is asked for that one
  from this release on, so its lines are read again like those of any other. Where an Odoo does not say it,
  step 1 says so, the quantities stay unavailable, and the amounts are right all the same.
- **Down payments.** The same reading asks whether a line is a down payment, which is no goods. Until Odoo
  has answered, the quantities count every line and are estimates. An Odoo without the sales application
  has no such field: there step 1 says that nothing is left to do, and they stay estimates.
- **The lines of orders** are asked the same from this release on. The comparison of the next night brings
  the answer. To have it at once:
  `php artisan odoo:sync --connection=<id> --step=sales_order_lines --mode=reconcile`.
- **What was made before.** An answer of the assistant that names a quantity from invoices says by itself
  that quantities have been corrected since. A file that was made before the lines were read again keeps
  the quantities of its day. Make it again.

### Tax lines that are read again by themselves

Odoo posts a tax that is shared out between accounts, and one that the buyer owes and recovers, in several
parts, and writes on each of them the whole amount it was charged on. Earlier releases added that amount up
over the parts, so it could be counted more than once. And up to Odoo 18 it is written another way round
than from Odoo 19 on, so what sales were taxed on could come out below nought. The tax itself was right.

The migration `2027_04_08_092000` has the tax lines of an account read again from the beginning, once,
where a document has more than one line of a tax or where the account is on Odoo 18 or older. The next
synchronisation does it, and nobody has to start it. Administration, Synchronisation shows when it has
ended. Until then the amounts a tax was charged on are what they were before. A working paper or a return
that was made earlier keeps those of its day: make it again where they matter.

### Who may do what with tax

Tax was behind permissions that also open other things. It now has ten of its own, in a group called
Tax under Administration, and each can be given for every company or for named companies only. The
migration `2027_03_12_091000` gives them to whoever could already do the same, on the role where the
role had it and on the person where the person differs from the role.

| Whoever held | Is given |
|---|---|
| `finance.view_tax`, with `finance.view` | `tax.view_registrations`, `tax.view_exposure` |
| `legal.view_financial_exposure`, with `legal.view` | `tax.view_registrations`, `tax.view_exposure` |
| `legal.manage_obligations` | `tax.view_registrations`, `tax.prepare_calculations`, `tax.prepare_returns` |
| `legal.approve_actions` | `tax.view_registrations`, `tax.review_calculations`, `tax.approve_returns` |
| `legal.manage_entities` | `tax.view_registrations`, `tax.manage_registrations` |
| `admin.manage_settings`, and could open the tax page | `tax.manage_settings`, `tax.manage_registrations` |
| `reports.export`, and could read amounts of tax | `tax.export` |
| `legal.view` and none of these | nothing |

- **To read tax the old permission is still needed beside the new one.** `finance.view_tax` opens the tax
  pages of finance and `legal.view_financial_exposure` what is estimated, as before. An amount of tax
  needs `tax.view_exposure` besides, and a registration or a setting needs `tax.view_registrations`. To
  act on tax only the new one is asked for, so `legal.manage_obligations` and `legal.approve_actions` no
  longer do it.
- **Whoever opens the legal centre and has nothing to do with tax loses one page.** Where each company is
  registered was open to everybody with `legal.view`. Give `tax.view_registrations` to those who
  should go on seeing it.
- **Two people, always.** Whoever prepared a calculation or a return does not review or approve it, the
  owner included, and it makes no difference who asked for the approval. A business of one person can
  prepare both and approve neither until somebody else is given `tax.review_calculations` or
  `tax.approve_returns`. The review of a return takes another holder of `tax.prepare_returns`. Sending one to
  an authority, which is off as shipped, takes `legal.approve_actions` as well.
- **Changes that wait.** A registration, its number and dates, a company's tax number, how a tax is worked
  out, and whether a company's tax register is on or off are changed by asking, the first time included.
  Somebody else approves the change and only then does it count. That takes `tax.approve_settings`, which
  nobody is given: until the owner gives it, only the owner can approve, and a change the owner asks for
  waits for somebody else to hold it. What waits is shown on the page of what it would change, and a
  request that nobody answers goes on waiting until whoever asked takes it back.
- **Files.** A report, an export or a package with amounts of tax in it takes `tax.export` as well as the
  permission to export. One that is about tax is refused without it. One that is about something wider
  leaves its tax out and says so. The same figures are read on their pages without it.
- **What was kept before.** An annual report, a register or an answer of the assistant that names a tax
  registration or an amount of tax is closed to a reader who lacks the permission for it now, whenever it
  was made.
- **What is read without these.** That a company has a registration for some tax, and in the calendar the
  day it ends, though not which tax, its number or its state. A notice says no more than that to anybody.
  Tax certificates,
  penalties and the file on transfer pricing, which keep the permissions they had.
- **One thing is wider than before.** A registration can be written in the tax settings and in the company's
  own file, and one permission now covers both. Whoever could change it in one of them can ask for a
  change in the other. Neither counts until it is approved.
- **Advisers from outside** read what is assigned to them. An engagement that names the tax pages or the
  corporate file lets registrations be assigned, one that opens the accounts opens amounts of tax, and one that allows
  copies allows files with tax in them where either of the two is open.

### Who may open journal lines

The lines of the ledger have seven permissions of their own. The migration `2027_05_06_090000` adds them and
gives them to nobody: no role has them, and until an owner gives them only an owner opens what they guard.
Each can be given for one company, and is asked for the company of the line, also where two companies share
an account.

| Permission | Opens | Rests on |
|---|---|---|
| `finance.view_journal_details` | the lines behind a figure, an invoice or an amount of a group, each kind with the permission for that kind | `finance.view` |
| `finance.view_tax_journals` | lines on tax accounts, settlements and entries made by hand among them | `finance.view_tax` |
| `finance.view_stock_journals` | lines on the accounts named as stock valuation | `inventory.view_valuation` |
| `finance.view_cost_of_sales` | the accounts and lines behind cost of sales | `finance.view_expenses` |
| `finance.view_sensitive_accounts` | equity, owners' accounts, dividends, loans and their interest | `finance.view` |
| `finance.view_reconciliations` | the amounts where this platform is compared with Odoo, each with what the figure costs elsewhere | `finance.view` |
| `finance.export_sensitive_journals` | any of the above in a file | `reports.export` |

**Before you upgrade, look through who works with these, and give them what they need afterwards:**

- The trial balance, the general ledger, the balance sheet and the cash flow statement state every account.
  They are refused whole to whoever lacks one of the kinds, and the page says which permission is missing.
  The same holds for the figures of a group, the approval of an entry of a group, and the packages for an
  auditor and for the year.
- Profit and loss keeps the permissions it had. Without `finance.view_cost_of_sales` it states cost of sales
  as one amount and names no account behind it.
- An invoice is read as before. Its journal lines are a separate matter and take
  `finance.view_journal_details`.
- Where lines are left out, the page says how many and of which kinds, that the view may be incomplete, and
  gives no balance.
- A file asks again when it is taken, and a standing delivery each time it is sent.
- Name the accounts of stock and of loans on the accounts page. One that nobody named is of no kind: it is
  shown to whoever holds the permission of every kind for that company, and counted for everybody else.

### Who decides, and who counts as a second person

Nobody loses a permission by this. What changes is who may give some of them, and whose yes counts beside
what somebody asks for.

| What | Who does it from this release on |
|---|---|
| Giving a permission that decides: `legal.approve_actions`, `legal.approve_rules`, `legal.review_closing`, `legal.approve_closing`, `tax.review_calculations`, `tax.approve_returns`, `tax.approve_settings`, `finance.approve_consolidation` and `admin.recover_accounts`, be it by name, with a role, with a new account or for one company | An owner. Another administrator does not hand on the ones they hold |
| Setting the password of an adviser from outside, or of somebody who reaches a company, a legal entity or a permission the administrator does not, and bringing such an account back once it was closed | An owner |
| Changing the name, the sign-in name, the password or the role of somebody whose account is being recovered, or giving them a company, a permission, access to a legal entity or an engagement | Nobody, until the recovery is over. Taking something away is always possible |
| Opening the page of the queues, `/horizon` | Whoever holds `admin.manage_settings`. `admin.view_sync_health` still opens the page that says how old the figures are |

- **Before the first approval that takes two people.** Somebody who signs in with a password another person
  gave them is no second person beside that one until they have chosen their own, under My account. An
  owner who gave out the passwords therefore asks whoever is to approve beside them to do that first.
  Administration, Users says beside each name from whom the password is. Where an administrator who is no
  owner made somebody's account, the two of them do not count as two people whatever the password, and
  somebody else approves.
- **Who approves today.** Administration, Permissions shows who holds each of the nine, and how they came
  by it. Look through it once.
- **What is filled in.** The migration `2027_04_13_090000` reads from the audit trail who made each account
  and who set its password last. Where the trail does not say, both stay empty and nobody is refused
  anything for it.
- **Codes of the second factor.** A wrong one counts as a wrong password does, and the account is locked
  after as many of either. Each is good once: where two acts one after the other ask for a code, the second
  takes the next one. New recovery codes take the password and a code.
- **A second factor.** Each person switches it on for themselves, on the web under My account or on the
  phone under Settings. Nobody recovers somebody else's account without one.

### What is owed on a tax, and what is signed

No migration changes a figure. These are read otherwise from this release on, so a balance of tax can be
higher than it was the day before.

- **A payment of tax without its receipt** is kept and shown, and is taken off nothing until a document or
  the books show it. The tax ledger names each. Add the receipt there. Recording a payment, and saying that
  an entry of the books is a tax, take being able to see what is owed.
- **An entry of the books that is a tax.** Ties made before stay as they are. A new one counts at once where
  the entry comes to the tax, is posted on a tax account or has a document. Any other waits for a document or
  a second person. One entry can carry several taxes, each with its part of it.
- **A return the authority refused.** What it declared stays owed until something takes its place.
- **The cash forecast** counts fines and committed legal costs whatever part of the centre is off, and warns
  where an open entry may be a tax that is counted already.
- **What an authority owes back** is told apart from what is settled, and is in no total.
- **The bank and cash balance** counts everything posted on those accounts. Entries made in a general
  journal, such as an opening balance, used to be left out of it, so the balance and the cash forecast that
  starts from it change where there are any. The report of bank and cash accounts always showed them, on a
  row of their own.
- **Closing a period.** Only somebody with `legal.review_closing` can be named as its reviewer. Where the books
  are kept here, whoever read or accepted their figures neither reviews nor approves the close, and whoever
  set an amount of a tax on profit does not approve its return. A review or an approval that waits is to be
  given again where an explanation or its documents changed, and once after the upgrade for a close whose
  explanations have words or documents.

### Advisers from outside, and what a data room gives

- **An adviser's signature waits for the word of a colleague.** Somebody who may manage advisers says on the
  page of the adviser that the account is in the adviser's own hands, and how they know. That is neither whoever
  let the adviser in nor whoever asks for the signature. Do it for each adviser whose signature is wanted: until
  then none is asked for and none is taken, and a question that waits for one stays open and says so. Where only
  one person manages advisers, a second is given `legal.manage_advisors` first. What was signed before stays as
  it is and reads as signed before this was asked.
- **What is filled in.** The migration `2027_04_15_093000` reads from the invitations, the recoveries and the
  audit trail who let each adviser in. What a colleague says about an account is said by a person, so after the
  upgrade nobody has said it of any account yet.
- **What an adviser sees is assigned record by record.** An engagement says which kinds may be assigned and
  opens none of them. The migration `2027_05_08_090000` turns what every standing engagement had in hand into
  assignments: the records of open questions and the papers that were handed over. Nothing else is carried
  over, so until more is assigned an adviser finds their own pages, those records and nothing besides. Whoever
  manages an engagement is given one task to say what its adviser is to see, on the page of the engagement.
- **Totals are assigned by name.** The compliance score, the tax position, the thresholds, the picture of the
  risks, the file of the company, its governance, the law in force and each report count over the whole
  entity. Each is assigned by its own name, and is closed until it is.
- **What an adviser is told.** Of a question put to them, of work given to them, of their own account and of
  days in the records assigned to them, and of nothing else. Whether a matter is taken on is for the business
  to say, so what only an adviser had taken on waits for an answer again, and colleagues can be told of it once
  more.
- **Questions put to an adviser whose engagement has ended** are handed on to the next one where it opens the
  record, and taken back otherwise, within an hour of the upgrade. `php artisan premier:settle-adviser-questions`
  does it at once.
- **Papers in a data room that is open.** What a room gives holds the pages and what they are drawn with, and
  nothing else of the file. A paper that cannot be written out like that is not given any more: a PDF with a layer
  switched off or with a drawing that cannot be read, and a picture of more dots than [LIMITS.md](LIMITS.md)
  names. The log of the room says why when a guest asks for it. Look through the logs of the rooms that are
  open, and where such a paper is still wanted, record it once more, printed to PDF anew, and put that version in
  the room.
- **Redacted copies of privileged papers** are privileged with their paper from the upgrade on, with its day, its
  reason and the name of whoever marked it, and an open room stops giving them. A copy whose own mark somebody has
  lifted stays as it is. The audit trail has no entry of its own for this. Where such a copy is to go out,
  somebody who manages documents and may read privileged ones lifts its mark on its page.
- **Redacted copies that were made before** stay as they are. One that is to go out again is better made anew: a
  passage is found in more ways of writing it now, and the finished copy is read back in the same way.

### Which pages somebody is shown

A page that is not open to somebody is in no menu, search, widget or link of theirs. Who follows an
address to one is told which permission it needs and which owner to ask. Nobody's permissions change,
and no address of the server opens or closes.

A few pages asked for less than their own answer did, and opened on a refusal. They are offered now to whoever
can read them: Outlook, Subscriptions, Cash flow, What if and Reorder also need the permission to see the
dashboard (`dashboard.view`), with `dashboard.view_forecasts`, `sales.view_subscriptions` and
`finance.view_simulations` for the first, the second and the fourth. Payments need the permission to see what
is owed to the company or what it owes. A report, the matches and the entries of a group of companies need every
permission its amounts are made of. A role that is missing one no longer sees the entry in its menu; give it the
permission under Administration where the page is wanted.

### Papers, documents for an authority, and the key

- **Documents for an authority made before the upgrade.** Where a layout or a taxonomy puts a number or a name
  on record beside the lines, a document from before cannot say what stood in it. A filing that is not handed in
  yet asks for such a document once more, and for its review and approval with it. What was handed in stays as it is.
- **Layouts that were approved before.** One that fills a place with a number in it with noughts after the number,
  or with another figure or sign, makes no file and says which place. A new version of it puts the number on the
  right, or fills with spaces, and is approved as any other.
- **A sending that had no answer** keeps its filing from being sent again until its task is closed by whoever
  found out what became of it. Whoever approves the next sending is told of the first.
- **Papers read before.** A page nobody could unpack, and a table that was cut, are named once the paper is read
  again, on its page. Until then its text says what it said.
- **Papers held by the virus check** give their words to nobody while they wait, not on the page a copy is made
  from and not to the assistant. Where many wait, `premier:scan-files` goes round every five minutes.
- **The key.** `premier:reencrypt --check` looks at the files themselves and at those no record names, so it may
  count more than it did. Run it once after the upgrade, before an older key is taken away: RUNBOOK §8.

### The strategic center, and what it reads on the public web

The center is off after the upgrade and reads nothing. An owner turns it on, for the installation and then for
each company, under "Settings of the center" (`/strategy/settings`). Turning it off again stops all unattended work
at once and keeps what was recorded. What it may spend stands under "Budget", which sites are read or paused under
"Sources and research"; neither needs this file. The settings of the server, and what holds where one is left empty,
stand in one place: [v5/UPGRADE.md](v5/UPGRADE.md), section 6.

The digital presence of a company has no setting beside these. Which sites and channels are looked at follows from
the assets in its profile and from the competitors somebody confirmed, five of them at the most. A site of ours is
gone through about once a week, up to three sites a day; the days and amounts nobody can set are in [LIMITS.md](LIMITS.md).
Accounts and shops that show their figures only after a sign-in are never signed in to: their figures arrive as a
file somebody exported there, on the page of the channel.

### The workforce center

It comes in empty and off, for the installation and for every office. No employee is there, nothing begins by itself and nothing is paid. No setting has to be added; one more supervisor,
`supervisor-workforce`, works in the container `worker`, with up to 3 processes of 512 MB. [v6/UPGRADE.md](v6/UPGRADE.md) has the steps and what is different, and
[v6/OPERATORS_GUIDE.md](v6/OPERATORS_GUIDE.md) how it is turned on, watched, stopped and what it may spend.

### The connectivity center

It comes in empty and off, for the installation and for every company. Nothing is read from any provider, no figure of an older page changes, and nobody but an owner holds one of its 26 permissions. One more supervisor,
`supervisor-connect`, reads in the container `worker`. [v7/PERFORMANCE_AND_MIGRATION.md](v7/PERFORMANCE_AND_MIGRATION.md) says what the way does to a database in use and what each way back loses,
[v7/RUNBOOKS.md](v7/RUNBOOKS.md) what to do when something is not as it should be, and [v7/USER_GUIDE.md](v7/USER_GUIDE.md) how it is used.

## 6. Going back

What to do depends on what was recorded since the upgrade. Whatever it is, it is done with the new
release's code, and the old code comes last: with that one in place `migrate:rollback` answers 0, says
"Migration not found" for each and takes nothing back.

**Which release you come from decides what is lost.** Everything below about the legal centre is for an
installation that ran the release before it had one (`d61d8c7`). The release before this one (`fe8ed395`) has the
legal centre, the strategic center and the workforce center and goes on with all three, on the new schema or on its own: what is lost of the
connectivity center, and what is not, is in [v7/PERFORMANCE_AND_MIGRATION.md](v7/PERFORMANCE_AND_MIGRATION.md) §3.
The one before that (`d52fdb57`) has no workforce center: see [v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md](v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md) §3.
The one before that again (`fb44e9e6`) has the legal centre and goes on with it. What it does not have is what the
migrations from `2027_05_02_090000` on brought. While its images run it asks for none of the narrower rights
either: whoever may open the ledger there opens the entries of salaries, loans and shareholders again, and an
adviser from outside sees again every record of the parts they were engaged for. Close those accounts first
where that matters.

**Before any older release runs on this schema** stop the workers and run `php artisan premier:before-older-release --write`,
with this release's code. It sets aside what the older release has no word for: pieces of work about something it does
not have, and the requests, notices, conversations, permissions and waiting jobs of a center it does not have. An older release
opens the record behind each piece of work it lists: with one of them there, its lists of work and its control tower answer
with an error. `--to` says which release comes back. `--to=v6` is the one meant by itself, and sets aside what is of the
connectivity center alone. `--to=v5` sets aside what is of the workforce center as well, and `--to=v4` the work of the strategic center too.

For V5 and V4 a duty, an action or a plan that an AI employee has goes to the person who answers for it, because neither
knows an employee and would list it as nobody's. `premier:upgrade` brings the rest back under the numbers it had when this
release returns, permissions only to accounts that are still what they were. Every order of the workforce center keeps its number and finds its task again, and one whose task was
finished or handed on meanwhile follows it at the next look, within five minutes.

**Nothing worth keeping was recorded in the legal centre.** Go back to the old images, as
[RUNBOOK.md](RUNBOOK.md) §2 describes. The schema stays as it is, and the old release does not read
what is new in it. Its pages, its synchronisation and its workers ran on the new schema when that was
tried. In the legal pages the database refuses it what this release asks more for: closing a risk without
an approval, putting a rule in force that has no worked example, and putting a rule or a country's pack in
force while nobody has compared a text behind it with the official original. What it writes in the audit
trail carries no mark, and the check names it when the new release comes back. To take the schema back as
well, and the marks with it, do it with the new release's code, before the old images are up:

```bash
compose stop php worker scheduler
compose run --rm --no-deps php php artisan migrate:status     # the number of the last batch
compose run --rm --no-deps php php artisan migrate:rollback --batch=<n> --force
```

This removes every table that is new with what is in it. What the older release had is left as it was,
apart from the files. An older release does not open a stored file that this one has encrypted: every
report made and every file sent to the assistant since the upgrade, and the older ones too where
`premier:seal-files` was run. `main` hands such a file out as it lies, without a word, and no program
opens it. Make the report again, or put the files back from the backup of step 1, which leaves a file
that is there as it is: delete the encrypted one first. When this release comes back they open as before.

An older release has no malware scanner either. It offers a file that waits for one, or was set aside,
for download like any other. What this release had encrypted opens in no program there, but a file from
before the upgrade does unless `premier:seal-files` was run. So where a scanner has found something, destroy
it before you go back, under Administration, Files set aside.

On a host the same two commands follow `php artisan down` and `systemctl stop premier-horizon`, and
`php artisan config:clear && php artisan route:clear && php artisan view:clear` comes after them.

Going back undoes a migration with the code that is here now, whichever release ran it. The way back
of `2027_01_11_090000`, `2027_01_15_090000` and `2027_01_16_090000` was mended after they had been
released. Where they have already run nothing is run again and nothing changes until somebody goes
back, and then it is the mended way that is taken.

**Something was recorded that has to be kept.** Stay on the new schema, or export it first. No earlier
release has anywhere to put it.

**The database itself is in doubt.** Restore the backup from step 1, as RUNBOOK §4 describes. What waits
in Redis belongs to the database that goes, so `php artisan premier:after-restore --write` comes first
where the older release is to run afterwards: it has no such command. Where this release goes on, it comes
last, after `premier:upgrade` has brought the restored database up to it.

### Migrations that cannot be undone

Taking one of these back does nothing, or not everything it did. None of them stops a rollback.

| Migration | What stays | What then |
|---|---|---|
| `2026_12_30_090000`, `2027_02_01_090000`, `2027_02_03_092000`, `2027_03_10_090000`, `2027_03_12_091000`, `2027_03_13_094000`, and `2026_12_18_040000` before them | The permissions they added, and those the last two gave | Nothing. An older release does not ask for them, and taking a row away would take away what somebody was given |
| `2027_03_12_093000` | What answers, reviews and files that were kept ask for before they are read again: the permissions for tax | Nothing. Those permissions stay as well, so whoever was given them still opens what was kept |
| `2027_03_15_090000` | Nothing of what the demo data had answered under the name of a server | Nothing. The account is tested once more |
| `2027_03_03_090000` | The requests about planned cash that were answered, and those about what to buy. The plan or the decision no longer says which of them stands behind it | Nothing. What was decided stands. Coming forward again, a plan that still waits is asked about anew |
| `2027_03_10_092000` | Nothing: an approval about a group of companies is deleted, because the older release has no groups | Restore the backup to have it |
| `2027_03_24_090000` | A text that was compared since goes on reading as compared. With what, on which day and by whom is deleted | Restore the backup to have it, or compare the text again after coming forward |
| `2027_03_24_100000` | A place that was switched off stays marked as not in use, without who did it and why. The older release works out duties there as before | Nothing |
| `2027_03_24_150000` | Nothing: what was looked for and found is deleted. A source that was made of a page found stays, and no longer says so | Restore the backup to have both |
| `2027_03_14_091000` | A duty that came from a file, which now reads as entered by hand and has lost the title it was given | Restore the backup to have both |
| `2027_03_12_090000` | Nothing: what was given to somebody for named companies only is deleted | Give it again after coming forward. The audit trail says who was given what |
| `2027_01_03_090000`, `2027_02_18_090000` | Protected values are gone from stored traces of rules | Nothing, on purpose. The next evaluation writes a new trace from the facts on record |
| `2027_01_31_092000` | The extension `btree_gist` | Nothing. Unused, it does nothing |
| `2027_01_29_090000`, `2027_02_01_091000`, `2027_02_08_092000` | Stored files whose records went with the legal tables | They stay on the disk, sealed, with nothing naming them. Restore the backup to have both |
| `2027_04_02_090000` | Nothing: a name a taxonomy has for one part of a figure is deleted, because the older release gives a figure one name | Give it again after coming forward |
| `2027_04_02_091000` | Nothing: the layouts of an authority's own files are deleted. A file made in one stays, and no longer says which layout it is in | Restore the backup to have both |
| `2027_04_02_093000` | Nothing: what an authority's system answered about a filing and nobody had recorded as a decision is deleted. A decision on record stays | Nothing. The older release does not ask by itself |
| `2027_04_02_094000` | Room for a number of any length that an authority gave a filing. Cut short it would be the number of something else | Nothing. The older release reads it as it is |
| `2027_04_03_090000` | Files that were encrypted since, which now say nothing of it | The older release does not open them. This one knows them by how they begin, and `premier:seal-files` writes it down again |
| `2027_04_03_091000` | A file a scanner found something in and whoever brought it had let go of. Its record is deleted, because the older release knows no file that belongs to nobody. What a person decided about any such file is deleted too | Nothing. The file stays on the disk with nothing naming it, and the audit trail says who decided what, and when |
| `2027_04_03_092000` | Nothing: what each reading of a scanned legal paper noted about its pages is deleted. The words stay, and the file itself goes on saying which of its pages came from a picture and how sure each was | Nothing. Whoever wants it in the paper's list of readings has the paper read again after coming forward |
| `2027_04_03_093000` | Nothing: which pages of an official text are pictures is deleted, so nothing says any longer that they are missing from its words | Bring the file again after coming forward |
| `2027_04_14_090000` | Nothing: what somebody said about a contact that may be a company of the group is deleted | Say it again after coming forward |
| `2027_04_14_091000` | Nothing: reports of a group no longer say which days a part of them counts, or of which day a rate is | Ask for the report again after coming forward |
| `2027_04_07_090000` | Nothing: an address the settings of the server allow is no longer named on the page. The settings go on allowing it | Nothing |
| `2027_04_12_090000` | What an older Odoo does not say reads as something again: an unknown quantity and an unknown discount as nought, an unknown kind of account as current assets. A group of taxes that belongs to no company is deleted | Nothing. The older release stored them so |
| `2027_04_12_093000` | Nothing: that a key has no end date is deleted. The key goes on working | Nothing. The page says that no end is recorded |
| `2027_04_12_094000` | Nothing: a port that was allowed on the page together with its host is deleted, and an account that answers there is no longer read | Name the port in `ODOO_ALLOWED_PORTS` before going back |
| `2027_04_19_090000` | Nothing: how much of an entry each tax is and which document shows it is deleted, and the older release takes the whole entry for each. A tie that waited for somebody is taken off | Name the entries again after coming forward |
| `2027_05_02_090000`, `2027_05_02_091000`, `2027_05_02_092000`, `2027_05_11_090000` | Nothing: which kind somebody proposed and somebody else approved for an account whose expenses Odoo does not classify, that a kind was taken back, and who may do either, are deleted. The older release treats such an expense as it did before | Restore the backup to have it, or propose and approve again after coming forward |
| `2027_05_03_090000` | A rule that sorts a category under a brand no longer says for which Odoo account. Where two accounts had a rule for the same number the older one stays, for both | Look at the brands of categories after going back |
| `2027_05_05_090000` | Nothing: the seven permissions on books kept by hand are deleted with whom they were given to, for every company and for one | Coming forward again they are given to whoever reads or writes these books then. Give the rest again by hand |
| `2027_05_05_091000` | Nothing: who reviewed an entry, who has to answer for which company and which accounts are sensitive are deleted. Files that wait go back to being read only, and typed entries that never counted are deleted | Approve what waits before going back |
| `2027_05_05_092000` | Nothing: what was expected in these books, the balances papers showed, what was noted as missing and who approved a month as complete are deleted | Restore the backup to have them |
| `2027_05_06_090000` | The seven permissions on lines of the ledger, and whom they were given to | Nothing. The older release does not ask for them |
| `2027_05_08_090000` | Nothing: which record was assigned to which adviser, and how far, is deleted. The older release opens to each adviser every record of the parts they are engaged for | End the engagements for which that is too much before going back. Coming forward again only open questions and papers handed over become assignments: assign the rest anew, or restore the backup |
| `2027_05_09_090000` | Nothing: the approved addresses of an Odoo inside a private network, and the permission to approve them, are deleted. The older release refuses such an account | Approve them again after coming forward |
| `2027_05_10_090000`, `2027_05_10_092000` | Nothing: which turn of a report or a check was missed and made up for, and which was taken, is deleted | Nothing. The next turn comes on its day |
| `2027_05_10_091000` | Nothing: tasks about something outside the legal centre are deleted, because the older release knows no such task | Restore the backup to have them |
| `2027_05_14_090000` | Nothing: which accounts carry a tax is worked out again out of the taxes and the ledger | Nothing |
| `2027_05_13_090000`, `2027_05_13_091000`, `2027_05_13_092000` | Nothing: when the records of an account changed last and what the checks found are deleted. Both are worked out again | Nothing |
| `2027_06_01_090000` | The fourteen permissions of the strategic center, and whom they were given to | Nothing. The older release does not ask for them |
| `2027_06_01_091000` to `2027_06_25_090000`, but for the two below | Nothing: every record of the strategic center and of the research is deleted. Questions for approval and notices about them stay, and lead nowhere | Restore the backup to have them. Coming forward again the center is empty and off |
| `2027_06_03_091000` | What was spent on models and searches, which no longer says for which company. Budgets of a company are deleted | Nothing |
| `2027_06_17_090000` | A source the platform came upon by itself, which waits for somebody to propose it, reads as proposed. A look that ended in a way the older release has no word for reads as one that did not complete. Which hosts are official is deleted | Look at the proposed sources of each place before going back |
| `2027_07_01_090000` | Nothing: the eighteen permissions of the workforce center are deleted with whom they were given to, and so are the requests, notices, conversations, files and guardrail decisions that are about it | Give them again after coming forward |
| `2027_07_01_091000` to `2027_07_18_091000` | Nothing: every record of the workforce center is deleted, with its tasks and the budgets of its offices. Older work an employee had goes to the person who answers for it. What was spent stays, and no longer says for which office | Restore the backup to have them. Coming forward again the center is empty and off |
| `2027_08_01_080000` | Nothing: the 26 permissions of the connectivity center are deleted with whom they were given to, and so are the requests, notices, pieces of work, budgets, goals, saved questions and planned files that are about it | Give them again after coming forward |
| `2027_08_01_081000` to `2027_08_30_090000` | Nothing: every record of the connectivity center is deleted, with the rights to read that were entered, the new guardians and what they found. A matter that an older guardian saw as well stays, in the words of the older one | Restore the backup to have them. Coming forward again the center is empty and off |
| `2027_07_19_120000` | What was set aside for an older release comes back first, so that the step after it finds it | Nothing |
| `2027_04_13_090000` | Nothing: who made each account and who set its password last is deleted, because the older release asks neither. The audit trail keeps both | Nothing. Coming forward again they are read from the trail |
| `2027_04_15_090000` | A matter that only an adviser from outside had taken on, which waits for an answer again | Nothing |
| `2027_04_15_091000` | Nothing: why a question to an adviser was taken back is deleted. It stays taken back | Nothing |
| `2027_04_15_092000` | The mark of a redacted copy that is privileged with its paper | Nothing. It is lifted on the page of the copy |
| `2027_04_15_093000` | Nothing: what colleagues said about an adviser's account, and on which word a signature rests, is deleted. The signature stays, and the audit trail says who spoke for whom, and when | Say it again after coming forward |
| `2027_02_12_090000` | A role for somebody from outside, where an account holds it | Give the account another role. The roles nobody holds are gone |
| `2027_02_12_091000` | Nothing: an engagement of an adviser that has not begun yet, or was taken back before it began, is deleted, because the older release would open it at once | Record it again after coming forward |
| `2027_03_20_090000` | Nothing: an entry somebody typed into a company's own books, and somebody's word that nothing was booked in a month, are deleted, because the older release knows only entries that came in a file. Those stay | Restore the backup to have them |
| `2027_03_20_092000` | All that it made, where a company that is not on Odoo has a return, a payment, a closing or a calculation of its own. It goes with those tables when they are taken back as well, up to one function nothing calls any more | Nothing |
| `2027_03_21_090000` | Nothing: the exchange rates an authority published, and who approved them, are deleted. A limit or a tax in another currency than the books has no figure then | Restore the backup to have them, or record them again after coming forward |
| `2027_03_21_100000` | Nothing: what somebody recorded for each place a profit is divided between is deleted. The rule that divides it stays, and the older release does not work by it | The same |
| `2027_03_21_110000` | A credit for tax paid in another country, which no longer says in which, on what income and with which paper. It comes off the tax in full then, also where a rule lets less of it count | Take such a credit off the register before going back, and record it again after coming forward |
| `2027_02_07_096000`, `2027_02_13_090000` | Conversations with the assistant about a legal entity, which no longer say so | An older release shows them to whoever asked, also where that person has lost the company since. Delete them first: `delete from ai_conversations where legal_entity_ids <> '[]'` |
| `2027_02_14_090000` | Tasks that the legal officer opened, which no longer say who opened them | Nothing |
| `2027_01_16_090000`, `2027_02_02_091000`, `2027_02_03_091000`, `2027_02_04_095000`, `2027_02_06_093000`, `2027_02_07_092000`, `2027_02_10_094000`, `2027_02_12_093000`, `2027_02_14_091000`, `2027_03_27_090000` | Nothing: tasks of a kind the older release does not know are deleted | Restore the backup to have them |

After going back to `main` the schema is the older one but for this. The extension `btree_gist` and the
function `premier_a_part_is_of_the_same_books` may stay, and do nothing. Three lists of allowed words stay as
long as this release made them, because records with the new words may stand there: the kinds of task, the
kinds of rule, and what happens to an approval. The kinds of rule, the topic of a pack, the kind of a source
and what a look at it came to are asked of new records and not of those that are there. The older release
uses the words it knows and works with each of them.

## 7. What was rehearsed, and what was not

Between 22 and 24 December 2026, on PostgreSQL 16, on one development machine where a line names no other, and with invented records.

| Rehearsal | What was run | What came of it |
|---|---|---|
| From the release before the legal centre, with trading in it (102 tables, 306,002 rows) | `premier:upgrade --dry-run`, `premier:upgrade`, `premier:upgrade` | The dry run changed nothing. 126 migrations in 3.9 seconds. Every row of the older release read the same afterwards, apart from the one entry the upgrade writes in the audit trail. The second run found nothing to do |
| The same, back and forward | `migrate:rollback --batch=2`, `premier:upgrade` | 1.3 seconds back. The schema was the older one again, line for line, apart from the extension `btree_gist`. Forward again without an error |
| Back with the legal tables full: 153 of the 169 new tables held records, 6,275 rows | `migrate:rollback --batch=2`, `premier:upgrade` | At first six migrations could not be undone with records in place and stopped the rollback half way. They were repaired, and then all 126 went back in 1.2 seconds and forward again in 3.3 |
| Backup and restore drill of a database with the legal centre in use | `scripts/backup.sh`, `scripts/restore.sh` | Taken in 1.7 seconds and verified in 8: 272 tables and 97 stored files |
| What a restore leaves behind: 6 jobs, 7 held places, 2 sessions, 226 telephones signed in, 3 pieces of work under way | `premier:after-restore`, `premier:after-restore --write`, `premier:after-restore` | The first changed nothing. The second put all of it away in half a second and left the workers' own records. The third found nothing |
| From `main` at `d61d8c7`, with invented records in 127 of its 128 tables: 44,358 records | [`tools/upgrade/rehearse.sh`](../tools/upgrade/rehearse.sh): `premier:upgrade --dry-run`, `premier:upgrade` twice, `migrate:rollback --batch=2`, `premier:upgrade` | 208 migrations in 6 seconds, back in 2 with records in 338 of 341 tables, forward again in 6. After every step each record of `main` was the same, apart from two duties that are worked out again, the description of one permission, and the day on which Odoo was last asked for eight kinds of record, which it is asked for again |
| From the release before this one, `fb44e9e6`, with records in 336 of its 341 tables: 68,183 records | the same script with that commit named | 18 migrations and all they lead to in 1.2 seconds, back in 0.4 with records in 349 of 353 tables, forward again in 0.8. After every step each record was the same, apart from two duties that are worked out again. The older release answered all of its 201 addresses on the new schema |
| From each of these two in containers, on machines of GitHub's: the older release built and started, with 426 records in the tables of `d61d8c7` and 866 in those of `fb44e9e6` | [`tools/upgrade/containers.sh`](../tools/upgrade/containers.sh) with each commit: what [v4/DEPLOYMENT_AND_ROLLBACK.md](v4/DEPLOYMENT_AND_ROLLBACK.md) says for Docker, and each of its three ways back | From both every step answered 0 and every record was there after each. The upgrade itself took 4 seconds from the first and 1 from the second. After every start the release that ran answered from outside and knew the owner by the sign-in from before. The new release wrote down no error |
| From `d61d8c7` with trading of six years in two Odoo accounts: 8.0 million records, 3.4 GB | `rehearse.sh` with `FROM` | 28 seconds, 9 of them for the migrations and the rest for the first evaluation of 24 legal entities, which a server leaves to its workers. Back in 3, forward again in 29. Two migrations build an index over ledger lines and lines of orders, in 1 or 2 seconds each. No other works through the lines of trade |
| From `fb44e9e6` with the same trading and its legal centre in use: 8.3 million records, 3.4 GB | `php artisan migrate --force` on a copy, as `tools/bench/against.sh` does it | All 18 migrations in 2 seconds. The figures that are worked out beforehand come with the first reading after it |
| A backup of that database, at an earlier state of this release | `scripts/backup.sh`, `scripts/restore.sh` | 2 minutes 39 seconds and 254 MB, and the drill 1 minute 46 seconds |
| What everybody could do before, asked again afterwards: each of the 370 addresses of `main` at `d61d8c7`, by the owner, by one person of each role, by one who holds every permission, by one who holds none and by one who holds only what the address asks | `tools/release/walk.sh` | Nobody is shut out of an address or refused what they were given before, and nothing they were told is gone, but for 43 differences that were decided. Each stood in `tools/release/on_purpose.json` with its reason, which is about the release before the present one and begins anew with each (`git show d52fdb57:tools/release/on_purpose.json`). One table of the older release held no record to ask for: what an authority registered of a decision |

The way to the strategic center, back and forward again has its own table: [v5/PERFORMANCE_MIGRATION_AND_ROLLBACK.md](v5/PERFORMANCE_MIGRATION_AND_ROLLBACK.md) §4.
So has the way to the workforce center, from both releases before it: [v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md](v6/PERFORMANCE_MIGRATION_DEPLOYMENT_ROLLBACK.md) §5 and §6,
and the way to the connectivity center, from V6 and from V5: [v7/PERFORMANCE_AND_MIGRATION.md](v7/PERFORMANCE_AND_MIGRATION.md) §4.

[v4/DEPLOYMENT_AND_ROLLBACK.md](v4/DEPLOYMENT_AND_ROLLBACK.md) §8 has every rehearsal from `main`, and
what of it could not be tried.

Not rehearsed: on your server, on a copy of your own data, or while people are working.
