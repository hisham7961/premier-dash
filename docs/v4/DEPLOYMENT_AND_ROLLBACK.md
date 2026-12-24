# From `main` to this release, and back

The way of an installation that runs `main` at `d61d8c7` to this release, step by step, and the ways
back. After it come the Odoo accounts, the one that is there and a second one, and the one thing the
upgrade itself does not do: the invoice lines that were imported before quantities were corrected have to
be read again.

Every command here was run on 23 December 2026 with invented records, from a checkout of `d61d8c7` to
this release and back, except those that section 8 names: over scratch databases on a development
machine, and sections 1, 2, 4 and 7 in containers as well, on a machine of GitHub's. **None of it has
been run on your server or on your own data.** Nothing here writes to Odoo, and nothing here is started
by the platform by itself.

| You want to | Read |
|---|---|
| know what the release needs and what `premier:upgrade` does | [UPGRADE.md](../UPGRADE.md) §1 and §4 |
| prepare, days before, and rehearse it with your own data | 1 |
| do it with Docker, or on a host | 2, or 3 |
| see that it worked | 4 |
| see that the Odoo account goes on, add a second one, or find out why one is refused | 5 |
| have quantities that can be trusted | 6 |
| go back | 7 |
| know what was tried, and what could not be | 8 |
| know what the platform holds back on purpose, and change it | 9 |

---

## 1. Before the day. Nothing changes yet

### 1.1 The new release beside the old one

The old release's own `scripts/backup.sh` takes the database and leaves the stored files out. So the
backup is made with the scripts of the new release, from a second checkout. The running installation
stays as it is.

```bash
cd /var/www/premier
git fetch origin
git worktree add ../premier-next <tag>
```

`<tag>` is the tag of the release or, where none was made, the commit of `main` that is deployed. It is
the same one everywhere below. No tag was made for V4: the owner's report names the commit.

### 1.2 The settings

```bash
# What the new release knows and your file does not have. On a host: backend/.env and backend/.env.example.
comm -13 <(grep -oE '^[A-Z_0-9]+=' .env.prod | sort -u) \
         <(grep -oE '^[A-Z_0-9]+=' ../premier-next/infrastructure/.env.prod.example | sort -u)
```

Only one of them should be set before the upgrade:

```bash
printf 'AUDIT_SEAL_KEY=%s\n' "$(openssl rand -hex 32)" >> .env.prod
```

The audit trail is marked with it from the first entry of the new release on. Left empty, the marks are
made from `APP_KEY`, and setting it later means that the earlier ones have to be read with the older
key ([RUNBOOK.md](../RUNBOOK.md) §8). Keep a copy of `APP_KEY` and `AUDIT_SEAL_KEY` away from this
server and away from the backups. All the others may stay empty, and each then leaves off what it is for.
Only the reading of scans is on in the containers until `TEXT_RECOGNITION` says `false`. Leave
`CLAMAV_ADDRESS` empty unless a scanner answers there ([RUNBOOK.md](../RUNBOOK.md) §10): with an address
nobody answers at, no paper and no file sent to the assistant opens for anybody.

On a host, four things outside the repository besides:

- What reads the words on photographs and scanned pages, in Arabic and in English:
  `sudo apt-get install -y --no-install-recommends tesseract-ocr tesseract-ocr-ara poppler-utils`. The
  images bring it. Without it nothing stops, and every such file says that nobody has read it
  ([RUNBOOK.md](../RUNBOOK.md) §11).
- `/tmp` lies in memory and not on the disk, because a file that is encrypted on the disk lies there in
  the clear while it is made, printed or read: `tmpfs /tmp tmpfs size=1g,mode=1777 0 0` in `/etc/fstab`,
  then `mount /tmp`. PHP and the workers use it from their next start, which is in section 3. The
  containers have it from the Compose file.
- nginx takes longer headers from PHP. Put the two lines `fastcgi_buffer_size 16k;` and
  `fastcgi_buffers 8 16k;` from `infrastructure/nginx/premier.conf` into your own file, then
  `nginx -t && systemctl reload nginx`.
- The unit file of the workers names no lane, and stays as it is.

With Docker, `LITELLM_MASTER_KEY`, `LITELLM_SALT_KEY` and `LITELLM_DB_PASSWORD` must not be empty either,
also where the model gateway is never started. Compose reads the whole file before it does anything, and
with one of them empty it refuses every command (tried with Compose 5.8.1). That is so in `main` as
well, so an installation that runs in containers has them already.

### 1.3 A backup, and proof that it can be restored

With Docker:

```bash
export PREMIER_ENV_FILE=/var/www/premier/.env.prod
export COMPOSE_FILE=/var/www/premier/infrastructure/docker-compose.prod.yml
```

On a host:

```bash
export PREMIER_ENV_FILE=/var/www/premier/backend/.env
export PREMIER_STORAGE_DIR=/var/www/premier/backend/storage/app
```

Then the same for both:

```bash
BACKUP_PUBLIC_KEY=age1... bash ../premier-next/scripts/backup.sh /var/backups/premier
BACKUP_IDENTITY=premier-backup.key bash ../premier-next/scripts/restore.sh /var/backups/premier/premier-<stamp>.sql.gz.age
```

The first writes five files and answers 0. The second restores them into a scratch database, compares
every table and every stored file, throws the scratch database away and has to end with
`Restore verified: ... everything in the manifest present as expected.` Copy the five files to another
machine. The private key is not kept on this server: bring it for the drill and take it away again.

