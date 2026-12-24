# How the platform reads the public web

The strategic center and the compliance centre learn about the outside world from public pages. This page
says what the reader does, what it never does, and how to set it up. What each kind of source is worth is in
[SOURCE_AND_MARKET_COVERAGE.md](SOURCE_AND_MARKET_COVERAGE.md); the tables are in [data/fetch.md](data/fetch.md).

## 1. What it is

A reader. It asks for a public address, takes the facts out of the answer, and keeps them with the words they
were read from. It has no account anywhere, holds no cookie, and has no way to send, buy, follow, comment or
sign in: there is no code for it, only for asking (`GET`). It gives its own name with every request,
`PremierDashReader`, and beside it an address of the operator where one is set (`RESEARCH_CONTACT`), so that a
site can address it in its robots file or write to its operator. From where it reads can be written down as well
(`RESEARCH_MEASURED_FROM`), and then stands beside every time it measured. It never gives itself out for a person or for another program.

It reads when somebody asks and when a watchlist is due, never everything it could.

## 2. In which order a page is asked for

1. Reading is on, for the server (`RESEARCH_ENABLED`) and on the page "Sources and research".
2. The address is a public one with encryption, not one of our own systems, not excluded, not paused, and not one of a series that never ends.
3. A copy kept here is recent enough: then nothing is asked for.
4. The robots file of the site allows it. One that cannot be read means that nothing is read there. One that is not there forbids nothing.
5. The site is not resting after errors, it is its turn, and its pages of the day are not used up.
6. The allowance of the piece of work covers it: pages, bytes, seconds, and money where something costs money.
7. The name is looked up, every address it has is judged, and the connection goes to one of those and to no other. At each redirect this starts again from 2.
   After every wait, before the browser and before a search that costs money, 1 and 2 are asked once more.
8. What arrives ends at a ceiling, also when it is packed. What the file is is decided by its bytes and not by its name.
9. A sign-in, a riddle, a bill or a guard is recognised and told as such. It is not tried.

