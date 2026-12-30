# Screen checks

How the web dashboard's screens were verified: rendered by the real application, under the
real Content-Security-Policy, with the API answered from `fixtures/`, then photographed and
the browser console read.

This is deliberately a tool rather than a test suite. It asserts nothing, because the faults
it is for are not assertable without a human looking: a panel that renders blank, a chart
drawn behind its own label, a Latin number running the wrong way inside an Arabic sentence. It
does fail the process when the console reported an error, which is the one part a machine can
judge.

```bash
cd backend
npm run build
php artisan serve --port=8099 &

node ../tools/screens/shoot.mjs \
  '["dashboard","/"]' \
  '["sales","/sales"]' \
  '["finance","/finance"]' \
  '["inventory","/inventory"]' \
  '["notifications","/notifications"]' \
  '["dashboard-en","/",{"locale":"en"}]' \
  '["dashboard-phone","/",{"viewport":{"width":414,"height":1200}}]' \
  '["tax-settings-ar","/admin/tax"]' \
  '["tax-settings-en-dark","/admin/tax",{"locale":"en","theme":"dark"}]'
```

Pictures land in `tools/screens/shots/`, which is not committed. `SHOT_DIR` moves them,
`SHOT_BASE` points at a different server, and `PLAYWRIGHT_PATH` names a Playwright that
`import` cannot find on its own.

## The part of the strategic center in the world

`demo/legal.php` makes the center's part with the rest, in the same command. `demo/StrategicCenter.php` holds what
the sections `demo/sections/s_*.php` share: the people, the clock, and what stands in the place of the outside world.

- **Three companies.** The one that trades has seventy-five days of the center behind it. The second was
  turned on yesterday and has hardly said anything. The others have their center off.
- **Four readers** beside the first one: `owner` may do everything, `onlooker` reads and sees no margins, law or people,
  `preparer` prepares and does not approve, `silent` has no right to the assistant. Their tokens are in the file with the others.
- **Time.** A section says on which day before today something is done, with `$center->on(20, fn …)`. The days are lived in
  their order over all sections: first what people do, then what the center does by itself (`premier:strategy-turns`).
  So a guardian finds what the books held on that day, and an answer comes after its question. The clock is right again at the end.
- **Nothing leaves the machine.** `$center->site([...])` gives invented pages, `searchFinds` what a search answers and `modelSays`
  what a model says to a prompt with these words; a model that has no words for a prompt fails, and the page shows it. An address
  that nobody invented is not there. Every name ends in `example`; accounts of networks are invented names on the hosts of the networks.
- **One act that is refused stops the world**, with the section, the address and what the server answered, so the world does
  not fall behind the application without anybody seeing it.

To add a part, write `demo/sections/s_<part>.php`, take `StrategicCenter::in($world)` and say what is done through the
addresses. Take a day that another section uses already: each day of its own costs some twenty seconds.

## The part of the workforce center in the world

The same command makes the invented offices, after everything else. `demo/WorkforceCenter.php` holds what the sections
`demo/sections/w_*.php` share: the people, the office each of them has a place in, how an employee is prepared, tried,
reviewed and begins, how work is given and answered.

| Office | What is there |
| --- | --- |
| `trading` | Twenty-nine AI employees in every state an employee can be in, four colleagues, three weeks of work, projects, reviews, costs, memory, rules, messages, meetings, what comes by itself, a department that rests today, rooms and seats |
| `group` | An office over it and over a second company, on three floors, with a drawing of tomorrow that is not in force |
| `planned` | The office of a company that is not founded yet, with two employees |
| `small` | Opened yesterday: two employees, one who is asked for and one who is still written up |

The other companies have none, so what the center says to them is seen as well.

- **The readers.** `owner` may do everything. `workforce_chief` runs the offices, and beside the owner everything here is
  done by them, `workforce_manager` (one department and no more), `workforce_counsel` (the law) and `workforce_colleague`,
  who reads, answers and finishes what is theirs. `workforce_half` holds the trading company and not the other of the group,
  `workforce_without` reads the books and has no right here, and `adviser` is the one from outside. Their tokens stand with
  the others, and `offices` in the same file says the number of each office.
