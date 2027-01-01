# rp0: the shared parts of the app (1 January)

**What stands** (held by `mobile/test/reached_and_told_test.dart` unless another is named)
- What is heard as a button is pressed by ear: every `Semantics(button:)` that shuts out what lies in it has an `onTap`. The test reads all of `lib` and names a new one.
- `Later` always says `failed:`; the test reads all of `lib`.
- `PagedList` brings its next pages by itself where nothing scrolls, and stops at a page that did not come.
- `pickDays` and `pickHour` (`kit/sheet.dart`) beside `pickDay`: the words of the app, 24 hours. Nothing calls the system's pickers itself any more.
- An amount and its currency: `AmountsWhole.of` (`widgets/primitives.dart`) draws the space that never breaks. `find.text` finds the words as they were given, and whoever hears them hears them so. `ProseText`, `NameText`, `EntryRow` (`about`, `under`) and `Headline` draw with it; a bare `Text` with an amount in it does not.
- `HeadBar` keeps a name in the other script in its own order.
- A window with `danger: true` names what it ends (`about:`); the test reads every `AskSheet` and `FormSheet`, `askAct` and `askingAct` are not read by it.
- `FactsLine` has the comma of the language, `Basis` folded reads "Estimated figures: …", "Show all" is «عرض الكل» everywhere, and `Pillars` of the cash runs from left to right.

**Where the next one begins**
1. Record numbers with strokes: `AmountsWhole` could hold them with a word joiner (U+2060), but `clean` in `tools/screens/tour-phone.mjs` does not take that sign out, and every such name would be told as lost. The tool first, then the part.
2. The hole beside a short piece on a tablet: page by page with `beneath:` of `Gripping`.
3. `fits: true` for the sheets that hold little, the old sheet of `openBareSheet`, `Divider` between rows, the chip of `Choice`: as they stand in `LEFT.md`.
4. The register (`mine.mjs rp0`) was not touched.
