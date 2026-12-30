# ml2: rules, what keeps them, what-if (the app)

**Stands:** RulesScreen (`rules_screen.dart`): the sheet of places and subjects leads, what is being prepared grips into it on lime.
JurisdictionsScreen: the seals of the places with law, under them the list by country. JurisdictionScreen: one large seal; its subjects open on their rules (`_Law`, `RuleInForce`); what fetches for itself (`PlaceWalks`, `DraftsFromTexts`, `SourcesLookedFor`, `PublishedRates`) is one line each in one panel, `PartOfPlace` in `place_parts.dart`, open where something waits.

**Settled for all pages of the centre in the app**
- A page of no company and no period has its one choice (country, day) in the row of the pages: `LegalPage` does it by itself (`_isOneChoice`), `AreaSwitch(scope:)` draws it; the name of the page is not said a second time there.
- `law_drawings.dart`: `HeldFields` (a place and its subjects as a line of fields, `Held`), `LawSeal` (the same as a ring, for a place).
- `Gripping`: the lower piece sets its name in `BesideGrip(grip, child: Headline(...))` and has no `Tile(title:)`; words at the foot of the upper one keep to 0.46 of its width. Words under the name of an `EntryRow` are `about`; `under` stands under the figure.

**Thought out, not built**
- RuleVersionScreen: the clause: on whom, what it lays down as the large figure, its standing and days; the next step on lime.
- SourcesScreen: read in time over a lane for each watched source, the changed text on lime. SourceScreen: its reading in words over its lane. TextScreen, WriteRuleScreen: not looked at.

**Left on RulesScreen:** the adviser from outside still reads the old list of `_OnRecord`; look at the first day (`pd_first`), viewer and tablet.
Pictures: `phone.sh ml2 draw '/legal/rules,/legal/jurisdictions,/legal/sources,/legal/rules/versions/1,/legal/jurisdictions/1,/legal/sources/1'`.

A row whose words may be none gives `about: words.ifAny` and not an empty text, or its name stands too high. A panel without a title of its own inside `PartOfPlace` is `RowsCard(title: null)`.
