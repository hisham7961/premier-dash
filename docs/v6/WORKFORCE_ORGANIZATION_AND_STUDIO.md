# The organisation of an office, and the studio where its employees are written

## Who works where

An office belongs to one company or to one group. An employee stands once in the registry (`workforce_employees`: name, title,
look, the role of the catalogue it came from) and works in an office by a deployment (`workforce_deployments`: department,
manager, reviewer, the person who answers for it, state). A shared employee has one identity and one deployment for each
office, each with terms, tests, approval, memory and budget of its own.

What an employee may do is a version of its terms (`workforce_deployment_versions`). The catalogue of the product holds the
roles in `resources/workforce/roles`: what they do, which skills they take, the level they begin at, what they need and the
activities they are made for. `RolesHere` says of each role how it stands in an office for whoever asks: whether it fits what
the company does, which of the data it works with are there, and which of its skills are ready, with the reason where not. A
role that lacks something is shown with what it lacks and is never left out silently. What the reader may not look up is told
as unknown and not as missing.

## From a gap to somebody at work

1. **A proposal or a wish.** `Proposals` reads open work, load, legal duties past their day, plans in force, books nobody reads
   and the activities of the company. Each reason says its count and its day, and counts only what the reader may see. Somebody
   who has time comes first, then doing more at once, then another skill, and only then another employee. A proposal is worked out when it is looked at and makes nothing. It is put
   aside with a reason and comes back when a reason is new or counts for more.
2. **A beginning.** Out of a role, a template of the office, another employee, a shared one, or nothing. `Builder` shows it
   before anybody is made, by writing the very draft and taking it back.
3. **A draft**, in ten steps: name and look, place and people, duties, skills, level, budget, schedule, results, language and
   instructions, training. Each says what it began from, what is missing and what is worth a thought.
4. **Tests**, asked through `Contracts\Trials`. Until something answers there, nothing counts as tested. A failed test keeps the
   employee a draft, or limited to what did pass.
5. **Review and approval** by the digest of what was read, beside what is in force (`Comparison`). Whoever wrote in it does not
   approve it. A level from which work begins by itself takes the right to govern as well.
6. **Work**, with a trail of who approved which version from when. A material change is a new version that goes the whole way
   again while the one in force stays at work. A piece of work keeps the version it was given to and obeys what holds today.
7. **Moving, suspending, retiring, bringing back.** Work in hand is handed over first. Whoever is brought back begins as a draft.

There is no other way. A name, a copy, a proposal, a template or a sentence gives nobody work.

## On the screen

| Page | What it is for |
|---|---|
| `/workforce/studio` | Who is on the way, stage by stage, and what each waits for; proposals with their reasons; who approves sensitive roles. `?change={deployment}` opens the writing of a new version |
| `/workforce/studio/new` | Three questions: whom to begin with, who it is, where it works. Beside them, in words, what it will do, see and cost. Nobody is made before the last one. `?from=role:{key}`, `template:{id}`, `copy:{id}`, `shared:{id}` or `own`, with `for` and `proposal`, begins at the second |
| `/workforce/studio/versions/{version}` | What comes next and what is in its way, the ten steps in words, or one of them as a question (`?step=`). Each is saved by itself. What somebody else saved meanwhile is shown beside what was written |
| `…/preview`, `…/compare` | Act by act what it may do for the reader; what differs from another version, and the history |
| `/workforce/studio/templates`, `…/{template}` | The patterns of the office, with the same steps but without place, money and people |

A step has its boxes in `lib/workforce/studio.js` (`fieldsOf`), and goes there and back with `heldIn` and `saidIn`.

## What is held by rules

| Rule | Where |
|---|---|
| Instructions hold no secret and nothing that reads as a permission or an exception. What gets past the reader of words opens nothing either: `Resolver` never reads them | `WordsThatGive`, `TermsCheck`, `Resolver` |
| Instructions are read by whoever writes, approves or governs. Others learn that there are some | `Comparison::readsInstructions` |
| A copy or a template takes terms along. People become "whoever answers for it", versions of skills are chosen anew, money, schedules' turns, memory, permissions that were lent, tests, approvals and work stay behind | `Templates::withoutPeople`, `Beginnings` |
| Employees of law and tax, of audit, and of any other role the catalogue calls sensitive (field `finance`) are approved by whoever was named for the field, and by nobody else. Where nobody is named, by whoever governs the office. Somebody who may no longer approve counts as not named | `Approvers` |
| The field follows from the role, the department and the skills: whoever holds the work skills of a sensitive role, or reviews the work of others, is of its field under any name. Terms in force come into another field only by who approves for it and did not write them | `Approvers::whyNotInto`, `StaffDesk::place`, `DepartmentDesk::close` |
| Whoever wrote words that nobody approved does not approve them in what is begun from them | `writers()` of a version and of a template |
| An approval is of the words, the name and the place that were read. Where one changes, it is asked for anew | `VersionRequests::who`, `renew` |
| What an employee will do is told by what decides at work, without a second list | `Preview`, `Resolver::wouldBe` |
| Two who write at once: the second is told that it changed | `lock_version` |

A template of an office is seen in that office alone. The roles of the catalogue and the skills are shared by all, and both
grow by code that is reviewed.

The tables and their tests: [data/studio.md](data/studio.md) and [data/base.md](data/base.md). The life of a skill:
[SKILL_REGISTRY_AND_AGENT_LIFECYCLE.md](SKILL_REGISTRY_AND_AGENT_LIFECYCLE.md).