With Docker the tools of the database's own container are used, whatever this machine has, because
`COMPOSE_FILE` is set. On a host they are the installed ones, and where `pg_dump` is newer than the
server the first command answers 3 and takes nothing: an older server cannot read back what a newer one
writes. Put the tools of the server's own release first in `PATH` then.

### 1.4 What would be done

With Docker, build the images first. The old release goes on running meanwhile:

```bash
export GIT_SHA="$(git -C ../premier-next rev-parse HEAD)"
next() { APP_VERSION=<version> docker compose -f ../premier-next/infrastructure/docker-compose.prod.yml --env-file .env.prod "$@"; }
next build
next run --rm --no-deps migrate php artisan premier:upgrade --dry-run
```

On a host:

```bash
cd ../premier-next/backend
composer install --no-dev --optimize-autoloader
cp /var/www/premier/backend/.env .env
php artisan premier:upgrade --dry-run
```

It names the migrations, the permissions and the roles that are new, and what of it cannot be taken
back later. It changes nothing: every row of the database was the same afterwards. Where it answers 2,
the sentence above says what has to be put right first.

Use `../premier-next` for nothing else but this and 1.5. The certificate, the backups and the settings are
in the first directory, and that is where the new release will run.

### 1.5 Once on a copy of your own data

Everything in this document was tried with invented records. What your own records do, only a copy of
them shows. The upgrade does not ask for this. It finds days before what would otherwise stop it on the
day.

It takes a computer with PHP 8.3 and the extensions of the platform, PostgreSQL 16, a Redis, git, `psql`
and `age`, and free disk of three times the database. An installation on a host has all of it, and this
can run there while people work. One in containers does not have it outside of them. Take the five files,
the private key and the `APP_KEY` to a computer that does, with a checkout of the release,
`composer install` in its `backend` and a `backend/.env`. Until the last line below that computer holds a
readable copy of the business.

```bash
cd ../premier-next
BACKUP_IDENTITY=premier-backup.key bash scripts/restore.sh \
  /var/backups/premier/premier-<stamp>.sql.gz.age premier_own_copy
PGUSER=postgres PGPASSWORD=... FROM=premier_own_copy bash tools/upgrade/rehearse.sh; echo "answered $?"
dropdb -h 127.0.0.1 -U postgres premier_own_copy
```

`PREMIER_ENV_FILE` is the one of 1.3, or the `backend/.env` of the other computer. The third line works on a
copy of that copy. It brings it to this release, lets the old release answer everything on the new schema
that can be asked without naming a record, goes back and forward again, and after every step it compares
every record with what it said before. No mail, no notice and no request to anybody leaves the computer,
no Odoo is asked, and neither the database nor the workers of the installation notice it. It ends with
`Rehearsed from d61d8c7 to ... and back.` and 0, or with the first step that was not as it should be and
what that step said. With 8 million records it took seven and a half minutes here.

## 2. The day, with Docker

Choose an hour without work, and see in Administration, Synchronisation that no run is under way.

```bash
cd /var/www/premier
compose() { docker compose -f infrastructure/docker-compose.prod.yml --env-file .env.prod "$@"; }

# 1. Close the door, and let the workers finish what they have in hand. They get 60 seconds.
compose stop nginx scheduler worker

# 2. The backup you would go back to, now that nobody writes. The variables are those of 1.3.
BACKUP_PUBLIC_KEY=age1... bash ../premier-next/scripts/backup.sh /var/backups/premier

# 3. The code and its version. Write the old two down: they are what you go back to.
git rev-parse HEAD; grep '^APP_VERSION=' .env.prod
git checkout <tag>
sed -i 's/^APP_VERSION=.*/APP_VERSION=<version>/' .env.prod
unset COMPOSE_FILE

# 4. Do it. The old containers are only stopped: where this answers anything but 0, go to 7.
compose run --rm --no-deps migrate php artisan premier:upgrade; echo "answered $?"

# 5. The new release, with the images that were built in 1.4.
compose up -d --no-build
compose ps
```

The workers are stopped because the old release writes entries into the audit trail that carry no mark.
Where it goes on writing after the new release has marked the first one, those entries are named by
`premier:check-audit-trail` as not written by this application, every time it is run.

## 3. The day, on a host

```bash
cd /var/www/premier/backend

# 1. Close the door with the old release, stop its workers, and stop the clock. While the page says
#    that the platform is down, nothing scheduled runs either.
php artisan down --render="errors::503"
systemctl stop premier-horizon

# 2. The backup you would go back to, now that nobody writes. The variables are those of 1.3.
BACKUP_PUBLIC_KEY=age1... bash ../../premier-next/scripts/backup.sh /var/backups/premier

# 3. The code. Write the old commit down: it is what you go back to.
git rev-parse HEAD
git checkout <tag>
composer install --no-dev --optimize-autoloader
php artisan config:clear && php artisan route:clear && php artisan view:clear

# 4. Do it. Where this answers anything but 0, go to 7.
php artisan premier:upgrade; echo "answered $?"

# 5. The pages, the caches, and open again.
npm ci && npm run build
php artisan config:cache && php artisan route:cache && php artisan view:cache
systemctl restart php8.3-fpm
systemctl start premier-horizon
php artisan up
```

