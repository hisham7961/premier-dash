# The Premier Virtual Office Engine: what was looked at, what was taken, and on what terms

The specification (`docs/specifications/MASTER_V6.md`, §23.1) names ten references to look at and leaves the choice to whoever builds. This page is that look. What was taken in the end, file by file, stands in
`backend/resources/office/NOTICES.md`, and the licences that have to go with it in `backend/resources/office/licences/`. The look of the office, its rooms, furniture, people and composition are made for Premier Dash.

Read on 25 December 2026 for section 23.1 of the V6 specification. Files were read, no foreign code was run or installed. This is a technical reading of licences, not a legal opinion. The four office projects and Rocketbox are here as clones of one commit: their history, number of authors and open issues could not be seen.

| # | Reference | Exact revision, date | Code licence | Assets | Fits `script-src 'self'`, no WebAssembly | Verdict |
|---|---|---|---|---|---|---|
| 1 | Roving Office | `19e70dc6`, 2026-12-17 (0.15.7) | Apache-2.0 | own work; brand marks excluded from the licence | yes | **idea only** |
| 2 | Pantheon Studio | `e75fbbcb`, 2026-12-16 (UI 2.0.0-dev) | Apache-2.0 | CC0 kits of Kenney and Quaternius | not proven as a whole | **idea only** |
| 3 | Hermes Virtual Office | `1d23350d`, 2026-10-09 (0.1.0) | MIT | drawn by code; no models | scene yes | **idea only** |
| 4 | AI Office 3D | `028295a2`, 2026-03-31 (1.0.0) | MIT | drawn by code; own logo | no: Google Fonts | **refused** |
| 5 | Recast Navigation | 0.44.0, 2026-10-30 | MIT; the C++ inside is not named in the licence file | none | **no: WebAssembly** | **refused** |
| 6 | Yuka | 0.7.8, 2022-09-17 | MIT | none | yes | **used**, chosen parts |
| 7 | Three.js | 0.188.0, 2026-12-21 | MIT | none taken | yes; some add-ons no | **used** |
| 8 | Quaternius animations | page of 2026-12-25; pack of March 2025 | none | movements: CC0 by the page, file not seen | data only | **refused for now** |
| 9 | Poly Haven | per asset, `files_hash` of its API | none taken | CC0 | yes, once served by us | **used** for materials |
| 10 | Kenney Furniture Kit | unknown: page answers 403 | none | CC0 by a second source only | data only | **refused** |
| 11 | Microsoft Rocketbox | `0943055d`, 2022-10-02 | MIT, one licence for everything | **photographs of real people as source**, mixed and changed | yes, after conversion | **adapted**, on conditions |

## 1. Roving Office
Full revision `19e70dc631e43365a7718e40c66987a2fcf64e78`.
- **Rights.** Code Apache-2.0 (`LICENSE`). `NOTICE` takes out the marks of Atlassian, Rovo, Jira, Claude and OpenAI (`src/rovo-mark.js`, `src/ui/marks.js`, `src/scene/standees.js`, `src/scene/kanban.js`); its register says no permission is held for the last two. Models and movements are code. Illustrations and icons are stated as its own (`docs/developer/visual-assets.md`), except `assets/muse-avatar.jpg`, supplied by a contributor. Fonts Inter and JetBrains Mono: OFL-1.1. No sound files.
- **Inside.** three 0.185.1 (MIT), color-name-list (MIT), an MIT mark of OpenClaw. The best rights inventory of the four: `third-party/inventory.json`.
- **Care, quality.** About 100 test files, CI, developer documents, security policy. It calls itself "very alpha".
- **Safety, weight.** No remote script, `eval`, WebAssembly or telemetry found in the web client. Its page has an inline import map, which our policy would block. `src` 2.4 MB unbundled; `requestAnimationFrame` runs always (`src/main.js:1338`).
- **State.** Follows events of a server (snapshot and stream, one reducer). Web only; Flutter only through a web view.
- **Worth knowing.** (a) A place in front of a machine is booked before anybody walks there, middle first, then the nearest side: `src/agents/crowd.js:278`. (b) A step close to furniture costs more instead of being forbidden, so narrow ways stay open: `src/agents/pathfinding.js:55,109`. (c) A short action does not send anybody across the room (400 ms wait), and an event seen twice counts once: `src/data/aop-reducer.js:26,151`.
- **Not to take.** The soft toy-like people, room styles, name, any mark, the walk speed of 6.4 units.
- **Verdict: idea only.** Its look is what the specification forbids and its scene is tied to its layout; the ideas are small enough to write ourselves.

