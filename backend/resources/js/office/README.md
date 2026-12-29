# Premier Virtual Office Engine

How it has to look: `docs/v6/OFFICE_VISUAL_DIRECTION.md`, the look the owner approved.

People in rooms, drawn from what they are given, and arranged by hand (`arrange/`). `contract.js` is the outside: what a page hands in and gets back. This page is the inside. No file here imports Vue, the API, the router, a store or a word of the interface.

`engine.js` joins three parts, each in a folder of its own, each with one door (`index.js`). `plan.js` is the one reading of a layout that all of them, the light plan of the page and the tests stand on. `standing.js` makes of a floor what stands on it, as polygons from the back to the front, for a plan that is laid down without a graphics card.
Metres; x right, z to the front, y up; a turn in degrees, 0 faces +z, 90 faces +x (`object.rotation.y = turn · π / 180`). Time in seconds.

**stage** — `createStage(canvas, options)`: the picture. Renderer, quality, light and dark, rooms, furniture, doors, camera, picking, lost graphics, the clock.

| | |
|---|---|
| `setWorld(world)` | the reading of `plan.js`; builds the floors that are not the very same objects as before |
| `arranges({tap, hover}\|null)`, `raises(yes)`, `carry(piece, pose → pose\|null)`, `ray(clientX, clientY)`, `measure()` | for `arrange/`: walls low and one looks from above; walls up for a moment; a piece drawn elsewhere than it stands; what lies under a pointer; pixels of a metre |
| `ready(): Promise` | everything stands that the first picture needs |
| `group(floorId): Object3D` | where people of that floor are added. Their materials take part in the light of the rooms from then on; one that comes later is given to `lit(material)` |
| `onFrame(fn(dt))`, `onDrawn(fn)` | before and after each picture; both give back a function that ends it |
| `busy(key, yes)` | while anybody is busy a picture follows the next; otherwise nothing is drawn |
| `invalidate()` | one more picture |
| `seen(floorId, x, z): {seen, px}` | is it in view, and how many pixels a metre has there: for levels of detail |
| `project(floorId, x, y, z): {x, y, seen, far}` | on the canvas, in CSS pixels |
| `pick(clientX, clientY, coarse?)`, `select(id)` | people carry `userData.figure = id` on their root |
| `mark(id, {floor, x, z, mark}\|null)` | the light at the feet of somebody and the small sign over his head, each state with a drawing of its own; `high` may be given: how high the head reaches |
| `door(id, 0…1)`, `lift(floorId, 0…1)`, `chair(seatId, {x, z, turn}\|null)` | what moves with people; `null`: back in its place |
| `work(seatId, yes)`, `meeting(roomId, yes)` | the screens and the lamp of a place, the wall screen and the light over a table: lit only while somebody works there, or a meeting is held (`motion` tells it, from what it was given) |
| `counts({pieceId: n})` | folders on a desk, cards on a board: 0 to 9 |
| `setHour(hour\|null)` | where the sun stands, 0 to 24; `null`: as the light of the page has it |
| `shown(): string[]` | the floors that are drawn now: one, or all while the building is seen |
| `view`, `setLight`, `setMotion`, `setQuality`, `pause`, `resume`, `stats`, `close` | as in `contract.js`; `view.goTo({floor?, room?, point?})`, `view.follow(() => place\|null)` |

Inside: `walls.js` (what walls are made of, and how far one sinks), `rooms.js` (floors, doors, lift, the cut edge), `dress.js` (which shape stands where, from the seed of its name), `furniture.js` (one stroke a material, near and far shapes), `surfaces.js` (materials), `lamps.js` (which lamps a floor has, and their light as a map of it), `glow.js` (the soft light around a lamp), `mirror.js` (what a polished floor gives back, on `high` only), `light.js` (day and evening), `marks.js` (rings, signs, shade under things), `camera.js`, `gestures.js`, `quality.js`.

