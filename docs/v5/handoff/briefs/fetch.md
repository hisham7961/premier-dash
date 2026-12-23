# `fetch`: one safe way to read the public web
Migrations `2027_06_02_*`. Paragraphs §8, §9, §28 (threats). Directive §7, §30. Sheets `ai` (§8), and what lane `gateway` left: `App\Domain\Support\PublicAddress`. Documents: rows S32.4 and S32.5.

Build §5 of the architecture page: module `Research`, its five tables, `PageReader`, `SiteReader`, `WebSearch`, `Observations`, host rules, kill switch, visits, and the renderer. Until `spend` is there, `Allowance` has a simple bounded implementation.

- Adapters of `WebSearch`: (a) feeds, site maps and official lists, free, first; (b) the owner's own addresses; (c) an HTTP search service whose key an administrator enters (`request_credential` is not yours to call: a form on the page, stored encrypted), off
  without it; (d) the model with web search that V4 has, off without provider and budget. Each says capability, provider, price, limits, languages, last success and last error.
- Extraction: JSON-LD (Product, Offer, AggregateRating, Organization, SoftwareApplication, NewsArticle, BreadcrumbList), Open Graph, microdata, feeds, site maps, tables with prices, `hreflang`, dates of publication; numbers in Arabic and Latin digits, thousands and decimals by locale, currency only
  where the page says it. What cannot be read for sure is not read. Every fact keeps its excerpt (short) and its method. A page of a well known kind (store, app store, video channel feed) is read by its public structured data, not by a private interface.
- Hostile pages: orders in the text, hidden text, forged identity, a redirect to an address inside, a name that changes its answer, a bomb of zipped bytes, an endless page, a trap of endless links, a file that says it is something else. Each has a test with a server of your own in the test.
- robots.txt decides, with our own honest name of the reader; a robots that cannot be read means no reading. Rates per host, backoff, a breaker. Login, captcha, pay wall and bot defence are recognised and told as `blocked`. No header pretends to be somebody.
- The renderer: `infrastructure/renderer` (small service, own container, own network, egress proxy that judges each connection, one fresh profile per address, no downloads, no forms, no popups, limits of time, requests, bytes, memory). In this container Chromium is at
  `/opt/pw-browsers/chromium`: run the service beside a test server and show that a scripted page is read and that an address inside is refused by the proxy, not only by PHP. In compose behind `profiles`, off by default.
- The legal fetcher keeps its own rules and calls the shared transport; its tests stay green.
- Try it once against a few public pages that the network of this container allows and say in the report exactly which, with what result. If none is reachable, say that: it stays unverified outside.
- Page of the center: "Sources and research" (`/strategy/sources`): adapters and their state, hosts, last visits, errors, pause; `strategy.view_sources`, changes `strategy.manage_research`.
