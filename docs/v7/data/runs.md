# Reading as work: by rhythm, by hand, halted and gone on with

What is read of a source is chosen for each dataset; each reading stands with what came of it. Every row names its company, never null, and that is the company the source belongs to: the account behind it may be held by another one.

| What | Tables |
|---|---|
| What is read of a source: on or off, how often, from which day on, up to where (`covers`, the spans that were read whole), the mark and the cursor the next reading begins with, when it is due, since when it is late | `connect_streams` |
| One reading: how it was asked for and by whom, its place (`cursor`), its lease, what came of it in numbers, words nobody described, why it is not whole, the one job that has its turn (`turn`), and which one that broke off it goes on from (`goes_on_from`). One live reading of each lane (`news`, `past`) for a stream, held by an index | `connect_runs` |
| The numbers of the rows a reading that looks for what is gone has seen. They go when it ends | `connect_run_keys` |
| A row that could not be taken in: its number, the reason, the field, how often it came. Never what stood in it | `connect_refused` |
| A stop of an account, a provider, an area or the whole company: who, why, until when, and who let it go on. Those for the whole installation stand in the setting `enterprise.reading_stops` | `connect_stops` |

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

What may pass is tried again up to eight times, each time later with a little chance in it. A page for people, an empty answer or one that was cut off is asked past up to four times at the same place. "Too fast" is no fault: the time the provider names is kept, for up to 36 hours without a page, and it is asked the more seldom the longer that lasts. A report that is not ready is no page. Time in our own line, or halted, is not counted as the provider's.

A reading that broke off for a reason that has nothing to do with its place is gone on with by the clock from that place, with the same question and the same version of the connector, for up to 36 hours; everything else begins anew. A comparison, and a list that is told whole each time, always begin anew: what is missing can only be said of one reading.

A mark the provider does not know any more is dropped, and everything is read once for a new one. Where that was done within twelve hours the stream stands until somebody looks.

Nothing is marked as gone where a list was empty, where more than 25 rows and a fifth of what came are missing, or where more than three are missing and they are more than those that stood here and were named again. Somebody looks and asks again with `is_believed`.

A replay changes a thing only while the state it was worked out from still holds; what the source told meanwhile stays and is counted in `rows_older`. A right that ended stops the account once and tells whoever may give it anew.

How far a source goes is asked of `Fabric\Contracts\TellsHowFarASourceGoes` alone: `not_read`, `never`, `whole`, `holes`, `late`, `partial`, `halted`. A partial one is never told as whole.

## Who may see what, and the tests that hold it

| What is held | Test |
|---|---|
| Several at once, a place kept or given up, a mark that is not known any more, a report that never is ready, a short list of a small shop, one turn for one reading, holes of one company beside those of another | `AReadingKeepsItsPlaceAndItsTurnTest`, and of the last `AReadingKeepsItsPlaceAndItsTurnTest::holes_and_silence_of_one_company_are_seen_however_many_streams_of_another_stand_still` |
| Killed between a page and its mark, before the lease ends and after; two workers; told to wait for an hour; cut off; another company beside a long history; a day of 25 hours | `AReadingGoesOnWhereItWasTest` |
| A stop holds a page that is on its way; off and on again; a right that ends in the middle; what a corrected reader changes comes in once | `ReadingIsHaltedAndGoesOnTest` |
| Each address asks for its right and its company, and says what the reader may do | `ReadingAtItsAddressesTest::a_source_a_reading_and_a_stop_of_another_company_are_not_there`, `ReadingAtItsAddressesTest::reading_is_stopped_for_a_company_by_whoever_connects_and_everywhere_by_whoever_administers` |
