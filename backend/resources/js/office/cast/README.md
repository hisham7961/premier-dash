# The people

The outside of this folder is in the table of `../README.md`. This is the inside.

| File | |
|---|---|
| `index.js` | the door: `createCast` with the list of `cast.json` and the files of the build |
| `cast.js` | the people of one office: movements shared by all, a plain figure and one warning where a file is missing |
| `library.js` | what is fetched, once for everybody; a file that is missing is said once |
| `puppet.js` | one person: level of detail, looking, holding, sitting, the call for each picture |
| `movements.js` | `ACTIONS`, and how one goes over into the next; the own way of walking |
| `skeleton.js` | from turns to places of bones; hands onto a table, feet onto the floor, a thing in the hand |
| `steps.js` | a foot that has come down stays where it is on the floor; what is too far from the body is brought after it by a step |
| `face.js` | blinking, glances, rest smile, lips |
| `dress.js` | the material: cloth and accent dyed by a mask |
| `things.js` | folder, tablet, cup, pen, sheet |
| `turns.js` | reckoning with quaternions in flat arrays |
| `plain.js` | the plain figure where a file is missing |

- **Files**: `people/<key>.glb` has bones and the levels `middle`, `far`, `away`; `.near.glb`, `.webp` and `.normal.webp` follow when somebody is seen from near. `.small.webp` and `.mask.webp` belong to the first picture. `moves.<kind>.glb` has standing, sitting, walking and typing; `.more.glb` the rest: until it is there the nearest movement stands in.
- **AI or human** is told by what is worn, not by the face: an AI has a small plate with the letters AI at the chest, a colleague a lanyard with a staff card. The index of every mesh is laid out as `[AI][everybody][human]`, so that one range of it is drawn.
- **Going over**: the old movement goes on under the new one, and one that is interrupted is kept as the pose it had, so nothing leaps. Steps begin and end where the feet pass each other. `pace` is what the steps of this person cover, with their own speed.
- **Seats and tables**: movements are recorded at one table. The hips go up or down with the seat and a little to a table further off, the hands are laid on the board by two-bone reckoning, the feet stay on the floor.
- **A person's own**: speed, swing, lean, first moment, blinking and glances come from the seed, normally the id.
- **Cost**: who is far is worked out less often, who is not seen not at all, and `calm` (movement not wanted) stands still at rest.

## What the lips do and do not

They follow how loud the voice is, and `shape()` where a voice gives one. They do **not** read words: no sound is matched to a letter, and nobody could read these lips. Without a voice, somebody who is seen to speak moves the lips a little, in the rhythm of half-loud speech. The platform's own voice gives the loudness; no paid service is used or needed.
