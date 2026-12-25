# `move` — ways, seats, doors, and who does what when

Paragraphs: §22, §23.1, §28.11, §28.14. Read `backend/resources/js/office/{README.md,contract.js,plan.js,samples.js,engine.js}`; `motion/index.js` is a plain first version of your part, kept to its door. `cast` and `space` build theirs at the same time: until they stand, work with the plain ones and with a stand-in that writes down what it is told. Rows `--list move`.

**What the owner wants**: people who get up, walk along a sensible way, let each other pass, open the door, sit down and go on, as people do. Nobody through a wall, a table or another, nobody jumping from place to place to look busy.

**Build** (`motion/`)
- Where one can walk, from the reading of `plan.js`: a mesh or a fine grid with clearance, made once for a layout. Shortest ways that are smooth, keep off the walls, go through the middle of a door and to the spot beside the chair (`approach`). Yuka (MIT, in `package.json`) is there for steering, paths and a navigation mesh: use what is better than a small function of your own and say in your report which and why; if nothing, it is taken out again. Recast needs WebAssembly, which the browser's rules of the product refuse.
- Around each other: whoever walks avoids whoever walks or stands, gives way at doors, does not tremble, does not lock (two in a doorway, six out of a meeting). A place is taken by one and free when left; one who finds theirs still taken waits beside it. A way that is blocked or not there: tried again a few times, then the figure is faded out and in at its place, which is the only time it does not walk, and is counted in `stats`.
- Floors: to the lift, in, out on the other floor; whoever is on a floor that is not shown is worked out in steps and not drawn. First picture: everybody stands where they belong. Later: who is new comes in by the entrance or the lift, who is `away` leaves by it. A layout that changed under them: put anew.
- The choreographer: from posture and place to actions in their order (type → stand up → chair back → turn → walk → turn → chair → sit down → type), each going over into the next by the lengths the figure tells. What is given anew in the middle of a way is followed from where one is. `still`: put at once, no walking; `calm`: walking without small gestures.
- Together: who sits in a gathering looks at who speaks and at times at others; who works looks at the screen; `reviews_standing` looks at the wall. Voices go to the mouth. Small life at rest is decoration and comes from a seed.
- Bounded: 60 people of whom 20 walk within 2 ms a picture for ways and avoiding on this machine, ways worked out a few a picture, no garbage a picture. Time stops when paused and does not jump afterwards.

**Prove it** by tests without graphics (`node --test`), in the invented offices and in layouts made at random from a seed: every way is free of walls and furniture at each step; everybody arrives within a bounded time, also when all get up at once, when all change places, when new places come every second; no two in one place; nobody moves without a new place; no step longer than the pace allows (nobody jumps); same seed, same way; floors; blocked rooms; pause.
Then a row of pictures by `node tools/office/look.mjs --film` of somebody going from the desk to a meeting, in `/tmp/claude-0/s/917611822860/scratchpad/office/move/`, looked at by yourself.

## Second half: the approved look

Read `docs/v6/OFFICE_VISUAL_DIRECTION.md` (§3 above all) and the readme of the engine again: `Floor.cut`, `Room.cut`, `bring`, `work`, `meeting`, `shown` are new. Take in the finished rooms, building and people. Row L5 and the open ones of `move`.

- **What happened is walked, once**: `bring({id, from, to, thing})`: gets up, takes the folder, goes to the other, hands it over or lays it into the tray (both look at it and at each other for a moment), goes back. Several wait for each other. Who is moved elsewhere on the way goes there. With `still` nothing walks; an id is never played twice.
- **Light follows work**: `stage.work(seat, yes)` when somebody whose posture is work has settled at their place, and off when they leave or their posture changes; `stage.meeting(room, yes)` while a gathering sits in it.
- **The lantern**: eight sides, a door on one of them; people come in one by one, take the free place nearest to their own, and leave without a jam.
- **The building seen from outside**: everybody on every floor that is `shown()`, in their place and posture, with what costs little; whoever walks goes on walking.
- **Bearing**: whoever talks to somebody stands at a natural distance and half turned; two who go to the same meeting may go beside each other where it is wide enough; nobody stands on a ring of another; a colleague who comes to a desk is looked at.
- Prove it anew in the new offices (small, company, group), and by rows of pictures: into the lantern and out, a folder brought, two passing in a corridor.
