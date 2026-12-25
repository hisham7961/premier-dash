# `memory` — what is known, by whom, and who may recall it (migrations `2027_07_09`)

Paragraphs: §12, §25, §28.6. Sheet: `docs/v5/handoff/reuse/ai.md`. Stands on `base`. Other pieces call `Contracts\Recall` and `Contracts\Keeper`.

Five layers, no second copy of what has a home. The company's: read where it lives (`CompanyKnowledge`, `CorporateMemory`, decisions and lessons of `OutcomeDesk`, plans, approved rules) through one interface `Knowledge\Source` each. The department's and the employee's: `workforce_knowledge` (office, department or deployment, layer, kind `fact|instruction|observation|inference|draft|correction|lesson`, words with their language, about what, source by reference with version,
authority `source|reviewed|person|employee`, confidence, applies to, observed, valid from and until, state `proposed|approved|refused|expired|replaced`, `needs`, order or decision, replaced by). A person's: `workforce_preferences`, for that person alone, by office or everywhere, never a fact or a right. Common: `workforce_public_knowledge`, which names no company, reviewed by a person before it is common.
`Recall::for(ActingFor, about, limits)`: rights asked for each item now; what the source says before what is remembered, reviewed before observed, new before old; contradictions are given both, with days; what is out of date is said to be so or left out; each item with where it comes from. Search by words in both languages (`Support\Reading\Folded`), without a store of vectors. Every recall leaves who, for what, which items.
`Keeper`: an employee proposes (from a finished order, a correction, a reviewed lesson), a person or a rule of the office approves; what an employee concluded never becomes a fact by itself; nothing is kept that a source holds; a correction replaces and does not erase; forgetting takes away words and leaves that something was taken away, with who and when, unless a legal hold stands.
Before words of a model: `Knowledge\Preview` shows what would be told, minimised as `Ai\Privacy` asks.

Pages (Learning and Performance): memory (layers, search, one item with source, use and history, what waits for approval, what is out of date, preview, log of reading), my preferences.

Hold by tests: one persona in two offices with the same product, number and brand; a person who lost a right, a company, a department; an item that rests on two rights of which one is missing; hostile words in an item; a summary against a newer figure; expiry by the company's day; forgetting and what quoted it; common knowledge tells nobody who asked for it.
