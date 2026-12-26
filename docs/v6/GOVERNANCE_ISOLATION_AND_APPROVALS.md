# Governance, isolation and approvals of the workforce

What an AI employee may do is decided at each step from what is true then, and never remembered. Nobody can write it
into an instruction, a page or a document: those are read as text.

## What decides

`Contracts\Capabilities` gives one verdict for one act, and the first no ends it:

1. Acts no employee ever does (to pay, to send outside, to approve, to change rights or accounts, to write to Odoo) and
   acts nobody wrote down.
2. The person it works for reaches the office still.
3. Nothing over it rests: piece of work, employee, department, schedule, office, everything.
4. The office works, and the person holds what the skill reads, in every company of the office.
5. The employee is at work, holds the skill and has the permission in its terms or lent for now.
6. Its level lets it, and what it begins by itself is named in its terms.
7. No rule of the office forbids it. A rule that asks for a yes sends it to a person. A rule for a class of data holds
   from that class up, and for an act of which nobody can say what class it reads.

Inside that, every right is asked under the ceiling of its terms (`AuthorityCeiling`), so older code called for an
employee gives no more than its terms and its person both allow. Nothing below adds to it: a level, a rule, an officer's
title and a permission that was lent only narrow, or are held by whoever lends them.

## Money

For an employee money is spent only where a person who may spend answers for it, the budget of the office pays that
source, and no rule or pause of the office stands against it (`WhoPays`, `MoneyForAnEmployee`). Which of them is missing is
said in words.

## Approvals

There is one gate, `ApprovalGate`, and one table. The workforce asks four things of it: a version of an employee, a
permission for a time, a budget, and a piece of work a rule holds. Each names its exact content by a digest: what was
changed since is asked anew. A yes covers the acts and the questions it names and no other act. Whoever asked, prepared it or is worked for does not answer, whatever they hold, and an
employee never does. A version of level three or four takes the right to govern beside the right to appoint.

The approval center of an office is a view over that table. What law, strategy and finance ask is told there to
whoever may read it, with the page that answers it. It is never answered for them, and their rules are not touched.

A request is shown whole at `/workforce/approvals/{id}`: what exactly and which version, what it changes against the one
in force, who asks, its test, sources and limits, what it costs, who can say yes now, what keeps the reader from it and
until when. Work that rests on a permission the reader lacks there is told only as waiting, without its title, aim,
questions or notes, and somebody else answers it. An answer carries the digest that was read; what moved meanwhile is read again and not approved.

## Isolation

- Each table of the workforce names its office and is found only while that office is in scope; without one it answers nothing.
- An office is reached by whoever holds every company behind it. Another reads that it does not exist.
- In the office of a group nothing of the office of one company is told, and the other way round.
- A person who loses a right loses it for what waits as well: it is asked again when the work begins, at each step and when a result is handed over.
- A notice that names an office is read by those to whom that office is open now, by the rule of its trail. One that rests or is turned off closes nothing that was told or handed over before.
- All of it is held together by `tests/Feature/Workforce/Isolation`, whose tests are made out of the lists of the product: a new address, table, job, notice, file, act or skill falls under them by itself, or is named there with its reason.
- An adviser from outside has nothing of the workforce.

## Pause and emergency stop

A pause and a stop hold from the moment they are pressed: nothing new begins, the step that runs ends, no further call
is made. `asked` and `rests` are told apart; the second is put down when the last work has come to rest. What cannot
be called back is said before: a call that is under way is charged for.

Whoever may pause lets go on. A stop of an office or of everything is lifted by whoever governs or administers, with a
reason. Lifting begins nothing. A result of work that was begun before a stop waits for a person.

A stop of the legal officer, or of public research, says first that the law is followed up by nobody meanwhile and
wants that confirmed. Sources, providers and models have one switch each; the older pages show the same one. The rest of
the platform goes on in every case.

Who stops need not be able to read what they stop: it is counted and ended all the same. Of a stop over everything each
office is told what ran in it alone. Whoever administers the center may stop every office, confirms that offices beyond
their own rest as well, and is told the figures of their own.

Every page that puts something to rest does it with `RestDialog` and the one address `emergency`; the page
`/workforce/emergency` shows what rests, and tells what was asked for and what is at rest as two states.

## What is on record

`audit_logs`, under `workforce.`, and `workforce_events` for the office. Taking a right away, ending a rule and lifting a
stop add to it and delete nothing. The trail of an office takes a right of its own.