- **What people do is said to the addresses of the application**, on the day it was done, and what goes on by itself is done by the
  commands of the scheduler and the worker of the queue. No state is written into a table. One act that is refused stops the world.
- **The model is invented too.** What it says to a prompt stands in the sections, with what it costs. One call has no price, so the
  page has to say that it cannot name one, and nothing is ever sent anywhere.
- **Who was tried.** The Academy tries an employee on real work in an office made up for it, which takes five seconds of the
  processor. So the three named in `WorkforceCenter::TRIED` are tried: one passes, and two pass in part and work for what they passed.
  The others are let through by this script alone, and every page of the Academy says of them that they were never tried.
- **A part alone.** The workforce over a world that stands takes minutes instead of all of them:
  `DEMO_PART=w_ DEMO_TOKENS=/somewhere/tokens.json php ../tools/screens/demo/legal.php`. `DEMO_PART` is the beginning of the names of
  sections, `DEMO_TOKENS` the file that world came with, and `DEMO_TIMES=1` says of every act that took a second how long it took.
- **How long.** The part of the center takes some 220 seconds of the processor and seven minutes by the clock on four processors
  that others use as well. The same work was measured at 270 seconds and sixteen minutes when they were fuller, so compare two times
  only when the machine was as busy. The whole world takes about fifteen minutes of the processor. Of the center's part a fifth is
  what comes by itself, so an employee who brings no schedule makes it shorter, and so does one trial fewer.
- **The clock.** A world that is only read has no scheduler. So the Control Tower and the health of running say that nobody looked at
  the clock, and some times count as missed: the offices live nine days of three weeks, and between them nothing is running.

To add to it, write or extend a section, take `WorkforceCenter::in($world)`, and say on which day it is done. Take a day another section
uses already. `tour.mjs` and `tour-phone.mjs` take the pages of the center once for each office; `--offices=trading,small` takes some of them.

## The part of the connectivity center in the world

Two companies live by an invented business: a shop, a marketplace, a payment company, a bank, two platforms of advertising,
carriers, a warehouse, a cloud, and for the second one subscribers. `../v7/world/Business.php` makes it out of a seed, and
[STORIES.md](../v7/world/STORIES.md) says what happens in it and which figure each story has.

```bash
export DB_DATABASE=pd_mine                                 # a copy of a world that legal.php made, migrated
DEMO_TOKENS=tokens.json php tools/v7/world/Make.php small > tokens-small.json   # two months, about a minute
DEMO_TOKENS=tokens.json php tools/v7/world/Make.php usual > tokens-usual.json   # fourteen months, 44,000 orders, six minutes
LARGE_ORDERS=1000000 php tools/v7/world/Make.php large > tokens-large.json      # for the clock, not for the eye: three quarters of an hour, 5.5 GB
```

It says what it made, the stories with their days and figures, the rows of each dataset and the seconds; `DEMO_TIMES=1` says
where they went. The same day and size give the same world. Only the digests of persons differ, because each installation
closes them with a key of its own.

- **Who.** The company that trades and Cedarline Americas have the center on, all others have it off. Beside `owner` there are
  `enterprise_chief` (everything but the settings of the center), `enterprise_marketing`, `enterprise_treasurer` and
  `enterprise_without`, who may do all that lies outside the center.
- **How it comes in.** Accounts, rights, hosts, sources and readings are made at the addresses of the center. The providers are
  those of `../v7/world/InventedProviders.php`; their two questions are answered here, and the rows come out of files, 500 to
  a page, through the real reading and the one intake. Nothing leaves the machine. An account is switched on by hand, because
  there is no address for that yet, and the table of orders goes straight to the intake, because no kind of file is for orders.
- **The books.** Some orders of the mirror get the number of the shop typed in as their reference, and three others the same
  number once more. No amount of the mirror changes, so every older figure stays what it was.
- **`large`** makes five companies of its own beside whatever stands, with a shop and a payment company each. It goes round the
  intake with COPY; `WhatWasInventedPassesTheIntakeTest` holds that it leaves the same rows.

