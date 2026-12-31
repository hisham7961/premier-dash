Read `_phone.md` beside this file first, and what the pieces `ma0`, `mb0` and `mc0` settled in `docs/design/PHONE.md`, as far as it is there.

**Markets, presence, the group and what goes wrong: 33 screens.** Centre `strategy`.
EntryScreen, ExpansionScreen, GapScreen, GapsScreen, MarketListsPage, MarketRecordPage, MarketScreen, MarketsScreen, PartnerScreen, PartnersScreen, OneAdviceScreen, AdviceScreen, ChannelScreen, ChannelsScreen, FindingScreen, MentionScreen, ReputationScreen, BrandScoreScreen, PresenceScreen, SiteScreen, CapitalOptionScreen, CapitalOptionsScreen, CapitalScreen, CompareScreen, PortfolioScreen, PortfolioRecordScreen, PortfolioRecordsScreen, ForecastsScreen, GuardianScreen, GuardiansScreen, IncidentScreen, IncidentsScreen, RemediesScreen.
With every dialog, sheet, filter, step, tab, file and state that `docs/design/coverage/phone.md` lists under them.

**Built already (`ml2`, 31 December): `GuardiansScreen`, `GuardianScreen` and `IncidentScreen` with `RemedyWork` and `WaysCompared`.** They need a judge and no builder. `PartTile`, `SeverityCount`, `OpenCounts` and `SourcesCard` stand in the files of the guardians and are used from there (`IncidentScreen` uses `PartTile`). New words of the app go into `l10n/strategy/guard.dart` by hand: `tools/v6/phone_words.mjs strategy/guard` drops the words only the app has and writes one key twice. `KnowledgeScreen` is done by `ms1`.

What to watch:
- The web of these pages is of the pieces `ds1` (presence) and `ds2` (the rest).
- A market: may we, does it pay, what does it take, on one screen; the months of an entry are columns with the running total stepped over them.
- The group: where the next dinar brings most, the companies on one scale, and what taking it from another costs.
- What goes wrong leads with what is wrong now, since when and what it costs a day; the guardians that are quiet are one line.
- A score says what it is made of, heavier parts longer; what nobody could measure leaves the scale and is said once.
