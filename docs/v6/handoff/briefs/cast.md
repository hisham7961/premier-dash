# `cast` — the people of the office

Paragraphs: §21 (personas), §23.1, A4, §28.14. Read `backend/resources/js/office/{README.md,contract.js,engine.js}`; `cast/index.js` is a plain first version of your part, kept to its door. `space` and `move` build their parts at the same time in theirs. Rows `--list cast`.

**What the owner wants**: professional people, realistic in proportion, material and movement, serious and elegant, small on the screen but good from near. Not cartoon, cube, pixel or toy. Original: nobody's likeness.

**Where to take it from**: Microsoft Rocketbox, MIT (`/home/user/microsoft/microsoft-rocketbox`, a clone without files: `git show HEAD:<path> > file` fetches one). People `Assets/Avatars/Professions/Business_*`, `Assets/Avatars/Adults/*` (`Male_Adult_19`, `Male_Adult_15` in the dress of the Gulf), `_facial.fbx` with visemes and expressions, textures as TGA;
movements `Assets/Animations/all_animations_max_motextr_*/{f,m}_*.max.fbx` (`walk_neutral`, `walk_start`, `walk_stop`, `turn_left_90`, `sit_down_table`, `sit_stand_up_table`, `sit_table_idle_neutral`, `work_table`, `work_mid`, `gestic_talk_neutral`, `gestic_listen`, `gestic_presentation`, `documents_idle`, `idle_*`). Previews: `/tmp/claude-0/s/917611822860/scratchpad/cast-look/sheet.png`.
Read `LICENSE` and the readme there first and write down in `backend/resources/office/NOTICES.md` what was taken, from which revision, what was changed, with the notice the licence asks for. Where a head goes back to a photographed person, or it is not known, the head is changed until it is nobody: mix several heads of the same shape, change proportions, skin, brows, hair.

**How**: scripts under `tools/office/cast/` that anybody can run again (Blender as a Python package: `python3 -m venv /tmp/premier-v4/blender && … pip install bpy`; sources and work files stay outside the repository). For each key of `resources/office/cast.json` a glTF with quantised numbers and WebP or JPEG textures beside it, three levels (about 9,000, 3,500 and 1,000 triangles), one skeleton for all, cloth and accent coloured by a mask at run time.
At least two women with a headscarf made here, two men in the dress of the Gulf. Everything of the people, movements included, at most 8 MB; what the first picture needs at most 3 MB.

**At run time** (`cast/`): loading and sharing, one figure of a key cloned for many; going over from each action into the next without a jump (feet do not slide: `pace` is what the walking clip covers); layers: head and eyes to a point within what a neck can do, small life at rest (breath, weight, glance, blink) from a seed; hands on the desk and at the keys, `sitting(height, table)` fits seat and arms;
the face: blink, a slight expression, the mouth by `voice` (openness and, where the page can tell it, shape), said plainly in the readme for what it is: lips that follow the sound, not a reading of words. Levels of detail by `px`, figures far away or unseen moved less often or not at all, a missing file gives a plain figure and one line of warning. A human colleague and an AI are told apart in a detail that is worn, not by the skin or a glow.

**Prove it**: `node tools/office/look.mjs` (your own scene page beside it if you need one) with pictures of every key from near and from the usual distance, light and dark, of sitting down, walking, typing and talking as a row of moments, laid in `/tmp/claude-0/s/917611822860/scratchpad/office/cast/`; look at them yourself and mend what looks wrong (hands through the table, bent wrists, floating feet, dead eyes).
Tests without graphics for what can be reckoned (`node --test`): every key and action has its file, sizes and triangles within bounds, going over between actions, seeds.

## Second half: the approved look

Read `docs/v6/OFFICE_VISUAL_DIRECTION.md` and look at `/tmp/premier-v4/look/approved-{near,floor-meeting,floor-executive}.png` (dress and bearing; the faces there are not to be approached). Your people are on the right way. What is missing, in this order; rows L4 and the open ones of `cast`:

- **Dress**: business formal as the usual case. Dark suits, white shirts, ties; dark blazers with trousers or a skirt; good shoes. Nothing that reads as jeans, sportswear or a cardigan at home; burgundy and olive only as an accent. The dress of the Gulf in two kinds, for women an abaya with a well laid headscarf besides suit and scarf. The badge that tells an AI from a colleague small and well made.
- **Heads and hair** from near: clean edges, no dots along the hair, eyes with a point of light, skin that is skin in the light of the rooms; the opening of the scarf whole; ages from about 28 to 60.
- **Something in the hand**: `Puppet.hold('folder'|'tablet'|'cup'|null)`, also while walking, laid down when sitting.
- **Movement**: walking that differs between people (from the seed), first and last step, turning on the spot, sitting down and getting up at a desk and at a table, fingers at the keys, a hand at the chin, writing, talking with the hands, listening with a nod, two who talk standing. Nothing for show: which one is played is said by `move`.
- **Portraits**: `backend/resources/office/faces/<key>.webp`, 320 px square, at most 25 KB each: the finished figure itself, chest up, in soft light, calm and friendly, on a quiet ground; the same person as in the office at a glance.
- **Far away**: a level for the building seen from outside, at most 350 triangles, so that 120 people at once cost little; still or in few steps.
