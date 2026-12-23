# How several people build at once

What keeps engineers apart who work on this repository at the same time, and how their work is joined. The
rules each of them follows are in [handoff/RULES_FOR_ENGINEERS.md](handoff/RULES_FOR_ENGINEERS.md), which
pieces are being built in [RESUME_HERE.md](RESUME_HERE.md).

---

## 1. What each one has alone

`tools/v4/lead/mkwt.sh NAME` makes all of it.

| Thing | Why |
|---|---|
| A worktree with a branch `wt/NAME` | Two people in one folder commit each other's halves |
| A database `pd_NAME`, named in `DB_DATABASE` for every command | The tests empty the database they run on. Two runs on one database fail with errors that do not name the cause |
| A brief that names the rows and the folders | The work is divided by folder of code, so that two people rarely open one file |

`vendor/` and `node_modules/` are shared by links. Nobody runs `composer` or `npm install` in a worktree.

## 2. What only the lead writes

| File | How |
|---|---|
| `docs/openapi.json`, `backend/resources/js/i18n/locale-keys.json`, the reference of metrics, the corpus of the evaluation | Written whole by a command, so they are made once after joining: `tools/v4/lead/regen.sh` |
| `tools/v4/delivered.json` and the matrix made from it | `python3 tools/v4/record.py FILE` takes in what a piece handed in |
| `ARCHITECTURE.md` and `ModuleBoundaryTest` | A new dependency between modules is asked for. Most turn out to be a port ([JOINING_SURFACE.md](JOINING_SURFACE.md)) |

Files that everybody has to open (`backend/routes/api.php`, `GenerateOpenApi.php`, `Permissions.php`, both
dictionaries on the web and `strings.dart` on the phone) are changed by adding lines at the place of the
subject and never by reordering. A conflict there is solved so that both sides stay.

## 3. Migrations

Each is named by its day and hour and they run in that order. One that names a table of another piece comes
after it. A migration that was joined is not changed: another one follows. `tools/v4/lead/fresh.sh` runs all
of them on an empty database at each joining.

## 4. A reason why a figure is missing

It is a closed list, and it stands in five places: `Unavailable.php`, `en.js`, `ar.js`, their test and
`strings.dart`. `UnavailableReasonCoverageTest` holds them together. Whoever adds a reason adds all five in one commit.

## 5. Joining

1. The engineer takes in the shared branch in the middle and once before the end, and hands in a clean tree
   with its rows, a report and what is left.
2. The lead joins it into `wt/int` with `takein.sh`, runs `quick.sh` (migrations, syntax, dictionaries,
   format, the web build) and `regen.sh`, then records the rows and pushes with `ship.sh`.
3. A piece that was not joined lives only on the machine of its session. One whose engineer is gone is begun
   again from its brief.

## 6. How many

Five to eight at most, three or four once only small pieces are left. The owner has said that the use of
tokens is too high when more work at once.
