# What a finished screen is, and how it is proven

The owner's order of 28 December 2026 (end of `OWNER_DIRECTIVE.md`): a deep redesign of every interface that exists, 100 per cent, each looked at by itself. New clothes on the old layout are the start and not the result.

## The register

`coverage.mjs` writes `coverage/web.md`, `coverage/phone.md` and `coverage/parts.md` out of the source, so that nothing depends on somebody's memory. One line for each surface:

- every address of the web, with each of its tabs and parts, for each kind of record it shows;
- every dialog, side panel, form, filter, builder and wizard;
- every screen, sheet and dialog of the phone, on iOS and Android;
- every shared part, every kind of drawing and table;
- what is not in the router: sign-in and outside pages, the page of an error, printed papers and files made for people, letters and notices;
- every state of the above that exists: loading, empty, wrong, forbidden, offline, old, partly known, waiting for approval, done, turned off.

A surface that is added appears by itself and is open. `--check` fails while one is open, and it is the last gate of this work.

## A surface is done when all of this is written in its line

1. **Rethought.** Its question in a few words; what leads; what was moved, joined, folded or drawn, and why. "Took the new parts" is no answer. Where the old order was the right one, the line says why.
2. **Seen.** Pictures before and after: Arabic and English, dark and light, 1440 and 375 (phone: 390 in both languages and themes, a tablet, large text), and each of its states. Somebody looked at them.
3. **Whole.** What it says and does is compared by machine with the release before: every figure, name, word of meaning, link, button, field, choice and request. What is not there any more, or is somewhere else, stands with its reason. Nothing is lost.
4. **Works.** Opened, pressed, filled in and sent in the invented world, for the owner, for a reader without rights and for another company; keyboard on the web, large text and a screen reader's order on the phone; no error in the console; no overflow; 60 frames where something moves.
5. **Judged by another** than its maker, screen by screen, with the pictures in hand.

A line may not be closed by the one who opened it, nor many lines by one sentence.

## Order

Foundation, then the centers one after another in the order of `AUDIT.md`, web and phone of a center close together, then what is left between the centers, then the whole once more from the first line to the last.
