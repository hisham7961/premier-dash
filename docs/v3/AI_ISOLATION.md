# AI Isolation and Memory Security

**Status: V3 §42 implemented.** Seven scopes recorded on every stored turn, three of them
revalidated on every read, eleven leakage channels accounted for — four of them closed by having
nothing to leak from.

Specification: `docs/specifications/MASTER_V3.md` §42. Read it first — this document explains the
implementation, not the requirement.

---

## 1. What a conversation is, structurally

A conversation is rows in Premier's own PostgreSQL: `ai_conversations`, `ai_messages`,
`ai_message_sources`, `ai_attachments`. Not the gateway's store, not a provider's, and not a vector
service somebody will have to remember to purge. Conversations are per user and are not shareable:
there is no endpoint that hands one to somebody else, because *"isolated per user"* is a simpler
rule to hold than any sharing rule.

A stored answer is the most dangerous thing in the application, because it is business figures
already written out in prose, outside the engine that scoped them. Every protection below exists to
stop a stored answer outliving the authority it was produced under.

---

## 2. The seven scopes §42 requires

§42: *"Every conversation and stored message must retain: workspace scope; user identity;
authorized connection scope; company scope; relevant entity scope; data classification; tool
evidence scope."*

| Scope | Where it lives | Note |
|---|---|---|
| User identity | `ai_conversations.user_id` | The conversation belongs to one person and is never shared. |
| Company scope | `company_ids` on the conversation **and on every turn** | Repeated on the turn deliberately: the scope can change mid-conversation, and a read has to judge each turn on the scope it was actually answered under. |
| Connection scope | `connection_ids` on both | Which Odoo each answer was read from. A company id implies its connection only while that company row exists. |
| Entity scope | `ai_messages.asked_about` | The record the question was asked from — kind, id, the label read off the record, period, currency, tax basis. Resolved by the server, never written by the client. |
| Data classification | `ai_messages.classification` | How far the data in this answer was allowed to travel. |
| Tool evidence scope | `ai_messages.evidence` | Which tools ran, with which arguments, and how many rows came back. Never the payloads — that would be a second copy of the business data outside the scoping that produced it. |
| Workspace scope | the installation | One workspace per deployment; the company and connection scopes are its subdivisions. |

Plus one the brief does not name and the next section needs: **`required_permissions`**, the
permissions the tools behind this answer required.

Migration: `2026_12_21_090000_record_the_full_scope_of_every_stored_turn.php`. The connection scope
is backfilled from the companies, because it can be recovered honestly. The classification and the
permission list are not backfilled, because they cannot be: old turns keep null, and the read path
treats null as *not recorded* rather than as *nothing required*.

---

## 3. Revalidation: three checks, on every read

§42: *"Revalidate current permissions when retrieving historical content."*

`App\Domain\Ai\Chat\ReadScope` is the whole of it. A turn is shown only if it passes all three:

1. **the company scope** — every company the turn covers is in the scope this request resolved;
2. **the connection scope** — every Odoo connection behind those companies is still readable;
3. **the permissions** — every permission the tools behind the answer required is still held.

The third was missing, and it is the one that failed quietly. A reader who kept all their companies
and lost `finance.view_profit` passed the company check on every turn, so a conversation about
margins stayed open to them indefinitely: the figures were gone from the dashboard and still sitting
in the assistant's history. §27: *"Hiding a menu is not authorization"* — and a conversation is not
an exemption from one either.

A turn that fails is **replaced, not deleted**. The stored row is untouched — the owner may restore
the access tomorrow, and deleting history to enforce a permission would be a different lie. What
goes out instead carries no content, no blocks, no figures, no sources, no subject chips, no
classification and no permission list, plus a sentence saying it cannot be shown.

The withheld copy is **built from the fields that are safe to keep**, rather than copied and then
emptied, so a column added later is absent by default instead of leaking by default.

### One sentence, whatever the reason

`refusedFor()` returns which of the three failed, and the reader is never told. A wording that
distinguished *you lost the company* from *you lost the permission* would say which of the two
happened, and in a conversation whose subject they can no longer see that is itself a disclosure.
The reason exists so the server can count the kinds.

### The same check guards the model's context

`Conversations::context()` filters earlier turns through the same `ReadScope` before handing them
to the model. Withholding a turn from the screen and then replaying it to a model would hand back,
through the next answer, exactly what the screen refused to show.

---

## 4. Changing company

§42: *"When a user changes company: make the context change visible; prevent accidental reuse of the
previous company's financial figures; separate contextual conversation state; revalidate stored
memories and summaries."*

**Prevented.** The scope a read is judged against is the scope the request resolved — the selector's
scope, not the reader's whole grant. A turn answered about Alpha is not readable, and not replayable,
while only Beta is selected. The rule is subset, not equality: narrowing withholds, widening does
not, so a combined scope still reads a single-company turn.

