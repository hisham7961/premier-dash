# Reading as work: by rhythm, by hand, halted and gone on with

What is read of a source is chosen for each dataset; each reading stands with what came of it. Every row names its company, never null, and that is the company the source belongs to: the account behind it may be held by another one.

| What | Tables |
|---|---|
| What is read of a source: on or off, how often, from which day on, up to where (`covers`, the spans that were read whole), the mark and the cursor the next reading begins with, when it is due, since when it is late | `connect_streams` |
| One reading: how it was asked for and by whom, its place (`cursor`), its lease, what came of it in numbers, words nobody described, why it is not whole. One live reading of each lane (`news`, `past`) for a stream, held by an index | `connect_runs` |
| The numbers of the rows a reading that looks for what is gone has seen. They go when it ends | `connect_run_keys` |
| A row that could not be taken in: its number, the reason, the field, how often it came. Never what stood in it | `connect_refused` |
| A stop of an account, a provider or the whole company: who, why, until when, and who let it go on. Those for the whole installation stand in the setting `enterprise.reading_stops` | `connect_stops` |

## A reading

1. `Due` looks every minute (`premier:connect-due`) for what is due by its rhythm, readings whose worker is gone, those that may go on again, holes, and what is late. It puts work into the line and asks nobody anything.
2. `Runner` takes one slice: 45 seconds or 40 pages. It waits where two of the same company run while another company waits, or where another one asks the same account; what is new goes before what is past.
3. Page after page, each in one transaction with its cursor and its numbers, under a lease of four minutes. A worker that lost its lease writes nothing more. Between two pages the switch, the stops and the state of the account are asked again.
4. The mark moves only when the reading came to its end, to the moment it began. So whatever changed meanwhile comes with the next.

## How a reading ends

| State | It means |
|---|---|
| `whole` | The provider said it was the last page. Only this moves the mark and makes an account healthy |
| `partial` | Something came and it broke off. The spans before it count, the rest is a hole |
| `failed` | Nothing came |
| `stopped` | It holds its place: a person halted it (only a person lets it go on), or nothing may be asked now (it goes on by itself once it may) |

What may pass is tried again up to eight times, each time later with a little chance in it. "Too fast" is no fault: the time the provider names is kept, for up to 36 hours. A right that ended stops the account once and tells whoever may give it anew.

How far a source goes is asked of `Fabric\Contracts\TellsHowFarASourceGoes` alone: `not_read`, `never`, `whole`, `holes`, `late`, `partial`, `halted`. A partial one is never told as whole.

## Who may see what, and the tests that hold it

| What is held | Test |
|---|---|
| Killed between a page and its mark, before the lease ends and after; two workers; told to wait for an hour; cut off; another company beside a long history; a day of 25 hours | `AReadingGoesOnWhereItWasTest` |
| A stop holds a page that is on its way; off and on again; a right that ends in the middle; what a corrected reader changes comes in once | `ReadingIsHaltedAndGoesOnTest` |
| Each address asks for its right and its company, and says what the reader may do | `ReadingAtItsAddressesTest` |
