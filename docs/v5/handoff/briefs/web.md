# `web`: the center on the web
Paragraph §5, Appendix A6. Skills: `.claude/skills/premier-ui-excellence/SKILL.md` first, `dataviz` for charts. Sheets `ux`. Document: S32.11 (web half).

- First and once: the functions that make a centre out of its list of pages (`legalNavigation`, `wayIntoTheCenter`, what is turned off, the page names for the search) and the frame `LegalCenter.vue` take their list as a parameter (`lib/center.js`), the legal centre is their first user and its tests go on passing. A second copy is a defect. Pages load through
  the one loader of the work before V5 (`docs/v5/handoff/reuse/clients.md`), never through a watcher of their own.
- One entry in the main menu, "Strategic Intelligence Center" / «مركز الذكاء الاستراتيجي», nothing else. `pages/strategy/StrategyCenter.vue` as the frame: one company picker (or a group, by name, for who may), filters (activity, brand, product, category, market, country, days, basis, currency) that a page
  declares it understands, one search, saved views, the seven groups of §5 as a side navigation that folds, on a phone's browser as a sheet.
- What is in view (company or group, filters, days) lives in the address and one store; every request of the center carries it, answers of another view are dropped (`X-Authority` and the scope's own mark), and a deep link asks again.
- The list of pages is made of the files `lib/strategy/pages/*.js` and the server's `pages`; the start page is the control tower (piece `office`), and until that is there the first page the person may open.
- Parts every piece uses, in `components/strategy/`: figure with its state, reason, days and source; statement with standing; evidence list with withheld note; score with parts, coverage and blockers; confidence with reasons; freshness; `Said` lines; empty, off, partly closed, stale and failed states; a table
  that becomes cards; line and bar from what exists (`TrendChart`, `ForecastChart`, `BarList`, `WaterfallChart`), and the two that do not exist yet, a scatter and a matrix, made once with the colours, dashes and markers of `lib/chartPalette.js` and a table for screen readers beside the canvas; compare table; stage bar; decision buttons that go through approval. A page of examples is not shipped; the parts have small tests.
- The page that says the center is off, for who may turn it on, and the settings page with switch, permissions explained and links.
- Arabic first, right to left, dark and light, keyboard, reduced motion, 375 to 1280 pixels. Small plain sentences on method, no jargon.
- Tables of texts for the pieces: `i18n/strategy/*`, joined in `i18n/ar.js` and `en.js` so that the manifest tool and the tests of the dictionaries still see every key. The same way of joining for the phone is `phone1`'s.