**Visible.** Each turn comes back with the companies it was answered under and `scope_changed`, true
on the first turn under a scope different from the turn before it. Enforcing a change silently is
half the requirement; a conversation whose second half is about a different company reads as one
continuous answer unless the client can draw the break.

### The scope defect this uncovered

Writing those tests found that `AiChatController::scope()` called `CompanyContext::resolve($user)`
with no ids — which discards the middleware's §7 resolution and widens the request to **every
company the reader may see**. The assistant answered across a reader's whole grant whatever the
selector said, and reported that as the scope in `meta.companies`. `InsightController` did the same,
so every insight was computed across all companies at once: a revenue shift measured over two
businesses added together is not the shift either of them had.

Both now read the resolved context, as every other surface does. §41: *"Every answer must use the
selected authorized company scope."* §58: *"Never combine companies by default. Never bypass scope
through AI, reports, exports, or caching."* Pinned by three tests in `AiMemoryIsolationTest`.

---

## 5. The eleven leakage channels

§42: *"Prevent leakage through: retrieval; embeddings; summaries; cached answers; tool arguments;
source links; reports; uploaded files; model fallback; streaming events; logs."*

| Channel | How it is closed |
|---|---|
| Retrieval | `ReadScope` on every read of a turn, a title, an attachment and a citation. |
| Embeddings | **There are none.** No vector store, no index, no similarity search. |
| Summaries | **There are none.** No rolling conversation summary is generated or stored. |
| Cached answers | **There are none.** No answer is cached; the cache holds gateway health and settings, nothing a reader asked. |
| Tool arguments | A tool receives a `ToolContext` built by the server from the resolved scope. Nothing a client or a model sends decides which company a tool reads. |
| Source links | Built by the application from the records a tool actually returned, validated, and stored in their own table. A model cannot add one. |
| Reports | The assistant runs reports through the shared Report Engine under the same scope and the same permission as the Reports Centre. |
| Uploaded files | Scoped to the conversation and to the companies in scope when they were uploaded; re-authorised at list, at download and at each question that carries one. |
| Model fallback | A fallback is an ordinary routing step, so the classification ceiling binds it structurally: a model not approved for the data at hand is passed over, never used as a last resort. |
| Streaming events | **There is no streaming surface.** The gateway is called with `stream: false`, and the only streamed responses in the application are authorised file downloads. |
| Logs | `Redactor` masks identities and figures; the gateway client logs no payloads. |

Four of the eleven are closed by absence, and `AiMemoryIsolationTest` asserts that absence against
the live schema: no table whose name contains `embedding`, `vector`, `memor`, `ai_summar` or
`ai_cache`. That test fails the day somebody adds one — which is the point. A memory store is a
reasonable thing to want and an unreasonable thing to add without re-reading §42.

### Long-term preferences

§42: *"Long-term user preferences may be reused only when safe. Do not carry sensitive business
facts across company scopes automatically."* The platform stores UI preferences — language,
timezone, reporting currency, the remembered company selection — on `user_preferences`, and no
business facts anywhere outside a conversation turn. There is nothing for a fact to be carried in.

### Protected privacy mode

§42: *"Protected privacy mode remains mandatory by default. External providers must not receive
unauthorized company information."* Protected is the default and the floor: a hosted provider
receives internal data at most, and identities are replaced with references before anything leaves.
`HistoryMinimisationTest` proves a name a turn restored for the reader is still not sent out by the
turn after it. Approved mode raises the ceiling per provider and is recorded with the person who
approved it and when.

---

## 6. Files

| Path | What it is |
|---|---|
| `app/Domain/Ai/Chat/ReadScope.php` | the three-way re-authorisation |
| `app/Domain/Ai/Chat/Conversations.php` | storing turns, reading them back, building the model's context |
| `app/Models/AiMessage.php` | the scopes a turn retains, and `scopeChanged` |
| `app/Domain/Ai/Privacy/Minimiser.php` | identities out, references in |
| `app/Domain/Ai/Privacy/OutboundPolicy.php` | the classification ceiling per provider |
| `database/migrations/2026_12_21_090000_record_the_full_scope_of_every_stored_turn.php` | the three columns §42 required and the row did not have |
| `tests/Feature/Ai/AiMemoryIsolationTest.php` | §42's rules, including the scope defect it uncovered |
| `tests/Feature/Ai/AiConversationTest.php` | the company half of re-authorisation |
| `tests/Feature/Ai/HistoryMinimisationTest.php` | what a second turn sends out about the first |
| `tests/Feature/Access/ScopeSelectionTest.php` | §7 and §8, which the AI surface now honours |