- A seat is 0.47 m high on every chair, 0.42 on sofa and armchair; a desk 0.74. A chair stands with its middle on its seat. A keyboard lies 0.2 behind the middle of a desk.
- A wall that hides a room sinks to 0.86 m by the direction of the look alone. The same sum stands in `walls.js` (tested) and in the shader.
- The light of the lamps is a small picture of the floor that every material reads, not a lamp a desk: it ends at the walls and costs nothing for more desks. By day it falls off quickly (`tight` in `lamps.js`), so that there are pools of light and a darker floor between them; the sun comes in low from the left.
- Behind the outer glass seen from within lies a town in the haze, in the evening its lights (`TOWN` in `surfaces.js`); from outside the same glass is clear.
- **The first picture is drawn once, and whole.** Until shapes, pictures of materials and the first people are there nothing is drawn, and the programs of the graphics card are made in one go (`warm` in `index.js`), beside the page where the card can do that. Drawn earlier, each material made its program twice and stopped the page for seconds. What never comes is waited for 15 seconds at most.
- **A machine without a graphics card** (`drawsByItself` in `quality.js`: the browser paints with the processor) begins on the lowest quality; so does one that turns out slow, after six late pictures in a row.
- **Whoever is chosen or followed is seen**: where the wall of a room stands before him one looks more steeply, over it (`overWalls` in `camera.js`), also while the picture is turned about him, and as before once he has come out.
- The usual look (`whole` in `camera.js`) comes from 36 degrees with a lens of 22, so that whoever stands is at least 70 pixels tall at every place of a floor on 1600 by 900; a test holds this.
- The sign over a head has a size in metres between two in pixels (`SIGN` in `quality.js`): never too small to read, from near never larger than it has to be.
- **The page lies over the picture**: `setRims({ top, right, bottom, left })` says how much of it, in pixels. The house, the camera and what is told of places keep to the rest, sky and ground go on beneath. From near a room, `onSpots` says which one it is (`near`), and signs and rings are drawn for whoever is in it alone. A walk to another place sets out and arrives softly; what the hand moves is followed at once. The table of several houses (`openTable`) knows the same `setRims`, and at night lies under the night of the one house.
- The sky, the sun in it and where the light comes from are those of the hour of the office (`setHour`, `skyAt` in `tower/look.js`, `sunAt` in `light.js`).
- Shadows are drawn again when something moved or the camera turned, on the middle quality at every third picture while people move. On the lowest there are none, only the shade under things.
- Mouse: drag moves, right button or shift turns, wheel goes nearer to where it points. Fingers: one moves, two go nearer, turn and move. Keys on the canvas: arrows move, with shift turn and tilt, `+` `-` nearer and further, `0` or Home the whole, Page Up and Down the floors. `moveBy` goes as it is seen, `follow` ends when somebody moves the picture.
- Shapes and pictures are made by `tools/office/space/` (`build.py`, `materials.py`); what was taken from others stands in `resources/office/NOTICES.md`.

**stage/tower** — `createTower({scene, surfaces, rooms, furniture, paper, sign, colours, invalidate})`: the house seen from the street with everybody in it, the way in and out, and (`table.js`) the houses of a group on a table. Reckoned altogether: it loads no picture and no model. `stage/index.js` fetches it when somebody first goes to the building.

- `view.goTo({building: true})` goes out, `view.goTo({floor})`, `{room}` or `{figure}` from there goes in, 1.9 seconds each way and the same back; `still` is there at once. From a whole floor the Home key goes out; outside Page Up and Down go from floor to floor, Enter goes in. `options.start.building` begins there, `onPlace` tells where one is.
- From the street one sees who works at the front: the low rail of a floor gives way to the glass of the house (`uStreet`), curtains hang at the corners only, a room where somebody works is the brightest.
- On a screen held upright one stands before the stone with the name and the rooms beside it, not before the whole width (`facing`); a house of one or two floors is seen from further aside and a little from above, so that it goes away into the height of the picture. Two fingers bring one back to where the whole is seen (`whole`).
- Before the name on the wall no leaf hangs, from wherever the house is first seen. On the table of a group the higher houses stand behind and each row looks through the gaps of the one before it: at most a quarter of a front is hidden.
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
| feet | `steps.js`: a foot that has come down stays where it is on the floor until the movement lifts it, whatever the figure does above it: slows down, turns, sits down, rolls back. What is too far then is brought after it by a step. Whoever goes slowly takes fewer and shorter steps |
| `Puppet.look(point\|null)` | head and eyes to a point of the world, as far as a neck goes |
| `Puppet.hold(thing\|null, from?)` | a folder, a tablet or a cup in the hand, also while walking; it lies on the table when they sit at one. `from`: the point of the world where another had it; null at a table: it is taken down beside the chair and is gone there |
| `Puppet.offer(yes)`, `Puppet.thingAt()` | holds out what is in the hand; where that is in the world |
| `Puppet.fade(part)` | 0 to 1: how much of them is there, for coming and going |
| `Puppet.voice(voice\|null)`, `Puppet.wear(look)`, `Puppet.update(dt, {seen, px, calm}): boolean`, `Puppet.free()` | `update` says whether the picture has changed; `px` is how many pixels a metre has |
| `setQuality`, `stats(): {bytes, drawn}`, `close` | |

