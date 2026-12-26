# V6: what the owner decides

Approved before and kept as they are: the five of V4 (`docs/v4/OWNER_DECISIONS.md`), the nine before V5 (`docs/pre-v5-review/OWNER_DECISIONS.md`), D01 to D12 of V5 and D01 to D10 of V6 (`docs/specifications/MASTER_V6.md` §2). None of them is asked again.
On 25 December 2026 the owner approved three pictures as the visual direction of the office, and left the shape to us (`OFFICE_VISUAL_DIRECTION.md`).

Open, none of them stops the work:

| # | What | Until it is decided |
|---|---|---|
| 1 | Putting V6 on the production server | Not done. It is on `main` since 26 December 2026, on the owner's word, and joining deploys nothing |
| 2 | Turning the workforce on, for the installation and then office by office | It is off. V1 to V5 work as before |
| 3 | A budget for words of a model and for paid research by employees, for which office and how much in a month (`/workforce/costs/budgets`) | None is set: every employee works with the engines, and says where words of a model would have been added |
| 4 | Which model an employee may use, and which provider may have data of which class (`/admin/ai`) | None beyond what the installation already uses. Without a budget no employee asks one |
| 5 | Who beside the owner holds permissions of the center, above all who may approve employees and who may stop everything | Nobody |
| 6 | Whether the three approved pictures may lie in this public repository, for whoever goes on from another account | They do not; the direction says in words what is in them |
| 7 | An installation with one single person: may the owner approve an employee they drafted themselves, where its terms are those of the catalogue, unchanged? §28.5 asks for no approval of one's own | No. Whoever wrote in a version does not approve it, the owner included; a second person with `workforce.appoint` does |
| 8 | Whether many drafts of one opening (forty employees of a new company) may be approved in one act | No. Each version is approved by itself, with its digest; the password is asked for once and holds for the few minutes it always holds |
| 9 | Whether the AI reporting accountant may read salaries and the accounts of the owners, which a balance sheet and a full income statement show | No. It prepares what its terms open, and of the rest it says which right is missing. Whoever may appoint can add the right to its terms |

On the day of the upgrade the owner decides nothing: the center comes in empty and off. Rows 2 to 5 are for the day it is turned on, in this order; how each is done stands in
[OPERATORS_GUIDE.md](OPERATORS_GUIDE.md) §1 and §5, and how it is turned off or taken back again in §2 and §10 there.

Settled by us within what is approved, and open to a word of the owner at any time:

| What | How it stands |
|---|---|
| Lifting an emergency stop of an office | Only by whoever governs or administers the center, with a reason. A pause is lifted by whoever may set it |
| Who arranges an office, moves desks and chooses looks | `workforce.design_office`, which nobody has until the owner gives it. A person chooses their own look |
| An empty room | Given back after 30 days, unless it was arranged by hand |
| Going on again after a suspension | Whoever may stop an employee (`workforce.stop`) may also let them go on, whoever stopped them: they come back exactly as they were before, never with more. Lifting a limit that belongs to their appointment asks for `workforce.appoint` |
| What an employee may be allowed at all | A closed list. Reading how old the mirror is and what failed in it belongs to it, for whoever looks after the data; choosing and changing models, rights, budgets and users never does |
| A bill for AI that is lower than what was estimated | Entered by the owner alone, because it frees money of a budget. A higher one is entered by whoever manages the budgets of the office |
