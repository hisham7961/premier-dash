# Premier Virtual Office Engine

People in rooms, drawn from what they are given. `contract.js` is the outside: what a page hands in and gets back. This page is the inside. No file here imports Vue, the API, the router, a store or a word of the interface.

`engine.js` joins three parts, each in a folder of its own, each with one door (`index.js`). `plan.js` is the one reading of a layout that all of them, the light plan of the page and the tests stand on.
Metres; x right, z to the front, y up; a turn in degrees, 0 faces +z, 90 faces +x (`object.rotation.y = turn · π / 180`). Time in seconds.

**stage** — `createStage(canvas, options)`: the picture. Renderer, quality, light and dark, rooms, furniture, doors, camera, picking, lost graphics, the clock.

| | |
|---|---|
| `setWorld(world)` | the reading of `plan.js`; builds the floors anew |
| `group(floorId): Object3D` | where people of that floor are added |
| `onFrame(fn(dt))`, `onDrawn(fn)` | before and after each picture; both give back a function that ends it |
| `busy(key, yes)` | while anybody is busy a picture follows the next; otherwise nothing is drawn |
| `invalidate()` | one more picture |
| `seen(floorId, x, z): {seen, px}` | is it in view, and how many pixels a metre has there: for levels of detail |
| `project(floorId, x, y, z): {x, y, seen, far}` | on the canvas, in CSS pixels |
| `pick(clientX, clientY)`, `select(id)` | people carry `userData.figure = id` on their root |
| `mark(id, {floor, x, z, mark}\|null)` | the ring under somebody |
| `door(id, 0…1)`, `lift(floorId, 0…1)`, `chair(seatId, {x, z, turn}\|null)` | what moves with people; `null`: back in its place |
| `view`, `setLight`, `setQuality`, `pause`, `resume`, `stats`, `close` | as in `contract.js`; `view.goTo({floor?, room?, point?})`, `view.follow(() => place\|null)` |

**cast** — `createCast({quality, invalidate})`: the people. Loading, dress, movements and how one goes over into the next, head, eyes, hands, face, mouth, levels of detail.

| | |
|---|---|
| `ready(): Promise` | what everybody needs is there |
| `puppet(look, being): Promise<Puppet>` | always somebody: where a file is missing, a plain figure |
| `Puppet.object` | feet at its origin, looks to +z |
| `Puppet.act(action, {fade, speed}): {length}` | goes over into an action of `ACTIONS`; `length` in seconds, Infinity for one that lasts |
| `Puppet.sitting(height, table)` | the height of the seat and how far the table is, for hands and feet |
| `Puppet.pace`, `Puppet.turnPace` | metres and degrees a second that match the steps |
| `Puppet.look(point\|null)` | head and eyes to a point of the world, as far as a neck goes |
| `Puppet.voice(voice\|null)`, `Puppet.wear(look)`, `Puppet.update(dt, {seen, px, calm})`, `Puppet.free()` | |
| `setQuality`, `stats(): {bytes, drawn}`, `close` | |

`ACTIONS`: `stand, walk, turn_left, turn_right, sit_down, sit, stand_up, type, read, wait, listen, talk_sitting, talk_standing, consider`.

**motion** — `createMotion({stage, cast, motion, onReady, onLoading})`: where they go. Ways over the floor, around each other, through doors, by the lift, to a chair and into it; who looks at whom; which action when.

| | |
|---|---|
| `setWorld`, `setFigures`, `setGatherings`, `setMotion`, `setVoice`, `select` | as in `contract.js` |
| `update(dt)` | once before each picture |
| `places(): Map<id, {floor, x, y, z, turn, walking, sitting, settled}>` | where they are drawn now, not where they belong; whoever is in a lift between two floors is not in it |
| `stats(): {walking, faded}` | `faded`: how often somebody was put at his place because there was no way |
| `close` | |

How `motion` is made, and what it asks of the others:

- `ground.js` one grid of 15 cm a floor with the distance to the next wall; `ways.js` shortest ways, a bounded number of cells a picture; `steer.js` around each other; `doors.js` narrow doors, one direction at a time; `places.js` the sides of a chair, where one waits; `chairs.js` the chairs that are out; `crowd.js` the phases of a person; `gaze.js` who looks where.
- While somebody **sits**, the origin of `Puppet.object` is the middle of the seat on the floor. `stand_up` and `sit_down` are played while the origin is moved the 45 cm between the seat and the spot before it (`STEP`), over the length `act` gives back. The chair has been rolled back before, and rolls in with him afterwards.
- `act('walk', {speed})` comes again with another speed whenever the pace changes; `turn_left` and `turn_right` last until something else is said, while the figure is turned at `turnPace`. A positive turn goes to the left.
- `Puppet.fade(part)`, 0 to 1, is used where it is there; otherwise the materials of the figure are made to let light through. It is needed at the entrance and where there is no way.
- `stage.door` is told for doors with a leaf, `stage.lift` for the lift of every floor, seen or not. The entrance is the stage's own.
- The order of a move: who is sitting waits up to a second (each his own time), rolls back, gets up, turns, walks, asks at a narrow door, waits beside it, turns before the chair, sits down, rolls in; only then `type`, `listen` and the rest. A new place in the middle of it is followed from where he is.
- Nobody comes closer than 42 cm to anybody or 21 cm to a wall or a table: that is asked at each step. Who does not get on asks the other to step aside, looks for another way, and after some ten seconds is faded out and in at his place.
- `stand-in.mjs` has a stage and people without graphics and offices drawn from a seed, for tests.

What holds for all three:

- **What is given is the truth; the picture follows.** A figure is walked from where it is drawn to where it belongs. It is never sent anywhere else. Breathing, a glance, a hand at a cup are small movements of a body at rest and mean nothing.
- **Only our own address.** No WebAssembly, no worker made of a string, no `eval`, no texture through `fetch(blob:)`: the browser's rules of the product refuse them, and they are not loosened. Shapes are glTF with quantised numbers (`KHR_mesh_quantization`), textures WebP or JPEG files beside them, found by `files.js`.
- **Nothing is drawn that nobody sees**: hidden page, paused, or nobody moving and nothing changed.
- **Weight**: everything at most 12 MB, the first picture at most 5 MB. On the middle quality 60 people: at most 250 draws and 600,000 triangles a picture, at most 6 ms of script.
- Random numbers come from a seed of the id, so that an office looks the same tomorrow.
- What can be tested without graphics is tested with `node --test`; `node tools/office/look.mjs` opens the engine with the invented offices of `samples.js` and takes pictures of it.
