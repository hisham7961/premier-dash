# ml2: rules, what keeps them, what-if (the app)

**Stands:** RulesScreen (`rules_screen.dart`): the sheet of places and subjects leads, what is being prepared grips into it on lime.
JurisdictionsScreen: the seals of the places with law, under them the list by country. JurisdictionScreen: one large seal; its subjects open on their rules (`_Law`, `RuleInForce`); what fetches for itself (`PlaceWalks`, `DraftsFromTexts`, `SourcesLookedFor`, `PublishedRates`) is one line each in one panel, `PartOfPlace` in `place_parts.dart`, open where something waits.
RuleVersionScreen: the clause (`Clause`, `WayMarks` in `law_drawings.dart`), the next step on lime or the day in force on sky gripping into it; the cases and the trying of the rule are one panel (`_Proof`); what it looks at, the way (`StepsTaken`) and its versions are `PartOfPlace` lines. Versions to look at: 1 in force, 38 with conditions, 101 replaced, 131 a case fails, 132 to be checked, 134 by a model, 135 invented; `AS=reader` is somebody whose step it is not. `legal/rule-versions/ID` is the address of its answer.

**Settled for all pages of the centre in the app**
- A page of no company and no period has its one choice (country, day) in the row of the pages: `LegalPage` does it by itself (`_isOneChoice`), `AreaSwitch(scope:)` draws it; the name of the page is not said a second time there.
- `law_drawings.dart`: `HeldFields` (a place and its subjects as a line of fields, `Held`), `LawSeal` (the same as a ring, for a place).
- `Gripping`: the lower piece sets its name in `BesideGrip(grip, child: Headline(...))` and has no `Tile(title:)`; words at the foot of the upper one keep to 0.46 of its width. Words under the name of an `EntryRow` are `about`; `under` stands under the figure.

**Thought out, not built**
- WriteRuleScreen (`/legal/rules/versions/132`, `TAP='legal.source.correct|legal.law.stepNext'`): the rule being written stands on black as the same `Clause`, live, over every step, what is not said yet as words; the step grips into it with its name in `BesideGrip`, "step n of m" and `WayMarks` at the foot of the black piece. Seven steps become six: what it looks at belongs to whom it reaches (without anything to look at only `addLook` is offered; with it the conditions first, then what they look at). Of what it gives (eight fields for a last day) the asked and the filled ones stand open, the rest under one fold that names them. A rule put right opens on the last look and not on step one, with the way back to it as the main act of each step; `tested` opens on its cases and `dated` on its days. In the last look whom it reaches and what it gives are names only, for the clause above says them. A row is pressed to be put right and carries its removal as a `RoundAct`; `ConditionEditor` takes the stem of the clause. Nothing of what is asked or sent changes (`rule_writing.dart`).
- SourcesScreen: read in time over a lane for each watched source, the changed text on lime. SourceScreen: its reading in words over its lane. TextScreen (in `source_pieces.dart`, opened from a text of a source): not looked at. The web of both: `/legal/sources`, `/legal/sources/1`, a lane of days each.

**Left on RulesScreen:** the adviser from outside still reads the old list of `_OnRecord`; look at the first day (`pd_first`), viewer and tablet.
Pictures: `phone.sh ml2 draw '/legal/rules,/legal/jurisdictions,/legal/sources,/legal/rules/versions/1,/legal/jurisdictions/1,/legal/sources/1'`.

A row whose words may be none gives `about: words.ifAny` and not an empty text, or its name stands too high. A panel without a title of its own inside `PartOfPlace` is `RowsCard(title: null)`.