## 2. Pantheon Studio
Full revision `e75fbbcb7d1789f9a3037a6515e012245578ecf9`.
- **Rights.** Code Apache-2.0 with `NOTICE`. 610 `.glb` files, stated in `packs/office-classic/LICENSE.txt` as CC0: Kenney kits, and `robot.glb` by Quaternius. Movements are inside those figures. Icons Lucide (ISC); fonts OFL; Open Peeps CC0. The voice of the explainer (`docs/explainer/vo`) has rights its own notice leaves open.
- **Inside, with care.** `packs/gsap` has GreenSock's own "no charge" licence, not an open one; `sharp` brings LGPL, the FFmpeg build GPL. None of it is needed by us.
- **Care, quality.** Clear, typed, small office modules (4,168 lines) with one office test; the engine has many tests. Only a release workflow.
- **Safety, weight.** No `eval`, remote script or telemetry found in `ui/src`. It uses the drei library, whose defaults for compressed models can fetch a decoder from elsewhere; not followed up, as we do not take it. Office pack 23 MB, 788 npm entries, React.
- **State.** Yes: a pure function turns the live state into an intention. Web and desktop shell; nothing for Flutter.
- **Worth knowing.** (a) An intention has a key; the way is planned anew only when the key changes, while the pose may change at once: `ui/src/office/brain.ts:106,177`. (b) One instanced mesh for each part of a piece of furniture, the instance number leading back to the item for picking: `ui/src/office/Furniture.tsx:196`. (c) If graphics fail, only the picture is replaced, with a reason and a retry: `ui/src/office/OfficeFallback.tsx:8`.
- **Not to take.** Mini and blocky figures, animals, robot, office themes, layouts, name.
- **Verdict: idea only.** It is React with block figures; its people pass through each other (no avoidance found in `brain.ts`).

## 3. Hermes Virtual Office
Full revision `1d23350d7df734b551bea52167d02aeaf23158e2`.
- **Rights.** Code MIT (`LICENSE`, "Hermes Virtual Office Contributors"). Furniture, people and movements are code in `src/lib/office/`. No model, sound or font files. Origin of the five pictures in `docs/` is not stated.
- **Inside.** Next.js, React, three 0.171.0, zustand.
- **Care, quality.** CI with type check, build and a very large self-test (`scripts/selftest.ts`, 341 KB). Very large files; half the comments are Indonesian.
- **Safety, weight.** No `eval`, remote script or keys found in `src`. Its server starts command-line programs, and its own guard says that it authenticates nobody (`src/lib/local-guard.ts`): never run it. Light scene, always drawn.
- **State.** Yes, by polling; a pure function orders the duties. Web only.
- **Worth knowing.** (a) The order of duties is one pure function that tests can call without graphics: `src/lib/office/duty.ts:55`. (b) A way over floors is a list of points that each carry their floor, the change being a point of its own: `src/lib/office/nav.ts:382,408`. (c) Facing is tested against the built body (where the feet point), not against the number that made it: `src/lib/office/facing.ts:78,102`.
- **Not to take.** Low-poly people, pool, gym and barbecue, division layout, names; a figure that looks idle because of invented rest.
- **Verdict: idea only.** Good reasoning about state, but toy bodies and one fixed building.

## 4. AI Office 3D
Full revision `028295a272d208f60c4452fcdd843a20729a9228`.
- **Rights.** Code MIT. Everything is drawn by code; sounds are made by Web Audio. `public/ronin-logo.png` is a product logo without a stated licence; the origin of `public/icons.svg` is not stated.
- **Care, quality.** One scene file of about 1,440 lines, 20 files, no tests, no CI.
- **Safety, weight.** `src/index.css:1` loads Google Fonts, which our policy blocks. No `eval` or telemetry found. Many lights and canvas textures redrawn in every frame.
- **State.** No. Walks are random, meetings follow a clock (`src/scene/OfficeScene.js:523`), "conversations" and the ticker are invented. That is the opposite of section 23.1.
- **Worth knowing.** Only as a warning: going to a meeting hides one body and shows another (`OfficeScene.js:523`), and walkers go straight at the goal through furniture (`OfficeScene.js:413`). The one good habit is the limit on the time step (`OfficeScene.js:1378`).
- **Not to take.** Block people, neon look, names, logo.
- **Verdict: refused.** Nothing in it is better than what we have, and it shows work that nobody does.

