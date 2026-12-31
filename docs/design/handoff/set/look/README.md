# Small scripts for a look at one page

Written while the redesign was led; each runs with `node FILE` or `python3 FILE`. They read `/tmp/premier-v4/tmp/design/tokens.json` for the people of the invented world and speak to a server that runs already (`PORT`).

- `say.mjs PORT PATH LANG WIDTH ['WORDS TO PRESS'…]`: what a page says in words, after some presses. `pic.mjs PORT PATH LANG WIDTH THEME OUT`: a picture. `who.mjs 'READER PATH'…`: the same page as somebody else, in both releases.
- `esc.mjs`, `who-types.mjs`, `ids.mjs`, `cell.mjs`, `dlg.mjs`, `after.mjs`: one question each about windows, what counts as typed, names that stand twice, a cell, a dialog, what comes after a press.
- `box.py`, `page.py`, `presses.py`, `form.py`, `faults.py`, `screens.py`: what the proofs said, read from `tmp/design/away`. `byaddr.mjs`, `hold.mjs`: the same by address.
- `errs.mjs`, `errsall.mjs`: faults of the browser over a list of pages. `refusal.mjs`, `rights.php`, `panels.php`: what is refused to whom.
- `tour1.sh`, `tour2.sh`: one page gone through as the proof does it, for the app and for the web.
- `refs.py ROOT`: names of computed values that are read without `.value`. `open.mjs`, `ties.mjs`: lines of the register and the pages a part stands on. `hand.py`: pictures of telephones side by side. `cpuwho.py`, `kinds.py`, `spent2.py`: what the machine and the workers are busy with.