Without `npm run build` the sign-in page answers 500, because the old release's pages are not those the
new one asks for. That was seen here. The build itself was not run.

## 4. What to look at afterwards

With Docker put `compose exec php` in front of each. On a host, stand in `backend`.

| Command | What it has to say |
|---|---|
| `php artisan premier:health` | `database and redis are reachable` |
| `php artisan horizon:status` | `Horizon is running.` With Docker: `compose exec worker` |
| `php artisan horizon:supervisors` | One line for each group of workers in section 5 of [LIMITS.md](../LIMITS.md), each `running`. **legal** and **reading** are new. An old unit file or an old worker that goes on running does not serve them, and then nothing in the legal centre is ever worked out and no scan is read |
| `php artisan schedule:list` | About 50 lines, `premier:evaluate-obligations` and `premier:seal-audit-trail` among them |
| `php artisan premier:heartbeat --check` | How many seconds ago the clock ran. Answers 1 where it has stopped |
| `php artisan premier:evaluate-obligations` | How many legal entities were queued. The upgrade has done it once already, and the night does it at 03:20 |
| `php artisan queue:monitor redis:legal` | It goes down to 0 within a minute of the line above. Where it stays, no worker serves that lane |
| `php artisan premier:check-audit-trail` | `Nothing in the audit log was changed or removed.` The entries from before the upgrade are counted as such |
| `php artisan premier:seal-files --check` | How many stored files are from before every stored file was encrypted. They stay readable. `php artisan premier:seal-files` encrypts them, once there is a backup, while people work. Do it when you are sure that you stay: the old release does not open what it has encrypted (7) |
| `php artisan premier:read-scans --check` | That scans are read here, in both languages, and how many were kept unread before. Without `--check` it has fifty of those read, the newest first, while people work. It answers 1 where the programs of 1.2 are missing |
| `php artisan odoo:status --all` | For each account `Synchronises: yes`, also for one that was being read before, or `NO` with the step it stands at: see 5.1 |
| `php artisan odoo:invoice-lines --all` | Whether quantities can be trusted: see 6 |

`GET /up` answers 200. Then sign in, open one page of sales and one of finance, and compare the two
figures you know best with what you wrote down before. The upgrade changes no amount.

What is left for a person is in [UPGRADE.md](../UPGRADE.md) §5: permissions, and duties that `main` called
met on evidence nobody had accepted, which are under review now. `premier:upgrade` said how many. When all
of it is well, take the second checkout away: `git worktree remove --force ../premier-next`.

---

## 5. The Odoo accounts

### 5.1 The account that is already here

It goes on being read, and nobody has to press anything. What this release wants to know of an account
besides, above all what its user may do in Odoo with every kind of record, the platform asks by itself
with the next reading, and every quarter of an hour again until Odoo has answered. That needs the clock
and the workers. An address that stands only in `ODOO_ALLOWED_HOSTS` on the server goes on counting, and
the page says that it comes from there.

```bash
php artisan odoo:status --all                       # Synchronises: yes, for each
php artisan odoo:verify-readonly --connection=<id>  # each kind of record with its four rights, asked now
```

**Some records are read again from the beginning by themselves** with the first readings after the
upgrade, because more of each is kept now: tax lines, where a document has more than one line of a tax or
the Odoo is older than 19, and what an older Odoo has under another name, such as its moves of stock.
[UPGRADE.md](../UPGRADE.md) §5 names them and says what their figures are meanwhile. The invoice lines of
section 6 wait for a person all the same, whatever the version: so many lines are never marked as gone
without somebody's word.

As long as something is still to be asked, `odoo:status` and the account's page add a note: *"This account
was read before the last upgrade and goes on being read."* It goes when Odoo has said that the user of the
account may change nothing.

**Where that user may change something**, the account is read all the same, and the step "Confirm
read-only access" stays open and names it, for example `res.partner: write, create, unlink`. Take those
rights away in Odoo and test again. The platform refuses to send a change in any case. The right is asked
about because anybody else who had the key could use it.

**Where Odoo refuses the account**, because its key has expired for example, it stops, and from then on it
is held to what is asked of a new one. In Administration, Odoo connection, choose the account: the box
"What is left to do" names the next step and carries its button, and 5.3 says what each refusal means.

To ask at once, press "Test the connection" there, or on the server
`php artisan odoo:test-connection --connection=<id>`. It sends reads and nothing else. When it says that
Odoo answered, a second reading begins by itself: what kinds of record there are, which companies, and for
each of the 36 kinds whether this user may read, write, create and delete. That takes a minute or two and
needs the workers.

### 5.2 A second account

Each account has its own address, key, companies, clock and errors, and a record number that both use
stands for two different records. Books, taxes and legal figures of two accounts are never added together
outside an approved consolidation. The pages of sales and finance show one company, unless somebody who
may view companies together chooses several. That is a simple combined view and no consolidation: what
the companies sold to each other is still in it.

In Odoo first: a user of its own for this platform, who may only read, and who may see those companies
only that are to be copied. **Every company this user sees is copied**, unless it is archived in Odoo. Then
an API key made **by that user, in that very database**. On Odoo Online the
subscription has to be one that allows the external API ([ODOO_INTEGRATION.md](../ODOO_INTEGRATION.md) §9,
step 0). For an Odoo before 19, note the login of that user and the name of the database as well.

