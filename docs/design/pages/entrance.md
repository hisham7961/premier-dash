# The way in, and what the server says itself

Three questions, in this order: am I in the right place, what do I type, what went wrong and what now.

## One door

`components/frame/EntranceFrame.vue` stands around signing in, choosing a password, a server that does not answer, and every page for somebody from outside. The whole window is the letter of the house, written by a current that comes in at the edge, rises, turns and goes on into the pane where one signs in (`frame/TheCurrent.vue`): in the dark on black, in the light on chalk. It comes once and is then still. The pane floats on it with one thing to do. In a small window the letter stands above and the pane rises from the foot. The house says its name and that it is private, and nothing else: no sentence about what the product can do.

`look` says how much of it there is: `door` for one short form, `room` where what is shown needs the width, `band` while a paper is read.

A form within it follows one order, given by the classes the frame carries: what it is (`asked__title`), about whom (`asked__who`), the fields, what went wrong (`asked__said`), the one act on the signal across the whole width, and the ways out of it, quiet (`asked__way`). What went wrong stands straight over the act that is pressed again, and where one field is meant, under that field.

Six digits are typed into `ui/CodeInput.vue`, a cell for each. A link that no longer opens has the drawing of its state over the sentence that says why. A box for a password is `ui/SecretInput.vue`: an eye, and a word when Caps Lock is on or the keyboard types Arabic letters. Two boxes that are to hold the same share one eye.

## The pages

| Page | Its question | What leads | What moved |
|---|---|---|---|
| `login` | Is this mine, and what do I type? | The mark and the name; then the account | The second step no longer replaces the page without a way back: another account is one press away. A refusal has the way to stop a recovery beside it. What to do when both ways in are lost stays folded under the second step. A refusal is the server's sentence and is the same for a name nobody has |
| `password` | Why am I asked, and what is allowed? | Who is asked and why | The person and the way out stand at the top. What a new password has to have stands under its box. Two that differ are said so before anything is sent |
| `unreached` | Is it me or the server? | "The server is not answering" and when it was last asked | Trying again is the one act; signing in again is under it |
| `forbidden` | Why not, and whom do I ask? | What is closed | The way to be let in is written out and can be copied with the address, since the owner is asked outside this product |
| `not-found` | Did I mistype, or is it gone? | That nothing is there | The address as it was typed, the pages whose address is nearest to it, and the search over all of them |
| `invitation` | Who asks me in, and as whom? | The name to sign in by | The switch over both boxes became the eye in the box |
| `recover` | What do I need, and how far am I? | The step of three that one is at | Before the hour the link works from, that hour leads, with the reason under it and the way to stop a recovery nobody asked for |
| `recover/stop` | How do I stop it? | The three things that prove whose account it is | The other proof is offered under the first and not among the acts |
| `room` | Which papers, and what may I do with them? | The papers, each with its acts | Who shares them, with whom, for what and until when stands on the tile of the house, the day first. What is recorded is said before the first paper |

## What the server draws itself

`views/errors`: 403, 404, 419, 429, 500, 503 and one for each of the two families. Each says whether it is the reader or the house and what to do now, in Arabic and under it in English, because nobody knows yet whose language it is. They hold everything they need: the program may be what is not there. On a wide window the tile of the house carries the letter written by the current, drawn once and still (`views/house/current.blade.php`, from the geometry of `theCurrent.js`); under 900 it gives its room to the words and the plain mark stands in the band. `views/legal`: the policy as a paper on a tile, with its parts beside it as a list of ways. What both share (colours, letters, the tile of the house) is in `views/house`; `plain.test.mjs` holds its colours beside those of the product. Where programs are switched off, the shell and the pages from outside show the mark and say so (`house/noscript`).

## The frame

The dock, the map of all centres, the row of pages, the places of the command bar and the company switch keep their order: a place is one press away from anywhere, the page being read is always in sight, and whose figures are read stands in the same place on every page. In a small window every way in the map is as high as a finger needs, and a field too narrow for its words ends them with three dots.

The company switch (`DateFilterSheet.vue`) is one sheet with two questions, whose figures and of when. The one it was opened for stands first and names the sheet; the other is under it, then the currency and the tax. Each company carries its own colour (`CompanyMark.vue`), the periods stand in three lines (days, weeks and months, quarters and years), and what is chosen stands on bone.
