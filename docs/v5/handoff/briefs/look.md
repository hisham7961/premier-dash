# `look`: discovery, research runs and watchlists
Migrations `2027_06_06_*`. Paragraphs §7, §8 (last half), §9, §27 (watchlists), Appendix A3 and A5. Sheets `ai`, `sec`, `perf` §5; turns by `Support\WorkTurns` (`arch` §5).

- `ResearchPlanner::plan(Knowledge, Aim): ResearchPlan`: which questions, in which languages and countries, in which words, from which seeds, with which limits. Words come only from `Knowledge::publicTerms()`, the aim and public vocabularies through one `QuerySanitiser`; a figure, a customer, a supplier, a plan or a
  name that is not marked public stops the query and says so. The words are kept with their origin, readable only in the company.
- `ResearchRuns::start|carryOn|stop`: a run on the lane `research`, in steps, with its limits, resumable, never twice for the same aim and day. It asks `WebSearch`, `PageReader`, `SiteReader`, keeps what it saw as evidence, and hands finds to `PartyBook` as candidates with relevance, reasons and what speaks against them. A weak lead stays a candidate.
- Relevance is worked out from the profile (activities, brands, products, price band, places, customers, channel), with `ScoreDesk` and in words; without enough profile the result is marked exploratory and says which facts would help. The same words for a cosmetics distributor, a hosting company and a subscription app give different peers, and a test shows it.
- Two sources that disagree are both shown; copies of one text count once; a heavy claim needs a second independent source or stands as unconfirmed.
- Watchlists over every kind §27 names (competitor, product, price, brand, site, channel, category, market, supplier, partner, opportunity, word, law by link to V4): seed or suggestion, value now and before, last seen, weight of a change, cost, next visit, threshold, priority, snooze, pause with reason, notices, owner, budget, exclusions, history. The rhythm adapts to how
  often something changes, within the limits. What cannot be watched says so instead of looking quiet.
- Kinds of page change reach the piece they concern as `Change::PUBLIC` with the observation.
- Pages: research (ask, runs, results, words used), coverage (what is watched, last success, stale, refused, cost), watchlists with one item's history, candidates to confirm or refuse, exclusions.