| On the page | What it does, and what to look for |
|---|---|
| Authorised hosts: type the name of the server, Authorise | One full name, such as `example.odoo.com`, or the whole address of that Odoo. Not a pattern, not a number, not a name that exists only inside your network. It is reached over HTTPS. A port other than 443 is given beside the name, and is then open on this host and on no other |
| Add an Odoo account: its name here, its address, a database name where one is needed | The account is made switched off and on demo data, so nothing is asked yet |
| Approve this host | The installation may reach the address, and now this account may too |
| Install a key | The key, the day it ends where Odoo shows one, the login where the Odoo is older than 19, and your own password. From Odoo 18 on that day is at most 90 days ahead for an ordinary user, unless an administrator of Odoo allowed more. Odoo 17 and older show none, and none is asked for. Of the key only the last four characters are ever shown again |
| Test the connection | It asks the server which Odoo it is, and an account left on Automatic goes over to a protocol that Odoo has. See 5.3 where it is refused |
| Protocol and version: look, and choose nothing | What the account speaks, which version the server says it is, and what each protocol answered. "What is different in this release of Odoo", below it, names what that Odoo does not say. Each such figure is shown as not known |
| Go live | Before the first synchronisation. Records of the demo data that were read before stay in the copy until they are deleted |
| Choose which companies appear here: opens Administration, Companies | Every company of the account is there, and shown. One that is taken out with the switch leaves every page, report, file and notice, for everybody. Nothing of it is deleted, and its records go on being copied. The last company cannot be taken out |
| Switch this account on | The clock begins to read it |
| Open synchronisation: the full import | As the owner. Somebody else is told that there is no such account until a company of it has been given to them |

Which protocol, by version:

| Odoo | Protocol | What the account needs | How far it was tried |
|---|---|---|---|
| 19.0 | JSON-2 | the key | From the first request to the last copied line, with invented answers. The owner's own installation reads one: Enterprise, on Odoo Online |
| 20.0 and 20.1 | JSON-2 | the key | In parts, with invented answers |
| 14.0 to 18.0 | JSON-RPC, or XML-RPC | the key, the login of its user and the name of the database | 17.0 over JSON-RPC and 15.0 over XML-RPC from the first request to the last copied line, the others in parts, all with invented answers |

Where Odoo runs, on Odoo Online, on Odoo.sh or on a server of your own, and whether it is Community or
Enterprise, changes neither the protocol nor the steps. What Community does not have is left out and not
reported as an error. **None of these but the one named was ever read for real:** there is no Odoo in the
place where this was built. Going live with anything but 19.0 over JSON-2 therefore asks a second time.
What each release calls by another name is in
[v3/ODOO_COMPATIBILITY_MATRIX.md](../v3/ODOO_COMPATIBILITY_MATRIX.md).

- **The version** is asked of the server by the test, which every Odoo answers before anybody signs in. A
  version you enter yourself counts only until then, and where the two differ the page says so. Where
  something in front of the server holds the question back, the version stays not known. That stops nothing
  once the account can sign in.
- **The protocol** is best left on Automatic. One you chose by hand is never changed by the platform, and
  one that the version does not have is refused.
- **The end of a key** is decided by Odoo. Keys of 17.0 and older have none. From 18.0 on it is a day, at most
  90 days ahead unless an administrator of Odoo allows more. The platform reminds of it 30, 14, 7 and 1
  days before.
- **The name of the database** is usually the first part of the address on Odoo Online. On your own server it
  is what the page `/web/database/selector` lists, where that page is allowed.

**What to try with the second account before you trust it:**

1. Test the connection of the first account again. It has to be as before.
2. `php artisan odoo:status --all`: two accounts, each with its own steps and times.
3. `php artisan odoo:verify-completeness --connection=<id>`: every kind of record `complete`.
4. Open a page of sales, choose one company of the second account and compare one month with Odoo itself.
5. Sign in as somebody who was given only the companies of the first account. Nothing of the second is
   there, neither in lists, nor in search, nor in exports.

### 5.3 Why it is refused

The test names what answered and the step that puts it right. Nothing was read in any of these cases,
and what was copied before stays. **HTTP 303** is a redirection: something answered with another address
in place of data. The platform never follows one, because that could carry the key to a server nobody
approved. Where the redirection points tells them apart.