`ACTIONS`: `stand, walk, turn_left, turn_right, sit_down, sit, stand_up, type, read, write, wait, listen, listen_standing, talk_sitting, talk_standing, consider`. More about it: `cast/README.md`.

**motion** — `createMotion({stage, cast, motion, onReady, onLoading})`: where they go. Ways over the floor, around each other, through doors, by the lift, to a chair and into it; who looks at whom; which action when.

| | |
|---|---|
| `setWorld`, `setFigures`, `setGatherings`, `bring`, `setMotion`, `setVoice`, `select` | as in `contract.js` |
| `changeWorld(world)` | the same house after a change: whoever sits goes with his desk, whoever walks looks for his way again, on other floors nothing happens |
| `carry(piece → (pose → pose)\|null)` | in the picture alone, whoever sits at a piece while it is in somebody's hand |
| `update(dt)` | once before each picture |
| `places(): Map<id, {floor, x, y, z, turn, walking, sitting, settled}>` | where they are drawn now, not where they belong; whoever is in a lift between two floors is not in it |
| `stats(): {walking, faded}` | `faded`: how often somebody was put at his place because there was no way |
| `close` | |

How `motion` is made, and what it asks of the others:

- `ground.js` one grid of 15 cm a floor with the distance to the next wall; `ways.js` shortest ways, a bounded number of cells a picture; `steer.js` around each other; `doors.js` narrow doors, one direction at a time; `places.js` the sides of a chair, where one waits; `chairs.js` the chairs that are out; `things.js` what one takes along; `habits.js` what one does with it once there; `crowd.js` the phases of a person; `gaze.js` who looks where.
- While somebody **sits**, the origin of `Puppet.object` is the middle of the seat on the floor. `stand_up` and `sit_down` are played while the origin is moved the 45 cm between the seat and the spot before it (`STEP`), over the length `act` gives back. The chair has been rolled back before, and rolls in with him afterwards.
- `act('walk', {speed})` comes again with another speed whenever the pace changes; `turn_left` and `turn_right` last until something else is said, while the figure is turned at `turnPace`. A positive turn goes to the left.
- `Puppet.fade(part)`, 0 to 1, is used where it is there; otherwise the materials of the figure are made to let light through. It is needed at the entrance and where there is no way.
- `stage.door` is told for doors with a leaf, `stage.lift` for the lift of every floor, seen or not. The entrance is the stage's own.
- The order of a move: who is sitting waits up to a second (each his own time), rolls back, gets up, turns, walks, asks at a narrow door, waits beside it, turns before the chair, sits down, rolls in; only then `type`, `listen` and the rest. A new place in the middle of it is followed from where he is.
- Nobody comes closer than 42 cm to anybody or 21 cm to a wall or a table: that is asked at each step. Who does not get on asks the other to step aside, looks for another way, and after some ten seconds is faded out and in at his place.
- **What one has in the hand** comes from where one goes: a folder, a tablet or nothing to a meeting (by the seed), a cup to the sofa. It lies before him there, he takes it back to his desk and puts it away: on a desk lies only what waits (`counts`).
- **Whoever listens or sits at a table** changes his posture about every nine seconds, softly: he writes, waits with his hands on the table, takes his chin (`rests` in `movements.js`). It says nothing of his state.
- **Two who go to the same room** at the same time, or to the same lift, go beside each other where the floor is wide enough: who is in front goes easier until the other has come up. Before a door they go one behind the other.
- **Seen from outside** (`stage.shown()` names several floors) everybody on them is moved at each picture. From so far away the feet are left as they were recorded.
- Before somebody who sits in the only way: around him three times at most, then slowly past his shoulder. Whoever stands there with nothing to do steps aside and comes back.
- Among those who listen one writes now and then (not with `calm`). It means nothing and is written nowhere.
- `bring` (`errands.js`): once an id; waits until both sit or stand at their places, one errand to or from a person at a time, nobody leaves a meeting for it; not shown any more after three minutes. Another place given on the way ends it. While it lasts he is not `settled`, and `Puppet.hold` has the thing. At the side of the other he holds it out, it goes over into the other's hand or on his table, and who got it at his desk reads in it for five seconds.
- `stage.work` is told for who works or reads at a desk and sits there; `stage.meeting` once somebody of a given gathering sits in its room.
- `stand-in.mjs` has a stage and people without graphics and offices drawn from a seed, `bodies.mjs` the real bodies from the disk and a watch over their feet, for tests.

