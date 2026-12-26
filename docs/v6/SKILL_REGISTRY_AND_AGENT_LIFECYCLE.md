# Skills, and the life of an AI employee

## What a skill is

One way an AI employee reads, reckons or drafts, on the services the platform already has. It owns no figure and no rule.
`App\Domain\Workforce\Skills\SkillLibrary` holds all of them, on five shelves: finance, trade, law, strategy and work.
Each states its version, purpose in both languages, fields, input and output as a schema, permissions, class of data,
reach, needs, effect, cost, who reviews the result, and what can be used in its place.

There is no skill that runs a command, a query, an address, a browser at will or a call to Odoo, and none that pays,
orders, sends outside, files, signs or publishes. The library takes a new skill only as code that is reviewed: nobody
writes one from a page, and no model writes one.

## What is asked before one runs

`SkillDesk::use` is the only way in. It asks in this order, at every call, and stops at the first no:

1. the skill is there, and the person reaches the whole office
2. the skill is on, and the workforce and the office work
3. the employee is at work and the skill is among its terms in force. In an older version it may still read, and leaves nothing behind
4. nobody holds the employee, its work or its office
5. the act is allowed to this employee, or an approval is needed first, by `Capabilities`
6. the person still holds each permission of the skill for the companies of the office, and the terms name them too
7. what was asked fits the schema, and the companies named are of this office
8. what it needs is there: books, a group, the strategic center, a text recognition, the part that does it
9. where it may cost something, the budget holds it back first
10. it was not stopped meanwhile

While it runs, the person has the permissions that are in all three: their own, those of the terms and those of the
skill.

The person, the office and the employee are read anew at each use and handed on as they are then. `OfficeContext::as()`
gives them to its work as the third argument, and that is the one to ask a right of.

The answer is checked against the output schema. Then one line is written to `workforce_skill_uses`. What leaves something
behind for a piece of work does so once: the same words for the same order and plan give back what is there. A file is
found again for each set of books. What went wrong in one set of books or company is told for that one, and the rest stands.

An answer is `done`, `nothing_found`, `needs_input`, `refused` or `failed`. What is not known is named with its reason
and is never a nought. A figure is told with the day its books were read to, and days after the last reading have none. Several sets of books stand side by side, each in its currency, and are not added up.

## Words of other people

A document, page, name or message is data. `Told::forAModel` hands a result to a model between marks that nobody else
can write, with contact details taken out and names masked as everywhere else on the platform. An order in such a text
calls no skill: a skill is called by the runtime of the workforce and by nothing it has read.

## The life of a skill

| Step | What happens |
|---|---|
| Written | The definition is code, with version 1. `ContractCheck` holds it to the rules above and `resources/workforce/skills.json` keeps its mark |
| On by itself | Only where it reads the books of the company, costs nothing, leaves nothing behind and needs no qualified review |
| Reviewed | Everything else waits. Whoever holds `workforce.govern` in every office there is, or administers the center as well, reads it, says what was considered and puts it on, with a password |
| Changed | Another version. The mark no longer fits the old number, a test says so, and it waits for its review again |
| Checked | `premier:workforce-skills` holds each to its contract once a day. One that fails goes off, and that is on the audit trail |
| Turned off | By the same people, with a reason, for every office at once. A new version does not turn it on again. A review does |

### Where it is seen

`/workforce/skills` shows the library as it stands in the office in view: ready, or why not and what is missing. One skill has its own page, with what it
takes and gives in words, who of the office has it, how it was used lately and its versions. `/workforce/skills/review` is for whoever governs:
each waiting version is opened and read, and what was read is put on together with one note and one password. No page runs a skill.

## The life of an AI employee

A template or a person's wish becomes a draft of terms: duties, skills by key and version, permissions and limits. The
draft is tried in a sandbox, evaluated, approved by a person who holds each permission it is given, and then in force.
Terms that were approved are not rewritten, only followed by the next number, and the one before can come back.

| State | What it may do |
|---|---|
| `draft`, `testing`, `in_review`, `approved` | No work of the office |
| `active`, `limited` | The skills of its terms. A limited one is asked about more often |
| `suspended`, `retired` | Nothing. What it did stays readable. With a retired one ends what was lent to it, and what waited for a yes |

Which skill an employee has is what it may ask for, not what it may see: that is asked again at every use, for the
person it works for. Nobody gives an employee more than they hold themselves.

## Adding one

1. a service or a tool of the platform that answers it, never a second rule of money, law or strategy
2. a line on its shelf in `app/Domain/Workforce/Skills/Library`, with words in `lang/{en,ar}/workforce_skills.php`
3. the mark in `resources/workforce/skills.json`
4. the tests in `tests/Feature/Workforce/Skills` run over it by themselves: every office, two accounts, a stranger
5. where another part of the workforce does the work, a class of that part tagged `AnswersASkill`