| What the test says | What it is | What to do |
|---|---|---|
| Odoo redirected to its login page | 303 to `/web/login`. The key does not open this database: made in another one, by another user, revoked or expired | Make a key in this very database, as the user of this platform. Address and database name are right |
| Odoo asked which database to use | 303 to `/web/database/selector`. The server holds several and the request named none | Fill in the database name. The key is right, and a new one changes nothing |
| Something in front of Odoo answered | 303 to another host: a sign-in portal, a gateway, a maintenance page | Look at what stands before that address, or give the address behind it. The key was not sent on |
| Odoo sent a redirect instead of an answer | 303 to somewhere else on the same server | Look at the address, then the key |
| A redirect with nowhere to go | 303 that names no destination. A working Odoo does not do that | The address is not that of an Odoo |
| Odoo does not know the database name sent with the request | JSON-RPC and XML-RPC say so when the name is wrong | Correct the name. The key is not the reason |
| The version of this Odoo does not have the protocol it was asked in | An Odoo before 19 was asked over JSON-2. The server itself said which version it is | On Automatic: give the login, and the name of the database, and test again. The account then goes over by itself. If it does not, Protocol and version shows for each protocol why: the name of the database is wrong, or the login and the key do not belong together. Chosen by hand: choose another |
| Nothing at this address knew the request | A 404, and no word from the server about an older version. Three reasons look the same | Look at the address, then the database name, then the version: before 19 there is no JSON-2 |
| Odoo did not accept the API key | 401, or a refused sign-in over the older two, which check database name, login and key together | JSON-2: a new key. JSON-RPC and XML-RPC: the login first, then the key |
| The integration user may not read what was asked for, The integration user may not read that company | The key is right, and its user lacks a right in Odoo | Give that user the right to read, or let it see that company. It never needs a right to write |
| Something in front of Odoo answered instead of Odoo | A web page came back with 200, or 502 or 503 | Wait and try again. It is no reason to change the key |
| The server address could not be resolved, The server refused the connection, The server's certificate could not be verified | As they say | The address, the server, the certificate. The key was not sent |
| The server address is not authorised on this installation, The address is not approved for this account | One of the two yeses is missing, or the port in the address is not open on that host. The words say which | The box on the page has the button, and takes the port along |
| The server address leads into a private network | The name belongs to a machine inside a network, not on the internet | Give the address at which Odoo is reached from outside. Authorising this one changes nothing |
| This account has no API key | None was installed. Where the page shows its last four characters all the same, the key cannot be opened with the `APP_KEY` this server has. That is so after a restore with another one | Put the right `APP_KEY` back, or install the key again |

With a command: `php artisan odoo:test-connection --connection=<id>` says the same words and names the
same step. Every refusal in this table was produced here with invented answers, over each protocol it can
come from. So was an Odoo 17 that says its version: without a login it is refused as above, with one the
account goes over to JSON-RPC and is connected.

---

## 6. The invoice lines that were imported before quantities were corrected

### 6.1 What is wrong with them, and what is not

Where Odoo values stock as it sells, it books the cost of a sale as two further lines on the same
invoice. They carry the product and the quantity of the sale, and their amounts cancel out. Before the
correction these lines were copied as if they were sales. A sale of ten pieces could so be counted as
thirty. **Amounts were never touched by it**, because the two halves add up to nothing.

The correction is in `main` already: such lines are no longer asked for, and each line is kept with the
kind Odoo gives it. What remains are the lines an installation copied before. They are still held, their
kind is not known, and a reading of what changed since yesterday never reaches them. The nightly
comparison does reach them, and refuses to mark so many as gone without being told that it may.

**No quantity is divided by anything.** On one document it would be three, on another one, and nobody
could say which. The lines are read again, and Odoo says what each of them is.

### 6.2 What the screens say until then

- "Invoiced quantity (net of returns)" and "Credit-noted quantity", and the quantity of each product on a
  customer's page, are **not available** while more lines have no known kind than have one. The reason is
  written beside it. That is not zero, and it is never shown as zero.
- Where at least half are known the figure is shown as an estimate that says how many are not.
- While Odoo has not said of a line whether it is a down payment, which is no goods, a figure that counts it
  is an estimate too. The same reading asks for it.
- That state goes with the figure wherever it stands: files, tables, charts, comparisons, the outlook and
  the answers of the assistant.
- Every amount is shown as before, and is right.
- Administration, Synchronisation, choose the account: the card "Invoice lines" says where it stands and
  carries the button for the next step. Administration, Data quality has two checks about these lines.

### 6.3 The steps

First the upgrade, then 5.1: `php artisan odoo:status --connection=<id>` has to say `Synchronises: yes`.
Take a backup (1.3): the way back in 6.5 does not need it, and it costs a minute.

**1. See where each account stands.** It asks Odoo nothing.

```bash
php artisan odoo:invoice-lines --all
```

It counts for each company how many lines are held, how many are of a known kind and how many are not,
says how many requests the next reading takes, and prints the next command with everything filled in. It
answers 0 once quantities can be counted, or where no line is held, and 1 otherwise. That is 1 as well where
Odoo has no field for the kind of a line or for down payments: nothing is left to do there, and quantities
are still not certain. `premier:upgrade` names each account for which something is still to be done.

**2. Read the lines again.**

```bash
php artisan odoo:sync --connection=<id> --step=invoice_items --mode=reconcile
```

What it reads, and nothing else: from `account.move.line`, the lines that name a product, on customer and
supplier invoices, credit notes and receipts, whose kind is a product or is not said. Of an Odoo up to
15.0, which says it in another field, those it does not mark as a cost. It does so for every company of
the account that is not archived in Odoo, whether it is shown here or not, one page after another, in the
order in which the lines were last changed. It writes nothing to Odoo. Here it writes the kind on every
line that came back.

*How long:* the number of lines divided by the page size of the account, 200 unless it was changed, plus
one, is the number of requests. 100,000 lines are 501 requests. The command in step 1 counts them for you
and, after the first pass, says how long the same took here before. On a real Odoo it was never measured.
Over the page a pass may take 30 minutes. Where it needs more, use the command above, which has no limit.

*What usually happens:* the pass ends with a number under **Refused**. Odoo did not return the cost
lines, they are more than a quarter of what is held, and so nothing was marked as gone. That is the
protection against an account that suddenly answers with half its records. It is not an error.

**3. Look at what would go, before you allow it.**

```bash
php artisan odoo:invoice-lines --connection=<id>
```