## Arranging

`office.arrange(options)` (`arrange/index.js`) takes a layout and gives back layouts. It writes nothing, knows no word, and holds no second law.

- **`change.js`** what can be done to a layout, each a function from a layout to the next. No layout is changed in place: what did not change is the same object in both. On that stand undo without an end (a list of layouts) and the speed in a house of twelve floors: `createReader` in `plan.js` keeps the reading and the problems of each floor by its object, the stage and the motion leave floors alone that they know. **Whoever changes a layout in place breaks all of this.**
- **`cling.js`** where a piece goes that a hand moves: in steps of 10 cm, to walls with its back, edge to edge and in line with its neighbours; what hangs always hangs. **`places.js`** finds a place for something that is added; each guess is shown to the law.
- **`drawing.js`** the grid, the lines, the handles and the hatching. **`people.js`** who goes on where while a draft is shown.
- While something is **in the hand** only the picture moves (`stage.carry`, `motion.carry`) and the law is asked for that floor at each step. When it is let go the floor is built, lit and walked anew. Walls that are pulled are drawn as often as the machine has time for it.
- A server's answer goes through `settled(next, before)`: floors that are the same by their content become the same objects again.
- **`catalogue.js`** the kinds in groups, **`pictures.js`** their pictures (`node tools/office/pictures.mjs`): both need nothing of the engine.
- **`../flat.js`** `arrangeFlat(host, {layout, floor, onDraw, …})` the same tools over the light plan, without a canvas and without three: the page draws the plan (`components/office/PlanDrawing.vue`) and the marks (`PlanMarks.vue`) from what `onDraw` says. `arrange/index.js` is given what draws (`drawing`), so that the plan loads nothing of the model.
- **`../roomsets.js`** the rooms the product offers; `asRoomSet(name)` gives one with a door of its own.
- **`wardrobe.js`** (door: `../wardrobe.js`) one person from near, in a light of its own, on the ground of the plan (`--hq-plan-sky`).

## Who sits where at a table

Each table where people meet has an `order` in `resources/office/furniture.json`: the keys of its places as they are filled. The first is the head, for whoever leads or called the meeting; then the two long sides in turn, spread over their length: three sit around a corner, six around the whole table, never six in a row. `tableOf(world, room)` in `plan.js` gives the places of a room in that order (several tables: the largest first); the server takes the same list from the same file and gives out `<piece>:<key>`. Whoever comes later takes the next free place; nobody who sits is moved to make it even. A test holds it: every key once, a head first, and at any number at most one more on one side than on the other.

## How a floor is laid

`resources/office/roomsets.json` holds the rooms, `layHouse` in `samples.js` lays them, and whoever plans on the server lays them the same way. Measures are in `house`.

1. **The lantern.** In the middle of every floor stands the meeting room, glazed, its corners cut, at the same place on each floor. `lantern_6`, `_10` or `_14` by how many meet; one for the whole house. Around it runs a way of 1.5 m.
2. **The back row** (4.8 m deep): two to four departments along the back wall, the lift between the last and the one before it in a bay of 2.5 m. The first and the last reach 1.3 m past the wings: there their doors are.
3. **The wings**: at each side one room behind (4.8 m), a department, and one in front (5.3 m at least). On the ground floor the executive office is in front on the left and the reception on the right. **Above it the front rooms are for work**, so that one sees from the street who works there: departments first, an office for one goes beside the lantern, and a lounge stands on the right only as long as no department needs its place. Their doors open to the way.
4. **The entrance** is in the middle of the front, a stone path leads from it to the lantern. Above it stands a sofa.
5. The house is as wide as its widest floor needs, at most 28 m, and every floor has the same outline with its four corners cut by 1.6 m. What is left over goes to the wings, then to the ways. Fewer rooms leave a place open, never a hole: three rooms are the lantern, a department at the back and the reception.
6. **A department** takes the smallest set with a desk for each: `dept_1, 2, 3, 4, 6, 8`. Desks keep their keys (`d1`, `d2`, …) from set to set, so nobody loses his desk when it grows. A set wider than a wing goes to the back row; more than eight get a second room beside the first.
7. **The next floor** begins when a floor has no place for a room any more, or 26 people. Rooms that belong together stay on one floor.
8. A room is told by its **trade** (`trades`): what stands in its shelves, what hangs on its wall, what lies on its table, its colour. `@tall`, `@hang` and `@table` in a set stand for these. Never by a word in the picture.
9. Pieces are pinned to a side of the room (`w e c`, `n s`) and mirrored on the right half. What hangs on the back wall takes the nearest free stretch; in the outer wall it hangs close together, so that a window has room.
10. `problemsOfLayout` has to be empty: it tells what stands in a wall, on another thing, in the chair of a place or in a cut corner, and every place nobody can reach from the entrance or the lift.
11. The server holds the same rule (`HouseRule`) and the same law (`LayoutRules`). Whoever changes one changes the other: `tests/fixtures/office-layouts.json` is read by both. `shared_*` and `audit_*` are laid like `dept_*`. Every set up to the width of a wing can stand in front; a wing on the left needs two rooms at the back. `LayoutRulesTest` lays the same houses on both sides and compares them to the centimetre.