To add a part, write `demo/sections/e_<piece>.php` and take `EnterpriseCenter::in($world)`. A name that begins with a letter
comes after the four that begin with a number, so on day 0 everything was read before it:

```php
return static function (LegalDemoWorld $world): void {
    $center = EnterpriseCenter::in($world);
    $center->on(0, static function () use ($center): void {
        $center->say('owner', 'POST', 'trading', 'matches/look');               // at an address of the company
        $source = $center->sources['trading']['shop'];                          // named as in Plan::sources()
        $story = $center->business['trading']->stories->all()['payout_short'];  // days, keys and figures of a story
        $center->unattended('trading', fn () => null);                          // what a job does, with nobody there
    });
};
```

- Over a world that stands, `DEMO_PART=e_<piece>` makes one part alone, in some seconds. `$center->stands` says that it does.
- Who else is needed is made with `$center->person(...)`, in every run: the second one finds the person again.
- What the clock does belongs into `EnterpriseCenter::OF_THE_CLOCK`, one command a line. It runs at the end of each day.
- Take the days 9, 8, 7, 2 and 0, which are lived already. An act that is refused stops the world and says why.
- What another section needs is laid into `$center->kept` under the name of the piece.

## Every page, opened by a machine

`tour.mjs` opens every page of the application over a demonstration world, with the real API behind
it, and writes down what a machine can fault. Whether a page is good still takes a person: this
finds what nobody should have to look for.

```bash
cd backend && npm run build && cd ..
export DB_DATABASE=pd_demo SHOT_TOKENS=/somewhere/tokens.json SHOT_DIR=/somewhere/tour

node tools/screens/tour.mjs --serve=8099                                  # the owner, in every language, theme and width
node tools/screens/tour.mjs --serve=8099 --as=all --press                 # everybody, and what a press opens
node tools/screens/tour.mjs --serve=8099 --states=loading,error,forbidden,offline
node tools/screens/tour.mjs --serve=8099 --only='^/legal/tax' --corners=ar-light-phone
node tools/screens/tour.mjs --serve=8099 --again                          # only what had a fault the last time
```

The head of `demo/legal.php` says how the world and its file of tokens are made, and the head of
`tour.mjs` says what every option does. `SHOT_DIR/faults.md` is for whoever mends the pages: each
fault once, under the file it is thought to be in, with where it was seen. `SHOT_DIR/faults.json`
has every opening and every fault for a machine. Both say which pages are the longest, which is no
fault by itself. It ends with 0 where nothing was found, with 1 where something was, and with 2
where the tour could not be made or was stopped.

Some of what a machine faults is right as it is. A technical name that is shown on purpose is marked
where it stands, with `<code>`, `class="mono"` or `data-code`. What cannot be marked is in
`tour/known.json`, each with why: `faults.md` tells it at the end, and it counts for nothing.

**Nothing is listed by hand.** The pages come from the client's router and the server's own list of
routes, and the records from what the world holds and from the links of the pages themselves, so a
new page is opened by the next tour. A page that nothing leads to is a fault of its own, "a page that
was not opened": what is missing is a record for it, in a file of `demo/sections/`.

| It looks for | How it tells |
| --- | --- |
| a page that broke, an answer of 4xx or 5xx, a page that goes on waiting | the console, every request, and the page's own signs of waiting |
| a word that is in no dictionary, a code, `undefined`, a time as a machine writes it, a sentence with an empty place | the text a person reads, wherever it stands |
| words in the other language | both dictionaries, the server's sentences and the answers the page was drawn from. What a person typed in one language is no fault |
| text too faint to read | WCAG AA, on the ground that is painted behind it, in each theme |
| a page wider than its window, words cut off or written over others | where each line of text stands |
| a part without a name, what no key opens, a form that leaves the keyboard behind it, a target too small for a finger | what the browser tells a program that reads aloud, the listeners of the page, and the Tab and Escape keys |
| a page that says there is nothing where its answer did not come | `--states`: each page once more with its own answers held back |
| a link to nowhere, or to a page that is closed to whoever reads it | the router and its guard |

Of a form only the opening is tried. Nothing is written: with `--press` no request but a reading one
leaves the browser. One language and width of the whole application take about ten minutes with four
pages open at once, and a page is loaded once for both themes.

