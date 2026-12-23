# lawphone: writing the law on the phone

Gaps: `gaps.py --list lawphone` (S6.16, S31.7, S22.17); the tax settings named in S6.16 are `run`'s. Prefix `2027_03_25_` (you will hardly need one).

The specification lets only the administration of sources and credentials stay on the web. Writing the law is neither, so it is done on the phone too: adding and correcting a place, an authority, a weekend and a year's holidays; beginning a version of a place's rules, writing a rule with its conditions, its text and its cases, trying it, sending it for approval, approving, publishing, withdrawing; taking one in from a file and handing one out; answering a rule a model drafted; settling whether two rules are one.

- The server side stands. Read the web's pages and forms (`WriteRulePage.vue`, `PackPage.vue`, `RuleVersionPage.vue`, `JurisdictionPage.vue`, `components/legal/law/`, `components/legal/calendar/WorkingDays.vue`) and give the phone the same acts, words, refusals and order. The grammar of a rule comes from the server: build the form from it and copy no list.
- A rule's form on a phone is a series of short steps with the draft kept between them, never one page of forty fields.
- Approving and publishing ask for the password and show the digest and the whole content that is approved, as the web does.
- Take these off "Only on the web" in what you hand in, and write the lines for the page table (the lead edits the document); correct the comments and words that send the reader to a computer.
`law` works on sources, texts and the gate that lets a rule in force; `ask` adds inputs and a list for what a percentage is a share of: read what they landed before you hand in.
