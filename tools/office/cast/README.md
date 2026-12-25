# How the people of the office are made

Nothing of this is part of the product: it writes `backend/resources/office/people` and `faces`, and the engine reads those. What is taken and under which licence: `backend/resources/office/NOTICES.md`.

Python with `bpy` 4.5, `numpy`, `scipy`, `Pillow`, `meshoptimizer`; Node with Playwright for the pictures. `CAST_WORK` is a folder outside the repository.

| Step | |
|---|---|
| `fetch.sh <clone>` | the files of `sources.txt` out of a clone of Microsoft Rocketbox |
| `python read.py people`, `python read.py moves` | out of FBX into plain arrays |
| `python people.py [key …]` | mixes heads, dyes, dresses, reduces, writes the files of a key |
| `python moves.py` | the movements for women and for men |
| `node look.mjs $CAST_WORK/faces faces.mjs --size 640x640`, `python faces.py` | portraits, taken of the finished figures: run it again whenever a key has changed |

`recipes.py` says who is made of what and explains every option. `worn.py` makes headscarves, badge and card. `look.mjs` opens the people without an office; it runs any script that is given `{run, shot}` and speaks to `window.stage`.

To change somebody: change the recipe, build that key, look at it near, far, light and dark, take the portraits again, and run `node --test backend/resources/js/office/cast/cast.test.mjs`. A new key also goes into `backend/resources/office/cast.json`.
