# Premier Virtual Office Engine

How it has to look: `docs/v6/OFFICE_VISUAL_DIRECTION.md`, the look the owner approved.

People in rooms, drawn from what they are given. `contract.js` is the outside: what a page hands in and gets back. This page is the inside. No file here imports Vue, the API, the router, a store or a word of the interface.

`engine.js` joins three parts, each in a folder of its own, each with one door (`index.js`). `plan.js` is the one reading of a layout that all of them, the light plan of the page and the tests stand on.
Metres; x right, z to the front, y up; a turn in degrees, 0 faces +z, 90 faces +x (`object.rotation.y = turn · π / 180`). Time in seconds.

**stage** — `createStage(canvas, options)`: the picture. Renderer, quality, light and dark, rooms, furniture, doors, camera, picking, lost graphics, the clock.

| | |
|---|---|
| `setWorld(world)` | the reading of `plan.js`; builds the floors anew |
| `ready(): Promise` | everything stands that the first picture needs |
| `group(floorId): Object3D` | where people of that floor are added. Their materials take part in the light of the rooms from then on; one that comes later is given to `lit(material)` |
| `onFrame(fn(dt))`, `onDrawn(fn)` | before and after each picture; both give back a function that ends it |
| `busy(key, yes)` | while anybody is busy a picture follows the next; otherwise nothing is drawn |
| `invalidate()` | one more picture |
| `seen(floorId, x, z): {seen, px}` | is it in view, and how many pixels a metre has there: for levels of detail |
| `project(floorId, x, y, z): {x, y, seen, far}` | on the canvas, in CSS pixels |
| `pick(clientX, clientY, coarse?)`, `select(id)` | people carry `userData.figure = id` on their root |
| `mark(id, {floor, x, z, mark}\|null)` | the ring under somebody |
| `door(id, 0…1)`, `lift(floorId, 0…1)`, `chair(seatId, {x, z, turn}\|null)` | what moves with people; `null`: back in its place |
| `work(seatId, yes)`, `meeting(roomId, yes)` | the screens and the lamp of a place, the wall screen and the light over a table: lit only while somebody works there, or a meeting is held (`motion` tells it, from what it was given) |
| `counts({pieceId: n})` | folders on a desk, cards on a board: 0 to 9 |
| `shown(): string[]` | the floors that are drawn now: one, or all while the building is seen |
| `view`, `setLight`, `setMotion`, `setQuality`, `pause`, `resume`, `stats`, `close` | as in `contract.js`; `view.goTo({floor?, room?, point?})`, `view.follow(() => place\|null)` |

Inside: `walls.js` (what walls are made of, and how far one sinks), `rooms.js` (floors, doors, lift, the cut edge), `dress.js` (which shape stands where, from the seed of its name), `furniture.js` (one stroke a material, near and far shapes), `surfaces.js` (materials), `lamps.js` (the map of a floor: lamps, shade, daylight), `light.js` (day and evening), `marks.js` (rings, shade under things), `camera.js`, `gestures.js`, `quality.js`.

- A seat is 0.47 m high on every chair, 0.42 on sofa and armchair; a desk 0.74. A chair stands with its middle on its seat. A keyboard lies 0.2 behind the middle of a desk.
- A wall that hides a room sinks to 0.86 m by the direction of the look alone. The same sum stands in `walls.js` (tested) and in the shader.
- The light of the lamps is a small picture of the floor that every material reads, not a lamp a desk: it ends at the walls and costs nothing for more desks.
- Shadows are drawn again when something moved or the camera turned, on the middle quality at every third picture while people move. On the lowest there are none, only the shade under things.
- Mouse: drag moves, right button or shift turns, wheel goes nearer to where it points. Fingers: one moves, two go nearer, turn and move. Keys on the canvas: arrows move, with shift turn and tilt, `+` `-` nearer and further, `0` or Home the whole, Page Up and Down the floors. `moveBy` goes as it is seen, `follow` ends when somebody moves the picture.
- Shapes and pictures are made by `tools/office/space/` (`build.py`, `materials.py`); what was taken from others stands in `resources/office/NOTICES.md`.

**stage/tower** — `createTower({scene, surfaces, rooms, furniture, paper, sign, colours, invalidate})`: the house seen from the street with everybody in it, the way in and out, and (`table.js`) the houses of a group on a table. Reckoned altogether: it loads no picture and no model. `stage/index.js` fetches it when somebody first goes to the building.

