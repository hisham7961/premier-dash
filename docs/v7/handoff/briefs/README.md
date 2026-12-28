# The pieces of V7

Each file is one engineer's work: worktree `/tmp/premier-v4/wt/<piece>`, database `pd_<piece>`, rows `python3 tools/v7/matrix.py --list <piece>`. Read `../RULES.md`, then `../../ARCHITECTURE_AND_REUSE.md`, then `../STANDS.md` (what stands and how it is called), then the brief with what it names, then the paragraphs of
`docs/specifications/MASTER_V7.md` it names. Who makes connectors reads `connectors.md` as well, who makes an area `areas.md`. The rows are the short form; the paragraph is what is asked. Never more than eight engineers at a time.

| Wave | Pieces |
|---|---|
| A, the ground | `base` (modules, doors, rights, switch, loaders, menu, the invented world), `facts` (datasets, records, intake), `wire` (manifest, gate, reader, accounts and secrets) |
| B, the engines everything rests on | `runs` (reading as a job, going on, playing again), `links` (which things are one, and the view round one of them), `ties` (what follows from what, what settles what, and where the two do not agree), `trust` (who is believed, do they agree, where a figure comes from), `metrics` (figures and engines), `hub` (what happened, messages from outside), `world` (two years of invented business, for pictures and measurements), `files` (statements and tables by hand), `ground` (views and blocks on web and phone), `builder` (a connector made here) |
| C, the sources | `shops`, `ads`, `pay`, `ship`, `cloud` (connectors with invented answers), `center` (pages of the integration center), `life` (an account from its first day to its last), `phone` (blocks and shell of the phone) |
| D, the areas | `marketing`, `commerce`, `treasury`, `supply`, `tech`, `ops`, `assure`, `terms`, `plan`, `keep`; beside them `reports` (the two advertisers that make a report first) |
| E, over all of them | `tower`, `guard`, `crew`, `whatif` |
| F, the gate | `proof` in four parts, each with a brief of its own beside `proof.md`: `scenes` (scenarios A to G and which test holds what), `walls` (isolation and threats), `speed` (alone on a quiet machine), `upgrade` (H, there and back, by another clock); the round over every page; one independent reading |

Migrations carry the day `2027_08_<nn>` of the brief. A piece builds server, web and phone of its own pages: a view needs no page of its own, so most of what a piece shows is there on both clients as soon as its `View` answers.

What is shared is written by one piece only:

| What | Who |
|---|---|
| The permissions, `ConnectAccount` and `ConnectSource`, the way back, the first rows of the three modules in `ModuleBoundaryTest` and `ARCHITECTURE.md` §2 | the lead's first commit. The two boundary maps say what is imported today: name in your report what you import that they do not know yet |
| `PageRegistry` (one entry, nine areas), `routes/enterprise.php`, `Providers/Enterprise/*` list, `EnterpriseWorld` | `base` |
| `Fabric\Datasets\Datasets`, every table `fabric_<dataset>` and its model | `facts` |
| `Connect\Contracts`, `Connect\Way\Gate`, closed lists of the manifest, what is added to `connect_accounts` and `connect_sources`, `connect_secrets` | `wire` |
| `FactSource`, `Dimension`, `MetricRegistry`, `MetricContext` | `metrics`; an area adds its metrics in a class of its own that `metrics` has made room for |
| `Enterprise\Views`, blocks on web and phone | `ground` |
| `Fabric\Events\EventType` | `hub`; others add one line each with its facts |
