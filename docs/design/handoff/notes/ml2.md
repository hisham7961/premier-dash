# ml2: rules, what keeps them, what-if (the app)

**Stands:** RulesScreen (`rules_screen.dart`): the sheet of places and subjects leads, what is being prepared grips into it on lime.

**Settled for all pages of the centre in the app**
- A page of no company and no period has its one choice (country, day) in the row of the pages: `LegalPage` does it by itself (`_isOneChoice`), `AreaSwitch(scope:)` draws it; the name of the page is not said a second time there.
- `law_drawings.dart`: `HeldFields` (a place and its subjects as a line of fields, `Held`), `LawSeal` (the same as a ring, meant for JurisdictionsScreen and JurisdictionScreen; nothing uses it yet).
- `Gripping`: the lower piece sets its name in `BesideGrip(grip, child: Headline(...))` and has no `Tile(title:)`; words at the foot of the upper one keep to 0.46 of its width. Words under the name of an `EntryRow` are `about`; `under` stands under the figure.

**Thought out, not built**
- JurisdictionsScreen: black piece with "places with rules in force" and a seal for each country with law (press opens it); under it one sheet by country, the parts with law as rows, those with nothing folded by name.
- JurisdictionScreen: one large seal with the word of support beside it; the subjects as rows that open on their rules; authorities and texts after them.
- RuleVersionScreen: the clause: on whom, what it lays down as the large figure, its standing and days; the next step on lime.
- SourcesScreen: read in time over a lane for each watched source, the changed text on lime. SourceScreen: its reading in words over its lane. TextScreen, WriteRuleScreen: not looked at.

**Left on RulesScreen:** the adviser from outside still reads the old list of `_OnRecord`; look at the first day (`pd_first`), viewer and tablet.
Pictures: `phone.sh ml2 draw '/legal/rules,/legal/jurisdictions,/legal/sources,/legal/rules/versions/1,/legal/jurisdictions/1,/legal/sources/1'`.