- `view.goTo({building: true})` goes out, `view.goTo({floor})`, `{room}` or `{figure}` from there goes in, 1.9 seconds each way and the same back; `still` is there at once. From a whole floor the Home key goes out; outside Page Up and Down go from floor to floor, Enter goes in. `options.start.building` begins there, `onPlace` tells where one is.
- One number leads the whole way (`passage(p)` of `path.js`, 0 the street, 1 the floor): the front of the floor sinks, what is above it rises out of the picture, the eye goes over, the page closes under the floor.
- Nothing is built twice. All floors are drawn with their own rooms, furniture and people. `stack.js` teaches the materials of `surfaces.js` to find the map of the floor a point lies on; the places in the shader where it takes hold are `HOOKS`, and `tower.test.mjs` watches over them.
- Light is told, never guessed: a room is bright by `work(seat)` and `meeting(room)`, half bright while somebody is in it, quiet otherwise. The lantern on the roof burns only while a meeting is held in a room below it.
- What tells one office from another: height, `character` (stone, wood, accent) and the name on the wall. What is not said comes from the seed of the id. No other word is drawn.
- Files: `house.js` (measures), `shapes.js` and `garden.js` (triangles), `look.js` (one shader for all of it, sky and street), `life.js` (what is lit), `dots.js` (signs over the heads), `sign.js` (the name), `trial.js` (invented houses of any height for tests and pictures: `look.mjs house=9`, `table=5`).
- Bounds: five floors with 60 people on the middle quality at most 300 draws and 700,000 triangles.

**cast** — `createCast({quality, invalidate})`: the people. Loading, dress, movements and how one goes over into the next, head, eyes, hands, face, mouth, levels of detail.

| | |
|---|---|
| `ready(): Promise` | what everybody needs is there |
| `puppet(look, being, seed?): Promise<Puppet>` | always somebody: where a file is missing, a plain figure. `being` `ai` or `human` gives a badge or a staff card; `seed` (the id) their own way of walking and blinking |
| `Puppet.object` | feet at its origin, looks to +z |
| `Puppet.act(action, {fade, speed}): {length}` | goes over into an action of `ACTIONS`; `length` in seconds, Infinity for one that lasts |
| `Puppet.sitting(height, table)` | the height of the seat and the table, for hands and feet: metres to its edge, or `{far, height}`, or null |
| `Puppet.sitsBack` | while sitting down and standing up the object stays at the seat; the body begins and ends this far in front of it |
| `Puppet.pace`, `Puppet.turnPace` | metres and degrees a second that match the steps |
| `Puppet.look(point\|null)` | head and eyes to a point of the world, as far as a neck goes |
| `Puppet.hold(thing\|null)` | a folder, a tablet or a cup in the hand, also while walking; it lies on the table when they sit at one |
| `Puppet.fade(part)` | 0 to 1: how much of them is there, for coming and going |
| `Puppet.voice(voice\|null)`, `Puppet.wear(look)`, `Puppet.update(dt, {seen, px, calm}): boolean`, `Puppet.free()` | `update` says whether the picture has changed; `px` is how many pixels a metre has |
| `setQuality`, `stats(): {bytes, drawn}`, `close` | |

`ACTIONS`: `stand, walk, turn_left, turn_right, sit_down, sit, stand_up, type, read, write, wait, listen, listen_standing, talk_sitting, talk_standing, consider`. More about it: `cast/README.md`.

**motion** — `createMotion({stage, cast, motion, onReady, onLoading})`: where they go. Ways over the floor, around each other, through doors, by the lift, to a chair and into it; who looks at whom; which action when.

| | |
|---|---|
| `setWorld`, `setFigures`, `setGatherings`, `bring`, `setMotion`, `setVoice`, `select` | as in `contract.js` |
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
- `bring` (`errands.js`): once an id; waits until both sit or stand at their places, one errand to or from a person at a time, nobody leaves a meeting for it; not shown any more after three minutes. Another place given on the way ends it. While it lasts he is not `settled`, and `Puppet.hold` has the thing.
- `stage.work` is told for who works or reads at a desk and sits there; `stage.meeting` once somebody of a given gathering sits in its room.
- `stand-in.mjs` has a stage and people without graphics and offices drawn from a seed, for tests.

What holds for all three:

- **What is given is the truth; the picture follows.** A figure is walked from where it is drawn to where it belongs. It is never sent anywhere else. Breathing, a glance, a hand at a cup are small movements of a body at rest and mean nothing.
- **Only our own address.** No WebAssembly, no worker made of a string, no `eval`, no texture through `fetch(blob:)`: the browser's rules of the product refuse them, and they are not loosened. Shapes are glTF with quantised numbers (`KHR_mesh_quantization`), textures WebP or JPEG files beside them, found by `files.js`.
- **Nothing is drawn that nobody sees**: hidden page, paused, or nobody moving and nothing changed.
- **Weight**: everything at most 12 MB, the first picture at most 5 MB. On the middle quality 60 people: at most 250 draws and 600,000 triangles a picture, at most 6 ms of script.
- Random numbers come from a seed of the id, so that an office looks the same tomorrow.
- What can be tested without graphics is tested with `node --test`; `node tools/office/look.mjs` opens the engine with the invented offices of `samples.js` and takes pictures of it.
