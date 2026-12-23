# lawphone: writing the law on the phone

Gaps: `gaps.py --list lawphone` (S6.16, S31.7, S22.17); the tax settings named in S6.16 are `run`'s. Prefix `2027_03_25_` (you will hardly need one).

The specification lets only the administration of sources and credentials stay on the web. Writing the law is neither, so it is done on the phone too: adding and correcting a place, an authority, a weekend and a year's holidays; beginning a version of a place's rules, writing a rule with its conditions, its text and its cases, trying it, sending it for approval, approving, publishing, withdrawing; taking one in from a file and handing one out; answering a rule a model drafted; settling whether two rules are one.

- The server side stands. Read the web's pages and forms (`WriteRulePage.vue`, `PackPage.vue`, `RuleVersionPage.vue`, `JurisdictionPage.vue`, `components/legal/law/`, `components/legal/calendar/WorkingDays.vue`) and give the phone the same acts, words, refusals and order. The grammar of a rule comes from the server: build the form from it and copy no list.
- A rule's form on a phone is a series of short steps with the draft kept between them, never one page of forty fields.
- Approving and publishing ask for the password and show the digest and the whole content that is approved, as the web does.
- Take these off "Only on the web" in what you hand in, and write the lines for the page table (the lead edits the document); correct the comments and words that send the reader to a computer.
`law` works on sources, texts and the gate that lets a rule in force; `ask` adds inputs and a list for what a percentage is a share of: read what they landed before you hand in.

## What changed under this piece since it was written (23 December)

`law`, `ask`, `taxes`, `when`, `mend` and `ops` are in. Read `reports/{law,ask,taxes}.md`; what matters for a form:
- **The grammar the server sends has grown**, and the form is built from it alone. New kinds of outcome with questions beside others (`RuleGrammar::BESIDE`): `profit_division`, `double_tax_relief`, bands of a tax on profit. What a percentage is a share of is one question with a closed list (`Rules/ShareOf`, `RuleGrammar::SHARE_OF`). Inputs about trade, purchases, states, branches and the company itself (`DealingFigure`, `PartOfTrade`, `LegalFactKey`) come by name and words from the server, with what a fact is about (one country, or none).
- The phone's rule form already filters by country and by `is_invented` where it reads: keep both when it writes.
- **A rule goes in force only on a text that was accepted and compared with the official one.** The version carries `texts`, each with `trust.sources`, `verification`, `compared_on`, `compared_with`. Say what is missing before somebody sends a rule for approval, with the way to the comparison.
- Where a version stands is changed by `POST …/versions/{v}/status {status, note}` out of the `marks` it carries, and nothing else is offered. That belongs in `pack_screen.dart` and `rule_version_screen.dart`.
- Published exchange rates of an authority are recorded and approved on the page of a place (`taxes`), and forms, layouts and taxonomies stay on the web on purpose (they are the setting up of a connection to an authority).
- `legal.approve_rules` is given by an owner only, and nobody approves what they wrote.
- Points 27 and 28 of the loose ends are done. Of the phone's open points take none: `pages` has them.
- Then R35.21, R6.5 and R6.23 can go from `partial` to `implemented`: put them into `rows/lawphone.json` with their evidence.