It says how many lines on how many documents, their quantity, and on how many of these documents an
amount would change. The two halves of a cost booking change none, so the sentence to look for is *"On
every one of these documents their amounts cancel out"*. **Where it names documents whose amount would
change, stop:** those lines are not cost lines. Open one of these invoices in Odoo and see whether the
line is there. The usual reasons are a company that is archived in Odoo, or that the user of the account no
longer sees, and invoices that were deleted in Odoo.

**4. Allow exactly that number.** The command is printed in step 3 with the number in it.

```bash
php artisan odoo:sync --connection=<id> --step=invoice_items --mode=reconcile --allow-large-removal --at-most=<number>
```

It reads the lines once more and marks as gone those that did not come back. If clearly more than that
number would go this time, it refuses again. Nothing is deleted: a marked line stays, with the moment it
was marked, and no figure counts it.

The page does the same: "Read the lines again", then "Mark ... lines as gone". It asks before each.

Never use `--reset-mirror` for this, which empties the whole copy of the account, nor `--pages`, which
stops early and is no comparison. Never set the kind of a line by hand in the database.

### 6.4 How to see that it is complete, and that it is right

| Look at | It is complete when |
|---|---|
| `php artisan odoo:invoice-lines --connection=<id>` | *"Every line held is known to be a line of its document, and Odoo has said of each whether it is a down payment. Quantities can be counted."*, and it answers 0 |
| `php artisan odoo:verify-completeness --connection=<id> --step=invoice_items` | `complete`, with the same number under Odoo and Mirror. Where the two differ, and Odoo has no more than 50,000 lines, it compares them one by one and says how many are missing and how many are too many |
| Administration, Data quality | The checks on lines that are no sale, and on down payments, find nothing |
| The quantities on the pages | A number, with no remark about kinds of line |

Then compare with Odoo, on three levels:

1. **One invoice** of a product that is kept in stock. Open it in Odoo and on the invoice's page here:
   the same lines, the same quantity.
2. **One product in one month.** Here "Invoiced quantity (net of returns)" for that product and month.
   In Odoo, Accounting, Reporting, Invoice Analysis: posted customer invoices and credit notes of that
   month, the measure "Product Quantity", by product. The platform leaves down payments out of a
   quantity. *How that report of Odoo is called and what it counts is written from memory, it was not
   compared with a running Odoo.*
3. **The amounts of the same month**, before and after. They must be the same. Write the invoiced revenue
   of two or three months down before step 2.

An Odoo up to 15.0 marks a cost line in a field of its own. It is asked for that one from this release on,
so the steps are the same there. Where the first command says that this Odoo does not say what kind of line
one is, nothing is to be read again: the quantities stay unavailable, and the amounts are right all the
same. An Odoo without the sales application says of no line whether it is a down payment. There the
quantities stay estimates, and the first command says that nothing more is to be done.

### 6.5 Taking it back

```bash
php artisan odoo:mirror-repair --connection=<id> --table=invoice_items
php artisan odoo:mirror-repair --connection=<id> --table=invoice_items --undo="<marked at>"
php artisan odoo:mirror-repair --connection=<id> --table=invoice_items --undo="<marked at>" --apply
```

The first lists each pass with its moment and number, the second says what would come back, and the third
does it. Only the copy here changes.

### 6.6 The lines of orders, which put themselves right

Odoo keeps a down payment on the order as a line of its own, and no earlier release asked which lines
those are. Until Odoo has been asked, a quantity ordered, delivered or invoiced that is taken from orders
is shown as an estimate where a line for a service, or for a product not known here, is among them. Goods
are never in doubt, and no amount is.

Nobody has to do anything. The comparison of the night, at 03:17, reads every line of an order again and
keeps the answer. To have it at once:

```bash
php artisan odoo:sync --connection=<id> --step=sales_order_lines --mode=reconcile
```

Administration, Data quality, "Down payments counted on orders" says when no line is without an answer
any more. An Odoo that does not have the field leaves these quantities estimates for good.

---

## 7. Going back

Everything on the way back is done **with the new release's code and scripts**. The old code comes last.
With the old code in place, `migrate:rollback` says "Migration not found" for each of them, answers 0 and
has taken nothing back. That was tried.

| | A. The old release on the new schema | B. The schema as well | C. The backup |
|---|---|---|---|
| When | Something in the new release does not work, and what was recorded in it is to be kept | The new release is given up, and nothing worth keeping was recorded in it | The database itself is in doubt, or the exact state of before is wanted |
| What is lost | Nothing. The old release does not show what is new, and does not open the files below | Every record in the tables that are new: papers, obligations, filings, closes, risks, approvals of them. Files stay on the disk without a name. The rest is in [UPGRADE.md](../UPGRADE.md) §6 | Everything anybody recorded since the backup, in the old parts too, and everything read from Odoo since, which is read again |
| How long, here | a minute | 2 to 9 seconds, also with 8 million records, and the old images | 7 seconds with 44,000 records. The drill with 8 million took under two minutes. And the old images |
| Coming forward again | `premier:upgrade` finds nothing to do | runs all migrations again. Tried | runs all migrations again. Tried |

First, for all three: stop what writes.

```bash
compose stop nginx worker scheduler          # Docker
php artisan down --render="errors::503" && systemctl stop premier-horizon      # on a host
```