What came of it is one of ten states, and none of them says "nothing there": read, unchanged, moved, refused (by our rules or
the site's), blocked (by the site), needs a browser, gone, failed, paused, over budget. A page that cannot be read today
keeps what it said last, with its day.

## 3. What a page says is matter, not instruction

A page can be written to deceive a program that reads it. So:

- What it says never changes what the platform does. A model that is given words of a page gets them as quoted matter and without tools.
  An address a model names goes through section 2 like any other.
- Text a visitor does not see, sentences addressed to programs, a page that names another site as its own, and links without end are marked on the page, and the mark goes with it wherever it is used.
- A price is read only where the page marks it as one with its currency, and as the price of one whole thing for anybody. A part paid each month, a rent, a price by weight or for members is left out. One that the visible page contradicts, or that is five times
  what it was, is kept and doubted.
- Nothing that could run is kept: words, facts, links and marks, no script and no file.

## 4. The browser

Some pages are empty until a script has run. For those there is a browser, in a container of its own, off unless
the operator starts it. Without it such a page is told as one that needs a browser.

- It is given one address, the name of the reader, limits, and what is closed: our own systems, the sites and parts of sites that are excluded or paused, and the robots file of the site the page is on. No company, no reason, no secret, no volume.
- What is closed to the reader is closed to the page as well, whatever its script asks for. The robots file of another site that a page takes a script or data from is not asked for.
- For each address a new browser is started with an empty profile, and both are gone when the page has been read.
- It may ask for pages, scripts, styles and data, only with `GET`, at most 120 times and for 20 seconds. Pictures, films, letters, lasting connections, frames, windows, forms, downloads and questions to the visitor are refused.
- A page that has not come to rest in its time is taken as it stands and marked as still loading. One that keeps the browser busy past it is ended with its browser.
- It stays on the site it was sent to. A script that leads elsewhere ends the reading.
- It keeps each page in the browser's own cell. A service that runs without says so on the page about sources.
- Its only way out is a gate beside it that opens tunnels to public addresses on port 443 and judges each one itself: it looks the name up once, refuses it when any of its addresses is not public, and connects to the one it judged. So it does not rest on what the application checked. It never opens the application itself (`APP_URL`) nor what `RESEARCH_NEVER_HOSTS` names.
- It is on two sealed networks: one with the worker, which listens on no port, and one with the gate. Neither has the database, the cache or the internet.

**Setting it up.** `--profile browser` starts the two containers `renderer` and `gate`; `RESEARCH_RENDERER_URL=http://renderer:3100` has
the research use them. On the page about sources, "Look again" asks the browser whether it is there. The host has to allow
unprivileged user namespaces, which the cell is built with; `infrastructure/renderer/seccomp.json` is Docker's own list with the calls it needs for it.

## 5. The way out

Research goes straight out, or through one proxy the operator names (`RESEARCH_EGRESS_PROXY`). A proxy that merely stands in the environment is not
used. The address is judged here first in both cases, and the proxy is asked for the judged address. Where that proxy
opens what passes through it, `RESEARCH_EGRESS_AUTHORITY` names the file with its authority, and
`RESEARCH_EGRESS_BY_NAME=true` asks it for the name, because it has nothing to sign for an address. It then looks the name up itself, so only a proxy that refuses addresses inside may be used like this.

## 6. Searching

| Way | Asks | Costs | State at the start |
|---|---|---|---|
| Public lists | Feeds, site maps, pages of links and open searches entered for the installation | Nothing | On, and empty until a list is entered |
| Addresses of the company | The company's own sites and the addresses it entered, given with the question and kept nowhere | Nothing | On |
| Search service | Brave Search or Tavily, with a key an administrator enters | What the administrator wrote down for one search | Off |
| Model with web search | A connected model whose provider searches the web | Within a budget of the AI centre, of whoever turned it on | Off |

The free ways are asked first. Where they find too little, at most one that costs money is asked: the service where it is on and looks for that kind of page, else the
model. It is paid in the name of whoever turned it on, for as long as that person manages research. When it fails, the other is not asked in its place. Without a price, a budget or an allowance for money nothing that costs money is asked.

A hit is an address to read and no evidence. What the lists found is told as "only known places were searched", not as "nothing there".
Words that hold an address of a person, a long number or an amount do not leave. A search is told the words, the language and the country, and never who asks. Where a service does not take the last two, its answer says so. The words are kept nowhere in the shared tables.

## 7. Who sees what

What was read is shared by all companies of the installation and names none of them. That a site was read at all still tells something, so the sites, their
pages and visits are seen only by whoever manages research (`strategy.manage_research`). Others with
`strategy.view_sources` see the ways to the web, their state and how much was read. What was read for a company its readers see as evidence of that company.
The free search never looks through pages that were read for a company: a hit there would tell another company of it.

## 8. What a person can change

On the page "Sources and research": stop all reading at once; pause, exclude or open a site, with a reason from a list; say who publishes there and under
which terms; close parts of it; set how often and how much, how long its words are kept and how long an excerpt may be, or that no wording is kept at all; turn each way to the web on or
off; enter a key and a price; add and remove public lists. Each change is in the audit trail, a key never.

Words of a page are kept for 180 days after it was last seen so, facts and their short excerpts longer. A page that
forbids keeping or quoting is kept without its words. A site that reserves its text against evaluation by machine is not read.

## 9. What it does not do

- It opens nothing that asks for an account, and says that such a source cannot be read. What the owner may export there lawfully can be given to the center as a file.
- It does not look for persons, and keeps no profile of one.
- It answers no captcha, passes no pay wall, and turns away from a guard.
- For the center it reads no PDF of the web, and it takes no price out of running text. The compliance center reads a law that is published as a PDF.
- It is not a search engine. Without a search service or a model it finds only what the lists and the known sites lead to.

## 10. Tried on real pages

On 24 December 2026, once and slowly, from a machine that reaches the web through a proxy that opens what passes:

| What | Result |
|---|---|
| A feed of links (Hacker News), a feed of posts (W3C) | Read, with their entries as facts |
| A page of an app store (Apple) | Read: 15 facts out of its structured data |
| A shop made for practice (books.toscrape.com) | Read and followed along its list. No facts: it marks no prices |
| A page of a product made for practice (web-scraping.dev) | Read: 11 facts out of its structured data, with its name and rating |
| A page written by a script (quotes.toscrape.com/js) | Told as one that needs a browser, and read in the browser with its cell: 10 quotes, 8 requests, 2 of them refused, 2.5 seconds |
| GOV.UK, followed along two lists | Read |
| Open searches of GOV.UK, the Federal Register and WordPress News | 20, 7 and 10 hits |
| Search pages of Google News, Bing and arXiv, and an address of Wikipedia closed to programs | Refused by their robots files, and told so |
| hnrss.org, GDELT | An error of the server, and no answer in time |
| Names that lead to an address inside (localtest.me, nip.io) | Refused by the gate |

The containers of the browser were not built or started there, because no Docker was running; the service and
the gate ran as programs. The two search services were not asked, because no key was at hand: how they answer is written after their documentation.
