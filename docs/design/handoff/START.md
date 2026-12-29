# Whoever builds a piece begins here (29 December)

1. `/tmp/premier-v4/tmp/design/WAVE.md`: what to read, how a page is thought anew, how it is proven, when it is finished. Where it says KEY, CENTER: yours are in your task. Your tree `/tmp/premier-v4/wt/KEY` stands (branch `wt/KEY`, database `pd_KEY`), from the design branch as it stands now; everything the builders before you committed is in it ("Open work of KEY, kept as it stood" in `git log`).
2. `docs/design/SYSTEM.md` (binding), `/tmp/premier-v4/tmp/design/foundation/FUSION.md` (what the owner chose), `docs/design/COMPONENTS.md`, `docs/design/CHARTS.md`; for the phone `docs/design/PHONE.md`.
3. Your pages: `/tmp/premier-v4/tmp/design/pieces/_CENTER.md`, where there is one, and `KEY.md`. Where one of these older briefs speaks of "the Control Room alone", SYSTEM.md holds instead.
4. The measure. The owner sent an earlier look back because it "had not become more beautiful", then chose this one. Open with the Read tool before you draw anything:
   - web, in your tree under `docs/design/handoff/pictures/`: `web-home.jpg`, `web-tower.jpg`, `web-finance.jpg`, `web-legal-calendar.jpg`, `web-legal-tower.jpg`, `web-order.jpg`, `web-customers.jpg`, `web-login.jpg`, `web-cash-plan.jpg` (its `README.md` says what to look at in each)
   - phone, in the same folder: `phone-home.jpg`, `phone-finance.jpg`, `phone-order.jpg`

A page is not finished because its old panels wear the new colours. Ask of each: did a part move, join, fold or become a drawing, does the reader know sooner, and is there one thing in the first window one would want to show to somebody? A page that is a list of sentences in grey boxes goes back.

Take the pages one after another, each to its end (rethought, seen, whole, working, its line written, committed), the most used first. Hand over six to twelve at a time with `tools/proof.sh` and go on while it runs; mend what it brings. Shared parts: use them, mend one where it is wrong for everybody in a commit of its own, do not make them over. A server for your pictures: `bash /tmp/premier-v4/tools/xserve.sh KEY PORT` (your port is in your task; end with `… PORT stop`). No agents of your own, push nothing by hand, print little.

End with a plain report to the lead: last commit; each page finished (name, question, what leads now); shared parts changed; what you settled that binds the other pieces of the centre; what is untouched or weak, plainly; what the proof says (`whole.md`, `faults.md`); tests with the last line of their output.