**The files, for A and B.** The old release encrypts no file and does not know an encrypted one. Every
report made and every file sent to the assistant since the upgrade lies on the disk encrypted, and the
older ones as well where `premier:seal-files` was run. The old release hands such a file out as it lies,
without a word, and no program opens it. That was tried. Make the report again. One that was encrypted by
`premier:seal-files` is in the backup from before as it was: delete the encrypted one from the disk first,
because `restore.sh` leaves a file that is there as it is. When this release comes back they all open.

### A. The old release on the new schema

Back to a release that has the legal center and not the strategic one, first run
`php artisan premier:before-older-release --write` with this release's code and the workers stopped. It sets aside the
pieces of work that release cannot open: [../v5/PERFORMANCE_MIGRATION_AND_ROLLBACK.md](../v5/PERFORMANCE_MIGRATION_AND_ROLLBACK.md) §3.

Go to "The old code" below. Nothing the old release reads was renamed or removed, no new column has to
be filled, and all 101 plain addresses of the old release answered on the new schema as they did on their
own. Its synchronisation, its workers and its schedule ran on it.

Three limits. The files above are the first. In its legal pages the database refuses what this release
asks more for: a risk is not closed without an approval, a rule does not come into force without a worked
example, and neither a rule nor a country's pack does while nobody has compared a text behind it with the
official original. The old release then answers with an error. What is in force already stays in force. And
what it writes into the audit trail carries no mark, so the check names those entries when the new release
comes back.

### B. The schema as well

```bash
php artisan migrate:status                              # the batch in brackets: the last one is this release
php artisan migrate:rollback --batch=<n> --force; echo "answered $?"
php artisan config:clear && php artisan route:clear && php artisan view:clear     # on a host
```

With Docker, in front of the first two: `compose run --rm --no-deps php`. `--batch` and not `--step`: the
upgrade ran all its migrations as one batch, and where it was run on two days there are two batches, the
later one first. Then "The old code".

### C. The backup

```bash
# 1. Put away what waits in Redis, and end every sign-in. Both belong to the database that goes.
php artisan premier:after-restore --write

# 2. Restore over the live database. It refuses without the variable and without its name.
#    The stored files that are missing are put back, and one that is there is left as it is.
PREMIER_RESTORE_OVER_LIVE=yes-i-mean-it BACKUP_IDENTITY=premier-backup.key \
  bash scripts/restore.sh /var/backups/premier/premier-<stamp>.sql.gz.age <name of the database>

# 3. The telephones that were signed in when the backup was taken. In the database just restored:
#    delete from personal_access_tokens;
```

With Docker the first is `compose run --rm --no-deps php php artisan premier:after-restore --write`, the
second needs the two variables of 1.3 again, and the third is typed into
`compose exec postgres psql -U <user> -d <name>`. Then "The old code".

Is it the new release that is to go on, on a database restored from before the upgrade, then the order is
another: restore, `premier:upgrade`, `premier:after-restore --write`, start.

### The old code

With Docker:

```bash
git checkout <the old commit>
sed -i 's/^APP_VERSION=.*/APP_VERSION=<the old version>/' .env.prod
compose up -d --no-build
```

On a host:

```bash
git checkout <the old commit>
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan config:cache && php artisan route:cache && php artisan view:cache
systemctl restart php8.3-fpm && systemctl start premier-horizon
php artisan up
```

All three caches, not the first alone. A list of addresses kept by the new release names controllers the
old one does not have, and the old release then answers with an error. That was tried too.

Afterwards look at what section 4 lists, as far as the old release has it: `premier:health`,
`horizon:status`, `odoo:status`. It has neither the lane `legal` nor `reading`, and no audit check. What
waits in the two is done by nobody there. After A it is done when this release comes back.

---

## 8. What was tried, and what could not be

On 23 December 2026, PostgreSQL 16.16, Redis 7, PHP 8.3.6, on one development machine that others used at
the same time. Invented records throughout. The new release was the branch at `faae76c2` in the lines with
a star and at `60612108` in the others, unless a line names another commit.