### The same on a phone

`tour-phone.mjs` does the same with the app: `mobile/test/live_tour.dart` starts it as it is over the
running server and goes through its tabs, its menu, every address the browser's tour begins with, and
whatever can be pressed on each page. The options, the two files and the exit code are those of
`tour.mjs`, and the head of the file says where they differ.

```bash
export DB_DATABASE=pd_demo SHOT_TOKENS=/somewhere/tokens.json SHOT_DIR=/somewhere/tour-phone

node tools/screens/tour-phone.mjs --serve=8099                            # the owner, in both languages and themes, with large text beside the ordinary
node tools/screens/tour-phone.mjs --serve=8099 --as=all --languages=ar
node tools/screens/tour-phone.mjs --serve=8099 --only='^/legal/tax' --press=none --pictures
```

It draws with the letters of an Android handset, reads the contrast off the painted page, and finds a
part without a name, one that is too small for a finger, a line that runs out of its box and words that
are cut off, at the ordinary size of text and at one and a half. A page that breaks the app is written
down, and the walk goes on behind it. A page nothing led to is a fault of its own, as in the browser.
An address of the web for which the app has no page is listed at the end, for a person to judge.
Each phone takes a processor and more than a gigabyte: three at once are enough for a machine of four
processors, and walk the app in both languages in about an hour and a half. `live_shots.dart` still
takes a picture of a page somebody names.

## Two releases beside each other

`tour.mjs --says` and `tour-phone.mjs --says` judge nothing. They take down what every page says and does: each figure with
its name, words, notes behind a mark, links with where they lead, buttons, choices and fields by their names, tables with
their columns and rows, and every request with what it sends. Whatever opens is opened, forms are filled in with invented
words and sent as far as the browser's door, where the request is caught. It is read from what a program that reads the page
aloud is given and from the text, never from a class or a tag, so a page may be laid out anew and still say the same. In the
app the same is read from the tree of its semantics and its texts (`mobile/test/live_says.dart`, `tour/phone-says.mjs`).

`compare.mjs BEFORE AFTER` holds two such runs beside each other (`tour/compared.mjs` says what counts as the same), and
`prove.mjs CENTER` does all of it for a center of the design's register: both releases, the comparison, the look for old
clothes (`tour/clothes.mjs`) and the sheets with the pictures (`tour/sheets.mjs`). `docs/design/COVERAGE.md` says how it is
used. For two runs to say the same, they need the same world, the same clock (`--now`) and the same addresses (`--like`).

- **Whether it finds what is missing.** `prove.mjs --self-test` opens some pages, takes one figure, button, link, column,
  word, note, choice and field after the other off them, and asks that each is found, and nothing on the page as it is.
- **Going on.** With `--go-on` a run leaves out what it has, so it can be stopped at any time and taken up again. A page that
  was only looked at (without `--press`, in the app `--press=none`) is taken down once more by a run that presses.
- **A press on a page** is made on the page as it was found: what the one before it changed is put back first. A form that many
  pages share is gone through on one of them, and a page that a press leads to is told under its own name.
- **Rows.** What each row of a list offers under its record's name is pressed in the first two of them.
- **Nothing is written.** What a press would write is held back in the browser, and the server that the tour starts refuses it as well.
- **Limits.** A page is pressed 90 times or for four minutes, a second record of a kind 30 times or for two, and in the app 90
  times or for six minutes and 8 times. What was left is counted in the record and said in `whole.md`.
- **The clock of the app** is the machine's. `tour/clock.c`, built with the C compiler of the machine, sets it to `--now`; where
  there is none, the days on its pages are those of the day of the run.

## How fast, for whom, in motion, on a telephone

What is asked of both releases besides what they say. Each of them takes a server that shows the invented world and its
`tokens.json`; GitHub does all of it with `only=proof` and `pages=look` or `pages=device` (`proof/parts.mjs --looks`).

