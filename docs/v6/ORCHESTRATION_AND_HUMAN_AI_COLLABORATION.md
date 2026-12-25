# How work is carried out by employees and people

One board, one order for each piece of work ([data/board.md](data/board.md)). This page says what happens between the
moment an order is queued for an AI employee and the moment it stands completed, refused or with a person.

## Who does what

| Part | What it does | What it does not |
|---|---|---|
| `Orders\OrderBoard` | Holds the state of every order and is the only writer of it | Knows nothing of steps |
| `Work\OrderRunner` (`Contracts\Runner`) | Opens a run for a queued order, tells one to stop, tells how far it is | Decides nothing about turns |
| `Work\RunTurns` | Says whose turn it is and gives the lease | Does no work |
| `Work\RunCarrier` | Carries one run from step to step to its end | Writes no figure |
| `Work\RunBook` | Is the only writer of runs and steps, and only for whoever holds the lease | |
| `Contracts\SkillDesk` | Does what a step asks, with the engines that are there | |
| `Work\PutsTogether` | Makes one result of what the steps gave | Adds nothing up, judges nothing, leaves nothing out |
| `Work\Results` (`Contracts\Deliverables`) | Keeps results, has them checked and looked at, says which one counts | |

There is no free loop of a model. The steps of a run are known before the first one begins, each uses a skill that has
fixed fields in and out, and a model only puts a finished result into words where the order, the terms of the employee
and the budget want it.

## A run

1. **What is asked.** The kind of work is named by the order (`input.method`), by its one skill, or meant by its words.
   Two that fit as well as each other are a question. What a skill has to be told and nobody said is asked for once, before
   anything is read, with fields and choices. The kinds of work stand in `resources/workforce/methods.php`; each role
   has at least one, and any skill alone is one as well.
2. **What is known.** Memory is asked for what bears on the matter. What a record says is a source; what somebody said is
   an assumption and stands in the result as one. A memory that does not answer stops nothing and is told.
3. **What other work gave.** Only a result that passed is taken, with its number, its digest and the rights it rests on.
4. **The skills, one after another.** An optional one that is refused is left out, and the result says so. One that is
   needed and refused holds the work up with its reason.
5. **Words of a model**, where they are wanted. A number that is not in the result throws them away.
6. **The result, its checks, and a person** where the risk, the skill or the check asks for one.

Before every step the same is asked again: was it told to stop, is its time over, may the person it is done for still have
it done, is the employee at work, does the office work, is something held, is there a budget. Rights are read from the
database each time.

## Ends

| End | The order | When |
|---|---|---|
| `completed` | Completed | A result passed its checks and nobody has to look at it. There is no other way |
| `in_review` | In review | Somebody has to look at it. `Results::settle()` completes it, sends it back or refuses it |
| `needs_answer` | Needs an answer | Something is missing. The same is asked three times at most |
| `needs_approval` | Needs an approval | A skill would leave something behind that somebody approves first |
| `retry` | Tried again at a time | A fault of the moment, or a budget of the day that is full. The pause grows |
| `blocked` | Held up | A right, a budget, a skill or an employee is missing. Somebody has to change something |
| `failed` | Failed | No attempt is left, or a review refused it |
| `cancelled`, `stopped` | What the board says | Somebody called it off, paused it, changed it or handed it on |

Nothing is told as completed without a result that passed. Each end has its reason as a key, with words in both languages.

A run that is held, or whose office rests, does not end. It lies by with what it made and goes on there, and the attempt
is not counted again.

## When a worker dies

A run is held by a lease of three minutes that every heartbeat renews. It is written that a step begins before it does.
When the lease is over another worker takes the run up behind the last step that ended. A step that only reads is made
again. One that leaves something behind and was cut off is not: the order is held up with `cut_off_in_the_middle`, and a
person looks. The worker that comes back finds its lease gone and writes nothing. A run taken up more often than an order
may be tried has failed.

## What is not done twice

- An order has one run alive, held by the database.
- A step has a digest: skill, its version, what it was asked with, for whom, with which terms, which day, and the state
  of the books where it reads them. The same digest within four hours is kept and not made again, also in the next
  attempt. Before a result is put together the digests are looked at once more, and only what moved is made again.
- What leaves something behind is held to its question alone. It is not made a second time because the books moved.
- After a review sent a result back everything that only reads is read anew.
- A result that came after the work was called off or changed is kept as `kept_back`, says so, and counts for nothing.

## Whose turn it is

All offices share the queue `workforce`. A job names no run: whoever comes takes the one whose turn it is. The office with
the fewest runs under way comes first, then the one served longest ago, and one office takes two of the three places at
most. Inside an office it goes by urgency, day and age. `premier:workforce-turns` looks every minute after what is due
again, was left lying, or stands queued without a run.

## People and employees

A person gives work, answers, pauses, redirects, takes it over or hands it on, on the pages of the board. An employee
works on the rights of the person behind the order, never on more than its terms, and never completes, reviews or approves
its own result. What it was asked, what it was told and what it handed over stand beside the names of who did it.