What holds for all three:

- **What is given is the truth; the picture follows.** A figure is walked from where it is drawn to where it belongs. It is never sent anywhere else. Breathing, a glance, a hand at a cup are small movements of a body at rest and mean nothing.
- **Only our own address.** No WebAssembly, no worker made of a string, no `eval`, no texture through `fetch(blob:)`: the browser's rules of the product refuse them, and they are not loosened. Shapes are glTF with quantised numbers (`KHR_mesh_quantization`; how a surface of the rooms answers light stands once for a run of points in `extras.surf`, not at each of them), textures WebP or JPEG files beside them, found by `files.js`.
- **Nothing is drawn that nobody sees**: hidden page, paused, or nobody moving and nothing changed.
- **Weight**: everything at most 12 MB, the first picture at most 5 MB; a test holds both sums. The fine shapes, whoever is seen from near and the second half of the movements are asked for once the whole first picture stands (`first`, from `engine.js` to `stage` and `cast`). On the middle quality 60 people: at most 250 draws and 600,000 triangles a picture, at most 6 ms of script.
- Random numbers come from a seed of the id, so that an office looks the same tomorrow.
- The phone draws the same office out of pictures taken here: `node tools/office/phone.mjs` opens `look/phone.html`, takes every kind of furniture and everybody of the cast in each posture and direction, and packs them into `mobile/assets/office/`. Two runs give the same bytes. Run it again after a change of furniture, people or light.
- What can be tested without graphics is tested with `node --test`; `node tools/office/look.mjs` opens the engine with the invented offices of `samples.js` and takes pictures of it; with `steady=1` a film goes at its own pace on a machine of any speed, with `spread=1` people are on all floors, those at the front first. With `steady` and `bare` the picture is taken from the canvas in the moment it is drawn.

## What holds it up, and what was measured

Measured on 26 December 2026 in a browser of the container, 1600 by 900, middle quality, where the processor paints and other work ran beside it. Draws, triangles and weight are the same on every device; the time of a picture is not.

| People, and what is seen | Draws | Triangles | Files in all | Memory of the page | A picture here |
|---|---|---|---|---|---|
| 30, a floor | 59 | 174,000 | 7.4 MB, of them at most 5 before the first picture | 42 MB | about 0.1 s |
| 60, a floor of the group | 114 | 401,000 | the same | 47 MB | about 0.1 s |
| 300 on 11 floors, a floor | 119 | 402,000 | the same | 63 MB | 0.2 to 0.4 s |
| 300 on 11 floors, the whole house from the street | 453 | 1,047,000 | the same | 97 MB | 0.3 to 0.4 s |

`node tools/office/look.mjs --shot OUT.png --size 640x400 office=company people=30 bare=1 --do tools/office/holds.js` tries in a browser what no test without graphics can: a page that is hidden draws no picture and asks for no file; a graphics card that is lost stops the picture, and the same picture stands again when it is back (0.1 of 255 apart); twenty openings one after the other leave the memory of the page where it was after the second, but for 2.3 MB. The page itself goes over to the light plan when the card is lost, is missing, or less motion is wished for (`officePage.test.mjs`), and asks nothing while it is hidden.

**Only a real device can say**: how many pictures a second a real graphics card gives, how warm a phone becomes and what it costs the battery, whether a small phone has the memory for the whole house of 300, how the fingers feel, and what the system of a phone does to a page that lay in the background for long.