| | |
| --- | --- |
| `access.mjs` | every page in two windows before axe-core, whose file is given to it (`--axe=…/axe.min.js`): what somebody who cannot see the page, or who goes through it with keys, is left without |
| `speed.mjs` | how long until a page is drawn and has come, how much the processor is held, what is sent, how much jumps, and how many pictures come in time while the page is moved; at a desk, and in a telephone's window with a processor four times slower |
| `film.mjs` | a film of the scenes in `looks/desk.json` and `looks/hand.json`, made picture by picture, and with `--beside` two films next to each other |
| `mobile/test/film.dart` | the same of the app, with the scenes of `looks/app.json`; both releases are filmed by the one file |
| `guide.mjs` | the pictures of the user guide, taken anew (`guide.json` says of what) |
| `room.mjs` | how far down each page begins, and which of its pieces stand more than half empty: the greatest empty rectangle of each, as a share of the piece |
| `device/` | the app as it is built, on Android's emulator and Apple's simulator: installed, signed in to a server on the same machine and walked through |

- **Speed is only told by a machine that has nothing else to do.** The two releases are measured one after the other on the same
  machine, and what counts is the one beside the other, not the number alone.
- **A film has one clock**, that of its pictures. However long a picture takes to be drawn, a motion is as even in the film as it is
  on a good screen; what a page waits for from the server is left out.

## The fixtures

Captured from this application's own API running against the generated demo dataset
(`php artisan premier:generate-demo`), then trimmed. They contain no real business data and no real
person: the signed-in account in `me.json` is `owner@example.test`.

Most are not kept in step with the API automatically. `OpenApiDocumentTest` guards the
document and the backend tests guard the responses, but neither notices a captured payload
that has fallen behind the code it was captured from. One had: `analytics-metrics.json` sat
at 43 metrics while the registry held 48, and three money figures still carried the labels
they had before the two financial engines were made to name their basis. Two mobile
assertions passed against that snapshot while the application said something else.

So that one file now has a test of its own — `Tests\Architecture\ScreenFixtureDriftTest`,
which fails on a single changed label — and a command that derives it from the registry
rather than from a running server:

```bash
cd backend && php artisan premier:metrics-fixture \
  | python3 -m json.tool > ../tools/screens/fixtures/analytics-metrics.json
```

`tax-settings.json` and `tax-consistency.json` have a test of their own for a different
reason: they could not be captured from a server at all. `premier:generate-demo` produces no
`account.tax` records — every database in this environment reports zero rows in `taxes` — so a
demo server would have photographed an empty tax settings screen. They are captured from the
real controller instead, over a ledger seeded in `Tests\Feature\Tax\TaxScreenFixtureTest`,
which also fails when either file stops matching the shape the API answers with:

```bash
cd backend && CAPTURE_SCREEN_FIXTURES=1 php artisan test --filter=TaxScreenFixtureTest
```

For the rest, if a screen renders oddly here after an API change, re-capture rather than
edit by hand:

```bash
curl -s -H "Authorization: Bearer $TOKEN" http://127.0.0.1:8099/api/v1/dashboard \
  | python3 -m json.tool > tools/screens/fixtures/dashboard.json
```

`finance.json` and `reports.json` are taken from the demonstration world of `demo/`, which holds expenses of a
kind nobody has said yet: the first as the owner over the companies 1 and 2, the second as somebody who may do
everything but read the journal lines of tax, so that it names the statements that are closed to them.
`invoice.json` keeps an invoice no world holds (a line with a discount, one without a unit, and an entry with
two lines left out): what an answer gains is added to it from an invoice of that world.

Nothing in `fixtures/` is reachable from the application. The interception lives entirely in
`shoot.mjs`, so there is no path by which one of these files can be served as real data —
which is the only reason captured payloads are safe to keep in the repository at all.

## With the keys alone

`keys.mjs` walks the AI Workforce Center without a pointer: it reaches the main act of each group by Tab, opens it, and asks
whether the focus went in, stays in, and comes back to the button. It changes the office by the arrow keys, goes through the
management view, and reads the names a screen reader is given. It is no screen reader, and writes nothing.

```sh
SHOT_BASE=http://127.0.0.1:8099 SHOT_TOKENS=/somewhere/tokens.json node tools/screens/keys.mjs
```