## 5. Recast Navigation
- **Rights.** MIT, "Copyright © 2025 Isaac Mason", in all five packages. They contain compiled Recast and Detour of Mikko Mononen (upstream is Zlib as far as we know); the licence file does not mention it. No assets.
- **Safety, weight.** `@recast-navigation/wasm` has only WebAssembly forms: a 340 KB `.wasm`, a 560 KB and a 1,014 KB script (238 KB packed). `-compat` is WebAssembly inside text, not plain script. It needs `'wasm-unsafe-eval'`, which our policy does not give.
- **Care.** Active: 0.44.0 on 30 October 2026. Quality high, crowds included.
- **Verdict: refused** because of WebAssembly alone; loosening the browser rules for a decorative movement is not worth it. If Yuka is not enough, look at `navcat` 0.5.0 by the same author (MIT; no WebAssembly, `eval` or worker found in its package; 552 KB unminified). It was not evaluated in full.

## 6. Yuka 0.7.8
- **Rights.** MIT, "Copyright © 2022 Yuka authors". `Matrix3.eigenDecomposition` (`build/yuka.module.js:1573`) names Cesium, Apache-2.0, as its reference; it is used for a fitted box (line 17547). Do not use that box, or add the Cesium notice.
- **Care.** Last release September 2022: stable but asleep. No types, no tests in the package. We must be able to carry the few parts ourselves.
- **Safety, weight.** Plain script, no dependencies, network, `eval` or WebAssembly. 123 KB minified, 33 KB packed, less with chosen imports.
- **Limits.** It searches a navigation mesh but does not make one from a floor plan. `Math.random` gives ids and wandering, so the wander behaviour breaks our rule of seeded numbers.
- **State.** Yes: it knows nothing of business. Web only; Flutter needs a web view or its own simple view.
- **Verdict: used** for path search and steering (separation, following a path), wrapped inside `motion/`.

## 7. Three.js 0.188.0
- **Rights.** MIT, "Copyright © 2010-2026 three.js authors". Some add-ons carry other notices (`examples/jsm/libs`, some loaders and effects); check each before importing.
- **Care.** Very active, a release about every two months. Four days old here: keep it pinned.
- **Safety.** The core has no `eval` or WebAssembly. **Do not import** the Draco, KTX2/Basis and meshopt decoders: they rely on WebAssembly or workers. `GLTFLoader.js:3445` makes a `blob:` address for pictures inside a `.glb`, which may then be fetched and refused: keep pictures beside the model, as `README.md` already says.
- **Weight.** Module and core about 433 KB packed before unused parts fall away; load only on the office page.
- **Verdict: used.** Renderer, skeletons, blending, quantised glTF are all there. Flutter: web view only.

## 8. Quaternius Universal Animation Library
- **Rights.** Its page says twice CC0, "free to use in personal, educational and commercial projects", and that only a portion is free of charge. **New:** the site now also has its own licence, "Quaternius Asset License v1.0" of 28 August 2026, which forbids passing on the assets as assets. Its FAQ says each kit has one or the other, and that the licence is also a text file in the download. That file could not be seen (itch.io refuses with 403).
- **Quality.** 120+ clips, standard humanoid rig, FBX, GLB, Blend; sitting and walking in all directions. Made by hand in Blender by its FAQ. Clips not seen.
- **Verdict: refused for now.** Not obtainable by us, and Rocketbox has 471 movement files on its own skeleton. If a person downloads the free part, keep its licence file and hash with it, and accept only CC0.

## 9. Poly Haven
- **Rights.** "All assets … are all licensed as CC0": use, change, pass on, sell, no credit needed. Not CC0: its logo, preview renders and texts. Pictures of places may still show the property of others: prefer plain materials.
- **Service.** The API is free also for business, wants a named User-Agent and a visible credit when shown live. We download once and serve from our address; the browser must never call it.
- **Weight.** Originals are huge: 1K, WebP or JPEG, few materials.
- **Verdict: used** for textures of wood, stone, cloth and for light. Write down slug, `files_hash`, size and change of each file. Works for Flutter too, being plain pictures.