| Rehearsal | What came of it |
|---|---|
| `main` at `d61d8c7` set up, filled by its own demo year and with invented records in 127 of its 128 tables: 44,000 records | the starting point |
| Its own `scripts/backup.sh` | Three files, no stored files. That is why section 1 uses the new ones |
| The new `backup.sh` and `restore.sh` from a second checkout | 1.8 seconds, five files. Drill 3.8 seconds: 129 tables and 32 stored files verified |
| \* `premier:upgrade --dry-run` | 0.3 seconds. Every record the same afterwards |
| \* `premier:upgrade` | Answered 0 after 6 seconds. 208 migrations. Every record of `main` read the same afterwards, apart from two duties, which are worked out again with the rules in force, the description of one permission, and the day on which Odoo was last asked for eight kinds of record, which it is asked for again at the next synchronisation. Added: three entries in the audit trail, 23 permissions, 4 roles, 10 grants for tax, the address of the Odoo account among those authorised, and a request for approval for each of the two planned amounts of cash that waited |
| \* `premier:upgrade` again | Less than a second, nothing to do |
| The same as a database user that owns the database and is no superuser | Answered 0. It installs both extensions itself. Going back answered 0 as well. At `ba6e1881` |
| The new workers, schedule, health and audit check | As section 4 says |
| \* The old release on the new schema, with records in 338 of its 341 tables | 101 of 101 addresses answered as on its own. Synchronisation of 63 seconds without an error, at an earlier state of the branch |
| **The whole way in containers**, on a machine of GitHub's that was made for it, with nginx in front and a certificate it had made itself: the old release built and started from its own checkout, 426 records in its 128 tables, then sections 1, 2 and 4, and all three ways of section 7. At `63dd0cfc`, by [`tools/upgrade/containers.sh`](../../tools/upgrade/containers.sh) | Every step answered 0. `premier:upgrade` took 3 seconds for 208 migrations, the backup 2, the drill 2, the way back with the schema 3, the backup over the live database 4. After each step every record was there as it was, apart from what the lines above name. After every start the release that ran answered from outside, and knew the owner by the sign-in from before |
| The new release alone in its containers, built from nothing: sign-in through nginx, a backup and its way back into the same containers, the upgrade run again. At `3fc21e99`, by [`scripts/tests/deployment.test.sh`](../../scripts/tests/deployment.test.sh) | 15 of 15 checks. The images were searched for known weaknesses as well |
| `migrate:rollback` with the old code in place | Answered 0, said "Migration not found" 174 times and did nothing |
| \* `migrate:rollback --batch=2` with those records in place | Answered 0 after 2 seconds. Every record of `main` as before. The schema was the old one but for what [UPGRADE.md](../UPGRADE.md) §6 names |
| \* Forward again over what had stayed | Answered 0 after 6 seconds |
| Back and forward over five more databases, each filled with other invented records. At `f28e685b` | Answered 0 each time. Before that three migrations stopped half way. They were mended |
| A backup of the new release with its own scripts, and the drill | 3 seconds. Drill 7 to 12 seconds: 332 tables and 32 stored files verified |
| The backup of before over the live database, with the old release after it | 7 seconds. All 129 tables and 44,459 rows the same as before the upgrade |
| Section 1.5 from its first line to its last, with a backup of `main` | Restored in 4 seconds. The rehearsal ended with 0 after a minute and a half |
| `main` with trading of six years in two Odoo accounts: 8.0 million records, 3.4 GB | `premier:upgrade` answered 0 after 28 seconds. The migrations by themselves took 9 of a copy just made, and 2 of those are an index over 1.6 million ledger lines. The rest is the first evaluation of 24 legal entities, which a server leaves to its workers. All 101 addresses of the old release answered. Back in 3 seconds, forward again in 29. Every record of `main` the same after each step, apart from the duties that are worked out again and four descriptions of permissions |
| A backup of that database and the drill, at an earlier state of the branch | 2 minutes 39 seconds and 254 MB, and 1 minute 46 seconds |
| The invoice lines: 400 invoices of invented goods with three lines each, an invented Odoo | Before: quantity not available, amount 20,000. First pass: 400 read, 800 refused. Second: 800 marked as gone. After: quantity 4,000, amount 20,000 |
| The lines of orders, read again on an upgraded copy, an invented Odoo | 4,598 lines read, each answered. No quantity and no amount changed |
| A second account from the first step to the first synchronisation, and each refusal in 5.3 over all three protocols, an invented Odoo | As sections 5.2 and 5.3 say |

**Could not be tried:**

- section 3 as a whole, on a host: `systemctl`, `php-fpm` and `nginx` of the system, `composer install`,
  `npm ci` and `npm run build` in place, and the `apt-get` of 1.2. The containers do the same with the
  images, and the commands of the platform itself were run here one by one
- a certificate of an authority, and a name on the internet
- a real Odoo of any version, on any kind of hosting, and so the time a reading takes
- your own data, your server, and people working meanwhile. Section 1.5 is for that

---

## 9. Limits

Everything the platform holds back on purpose has a row in [LIMITS.md](../LIMITS.md): how much, by which
setting or which line of the program, and what happens when it is reached. A test compares every row with
the program, and finds a setting that is missing there. None of them shortens a figure without saying so.

None has to be set. What a business may want to change after this upgrade, because `main` had no such
ceiling:

| Setting | What it holds back |
|---|---|
| `EXPORT_PACKAGE_MAX_ROWS` | All rows of one package of papers together, beside the ceiling of a single report |
| `LEGAL_LOOK_BACK_MONTHS` | How far back duties of periods already over are looked for |
| `LEGAL_DATA_ROOM_LONGEST_DAYS`, `LEGAL_ADVISOR_ACCESS_MAX_DAYS`, `LEGAL_ADVISER_INVITATION_DAYS` | How long somebody from outside may be let in |
| `LEGAL_GUARDRAIL_OVERRIDE_MAX_HOURS`, `LEGAL_GUARDRAIL_CORRECTION_MAX_HOURS`, `LEGAL_GUARDRAIL_EMERGENCY_MAX_HOURS` | How long an exception from a guardrail may last |
| `NOTIFICATIONS_ESCALATE_AFTER_HOURS` | How long a legal notice may stand unanswered before those who can act are told again |
| `PLATFORM_ERROR_EVENTS_PER_GROUP`, `PLATFORM_ERROR_QUIET_DAYS` | How many occurrences of a fault are kept, and how long |

On a host they go into `backend/.env`, followed by `php artisan config:cache` and `systemctl restart
php8.3-fpm premier-horizon`. With Docker they go into `.env.prod`, followed by `compose up -d`. Write only
the ones you change: a name with nothing behind it does not stand for the number of the table, and for most
settings it means 0. With `main` a container received none of the ceilings of that table, whatever
`.env.prod` said. So look before the upgrade whether one stands in your file already: from now on it
counts.
