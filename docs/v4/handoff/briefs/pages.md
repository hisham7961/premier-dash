# pages: corrections on screens that stand

No new feature and no new address. `q3` opened every page of both clients by machine in eight corners and corrected what a machine finds; what it saw and left is in `reports/q3-faults.md`. You do what needs an eye: length, order, words, and what does nothing. The visual standard is the skill `premier-ui-excellence`; read it first.
You may correct the server where a page cannot be right otherwise. Prefix, should you need a migration: `2027_04_17_`. The demonstration world and the tour are explained in `tools/screens/README.md`; use them, and look at your pages yourself in Arabic and English, at a desktop and a phone width, before and after.

**First look what is done already.** Several points below are months of work old; most of `wave5.md` was settled since (one `people` address, one `AskSheet`, one `ActSheet`, reasons that are passed on). Do not do again what stands.

1. **Pages that are too long to be read** (the owner names them: "excessively long pages and responsive layouts"). Let the tour write down how high each page is (web and phone), and take those above about 4,000 px on a desktop or 8,000 on a phone. Known: official sources with their changes (10,900 and 29,000), the page of a place with sixty rules (7,300 and 18,300), the calendar (9,200), the settings (7,100), approvals (a column of cards all alike). Short means: what decides first, a bounded list with the newest or nearest, the rest behind one press that says how many there are, sections that fold. Nothing is taken away, and nothing hides what is late, refused or unknown.
2. **The page of a place**: the texts behind a subject repeat one title twenty times: each once, then how many more. A rule whose "what it says" is empty says so in words. "2 In force" inside a line takes a small letter in English.
3. **A rule pack**: "Withdraw it" is a quiet button in the danger colour and not the strongest thing on the page. `/legal/rules/packs/ID/write` without a version leads back to the pack and does not say that something went wrong.
4. Links back ("the company", "the subject") begin with a capital in English. The name of the open page is not cut in the strip of the centre's menu at phone width.
5. `/legal/entities/ID/from-file/…` on a phone: plain rows, not a card for each column with one word in it.
6. `/admin/data-quality` names checks and datasets in words and not by their code.
7. **Phone: on eleven pages the main button does nothing until their list has arrived.** It says why it waits, or it can be pressed.
8. Of `wave5.md`, what still holds: part i1 points 2 to 6 (rules by their title in quotation marks and not by their key, inputs by their name, countries by their name, a record that is not there says so, an approved relief in the trade scenario taken off or said beside the figure), part e1 points 3 and 5 (figures without tabular digits, counted words for every "show n more/older"), part a1 point 2 (a money concept for an amount a person types).
9. What `q3` lists as left and is a page's. It is at its last look while you begin, so do this point last: its list is `$S/reports/q3-faults.md` once it has handed in, and until then the newest `faults.md` under `$S/q3/`. It still corrects single faults on pages; take the shared branch in before you begin this point.
10. Seen by the lead and by nobody decided: a company nobody is entering any more still shows "Each part is saved as you write it."; a range of days is written "Feb 3 – May 1, 2025" while a single day is "Feb 03, 2025" (one way for both, on both clients, and the tests that name one of them follow).

Not yours: the spelling of the tanwin (the lead, by a script), what stays on the web only, any change to who may do what.

Tests: change only those whose words or shape you changed; you may run the single web and phone tests of the pages you touch, no suite. New words go into both languages, and into `strings.dart` where the phone says the same. A page you shorten keeps every link the tests and `legal_pages.dart` know.