## 10. Kenney Furniture Kit
- **Rights.** The page refuses us (403): version, date and licence text not verified at the source. Pantheon states CC0 for the 140 models it carries, but its furniture folder has no licence file; its other Kenney folders have one with CC0.
- **Verdict: refused.** Simple toy-like shapes do not fit the realistic style, and the rights are known only at second hand. Our furniture is made here.

## 11. Microsoft Rocketbox
Full revision `0943055db6ec570bcef9f2c8b41c9e5467c808f9`.
- **Licence.** `LICENSE.md` is MIT, "Copyright (c) 2020 Microsoft": use, change, pass on and sell are allowed, also in a public repository, if the notice stays with all copies or substantial parts. The readme says that the avatars are under MIT since November 2020. Movements lie in the same repository; no separate licence was found.
- **Are they real persons?** The source material is. Gonzalez-Franco and others 2020, section 5, says that photographs of real people, taken in a studio on a turntable, were the reference for the meshes **and the source material for the textures**. It adds that parts were mixed and strongly modified, so that the avatars "represent generic humans that do not exist in reality". No scan is mentioned for this library.
- **What stays open.** Neither the paper nor the readme speaks of consent or releases of the photographed people. MIT gives copyright, not rights in a person's face, and has no warranty. Whether the movements were captured from actors is not stated either.
- **Quality, weight.** 115 figures, about 10,000 triangles at the finest level, 2,500 and 500 below, textures 2048, 56 body bones, faces with visemes in `_facial.fbx`. Originals are heavy: convert, shrink, quantise.
- **Care.** Last commit 2022, finished work. No code of it runs in our client.
- **Marks.** 40 small previews were looked at: suits show no mark. The textures in full size were not checked.
- **Verdict: adapted.** Realistic, professional, clear licence. Condition: no original head texture or unchanged head is delivered.

## What follows for us
1. **Heads (before anything is delivered).** Mix several heads, change proportions, skin, brows and hair, and compare the result with its sources side by side. Note sources and changes per figure. Do not call the result "nobody's likeness by Microsoft's word"; it is so by our change.
2. Leave out children, police, military, medical and party figures; check every used texture in full size for lettering and marks.
3. Never load the three decoders, never load recast, never add `'wasm-unsafe-eval'`.
4. Copy no code from 1 to 4. If a piece is ever copied from 1 or 2, Apache-2.0 asks for the licence, their `NOTICE` and a mark of the change; from 3 or 4 the MIT notice.
5. Every asset gets a line in the register: source, revision or hash, licence, change. No clear licence, no asset.
6. Flutter: none of these runs in it natively. Same server state, simplified view there.

**Notices to keep word for word**, in the product (a page or file that is delivered with the bundle, as minifying may drop comments) and in the repository:

| What | First lines | Full text |
|---|---|---|
| Three.js | The MIT License / Copyright © 2010-2026 three.js authors | `backend/resources/office/licences/three.txt` |
| Yuka | The MIT License / Copyright © 2022 Yuka authors | `backend/resources/office/licences/yuka.txt` |
| Rocketbox | MIT License / Copyright (c) 2020 Microsoft | `backend/resources/office/licences/microsoft-rocketbox.txt` |
| Poly Haven | no notice required; we keep the CC0 text and the list of assets | `backend/resources/office/licences/cc0-1.0.txt` |

**Not verified:** consent of the photographed people and origin of the movements (11); the licence files inside the Quaternius and Kenney downloads; the whole history and care of the repositories; the licence of Recast's C++ part at its source; run-time numbers (sizes were read, nothing was run); Pantheon's behaviour under our policy.

Sources: [the Rocketbox paper](https://doi.org/10.3389/frvir.2020.561558), [Quaternius page](https://quaternius.com/packs/universalanimationlibrary.html), [Quaternius licence](https://quaternius.com/license.html), [Poly Haven licence](https://polyhaven.com/license), [Poly Haven API terms](https://github.com/Poly-Haven/Public-API/blob/master/ToS.md).
