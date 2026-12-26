# What in this folder was not made here

## Rooms

Shapes of rooms and furniture (`rooms/plain.glb`, `rooms/fine.glb`, `rooms/shade.webp`) are made here, by `tools/office/space/build.py` with Blender 4.5 as a Python package (a tool; nothing of it is in the files). The pictures of the catalogue (`pictures/*`) are pictures of those shapes under the surfaces below, taken by our own engine with `node tools/office/pictures.mjs`.

Surfaces come from [Poly Haven](https://polyhaven.com), CC0 1.0 (`licences/cc0-1.0.txt`): no notice is required, this is the record. Taken on 25 December 2026 as 1K JPEG of the colour, reduced, brought to the tones of the product and written as WebP by `tools/office/space/materials.py`. No logo, preview or text of Poly Haven is used, and no browser calls it.

| File in `rooms/` | Asset | By | `files_hash` | Written as |
|---|---|---|---|---|
| `floor_oak.webp` | `laminate_floor_02` | Dario Barresi, Charlotte Baglioni | c5bf4f78e51905d1dc9c8b408abedc65b1933483 | 1024 px, warmer, calmer |
| `floor_walnut.webp` | `wood_floor` | Dimitrios Savva | a44e6375a09ab98780b876e709f2629e7ed30409 | 1024 px, quarter turned, darker |
| `floor_stone.webp` | `marble_01` | Rob Tuytel | 11a4d204569907b76e1c4f7ef06a8b3fa90b5930 | 1024 px, nearly grey |
| `oak.webp` | `oak_veneer_01` | Jenelle van Heerden | a443b579da009eae524d5d318fc999faf964671a | 512 px, quarter turned, calmer |
| `walnut.webp` | `walnut_veneer` | Jenelle van Heerden | ec8241081b595af3d65be98c1314d5df09394eba | 512 px, quarter turned, darker |
| `cloth.webp` | `poly_wool_herringbone` | colormass, Rico Cilliers | 4ef2868d578f407e6aa9c761d7743b5d0a9c3918 | 512 px, without colour, for cloth and carpet |

## People

`people/*` and `faces/*` are made from the [Microsoft Rocketbox](https://github.com/microsoft/Microsoft-Rocketbox) avatar library, revision `0943055db6ec570bcef9f2c8b41c9e5467c808f9`, taken on 25 December 2026. MIT License, Copyright (c) 2020 Microsoft: the notice is in `licences/microsoft-rocketbox.txt` and goes with every copy. The files taken are named one by one in `tools/office/cast/sources.txt`; `tools/office/cast/README.md` says how they become these.

What was changed: every face is mixed anew out of the skin, the features and the measures of three people of the library, so that nobody here is one of them, and none is meant to be like anybody who lives; eyes painted anew; pictures packed into one and split into cloth and accent, so that dress can be dyed; four levels of detail; expressions reduced to eight; badge, lanyard and card, headscarves, folder, tablet, cup, pen and sheet are made here. Movements are cut, closed where they go round, and fitted to seats and tables; the fingers at keys and the writing hand are made here.

| Key | Body and dress | Face mixed with | Besides |
|---|---|---|---|
| `m01` | `Business_Male_02` | `Male_Adult_08`, `Business_Male_01` | |
| `m02` | `Business_Male_05` | `Male_Adult_07`, `Male_Adult_15` | |
| `m03` | `Male_Adult_03` | `Male_Adult_14`, `Male_Adult_08` | |
| `m04` | `Business_Male_04` | `Male_Adult_14`, `Business_Male_03` | |
| `m05` | `Business_Male_01` | `Male_Adult_02`, `Business_Male_06` | |
| `m06` | `Business_Male_06` | `Male_Adult_07`, `Male_Adult_02` | |
| `m07` | `Male_Adult_19` | `Male_Adult_15`, `Male_Adult_21` | |
| `m08` | `Male_Adult_21` | `Male_Adult_15`, `Business_Male_06` | |
| `w01` | `Business_Female_01` | `Female_Adult_11`, `Business_Female_04` | |
| `w02` | `Business_Female_02` | `Female_Adult_15`, `Female_Adult_14` | |
| `w03` | `Female_Adult_05` | `Female_Adult_07`, `Female_Adult_09` | |
| `w04` | `Business_Female_03` | `Female_Adult_14`, `Female_Adult_05` | |
| `w05` | `Business_Female_04` | `Female_Adult_07`, `Female_Adult_02` | |
| `w06` | `Business_Female_04` | `Female_Adult_09`, `Female_Adult_06` | headscarf made here |
| `w07` | `Female_Adult_06` | `Business_Female_03`, `Female_Adult_07` | skirt of `Female_Adult_10`, headscarf made here |
| `moves.*` | recordings of the library | | |
