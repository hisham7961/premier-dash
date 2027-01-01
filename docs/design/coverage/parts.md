# Every shared part, drawing and table

Written by `node docs/design/coverage.mjs`; nothing here is typed by hand. The marks of a line: r rethought, s seen, w whole, k works, j judged by another; a dot is open. What stands under a line is seen only there and is spoken of in it.

A part that only one page uses stands in the line of that page.

## Entrance (9 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `part:frame/EntranceFrame` | part | components/frame/EntranceFrame.vue, on 3 pages, not reached: its page was not opened |  |
| rs··j | `part:frame/HouseMark` | part | components/frame/HouseMark.vue, on 3 pages |  |
| rs··j | `part:frame/TheCurrent` | part | components/frame/TheCurrent.vue, on 3 pages, not reached: its page was not opened |  |
| rs··j | `part:ui/SecretInput` | part | components/ui/SecretInput.vue, on 2 pages, not reached: its page was not opened |  |
| rswkj | `part:outside/NewPassword` | part | outside/NewPassword.vue, not reached: it is no part of a page |  |
| rswkj | `part:outside/OutsideFrame` | part | outside/OutsideFrame.vue, not reached: it is no part of a page |  |
| rswkj | `part:outside/SignsInAs` | part | outside/SignsInAs.vue, not reached: it is no part of a page |  |
| rs··j | `phonepart:LostBoth` | part | screens/way_back_screens.dart, on 2 pages |  |
| rs··j | `phonepart:InRecovery` | part | screens/way_back_screens.dart, on 2 pages, not reached: no press led to it |  |

## Dashboard and analysis (166 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `part:AnalysisView` | part | components/AnalysisView.vue, on 4 pages |  |
| rs·kj | `part:marks/Units` | part | components/marks/Units.vue, on 2 pages |  |
| rs··j | `part:records/FadedEnds` | part | components/records/FadedEnds.vue, on 2 pages |  |
| rs··j | `phonepart:Act` | part | kit/act.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RoundAct` | part | kit/act.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WordLink` | part | kit/act.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PlaceKey` | part | kit/bar.dart, on 7 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhoseMark` | part | kit/bar.dart, on 7 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AskedMarks` | part | kit/draw/asked.dart, on 95 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Balance` | part | kit/draw/balance.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Bars` | part | kit/draw/bars.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Bullet` | part | kit/draw/bars.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Parts` | part | kit/draw/bars.dart, on 9 pages, not reached: no press led to it |  |
| rs··· | `phonepart:Reach` | part | kit/draw/bars.dart, on 11 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Bodies` | part | kit/draw/bodies.dart, on 13 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MonthShelf` | part | kit/draw/books.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BorderDrawing` | part | kit/draw/border.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CameAndWent` | part | kit/draw/came.dart, on 2 pages, not reached: its screen was not opened |  |
| rs··j | `phonepart:CheckSkyline` | part | kit/draw/checks.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CheckYears` | part | kit/draw/checks.dart, on 2 pages, not reached: its screen was not opened |  |
| rs··j | `phonepart:Columns` | part | kit/draw/columns.dart, on 416 pages, not reached: no press led to it |  |
| rs··· | `phonepart:Spark` | part | kit/draw/columns.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:HouseCurrent` | part | kit/draw/current.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DueDays` | part | kit/draw/dates.dart, on 9 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Drawing` | part | kit/draw/drawing.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:TableTurn` | part | kit/draw/drawing.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Readout` | part | kit/draw/drawing.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Finger` | part | kit/draw/drawing.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Painted` | drawing | kit/draw/drawing.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:DrawingKey` | part | kit/draw/drawing.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Exchange` | part | kit/draw/exchange.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Falls` | part | kit/draw/falls.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Course` | part | kit/draw/fields.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ShareDots` | part | kit/draw/fields.dart, on 121 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CountDots` | part | kit/draw/fields.dart, on 244 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Pillars` | part | kit/draw/fields.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WasNow` | part | kit/draw/fields.dart, on 21 pages, not reached: no press led to it |  |
| ····· | `phonepart:Capsules` | part | kit/draw/fields.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DaysAround` | part | kit/draw/fields.dart, on 93 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WeekShares` | part | kit/draw/fields.dart, on 267 pages, not reached: no press led to it |  |
| rs··· | `phonepart:FlowDown` | part | kit/draw/flow.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:Gate` | part | kit/draw/gate.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GateMark` | part | kit/draw/gate.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GateLane` | part | kit/draw/gate.dart, on 4 pages, not reached: no press led to it |  |
| rs··· | `phonepart:Gauge` | part | kit/draw/gauge.dart, on 2 pages, not reached: no press led to it |  |
| rs··· | `phonepart:Dots` | part | kit/draw/gauge.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HeldFields` | part | kit/draw/law.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LawSeal` | part | kit/draw/law.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AnswerBand` | part | kit/draw/law.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Clause` | part | kit/draw/law.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WayMarks` | part | kit/draw/law.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ReadingLane` | part | kit/draw/law.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Stays` | part | kit/draw/law.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HoldLane` | part | kit/draw/law.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LifeLine` | part | kit/draw/life.dart, on 95 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PaperSlip` | part | kit/draw/paper.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PaperMarks` | part | kit/draw/paper.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:FiledPaper` | part | kit/draw/paper.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CenterPattern` | part | kit/draw/pattern.dart, on 86 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PartsHeld` | part | kit/draw/people.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PastPeriods` | part | kit/draw/periods.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RoadMark` | part | kit/draw/roads.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ShareBand` | part | kit/draw/shares.dart, on 91 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Strata` | part | kit/draw/strata.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Streams` | part | kit/draw/streams.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FindField` | part | kit/field.dart, on 108 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NamedField` | part | kit/field.dart, on 33 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Figure` | part | kit/figure.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Digits` | part | kit/figure.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Delta` | part | kit/figure.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FoldRow` | part | kit/fold.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ShortList` | part | kit/fold.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Hatched` | part | kit/hatch.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HeadBar` | part | kit/head.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HeadRoom` | part | kit/head.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Skinned` | part | kit/light.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Once` | part | kit/light.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NewsMark` | part | kit/mark.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EstimateMark` | part | kit/mark.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MoreAside` | part | kit/more.dart, on 272 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Span` | part | kit/page/bento.dart, on 119 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Bento` | part | kit/page/bento.dart, on 119 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Sides` | part | kit/page/bento.dart, on 342 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Aside` | part | kit/page/bento.dart, on 363 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Block` | part | kit/page/block.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HueMark` | part | kit/page/block.dart, on 307 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Later` | part | kit/page/block.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:Missed` | part | kit/page/block.dart, on 307 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Swipe` | part | kit/page/decide.dart, on 23 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Matters` | part | kit/page/decide.dart, on 21 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Section` | part | kit/page/frame.dart, on 90 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PageFrame` | part | kit/page/frame.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PageBody` | part | kit/page/frame.dart, on 131 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RowsGround` | part | kit/page/grip.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Moved` | part | kit/page/known.dart, on 308 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Basis` | part | kit/page/known.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Unfold` | part | kit/page/known.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LeadTile` | part | kit/page/lead.dart, on 24 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LeadWords` | part | kit/page/lead.dart, on 26 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LeadShape` | part | kit/page/lead.dart, on 400 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PageShape` | part | kit/page/lead.dart, on 27 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Pairs` | part | kit/page/record.dart, on 244 pages, not reached: no press led to it |  |
| ····· | `phonepart:FadingFoot` | part | kit/page/record.dart, on 334 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ThumbBar` | part | kit/page/record.dart, on 146 pages, not reached: no press led to it |  |
| rs··j | `phonepart:TimeLine` | part | kit/page/record.dart, on 52 pages |  |
| rs··j | `phonepart:RegisterLine` | part | kit/page/register.dart, on 175 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FindPick` | part | kit/page/register.dart, on 186 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MoreRows` | part | kit/page/register.dart, on 174 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ToTop` | part | kit/page/register.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Statement` | part | kit/page/statement.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StepForm` | part | kit/page/steps.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Panes` | part | kit/panes.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WaysList` | part | kit/places.dart, on 86 pages, not reached: no press led to it |  |
| rs··j | `phonepart:kit/SignMark` | part | kit/places.dart, on 86 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AreaSwitch` | part | kit/places.dart, on 86 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NameText` | part | kit/rows.dart, on 494 pages, not reached: no press led to it |  |
| ····· | `phonepart:FiguresTogether` | part | kit/rows.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RowLine` | part | kit/rows.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RowPanel` | part | kit/rows.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:kit/EntryRow` | part | kit/rows.dart, on 494 pages, not reached: no press led to it |  |
| rs··· | `phonepart:MatterRow` | part | kit/rows.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:Initial` | part | kit/rows.dart, on 19 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RowTouch` | part | kit/rows.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StateLine` | part | kit/said.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Blank` | part | kit/said.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Shape` | part | kit/said.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Again` | part | kit/said.dart, on 376 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ScopePick` | part | kit/scope.dart, on 252 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ScopeLine` | part | kit/scope.dart, on 215 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NamedPick` | part | kit/scope.dart, on 13 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NamedPicks` | part | kit/scope.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Segments` | part | kit/segments.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:InSight` | part | kit/segments.dart, on 271 pages, not reached: no press led to it |  |
| rs··j | `phonepart:kit/Choice` | part | kit/segments.dart, on 266 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SheetFrame` | part | kit/sheet.dart, on 351 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AboveKeys` | part | kit/sheet.dart, on 351 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ChoiceRow` | part | kit/sheet.dart, on 351 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Choices` | part | kit/sheet.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:Ground` | part | kit/tile.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Tile` | part | kit/tile.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Headline` | part | kit/tile.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Gripping` | part | kit/tile.dart, on 359 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BesideGrip` | part | kit/tile.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AboveGrip` | part | kit/tile.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:screens/SecretField` | part | screens/access_pieces.dart, on 15 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CodeField` | part | screens/access_pieces.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AuthenticatorKey` | part | screens/access_pieces.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RecoveryCodes` | part | screens/access_pieces.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CarryOver` | part | screens/access_pieces.dart, on 15 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Letters` | part | screens/access_pieces.dart, on 15 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AccountHealthChip` | part | screens/account_pieces.dart |  |
| rs··j | `phonepart:CenterFrame` | part | screens/center/center_frame.dart, on 4 pages |  |
| rs··j | `phonepart:KeptViews` | part | screens/center/kept_views.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:TitleOfWhom` | part | screens/center/title_of_whom.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:screens/Door` | part | screens/door.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DoorGround` | part | screens/door.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HouseWords` | part | screens/door.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DoorBack` | part | screens/door.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DoorSays` | part | screens/door.dart, on 7 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DoorLanguages` | part | screens/door.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ScopePill` | part | screens/filter_sheet.dart, on 7 pages |  |
| rs··j | `phonepart:FilterButton` | part | screens/filter_sheet.dart, on 29 pages |  |
| rs··j | `phonepart:screens/PagedList` | part | screens/list_screens.dart, on 174 pages |  |
| rs··j | `phonepart:WaitingRequest` | part | screens/planning_decisions.dart, on 3 pages |  |
| rs··j | `phonepart:SearchButton` | part | screens/search_screen.dart, on 4 pages |  |
| rs··j | `phonepart:StatisticsPanelCard` | part | screens/statistics_screen.dart, on 2 pages |  |

## Finance (25 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rsw·j | `part:consolidation/AmountCell` | part | components/consolidation/AmountCell.vue, on 8 pages |  |
| rsw·j | `part:consolidation/ChartPaper` | part | components/consolidation/ChartPaper.vue, on 7 pages |  |
| rsw·j | `part:consolidation/EntryPaper` | part | components/consolidation/EntryPaper.vue, on 5 pages |  |
| rsw·j | `part:consolidation/GroupPage` | part | components/consolidation/GroupPage.vue, on 14 pages, not reached: its page has more to press than one visit presses |  |
| rsw·j | `part:consolidation/GroupReasons` | part | components/consolidation/GroupReasons.vue, on 6 pages |  |
| rsw·j | `part:consolidation/GroupRecord` | part | components/consolidation/GroupRecord.vue, on 7 pages, not reached: its page has more to press than one visit presses |  |
| rsw·j | `part:consolidation/HeldCompanies` | part | components/consolidation/HeldCompanies.vue, on 9 pages |  |
| rsw·j | `part:consolidation/PaperLead` | part | components/consolidation/PaperLead.vue, on 4 pages |  |
| rsw·j | `part:consolidation/PolicyFacts` | part | components/consolidation/PolicyFacts.vue, on 8 pages |  |
| rswkj | `part:consolidation/ReportPeriods` | part | components/consolidation/ReportPeriods.vue, on 2 pages |  |
| rsw·j | `part:consolidation/StructurePaper` | part | components/consolidation/StructurePaper.vue, on 7 pages |  |
| rsw·j | `part:legal/crossBorder/CrossingLink` | part | components/legal/crossBorder/CrossingLink.vue, on 2 pages |  |
| rsw·j | `part:records/InvoiceRecord` | part | components/records/InvoiceRecord.vue, on 2 pages |  |
| rsw·j | `part:records/JournalSides` | part | components/records/JournalSides.vue, on 2 pages |  |
| rs··j | `phonepart:NewPaper` | part | screens/consolidation/drafting.dart, on 2 pages |  |
| rs··j | `phonepart:GroupRecord` | part | screens/consolidation/group_pieces.dart, on 6 pages |  |
| rs··j | `phonepart:GroupActs` | part | screens/consolidation/group_pieces.dart, on 7 pages |  |
| rs··j | `phonepart:GroupLead` | part | screens/consolidation/group_pieces.dart, on 10 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GroupRows` | part | screens/consolidation/group_pieces.dart, on 2 pages |  |
| rs··j | `phonepart:PagedCard` | part | screens/consolidation/group_pieces.dart, on 6 pages |  |
| rs··j | `phonepart:consolidation/Reasons` | part | screens/consolidation/group_pieces.dart, on 16 pages |  |
| rs··j | `phonepart:ReportTile` | part | screens/consolidation/group_pieces.dart, on 2 pages |  |
| rs··j | `phonepart:LatestReport` | part | screens/consolidation/latest_report.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PolicyFacts` | part | screens/consolidation/policy_body.dart, on 2 pages |  |
| rs··j | `phonepart:AskForReport` | part | screens/consolidation/report_asking.dart, on 3 pages |  |

## Treasury (1 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rswkj | `part:records/PaymentRecord` | part | components/records/PaymentRecord.vue, on 2 pages |  |

## Sales (1 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs·kj | `part:records/OrderRecord` | part | components/records/OrderRecord.vue, on 2 pages |  |

## Supply (2 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `part:records/DeliveryRecord` | part | components/records/DeliveryRecord.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:records/PurchaseOrderRecord` | part | components/records/PurchaseOrderRecord.vue, on 2 pages, not reached: no press led to it |  |

## AI assistant and notices (8 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `phonepart:AskAboutButton` | part | screens/ask_sheet.dart, on 10 pages |  |
| rs··j | `phonepart:AttachmentBar` | part | screens/assistant_files.dart, on 2 pages |  |
| rs··j | `phonepart:AnswerTurn` | part | screens/assistant_screen.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AnswerBlockView` | part | screens/assistant_screen.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AskButton` | part | screens/assistant_screen.dart, on 4 pages |  |
| rs··j | `phonepart:RecordingBar` | part | screens/assistant_voice.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:TranscriptNote` | part | screens/assistant_voice.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NoticeWords` | part | screens/notice_pieces.dart, on 2 pages |  |

## Legal: audit and closing (40 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `part:legal/audit/AskDialog` | part | components/legal/audit/AskDialog.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/audit/AuditOutcomes` | part | components/legal/audit/AuditOutcomes.vue, on 2 pages |  |
| rs··j | `part:legal/audit/ChecksSkyline` | part | components/legal/audit/ChecksSkyline.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/audit/FactValue` | part | components/legal/audit/FactValue.vue, on 4 pages |  |
| rs··· | `part:legal/audit/FinishRequest` | part | components/legal/audit/FinishRequest.vue, on 2 pages, not reached: no press led to it |  |
| rs··· | `part:legal/audit/LeftOut` | part | components/legal/audit/LeftOut.vue, on 3 pages |  |
| rs··j | `part:legal/audit/NothingFound` | part | components/legal/audit/NothingFound.vue, on 4 pages |  |
| rs··j | `part:legal/audit/PeriodCells` | part | components/legal/audit/PeriodCells.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/audit/ReasonList` | part | components/legal/audit/ReasonList.vue, on 3 pages |  |
| rs··· | `part:legal/audit/RequestList` | part | components/legal/audit/RequestList.vue, on 2 pages |  |
| rs··· | `part:legal/audit/RunProgress` | part | components/legal/audit/RunProgress.vue, on 2 pages, not reached: no press led to it |  |
| rs··· | `part:legal/audit/SaidValues` | part | components/legal/audit/SaidValues.vue, on 2 pages, not reached: no press led to it |  |
| rs··· | `part:legal/audit/StillGoing` | part | components/legal/audit/StillGoing.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:legal/audit/WorstChecks` | part | components/legal/audit/WorstChecks.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/closing/CheckCells` | part | components/legal/closing/CheckCells.vue, on 2 pages, not reached: no press led to it |  |
| rs··· | `part:legal/closing/CheckEvidence` | part | components/legal/closing/CheckEvidence.vue, on 2 pages |  |
| rs··j | `part:legal/closing/CheckList` | part | components/legal/closing/CheckList.vue, on 2 pages |  |
| rs··j | `part:legal/closing/ClosingTabs` | part | components/legal/closing/ClosingTabs.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AuditComparisons` | part | screens/legal/audit_comparison_screen.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DutyCells` | part | screens/legal/audit_duties_screen.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DutyYears` | part | screens/legal/audit_duties_screen.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PeriodFindingRow` | part | screens/legal/audit_period_finding.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AuditNotHere` | part | screens/legal/audit_pieces.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HowLookedAt` | part | screens/legal/audit_pieces.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AuditStanding` | part | screens/legal/audit_pieces.dart, on 11 pages |  |
| rs··j | `phonepart:AuditButton` | part | screens/legal/audit_pieces.dart, on 7 pages |  |
| rs··j | `phonepart:legal/FactValue` | part | screens/legal/audit_pieces.dart, on 11 pages |  |
| rs··j | `phonepart:LeftOut` | part | screens/legal/audit_pieces.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FoundChecks` | part | screens/legal/audit_pieces.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AuditOutcomes` | part | screens/legal/audit_pieces.dart, on 5 pages |  |
| rs··j | `phonepart:RunProgress` | part | screens/legal/audit_pieces.dart, on 8 pages, not reached: no press led to it |  |
| ····· | `phonepart:Following` | part | screens/legal/audit_pieces.dart, on 13 pages |  |
| rs··j | `phonepart:RecordLink` | part | screens/legal/audit_pieces.dart, on 4 pages |  |
| rs··j | `phonepart:RequestList` | part | screens/legal/audit_pieces.dart, on 5 pages |  |
| rs··j | `phonepart:SaidBy` | part | screens/legal/audit_pieces.dart, on 5 pages |  |
| rs··j | `phonepart:AuditYears` | part | screens/legal/audit_year_screen.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FoundLead` | part | screens/legal/closing_found.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CountInWords` | part | screens/legal/closing_found.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FoundRecords` | part | screens/legal/closing_found.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HowChecked` | part | screens/legal/closing_found.dart, on 3 pages, not reached: no press led to it |  |

## Legal and compliance (384 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `part:legal/AnswerLead` | part | components/legal/AnswerLead.vue, on 7 pages, not reached: no press led to it |  |
| rs··j | `part:legal/ApprovalStep` | part | components/legal/ApprovalStep.vue, on 10 pages |  |
| rs··j | `part:legal/ApprovalsLink` | part | components/legal/ApprovalsLink.vue, on 11 pages, not reached: no press led to it |  |
| rs··j | `part:legal/ContestedRules` | part | components/legal/ContestedRules.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `part:legal/CountList` | part | components/legal/CountList.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:legal/DatedRecords` | part | components/legal/DatedRecords.vue, on 6 pages |  |
| rs·kj | `part:legal/DayLead` | part | components/legal/DayLead.vue, on 3 pages |  |
| rs··j | `part:legal/Desk` | part | components/legal/Desk.vue, on 10 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:legal/EachCompany` | part | components/legal/EachCompany.vue, on 14 pages, not reached: no press led to it |  |
| rs··j | `part:legal/FindingRows` | part | components/legal/FindingRows.vue, on 5 pages |  |
| rs··j | `part:legal/LeftOut` | part | components/legal/LeftOut.vue, on 4 pages, not reached: no press led to it |  |
| rs·kj | `part:legal/LegalRegister` | part | components/legal/LegalRegister.vue, on 5 pages |  |
| rs·kj | `part:legal/LifeSpan` | part | components/legal/LifeSpan.vue, on 7 pages, not reached: no press led to it |  |
| rs·kj | `part:legal/NameCell` | part | components/legal/NameCell.vue, on 10 pages |  |
| rs·kj | `part:legal/NoneIn` | part | components/legal/NoneIn.vue, on 16 pages |  |
| rs··j | `part:legal/OptionalSection` | part | components/legal/OptionalSection.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/Paper` | part | components/legal/Paper.vue, on 22 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/QuoteText` | part | components/legal/QuoteText.vue, on 5 pages |  |
| rs··j | `part:legal/ReadList` | part | components/legal/ReadList.vue, on 4 pages |  |
| rs··j | `part:legal/ReadRow` | part | components/legal/ReadRow.vue, on 4 pages |  |
| rs··j | `part:legal/RecordLead` | part | components/legal/RecordLead.vue, on 7 pages, not reached: no press led to it |  |
| rs·kj | `part:legal/ReportLink` | part | components/legal/ReportLink.vue, on 8 pages |  |
| rs··j | `part:legal/WaitingChanges` | part | components/legal/WaitingChanges.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/advisors/AdvisorTabs` | part | components/legal/advisors/AdvisorTabs.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/advisors/AssignedRows` | part | components/legal/advisors/AssignedRows.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/advisors/BetweenUs` | part | components/legal/advisors/BetweenUs.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/advisors/EngagementScope` | part | components/legal/advisors/EngagementScope.vue, on 2 pages |  |
| rs··j | `part:legal/advisors/HoldsAlong` | part | components/legal/advisors/HoldsAlong.vue, on 13 pages, not reached: no press led to it |  |
| rs··j | `part:legal/advisors/NoteTalk` | part | components/legal/advisors/NoteTalk.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/advisors/ReviewRows` | part | components/legal/advisors/ReviewRows.vue, on 2 pages |  |
| rs·kj | `part:legal/approvals/ApprovalTabs` | part | components/legal/approvals/ApprovalTabs.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:legal/case/CaseForm` | part | components/legal/case/CaseForm.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/compliance/AppliesHere` | part | components/legal/compliance/AppliesHere.vue, on 2 pages |  |
| rs··j | `part:legal/compliance/DateDue` | part | components/legal/compliance/DateDue.vue, on 11 pages |  |
| rs··j | `part:legal/compliance/DeclaredForm` | part | components/legal/compliance/DeclaredForm.vue, on 7 pages |  |
| rs··j | `part:legal/compliance/DeclaredValue` | part | components/legal/compliance/DeclaredValue.vue, on 2 pages |  |
| rs··j | `part:legal/compliance/DueRows` | part | components/legal/compliance/DueRows.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `part:legal/compliance/EntryDates` | part | components/legal/compliance/EntryDates.vue, on 4 pages |  |
| rs··j | `part:legal/compliance/EntryLead` | part | components/legal/compliance/EntryLead.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/compliance/EntryRows` | part | components/legal/compliance/EntryRows.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/compliance/EvidenceList` | part | components/legal/compliance/EvidenceList.vue, on 6 pages |  |
| rs·kj | `part:legal/compliance/FoldedRow` | part | components/legal/compliance/FoldedRow.vue, on 4 pages |  |
| rs··j | `part:legal/compliance/HoldsLine` | part | components/legal/compliance/HoldsLine.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:legal/compliance/ListedMark` | part | components/legal/compliance/ListedMark.vue, on 6 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/compliance/ModuleApplies` | part | components/legal/compliance/ModuleApplies.vue, on 2 pages |  |
| rs··j | `part:legal/compliance/NoticeList` | part | components/legal/compliance/NoticeList.vue, on 2 pages |  |
| rs··j | `part:legal/compliance/ReadInItsPaper` | part | components/legal/compliance/ReadInItsPaper.vue, on 2 pages |  |
| rs··j | `part:legal/compliance/RecordDeadlines` | part | components/legal/compliance/RecordDeadlines.vue, on 2 pages |  |
| rs··j | `part:legal/compliance/RegistersOfEvery` | part | components/legal/compliance/RegistersOfEvery.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/compliance/ReportTable` | table | components/legal/compliance/ReportTable.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:legal/compliance/RequirementGroups` | part | components/legal/compliance/RequirementGroups.vue, on 6 pages, not reached: no press led to it |  |
| rs··j | `part:legal/compliance/RequirementSource` | part | components/legal/compliance/RequirementSource.vue, on 2 pages |  |
| rs··j | `part:legal/compliance/RunRows` | part | components/legal/compliance/RunRows.vue, on 6 pages, not reached: no press led to it |  |
| rs··j | `part:legal/compliance/WhereWritten` | part | components/legal/compliance/WhereWritten.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/compliance/WorkflowRun` | part | components/legal/compliance/WorkflowRun.vue, on 6 pages, not reached: no press led to it |  |
| rs··j | `part:legal/compliance/panels/DecidedLikenesses` | part | components/legal/compliance/panels/DecidedLikenesses.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/compliance/panels/MethodsTried` | part | components/legal/compliance/panels/MethodsTried.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/contracts/ItsDraft` | part | components/legal/contracts/ItsDraft.vue, on 2 pages |  |
| rs··j | `part:legal/crossBorder/AnswerBlock` | part | components/legal/crossBorder/AnswerBlock.vue, on 5 pages |  |
| rs··j | `part:legal/crossBorder/AnswerList` | part | components/legal/crossBorder/AnswerList.vue, on 2 pages |  |
| rs··j | `part:legal/crossBorder/CrossBorderTabs` | part | components/legal/crossBorder/CrossBorderTabs.vue, on 12 pages, not reached: no press led to it |  |
| rs··j | `part:legal/crossBorder/DutyList` | part | components/legal/crossBorder/DutyList.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:legal/crossBorder/ResultInRange` | part | components/legal/crossBorder/ResultInRange.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/crossBorder/SupplyNext` | part | components/legal/crossBorder/SupplyNext.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/crossBorder/SupplyPaper` | part | components/legal/crossBorder/SupplyPaper.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/crossBorder/SupplyWays` | part | components/legal/crossBorder/SupplyWays.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/documents/DayDialog` | part | components/legal/documents/DayDialog.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/documents/DocumentRows` | part | components/legal/documents/DocumentRows.vue, on 2 pages |  |
| rs··j | `part:legal/documents/UploadDialog` | part | components/legal/documents/UploadDialog.vue, on 2 pages |  |
| rs·kj | `part:legal/duty/AddDuty` | part | components/legal/duty/AddDuty.vue, on 2 pages |  |
| rs··j | `part:legal/duty/AnswerBar` | part | components/legal/duty/AnswerBar.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/duty/AnswerKey` | part | components/legal/duty/AnswerKey.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:legal/duty/ConfirmedFindings` | part | components/legal/duty/ConfirmedFindings.vue, on 2 pages |  |
| rs··j | `part:legal/duty/DiscoveryTabs` | part | components/legal/duty/DiscoveryTabs.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:legal/duty/UncoveredSubjects` | part | components/legal/duty/UncoveredSubjects.vue, on 2 pages |  |
| rs··j | `part:legal/entity/CompaniesSection` | part | components/legal/entity/CompaniesSection.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/entity/CompanyHere` | part | components/legal/entity/CompanyHere.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/entity/FactSection` | part | components/legal/entity/FactSection.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/entity/FormOfCompany` | part | components/legal/entity/FormOfCompany.vue, on 2 pages |  |
| rs··j | `part:legal/entity/LackList` | part | components/legal/entity/LackList.vue, on 2 pages |  |
| rs··j | `part:legal/entity/OnboardingList` | part | components/legal/entity/OnboardingList.vue, on 2 pages |  |
| rs··j | `part:legal/entity/OwnersBand` | part | components/legal/entity/OwnersBand.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/entity/ParticularsSection` | part | components/legal/entity/ParticularsSection.vue, on 2 pages |  |
| rs··j | `part:legal/entity/PlaceSection` | part | components/legal/entity/PlaceSection.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/entity/RecordRows` | part | components/legal/entity/RecordRows.vue, on 3 pages |  |
| rs··j | `part:legal/entity/RegistrationSection` | part | components/legal/entity/RegistrationSection.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/expansion/StudyForm` | part | components/legal/expansion/StudyForm.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/filings/CustomReportForm` | part | components/legal/filings/CustomReportForm.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/filings/FilingStairs` | part | components/legal/filings/FilingStairs.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/filings/FilingsTabs` | part | components/legal/filings/FilingsTabs.vue, on 6 pages, not reached: no press led to it |  |
| rs··j | `part:legal/filings/FormSheet` | part | components/legal/filings/FormSheet.vue, on 4 pages |  |
| rs··j | `part:legal/filings/PublishedFiles` | part | components/legal/filings/PublishedFiles.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/filings/PublishedLibrary` | part | components/legal/filings/PublishedLibrary.vue, on 2 pages |  |
| rs··j | `part:legal/filings/PublishedStanding` | part | components/legal/filings/PublishedStanding.vue, on 3 pages |  |
| rs··j | `part:legal/filings/VersionSpans` | part | components/legal/filings/VersionSpans.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/governance/AuthorityRows` | part | components/legal/governance/AuthorityRows.vue, on 3 pages |  |
| rs··j | `part:legal/governance/StandingSection` | part | components/legal/governance/StandingSection.vue, on 2 pages |  |
| rs··j | `part:legal/guardrails/AnswerDialog` | part | components/legal/guardrails/AnswerDialog.vue, on 2 pages |  |
| rs··j | `part:legal/guardrails/ChoiceList` | part | components/legal/guardrails/ChoiceList.vue, on 6 pages |  |
| rs··j | `part:legal/guardrails/GateLanes` | part | components/legal/guardrails/GateLanes.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:legal/guardrails/HowReached` | part | components/legal/guardrails/HowReached.vue, on 2 pages |  |
| rs··j | `part:legal/guardrails/OutcomeChip` | part | components/legal/guardrails/OutcomeChip.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `part:legal/guardrails/TryPolicy` | part | components/legal/guardrails/TryPolicy.vue, on 2 pages |  |
| rs··j | `part:legal/industries/IndustryTabs` | part | components/legal/industries/IndustryTabs.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/law/BarePlaces` | part | components/legal/law/BarePlaces.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/law/CaseRows` | part | components/legal/law/CaseRows.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:legal/law/ConditionTree` | part | components/legal/law/ConditionTree.vue, on 2 pages |  |
| rs··j | `part:legal/law/CostOfChange` | part | components/legal/law/CostOfChange.vue, on 2 pages |  |
| rs··j | `part:legal/law/Differences` | part | components/legal/law/Differences.vue, on 3 pages |  |
| rs··j | `part:legal/law/FormsTable` | table | components/legal/law/FormsTable.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/law/PlaceWord` | part | components/legal/law/PlaceWord.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/officer/OfficerMark` | part | components/legal/officer/OfficerMark.vue, on 6 pages |  |
| rs··j | `part:legal/portal/AskedAnswered` | part | components/legal/portal/AskedAnswered.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/portal/AskedDays` | part | components/legal/portal/AskedDays.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `part:legal/portal/Facing` | part | components/legal/portal/Facing.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:legal/portal/PaperSheets` | part | components/legal/portal/PaperSheets.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:legal/portal/PortalTabs` | part | components/legal/portal/PortalTabs.vue, on 9 pages, not reached: no press led to it |  |
| rs··j | `part:legal/portal/WantsAnswer` | part | components/legal/portal/WantsAnswer.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/products/CaseFollows` | part | components/legal/products/CaseFollows.vue, on 2 pages |  |
| rs··j | `part:legal/products/CaseList` | part | components/legal/products/CaseList.vue, on 2 pages |  |
| rs··j | `part:legal/products/CaseNext` | part | components/legal/products/CaseNext.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/products/CaseWork` | part | components/legal/products/CaseWork.vue, on 3 pages |  |
| rs··j | `part:legal/products/EndsAlong` | part | components/legal/products/EndsAlong.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `part:legal/products/NotYetRecorded` | part | components/legal/products/NotYetRecorded.vue, on 6 pages, not reached: no press led to it |  |
| rs··j | `part:legal/products/ProductTabs` | part | components/legal/products/ProductTabs.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `part:legal/products/SeeToFirst` | part | components/legal/products/SeeToFirst.vue, on 2 pages |  |
| rs·kj | `part:legal/risk/FineList` | part | components/legal/risk/FineList.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:legal/risk/PenaltyAmount` | part | components/legal/risk/PenaltyAmount.vue, on 3 pages |  |
| rs·kj | `part:legal/risk/RiskForm` | part | components/legal/risk/RiskForm.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:legal/risk/RiskMarks` | part | components/legal/risk/RiskMarks.vue, on 2 pages |  |
| rs··j | `part:legal/scenario/FigureTable` | table | components/legal/scenario/FigureTable.vue, on 2 pages |  |
| rs··j | `part:legal/scenario/ScenarioForm` | part | components/legal/scenario/ScenarioForm.vue, on 2 pages |  |
| rs··j | `part:legal/scenario/TableCell` | table | components/legal/scenario/TableCell.vue, on 2 pages |  |
| rs··j | `part:legal/source/BringText` | part | components/legal/source/BringText.vue, on 2 pages |  |
| rs··j | `part:legal/source/ChangeRows` | part | components/legal/source/ChangeRows.vue, on 4 pages |  |
| rs··j | `part:legal/source/ReadWords` | part | components/legal/source/ReadWords.vue, on 2 pages |  |
| rs··j | `part:legal/source/SourceFacts` | part | components/legal/source/SourceFacts.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/source/TextComparison` | part | components/legal/source/TextComparison.vue, on 2 pages |  |
| rs··j | `part:legal/tax/BooksAndRules` | part | components/legal/tax/BooksAndRules.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/CreditsTaken` | part | components/legal/tax/CreditsTaken.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/EarlierRegistrations` | part | components/legal/tax/EarlierRegistrations.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/FigureLines` | part | components/legal/tax/FigureLines.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/OtherTaxTabs` | part | components/legal/tax/OtherTaxTabs.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/RateOfBase` | part | components/legal/tax/RateOfBase.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/RatesInForce` | part | components/legal/tax/RatesInForce.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/RegisterAtRest` | part | components/legal/tax/RegisterAtRest.vue, on 8 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/RulesBehind` | part | components/legal/tax/RulesBehind.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/SizeOfEach` | part | components/legal/tax/SizeOfEach.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/TaxLedgerTabs` | part | components/legal/tax/TaxLedgerTabs.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/TaxPositionTabs` | part | components/legal/tax/TaxPositionTabs.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/TaxRegisterTabs` | part | components/legal/tax/TaxRegisterTabs.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/WorkingDrawing` | part | components/legal/tax/WorkingDrawing.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/tax/WorkingStep` | part | components/legal/tax/WorkingStep.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:legal/work/DueGroups` | part | components/legal/work/DueGroups.vue, on 2 pages |  |
| rs··j | `part:legal/work/WorkRow` | part | components/legal/work/WorkRow.vue, on 2 pages |  |
| rs··j | `part:legal/work/WorkTabs` | part | components/legal/work/WorkTabs.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:legal/workspace/WorkspaceTabs` | part | components/legal/workspace/WorkspaceTabs.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:marks/GateLine` | part | components/marks/GateLine.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `part:marks/HeldMark` | part | components/marks/HeldMark.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:marks/Seal` | part | components/marks/Seal.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AmongRows` | part | screens/legal/across_border.dart, on 3 pages, not reached: no press led to it |  |
| ····· | `phonepart:AsksBeforeLeaving` | part | screens/legal/act_sheet.dart, on 16 pages |  |
| ····· | `phonepart:NoteBox` | part | screens/legal/act_sheet.dart, on 58 pages |  |
| ····· | `phonepart:RefusalNote` | part | screens/legal/act_sheet.dart, on 249 pages |  |
| rs··j | `phonepart:UnderWay` | part | screens/legal/act_sheet.dart, on 11 pages, not reached: no press led to it |  |
| ····· | `phonepart:FieldsBeside` | part | screens/legal/act_sheet.dart, on 3 pages, not reached: its screen was not opened |  |
| ····· | `phonepart:PressField` | part | screens/legal/act_sheet.dart, on 27 pages |  |
| rs··j | `phonepart:DayField` | part | screens/legal/act_sheet.dart, on 17 pages |  |
| ····· | `phonepart:WordsField` | part | screens/legal/act_sheet.dart, on 34 pages |  |
| ····· | `phonepart:ChoiceField` | part | screens/legal/act_sheet.dart, on 16 pages |  |
| rs··j | `phonepart:FileField` | part | screens/legal/act_sheet.dart, on 4 pages |  |
| rs··j | `phonepart:ForClosing` | part | screens/legal/advice_screens.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:legal/TermsPanel` | part | screens/legal/adviser_pieces.dart, on 8 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LogPart` | part | screens/legal/adviser_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DigestFact` | part | screens/legal/adviser_pieces.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LinkOnce` | part | screens/legal/adviser_pieces.dart, on 8 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AnswerOffer` | part | screens/legal/answer_offer.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AnswerRow` | part | screens/legal/answer_pieces.dart, on 3 pages |  |
| rs··j | `phonepart:ApprovalChip` | part | screens/legal/approval_sheet.dart, on 3 pages |  |
| rs··j | `phonepart:RequestLine` | part | screens/legal/approval_sheet.dart, on 7 pages, not reached: no press led to it |  |
| rs··j | `phonepart:legal/area_pieces/PartLead` | part | screens/legal/area_pieces.dart, on 85 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LeadCount` | part | screens/legal/area_pieces.dart, on 85 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LeadsOn` | part | screens/legal/area_pieces.dart, on 34 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LeadPress` | part | screens/legal/area_pieces.dart, on 85 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SmallWords` | part | screens/legal/area_pieces.dart, on 85 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CalmLine` | part | screens/legal/area_pieces.dart, on 13 pages, not reached: no press led to it |  |
| rs··j | `phonepart:InWindow` | part | screens/legal/area_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AskedPiece` | part | screens/legal/asked_pieces.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SaidPiece` | part | screens/legal/asked_pieces.dart, on 6 pages, not reached: no press led to it |  |
| ····· | `phonepart:AnswerInSight` | part | screens/legal/asked_pieces.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:AssignedToYou` | part | screens/legal/assigned_pieces.dart, on 3 pages |  |
| rs··j | `phonepart:BetweenUs` | part | screens/legal/between_us.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CompletePanel` | part | screens/legal/books_complete.dart, on 2 pages |  |
| rs··j | `phonepart:MonthEvidence` | part | screens/legal/books_complete.dart, on 2 pages, not reached: its screen was not opened |  |
| rs··j | `phonepart:WayLine` | part | screens/legal/books_in_hand.dart, on 2 pages |  |
| rs··j | `phonepart:HandPanel` | part | screens/legal/books_in_hand.dart, on 2 pages |  |
| rs··j | `phonepart:BooksRightsPart` | part | screens/legal/books_rights.dart, on 2 pages |  |
| rs··j | `phonepart:YearPick` | part | screens/legal/books_year.dart, on 2 pages, not reached: its screen was not opened |  |
| rs··j | `phonepart:SupplyWay` | part | screens/legal/border_gate.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StageOfCase` | part | screens/legal/case_rows.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CaseFileRow` | part | screens/legal/case_rows.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Passage` | part | screens/legal/changed_text.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NothingToAsk` | part | screens/legal/choosing.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CompaniesFound` | part | screens/legal/companies_screen.dart, on 2 pages |  |
| rs··j | `phonepart:BehindOwners` | part | screens/legal/company_behind.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BooksPanel` | part | screens/legal/company_books.dart, on 2 pages |  |
| rs··j | `phonepart:BookedLine` | part | screens/legal/company_books.dart, on 3 pages, not reached: its screen was not opened |  |
| rs··j | `phonepart:CompanyGrantRow` | part | screens/legal/company_grants.dart, on 2 pages, not reached: no press led to it |  |
| ····· | `phonepart:legal/company_life_screen/CaseLead` | part | screens/legal/company_life_screen.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MonthsPanel` | part | screens/legal/company_months.dart, on 2 pages |  |
| rs··j | `phonepart:BooksYear` | part | screens/legal/company_months.dart, on 2 pages, not reached: its screen was not opened |  |
| rs··j | `phonepart:EndsDrawn` | part | screens/legal/company_overview.dart, on 87 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HoldingsPanel` | part | screens/legal/company_owners.dart, on 89 pages |  |
| rs··j | `phonepart:legal/company_part_lead/PartLead` | part | screens/legal/company_part_lead.dart, on 85 pages, not reached: no press led to it |  |
| ····· | `phonepart:legal/StandingChip` | part | screens/legal/company_pieces.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SaidInstead` | part | screens/legal/company_pieces.dart, on 8 pages |  |
| rs··j | `phonepart:RecordPanel` | part | screens/legal/company_pieces.dart, on 4 pages |  |
| rs··j | `phonepart:RecordFold` | part | screens/legal/company_pieces.dart, on 7 pages |  |
| rs··j | `phonepart:LackLines` | part | screens/legal/company_pieces.dart, on 86 pages |  |
| rs··j | `phonepart:SignersPanel` | part | screens/legal/company_signers.dart, on 2 pages |  |
| rs··j | `phonepart:CostBudget` | part | screens/legal/compliance_budget.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DuesDrawn` | part | screens/legal/compliance_dates.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DueCard` | part | screens/legal/compliance_dates.dart, on 2 pages |  |
| ····· | `phonepart:legal/EvidenceCard` | part | screens/legal/compliance_evidence.dart, on 18 pages |  |
| ····· | `phonepart:EvidenceRows` | part | screens/legal/compliance_evidence.dart, on 18 pages |  |
| rs··j | `phonepart:MomentField` | part | screens/legal/compliance_form.dart, on 10 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RequirementsCard` | part | screens/legal/compliance_lists.dart, on 3 pages |  |
| rs··j | `phonepart:RequirementsOfEvery` | part | screens/legal/compliance_lists.dart, on 2 pages, not reached: no press led to it |  |
| rs··· | `phonepart:StateChip` | part | screens/legal/compliance_pieces.dart, on 494 pages |  |
| rs··j | `phonepart:WhereDecided` | part | screens/legal/compliance_pieces.dart, on 2 pages, not reached: no press led to it |  |
| ····· | `phonepart:ActBar` | part | screens/legal/compliance_pieces.dart, on 494 pages |  |
| rs··j | `phonepart:RecordName` | part | screens/legal/compliance_pieces.dart, on 14 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LeadWord` | part | screens/legal/compliance_pieces.dart, on 44 pages, not reached: no press led to it |  |
| rs··· | `phonepart:RowsCard` | part | screens/legal/compliance_pieces.dart, on 42 pages |  |
| rs··j | `phonepart:ActsMark` | part | screens/legal/compliance_pieces.dart, on 2 pages, not reached: no press led to it |  |
| ····· | `phonepart:RowTile` | part | screens/legal/compliance_pieces.dart, on 57 pages |  |
| ····· | `phonepart:FactRow` | part | screens/legal/compliance_pieces.dart, on 108 pages |  |
| ····· | `phonepart:LinkLine` | part | screens/legal/compliance_pieces.dart, on 114 pages |  |
| rs··j | `phonepart:LinksBeside` | part | screens/legal/compliance_pieces.dart, on 5 pages |  |
| ····· | `phonepart:Folded` | part | screens/legal/compliance_pieces.dart, on 494 pages |  |
| ····· | `phonepart:FirstFew` | part | screens/legal/compliance_pieces.dart, on 54 pages |  |
| ····· | `phonepart:FewRows` | part | screens/legal/compliance_pieces.dart, on 494 pages |  |
| ····· | `phonepart:FootButton` | part | screens/legal/compliance_pieces.dart, on 14 pages |  |
| rs··j | `phonepart:DateDue` | part | screens/legal/compliance_pieces.dart, on 7 pages |  |
| rs··j | `phonepart:ReportsPanel` | part | screens/legal/compliance_reports.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RunRow` | part | screens/legal/compliance_workflows.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RunsAbout` | part | screens/legal/compliance_workflows.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ContractRow` | part | screens/legal/contract_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CostParts` | part | screens/legal/cost_of_change.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:legal/PaperRow` | part | screens/legal/document_rows.dart, on 4 pages |  |
| rs··j | `phonepart:StatusWord` | part | screens/legal/duty_pieces.dart, on 4 pages |  |
| rs··j | `phonepart:ConfirmedFindings` | part | screens/legal/duty_pieces.dart, on 2 pages |  |
| rs··j | `phonepart:LabelledDay` | part | screens/legal/duty_pieces.dart, on 4 pages |  |
| rs··j | `phonepart:MissingPieces` | part | screens/legal/duty_pieces.dart, on 4 pages |  |
| rs··j | `phonepart:UncoveredPlaces` | part | screens/legal/duty_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EachCompany` | part | screens/legal/each_company.dart, on 14 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CompanyLine` | part | screens/legal/entities_screen.dart, on 2 pages |  |
| ····· | `phonepart:legal/FileNeeds` | part | screens/legal/entity_file_pieces.dart, on 11 pages |  |
| rs··j | `phonepart:WrongLine` | part | screens/legal/entity_file_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AdviceRemark` | part | screens/legal/expansion_next.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:TextOnFile` | part | screens/legal/expansion_next.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CostText` | part | screens/legal/expansion_words.dart, on 2 pages |  |
| rs··j | `phonepart:LeadWithoutBooks` | part | screens/legal/filing_pieces.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BookChoice` | part | screens/legal/filing_pieces.dart, on 7 pages |  |
| ····· | `phonepart:NothingToChoose` | part | screens/legal/filing_pieces.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:FineDecision` | part | screens/legal/fine_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PickField` | part | screens/legal/form_asks.dart, on 3 pages |  |
| rs··j | `phonepart:GivenReport` | part | screens/legal/given_report.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GivenLead` | part | screens/legal/given_report.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:TakeAlong` | part | screens/legal/given_report.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GivenLine` | part | screens/legal/given_report.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AtTheGate` | part | screens/legal/guardrail_gate.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AllAtTheGate` | part | screens/legal/guardrail_gate.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PolicyAbout` | part | screens/legal/guardrail_pieces.dart, on 2 pages |  |
| rs··j | `phonepart:GuardrailPolicyForm` | part | screens/legal/guardrail_policy_form.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:TryPolicy` | part | screens/legal/guardrail_trial.dart, on 2 pages |  |
| rs··j | `phonepart:HowReached` | part | screens/legal/guardrail_why.dart, on 2 pages |  |
| rs··j | `phonepart:HoldsAlong` | part | screens/legal/holds_along.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RuleInForce` | part | screens/legal/jurisdiction_screen.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StepsTaken` | part | screens/legal/law_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ConditionTree` | part | screens/legal/law_pieces.dart, on 5 pages |  |
| rs··j | `phonepart:CaseRow` | part | screens/legal/law_pieces.dart, on 2 pages |  |
| rs··j | `phonepart:DifferenceLines` | part | screens/legal/law_pieces.dart, on 3 pages |  |
| rs··j | `phonepart:LegalBasis` | part | screens/legal/legal_basis.dart, on 2 pages, not reached: no press led to it |  |
| ····· | `phonepart:NoEntityYet` | part | screens/legal/legal_page.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RatesInForce` | part | screens/legal/legal_rates.dart, on 2 pages |  |
| rs··j | `phonepart:ContestedRules` | part | screens/legal/legal_rates.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ViewPicker` | part | screens/legal/legal_view.dart, on 3 pages |  |
| ····j | `phonepart:Unwritten` | part | screens/legal/letter_answer.dart, on 3 pages, not reached: no press led to it |  |
| ····j | `phonepart:Unsupported` | part | screens/legal/letter_answer.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SourceRow` | part | screens/legal/letter_answer.dart, on 3 pages, not reached: no press led to it |  |
| rswk· | `phonepart:LetterPart` | part | screens/legal/letter_parts.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:ListedMark` | part | screens/legal/listed_mark.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LookResult` | part | screens/legal/look_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LookInFull` | part | screens/legal/look_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MainButton` | part | screens/legal/main_button.dart, on 7 pages |  |
| ····· | `phonepart:legal/StandingLead` | part | screens/legal/market_pieces.dart, on 3 pages, not reached: no press led to it |  |
| ····· | `phonepart:ApprovalStep` | part | screens/legal/market_pieces.dart, on 9 pages |  |
| ····· | `phonepart:WaysOn` | part | screens/legal/market_pieces.dart, on 3 pages |  |
| rs··j | `phonepart:FindList` | part | screens/legal/market_pieces.dart, on 7 pages |  |
| ····· | `phonepart:legal/market_pieces/RecordRow` | part | screens/legal/market_pieces.dart, on 9 pages |  |
| ····· | `phonepart:legal/NothingYet` | part | screens/legal/market_pieces.dart, on 13 pages |  |
| ····· | `phonepart:OfEntity` | part | screens/legal/of_entity.dart, on 15 pages |  |
| ····· | `phonepart:OfficerMark` | part | screens/legal/officer_pieces.dart, on 9 pages |  |
| rs··j | `phonepart:FootNote` | part | screens/legal/officer_pieces.dart, on 12 pages |  |
| rs··j | `phonepart:BegunCompanies` | part | screens/legal/onboarding_screen.dart, on 3 pages |  |
| rs··j | `phonepart:legal/one_case/CaseLead` | part | screens/legal/one_case.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StatementsPanel` | part | screens/legal/own_books.dart, on 2 pages |  |
| rs··j | `phonepart:OwnChecks` | part | screens/legal/own_books.dart, on 2 pages |  |
| rs··j | `phonepart:RecordShape` | part | screens/legal/paper_pieces.dart, not reached: it is on no screen that is known |  |
| ····· | `phonepart:ReachBar` | part | screens/legal/paper_pieces.dart, on 14 pages |  |
| rs··· | `phonepart:ActRow` | part | screens/legal/paper_pieces.dart, on 140 pages |  |
| rs··j | `phonepart:HeldTogether` | part | screens/legal/paper_pieces.dart, on 103 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HeldPart` | part | screens/legal/paper_pieces.dart, on 13 pages, not reached: no press led to it |  |
| rs··· | `phonepart:Panel` | part | screens/legal/paper_pieces.dart, on 8 pages |  |
| ····· | `phonepart:PanelRow` | part | screens/legal/paper_pieces.dart, on 14 pages |  |
| ····· | `phonepart:WhoseLine` | part | screens/legal/paper_pieces.dart, on 2 pages |  |
| ····· | `phonepart:FoldedParts` | part | screens/legal/paper_pieces.dart, on 16 pages |  |
| ····· | `phonepart:FoldedPart` | part | screens/legal/paper_pieces.dart, on 12 pages |  |
| ····· | `phonepart:Fact` | part | screens/legal/paper_pieces.dart, on 25 pages |  |
| rs··· | `phonepart:QuoteText` | part | screens/legal/paper_pieces.dart, on 494 pages |  |
| ····· | `phonepart:SaidText` | part | screens/legal/paper_pieces.dart, on 19 pages |  |
| rs··· | `phonepart:LinkText` | part | screens/legal/paper_pieces.dart, on 66 pages |  |
| rs··j | `phonepart:PartOfPlace` | part | screens/legal/place_parts.dart, on 12 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NoteTalk` | part | screens/legal/portal_lists.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LoggedDays` | part | screens/legal/portal_lists.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LogByDay` | part | screens/legal/portal_lists.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LeftUntil` | part | screens/legal/portal_pieces.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WantsAnswer` | part | screens/legal/portal_pieces.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HouseLead` | part | screens/legal/portal_pieces.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ClosedHouse` | part | screens/legal/portal_pieces.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AskedRow` | part | screens/legal/portal_pieces.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WishRow` | part | screens/legal/portal_pieces.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PriceInRange` | part | screens/legal/pricing_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CaseWay` | part | screens/legal/product_case_lead.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CaseNext` | part | screens/legal/product_case_lead.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CaseFollows` | part | screens/legal/product_case_parts.dart, on 2 pages |  |
| rs··j | `phonepart:NoneYet` | part | screens/legal/product_case_parts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CaseWork` | part | screens/legal/product_case_parts.dart, on 3 pages |  |
| rs··j | `phonepart:PapersAlong` | part | screens/legal/product_pieces.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BesideAnswers` | part | screens/legal/product_pieces.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ProductsToSeeTo` | part | screens/legal/products_first.dart, on 2 pages |  |
| rs··j | `phonepart:QuestionsComing` | part | screens/legal/question_box.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:QuestionBoxComing` | part | screens/legal/question_box.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:StreamedQuestions` | part | screens/legal/question_streams.dart, on 3 pages, not reached: no press led to it |  |
| ····j | `phonepart:RecordTrail` | part | screens/legal/record_trail.dart, on 3 pages, not reached: no press led to it |  |
| ····· | `phonepart:RestNotice` | part | screens/legal/register_at_rest.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ConclusionWord` | part | screens/legal/review_pieces.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BeadKey` | part | screens/legal/review_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FoundBead` | part | screens/legal/review_pieces.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StepNumber` | part | screens/legal/review_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CellView` | part | screens/legal/scenario_parts.dart, on 2 pages |  |
| rs··j | `phonepart:ScenarioPanel` | part | screens/legal/scenario_parts.dart, on 2 pages |  |
| rs··j | `phonepart:legal/WhatDiffers` | part | screens/legal/scenario_parts.dart, on 2 pages, not reached: no press led to it |  |
| ····· | `phonepart:ViewPresses` | part | screens/legal/searched_list.dart, on 174 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SearchedList` | part | screens/legal/searched_list.dart, on 2 pages |  |
| rs··j | `phonepart:NarrowedBy` | part | screens/legal/searched_list.dart, on 6 pages |  |
| ····· | `phonepart:legal/PagedList` | part | screens/legal/searched_list.dart, on 6 pages, not reached: no press led to it |  |
| ····· | `phonepart:HiddenByOpening` | part | screens/legal/searched_list.dart, on 95 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RegisterTile` | part | screens/legal/searched_list.dart, on 4 pages, not reached: no press led to it |  |
| ····· | `phonepart:RowGround` | part | screens/legal/searched_list.dart, on 174 pages, not reached: no press led to it |  |
| ····· | `phonepart:PagedRows` | part | screens/legal/searched_list.dart, on 174 pages |  |
| rs··j | `phonepart:SignatureRow` | part | screens/legal/signing_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:OptionalPart` | part | screens/legal/source_pieces.dart, on 3 pages |  |
| rs··j | `phonepart:UnderRow` | part | screens/legal/source_pieces.dart, on 2 pages |  |
| rs··j | `phonepart:legal/ChangeRow` | part | screens/legal/source_pieces.dart, on 12 pages |  |
| rs··j | `phonepart:ChangeInFull` | part | screens/legal/source_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DocumentHeldBack` | part | screens/legal/tax_credit_pieces.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CreditsHeld` | part | screens/legal/tax_credit_pieces.dart, on 2 pages, not reached: no press led to it |  |
| ····· | `phonepart:NoBooks` | part | screens/legal/tax_pieces.dart, on 4 pages, not reached: no press led to it |  |
| ····· | `phonepart:AmountLine` | part | screens/legal/tax_pieces.dart, on 2 pages |  |
| rs··j | `phonepart:EarlierRegistration` | part | screens/legal/tax_registrations_screen.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WorkingAnswer` | part | screens/legal/tax_working_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RulesBehind` | part | screens/legal/tax_working_pieces.dart, on 2 pages, not reached: no press led to it |  |
| ····· | `phonepart:WaitingChanges` | part | screens/legal/waiting_changes.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NeedStanding` | part | screens/legal/what_it_needs.dart, on 2 pages |  |
| rs··j | `phonepart:WorkOn` | part | screens/legal/work_pieces.dart, on 5 pages |  |
| ····· | `phonepart:WorkHeld` | part | screens/legal/work_pieces.dart, on 9 pages |  |
| rs··j | `phonepart:WorkAsks` | part | screens/legal/work_rows.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WorkCame` | part | screens/legal/work_rows.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WorkRow` | part | screens/legal/work_rows.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LeadsOnTo` | part | screens/legal/work_rows.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WorkTurn` | part | screens/legal/work_rows.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WorkInTurn` | part | screens/legal/work_rows.dart, on 2 pages, not reached: no press led to it |  |

## Strategy (292 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `phonepart:InWords` | part | screens/strategy/board/board_parts.dart, on 3 pages |  |
| rs··j | `phonepart:BoardParts` | part | screens/strategy/board/board_words.dart, on 3 pages |  |
| rs··j | `phonepart:BoardNote` | part | screens/strategy/board/board_words.dart, on 5 pages |  |
| rs··j | `phonepart:OptionsPanel` | part | screens/strategy/board/decision_content.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DecisionContent` | part | screens/strategy/board/decision_content.dart, on 3 pages |  |
| rs··j | `phonepart:WhatWaits` | part | screens/strategy/board/decisions_lead.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:strategy/board/LookFirst` | part | screens/strategy/board/decisions_lead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DaysToSettle` | part | screens/strategy/board/decisions_lead.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RequestsToAnswer` | part | screens/strategy/board/decisions_lead.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:OutcomeLane` | part | screens/strategy/board/outcomes.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:OutcomeDrawn` | part | screens/strategy/board/outcomes.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:OutcomeFacts` | part | screens/strategy/board/outcomes.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LessonRows` | part | screens/strategy/board/outcomes.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SessionLead` | part | screens/strategy/board/session_lead.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:OptionsOnScale` | part | screens/strategy/board/session_lead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:KnownOfOption` | part | screens/strategy/board/session_lead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:OptionScale` | part | screens/strategy/board/session_lead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GapsDeck` | part | screens/strategy/board/session_lead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GapRows` | part | screens/strategy/board/session_lead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:JudgedBy` | part | screens/strategy/board/session_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MoneyOfEach` | part | screens/strategy/board/session_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MoneyOfOption` | part | screens/strategy/board/session_parts.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:VoicesPanel` | part | screens/strategy/board/session_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:OpenPoints` | part | screens/strategy/board/session_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GivenWork` | part | screens/strategy/board/session_parts.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BeforeIt` | part | screens/strategy/board/session_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AboutSession` | part | screens/strategy/board/session_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CenterSwitch` | part | screens/strategy/center_switch.dart, on 2 pages |  |
| rs··j | `phonepart:PaperOutcome` | part | screens/strategy/chances/paper_lead.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PaperStanding` | part | screens/strategy/chances/paper_lead.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FootBeside` | part | screens/strategy/chances/paper_lead.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PaperWays` | part | screens/strategy/chances/paper_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PaperBehind` | part | screens/strategy/chances/paper_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PaperTakes` | part | screens/strategy/chances/paper_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PaperKept` | part | screens/strategy/chances/paper_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PapersInTime` | part | screens/strategy/chances/papers_lead.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PaperToRead` | part | screens/strategy/chances/papers_lead.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:strategy/chances/PaperRow` | part | screens/strategy/chances/papers_lead.dart, on 4 pages |  |
| rs··j | `phonepart:PaperRows` | part | screens/strategy/chances/papers_lead.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ClosedCenter` | part | screens/strategy/closed_center.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:VisitsByDay` | part | screens/strategy/fetch/site_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AskedFor` | part | screens/strategy/group/capital_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WaitsToDecide` | part | screens/strategy/group/capital_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NotWorkedOut` | part | screens/strategy/group/group_frame.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GroupBody` | part | screens/strategy/group/group_frame.dart, on 8 pages |  |
| rs··j | `phonepart:InViewLine` | part | screens/strategy/group/group_frame.dart, on 8 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LaidOptions` | part | screens/strategy/group/laid_options.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LaidOrder` | part | screens/strategy/group/laid_options.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AmountOfOne` | part | screens/strategy/group/portfolio_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HealthOfEach` | part | screens/strategy/group/portfolio_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WaitsInEach` | part | screens/strategy/group/portfolio_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WrongInEach` | part | screens/strategy/group/portfolio_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MattersOfAll` | part | screens/strategy/group/portfolio_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NamesOver` | part | screens/strategy/group/portfolio_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EachOnItsOwn` | part | screens/strategy/group/portfolio_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhereEachWorks` | part | screens/strategy/group/portfolio_ground.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MissingInEach` | part | screens/strategy/group/portfolio_ground.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhereTheyMeet` | part | screens/strategy/group/portfolio_ground.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RunsOut` | part | screens/strategy/group/record_drawn.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:TiedCompanies` | part | screens/strategy/group/records_screens.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SourcesCard` | part | screens/strategy/guard/guard_words.dart, on 2 pages |  |
| rs··j | `phonepart:GuardianQuestions` | part | screens/strategy/guard/guardian_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GuardianPast` | part | screens/strategy/guard/guardian_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:strategy/guard/PartTile` | part | screens/strategy/guard/guardians_screens.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SeverityCount` | part | screens/strategy/guard/guardians_screens.dart, on 2 pages |  |
| rs··j | `phonepart:SourcesFold` | part | screens/strategy/guard/guardians_screens.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:OpenCounts` | part | screens/strategy/guard/guardians_screens.dart, on 2 pages |  |
| rs··j | `phonepart:strategy/guard/ChangeRow` | part | screens/strategy/guard/incident_screen.dart, on 12 pages, not reached: no press led to it |  |
| rs··j | `phonepart:OpenLanes` | part | screens/strategy/guard/incidents_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NobodyHas` | part | screens/strategy/guard/incidents_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:IncidentRow` | part | screens/strategy/guard/incidents_screen.dart, on 2 pages |  |
| rs··j | `phonepart:RemedyWaits` | part | screens/strategy/guard/remedies_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RemedyRow` | part | screens/strategy/guard/remedies_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DoorsLead` | part | screens/strategy/know/assets_drawn.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ShutPlaces` | part | screens/strategy/know/assets_drawn.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AssetLead` | part | screens/strategy/know/assets_drawn.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhoseItIs` | part | screens/strategy/know/assets_drawn.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LookAgain` | part | screens/strategy/know/assets_drawn.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CarriedLead` | part | screens/strategy/know/brands_drawn.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:UnprovenRoles` | part | screens/strategy/know/brands_drawn.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FirstAsked` | part | screens/strategy/know/brands_drawn.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CountryMarks` | part | screens/strategy/know/brands_drawn.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RestOfRecord` | part | screens/strategy/know/brands_drawn.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RoleLead` | part | screens/strategy/know/brands_drawn.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PriceLead` | part | screens/strategy/know/brands_drawn.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PaidFor` | part | screens/strategy/know/brands_drawn.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FactList` | part | screens/strategy/know/fact_screen.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ChangeHistory` | part | screens/strategy/know/know_parts.dart, on 6 pages |  |
| rs··j | `phonepart:IsItSo` | part | screens/strategy/know/know_parts.dart, on 7 pages |  |
| rs··j | `phonepart:Chosen` | part | screens/strategy/know/know_parts.dart, on 6 pages |  |
| rs··j | `phonepart:EnteredOnTheWeb` | part | screens/strategy/know/know_parts.dart, on 8 pages |  |
| rs··j | `phonepart:ProfileVersions` | part | screens/strategy/know/knowledge_screen.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PartsDrawn` | part | screens/strategy/know/known_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:KnownLead` | part | screens/strategy/know/known_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:KnownWaits` | part | screens/strategy/know/known_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:KnownFor` | part | screens/strategy/know/known_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SectionStatements` | part | screens/strategy/know/profile_parts.dart, on 2 pages |  |
| rs··j | `phonepart:DifferenceRows` | part | screens/strategy/know/profile_parts.dart, on 2 pages |  |
| rs··j | `phonepart:FoundByFit` | part | screens/strategy/look/finds_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BestThatWaits` | part | screens/strategy/look/finds_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FoundPlaces` | part | screens/strategy/look/finds_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:strategy/look/ForAndAgainst` | part | screens/strategy/look/finds_drawn.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhatPagesSay` | part | screens/strategy/look/finds_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhileUnderWay` | part | screens/strategy/look/look_words.dart, on 23 pages |  |
| rs··j | `phonepart:LatelyFound` | part | screens/strategy/look/research_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RunRows` | part | screens/strategy/look/research_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SentWords` | part | screens/strategy/look/research_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WordsItMayUse` | part | screens/strategy/look/research_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PlannedWords` | part | screens/strategy/look/research_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WayOfRun` | part | screens/strategy/look/research_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StepsOfRun` | part | screens/strategy/look/research_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StandLines` | part | screens/strategy/look/watched_drawn.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DaysOver` | part | screens/strategy/look/watched_drawn.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WatchedRow` | part | screens/strategy/look/watched_drawn.dart, on 7 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CannotBeSeen` | part | screens/strategy/look/watched_drawn.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StoodMarks` | part | screens/strategy/look/watched_drawn.dart, on 12 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ListBoard` | part | screens/strategy/look/watched_drawn.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:strategy/look/ChangeRow` | part | screens/strategy/look/watched_drawn.dart, on 9 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WatchedLead` | part | screens/strategy/look/watched_one.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhenWeLook` | part | screens/strategy/look/watched_one.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EntryLead` | part | screens/strategy/markets/entry_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EntryStep` | part | screens/strategy/markets/entry_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EntryWeighs` | part | screens/strategy/markets/entry_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PlanLanes` | part | screens/strategy/markets/entry_drawn.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EntryRows` | part | screens/strategy/markets/entry_parts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:strategy/markets/EntryRow` | part | screens/strategy/markets/entry_parts.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EntryPaper` | part | screens/strategy/markets/entry_parts.dart, on 2 pages |  |
| rs··j | `phonepart:PartsLead` | part | screens/strategy/markets/expansion_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FrontOne` | part | screens/strategy/markets/expansion_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NumbersBeside` | part | screens/strategy/markets/expansion_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhyThere` | part | screens/strategy/markets/expansion_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GapLanes` | part | screens/strategy/markets/gaps_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FirstGap` | part | screens/strategy/markets/gaps_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GapsOfKind` | part | screens/strategy/markets/gaps_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GapRow` | part | screens/strategy/markets/gaps_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GapSide` | part | screens/strategy/markets/gaps_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GapLead` | part | screens/strategy/markets/gaps_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GapWord` | part | screens/strategy/markets/gaps_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GapAnswer` | part | screens/strategy/markets/gaps_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PaperField` | part | screens/strategy/markets/market_desk.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MarketLead` | part | screens/strategy/markets/market_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ToHold` | part | screens/strategy/markets/market_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NumbersRead` | part | screens/strategy/markets/market_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MarketNext` | part | screens/strategy/markets/market_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MarketLanes` | part | screens/strategy/markets/markets_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WorthALook` | part | screens/strategy/markets/markets_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:OnTheWeb` | part | screens/strategy/markets/markets_screens.dart, on 6 pages |  |
| rs··j | `phonepart:OfferStock` | part | screens/strategy/markets/offer_stock.dart, on 2 pages |  |
| rs··j | `phonepart:PartnersOnTheWay` | part | screens/strategy/markets/partners_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FirstPartner` | part | screens/strategy/markets/partners_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PartnersOfOneStanding` | part | screens/strategy/markets/partners_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PartnerRow` | part | screens/strategy/markets/partners_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FitFields` | part | screens/strategy/markets/partners_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PartnerLead` | part | screens/strategy/markets/partners_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PartnerNext` | part | screens/strategy/markets/partners_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PartnerPoints` | part | screens/strategy/markets/partners_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PartnerWhy` | part | screens/strategy/markets/partners_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PapersOfTheCompany` | part | screens/strategy/markets/partners_screens.dart, on 2 pages |  |
| rs··j | `phonepart:BriefWhole` | part | screens/strategy/office/brief_body.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BriefBody` | part | screens/strategy/office/brief_body.dart, on 3 pages |  |
| rs··j | `phonepart:BriefHead` | part | screens/strategy/office/brief_head.dart, on 3 pages |  |
| rs··j | `phonepart:BriefFigures` | part | screens/strategy/office/brief_head.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BriefActs` | part | screens/strategy/office/brief_head.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BriefPoint` | part | screens/strategy/office/brief_points.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PointGround` | part | screens/strategy/office/brief_points.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PointLights` | part | screens/strategy/office/brief_points.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BriefingsLead` | part | screens/strategy/office/briefings_lead.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:strategy/office/WaitingCard` | part | screens/strategy/office/office_parts.dart, on 9 pages |  |
| rs··j | `phonepart:WaitingRow` | part | screens/strategy/office/office_parts.dart, on 9 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Foremost` | part | screens/strategy/office/office_parts.dart, on 9 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PointActs` | part | screens/strategy/office/office_parts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LinesOverTime` | part | screens/strategy/office/office_parts.dart, on 4 pages |  |
| rs··j | `phonepart:NotKnownNote` | part | screens/strategy/office/office_parts.dart, on 4 pages |  |
| rs··j | `phonepart:WriteBrief` | part | screens/strategy/office/write_brief.dart, on 4 pages |  |
| rs··j | `phonepart:AskedBeside` | part | screens/strategy/parts/asked_beside.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ScatterField` | part | screens/strategy/parts/charts.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Rose` | part | screens/strategy/parts/charts.dart, on 17 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MarkField` | part | screens/strategy/parts/charts.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StudyMark` | part | screens/strategy/parts/charts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NearUs` | part | screens/strategy/parts/charts.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Moves` | part | screens/strategy/parts/charts.dart, on 7 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Lengths` | part | screens/strategy/parts/charts.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Swing` | part | screens/strategy/parts/charts.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:strategy/parts/Door` | part | screens/strategy/parts/charts.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PageCourse` | part | screens/strategy/parts/charts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Stone` | part | screens/strategy/parts/charts.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Piles` | part | screens/strategy/parts/charts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WebWays` | part | screens/strategy/parts/charts.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Barred` | part | screens/strategy/parts/charts.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FitField` | part | screens/strategy/parts/charts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:VerdictMark` | part | screens/strategy/parts/charts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RunPiles` | part | screens/strategy/parts/charts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Beads` | part | screens/strategy/parts/charts.dart, on 26 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StoodMark` | part | screens/strategy/parts/charts.dart, on 12 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SeenLane` | part | screens/strategy/parts/charts.dart, on 12 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SeenSteps` | part | screens/strategy/parts/charts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PricesSeen` | part | screens/strategy/parts/charts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PartFields` | part | screens/strategy/parts/charts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WayThreads` | part | screens/strategy/parts/charts.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PlaceOverDays` | part | screens/strategy/parts/charts.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CashDip` | part | screens/strategy/parts/charts.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MonthLane` | part | screens/strategy/parts/charts.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CompareCards` | part | screens/strategy/parts/compare.dart, on 2 pages |  |
| rs··j | `phonepart:strategy/parts/FactValue` | part | screens/strategy/parts/facts.dart, on 11 pages |  |
| rs··j | `phonepart:CenterFigure` | part | screens/strategy/parts/figures.dart, on 26 pages |  |
| rs··j | `phonepart:FormerAnswers` | part | screens/strategy/parts/former.dart, on 494 pages |  |
| rs··j | `phonepart:LawQuestion` | part | screens/strategy/parts/law_link.dart, on 4 pages |  |
| rs··j | `phonepart:PointLight` | part | screens/strategy/parts/lights.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LargeSentence` | part | screens/strategy/parts/lights.dart, on 53 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SureSteps` | part | screens/strategy/parts/lights.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CenterList` | part | screens/strategy/parts/listing.dart, on 83 pages |  |
| rs··j | `phonepart:CenterTabs` | part | screens/strategy/parts/listing.dart, on 26 pages |  |
| rs··j | `phonepart:NarrowedAnswer` | part | screens/strategy/parts/narrowed.dart, on 2 pages |  |
| rs··j | `phonepart:strategy/parts/NothingYet` | part | screens/strategy/parts/nothing_yet.dart, on 13 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ProjectFigures` | part | screens/strategy/parts/project.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ProjectLevers` | part | screens/strategy/parts/project.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ProjectCash` | part | screens/strategy/parts/project.dart, on 494 pages |  |
| ····· | `phonepart:strategy/parts/RecordSection` | part | screens/strategy/parts/record.dart, on 100 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SaidLines` | part | screens/strategy/parts/said.dart, on 494 pages |  |
| rs··j | `phonepart:strategy/parts/StandingChip` | part | screens/strategy/parts/said.dart, on 22 pages |  |
| ····· | `phonepart:SeverityChip` | part | screens/strategy/parts/said.dart, on 13 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ConfidenceNote` | part | screens/strategy/parts/said.dart, on 66 pages |  |
| rs··j | `phonepart:Freshness` | part | screens/strategy/parts/said.dart, on 78 pages |  |
| rs··j | `phonepart:Coverage` | part | screens/strategy/parts/said.dart, on 50 pages |  |
| rs··j | `phonepart:RegionNotes` | part | screens/strategy/parts/said.dart, on 10 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ScoreCard` | part | screens/strategy/parts/score.dart, on 14 pages |  |
| rs··j | `phonepart:StageBar` | part | screens/strategy/parts/standing_of.dart, on 7 pages |  |
| rs··j | `phonepart:LawCard` | part | screens/strategy/parts/standing_of.dart, on 16 pages |  |
| rs··j | `phonepart:EvidenceList` | part | screens/strategy/parts/statement.dart, on 51 pages |  |
| rs··j | `phonepart:AddressLine` | part | screens/strategy/parts/statement.dart, on 51 pages |  |
| rs··j | `phonepart:GapsNote` | part | screens/strategy/parts/statement.dart, on 17 pages |  |
| rs··j | `phonepart:WithTheRest` | part | screens/strategy/parts/the_rest.dart, on 7 pages |  |
| ····· | `phonepart:FiguresOf` | part | screens/strategy/parts/told.dart |  |
| rs··j | `phonepart:strategy/parts/WaysOut` | part | screens/strategy/parts/ways.dart, on 30 pages |  |
| rs··j | `phonepart:PartsBelow` | part | screens/strategy/parts/words.dart, on 494 pages |  |
| rs··j | `phonepart:ListNote` | part | screens/strategy/parts/words.dart, on 15 pages |  |
| rs··j | `phonepart:GoalRow` | part | screens/strategy/plans/goals_part.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NoPlans` | part | screens/strategy/plans/goals_part.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PlanSpan` | part | screens/strategy/plans/plans_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ResultsRun` | part | screens/strategy/plans/plans_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PlanRow` | part | screens/strategy/plans/plans_drawn.dart, on 3 pages |  |
| rs··j | `phonepart:PageNote` | part | screens/strategy/plans/plans_words.dart, on 7 pages |  |
| rs··j | `phonepart:WorkSpan` | part | screens/strategy/plans/work_part.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WorkRows` | part | screens/strategy/plans/work_part.dart, on 2 pages |  |
| rs··j | `phonepart:AdviceMark` | part | screens/strategy/presence/advice_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AdviceField` | part | screens/strategy/presence/advice_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:strategy/presence/BeginWith` | part | screens/strategy/presence/advice_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AdviceWay` | part | screens/strategy/presence/advice_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WeekRun` | part | screens/strategy/presence/channels_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ChannelRuns` | part | screens/strategy/presence/channels_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ChannelShut` | part | screens/strategy/presence/channels_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ChannelLead` | part | screens/strategy/presence/channels_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LastPost` | part | screens/strategy/presence/channels_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhatItPublishes` | part | screens/strategy/presence/channels_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ReactionsShown` | part | screens/strategy/presence/channels_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ChannelBeside` | part | screens/strategy/presence/channels_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BroughtFigures` | part | screens/strategy/presence/channels_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhatPeopleWrite` | part | screens/strategy/presence/channels_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FindingList` | part | screens/strategy/presence/finding_pieces.dart, on 2 pages |  |
| ····· | `phonepart:FoundMonths` | part | screens/strategy/presence/mentions_drawn.dart, on 3 pages, not reached: no press led to it |  |
| ····· | `phonepart:strategy/presence/LookFirst` | part | screens/strategy/presence/mentions_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:VisitLights` | part | screens/strategy/presence/presence_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SitesFound` | part | screens/strategy/presence/presence_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MendFirst` | part | screens/strategy/presence/presence_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SeenMark` | part | screens/strategy/presence/presence_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DecidedNote` | part | screens/strategy/presence/presence_words.dart, on 4 pages |  |
| rs··j | `phonepart:Facts` | part | screens/strategy/presence/presence_words.dart, on 2 pages |  |
| rs··j | `phonepart:SeenMonths` | part | screens/strategy/presence/seen_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RestsOn` | part | screens/strategy/presence/seen_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:VisitDays` | part | screens/strategy/presence/site_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SiteLead` | part | screens/strategy/presence/site_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SiteKnown` | part | screens/strategy/presence/site_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SiteSpeed` | part | screens/strategy/presence/site_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SitePages` | part | screens/strategy/presence/site_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PageOfSite` | part | screens/strategy/presence/site_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SiteBeside` | part | screens/strategy/presence/site_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:OursAmongTheirs` | part | screens/strategy/presence/site_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ChangeList` | part | screens/strategy/rivals/ahead_screens.dart, on 5 pages |  |
| rs··j | `phonepart:OutlookList` | part | screens/strategy/rivals/ahead_screens.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EffectFigures` | part | screens/strategy/rivals/ahead_screens.dart, on 3 pages |  |
| rs··j | `phonepart:RivalPrice` | part | screens/strategy/rivals/rival_words.dart, on 3 pages |  |
| rs··j | `phonepart:PriceLine` | part | screens/strategy/rivals/rival_words.dart, on 3 pages |  |
| rs··j | `phonepart:MatchTile` | part | screens/strategy/rivals/rival_words.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AheadLead` | part | screens/strategy/rivals/rivals_ahead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WatchFirst` | part | screens/strategy/rivals/rivals_ahead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AnswerDue` | part | screens/strategy/rivals/rivals_ahead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PairLane` | part | screens/strategy/rivals/rivals_changed.dart, on 7 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PricesBesideOurs` | part | screens/strategy/rivals/rivals_changed.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ChangesInTime` | part | screens/strategy/rivals/rivals_changed.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FromOurs` | part | screens/strategy/rivals/rivals_drawn.dart, on 7 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PriceMoved` | part | screens/strategy/rivals/rivals_drawn.dart, on 7 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ViewBar` | part | screens/strategy/view_bar.dart, on 2 pages |  |

## AI workforce and virtual office (148 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `phonepart:FigureView` | part | office/figure_view.dart, on 2 pages |  |
| rs··j | `phonepart:PlanPainter` | drawing | office/plan_drawing.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HouseMark` | part | office/plan_drawing.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:office/SignMark` | part | office/sign_mark.dart, on 86 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NamesHeld` | part | screens/workforce/academy/academy_drawings.dart, on 38 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WentStrip` | part | screens/workforce/academy/academy_drawings.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Quiet` | part | screens/workforce/academy/academy_words.dart, on 38 pages, not reached: no press led to it |  |
| ····· | `phonepart:Refused` | part | screens/workforce/academy/academy_words.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WayOn` | part | screens/workforce/academy/academy_words.dart, on 12 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HoldsNow` | part | screens/workforce/academy/academy_words.dart, on 38 pages |  |
| rs··j | `phonepart:AddedByOffice` | part | screens/workforce/academy/academy_words.dart, on 2 pages |  |
| rs··j | `phonepart:Point` | part | screens/workforce/academy/academy_words.dart, on 38 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RightAnswer` | part | screens/workforce/academy/academy_words.dart, on 2 pages |  |
| rs··j | `phonepart:ExerciseForm` | part | screens/workforce/academy/exercise_form.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:GiveRemark` | part | screens/workforce/academy/give_remark.dart, on 2 pages |  |
| ····· | `phonepart:LedList` | part | screens/workforce/academy/led_list.dart, on 3 pages |  |
| rs··j | `phonepart:LedPair` | part | screens/workforce/academy/led_list.dart, on 46 pages, not reached: no press led to it |  |
| rs··j | `phonepart:InFoot` | part | screens/workforce/academy/led_list.dart, on 26 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LessonFigures` | part | screens/workforce/academy/lesson_told.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LessonThread` | part | screens/workforce/academy/lesson_told.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BetterWay` | part | screens/workforce/academy/lesson_told.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BooksCard` | part | screens/workforce/academy/practice_books.dart, on 2 pages |  |
| rs··j | `phonepart:WhatCame` | part | screens/workforce/academy/what_came.dart, on 21 pages |  |
| rs··j | `phonepart:PartsBar` | part | screens/workforce/cost/cost_drawings.dart, on 39 pages |  |
| rs··j | `phonepart:PartsKey` | part | screens/workforce/cost/cost_drawings.dart, on 40 pages |  |
| rs··j | `phonepart:LimitBar` | part | screens/workforce/cost/cost_drawings.dart, on 40 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EstimatedKey` | part | screens/workforce/cost/cost_drawings.dart, on 8 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LimitLines` | part | screens/workforce/cost/cost_parts.dart, on 8 pages |  |
| rs··j | `phonepart:WaitingOrder` | part | screens/workforce/cost/cost_parts.dart, on 8 pages |  |
| rs··j | `phonepart:CostOf` | part | screens/workforce/cost/cost_parts.dart, on 5 pages |  |
| rs··j | `phonepart:DollarText` | part | screens/workforce/cost/cost_words.dart, on 2 pages |  |
| rs··j | `phonepart:LevelStairs` | part | screens/workforce/gov/approval_parts.dart, on 19 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AskedBeads` | part | screens/workforce/gov/approval_parts.dart, on 19 pages, not reached: no press led to it |  |
| rs··j | `phonepart:BeadsOf` | part | screens/workforce/gov/approval_parts.dart, on 19 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NamedBeads` | part | screens/workforce/gov/approval_parts.dart, on 19 pages, not reached: no press led to it |  |
| ····· | `phonepart:AskedInFull` | part | screens/workforce/gov/approval_parts.dart, on 19 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RequestRow` | part | screens/workforce/gov/approvals_screen.dart, on 2 pages |  |
| rs··j | `phonepart:workforce/gov/EvidenceCard` | part | screens/workforce/gov/evidence.dart, on 18 pages |  |
| rs··j | `phonepart:VersionCost` | part | screens/workforce/gov/evidence.dart, on 18 pages, not reached: no press led to it |  |
| rs··j | `phonepart:workforce/gov/VersionChanges` | part | screens/workforce/gov/evidence.dart, on 18 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WarnLine` | part | screens/workforce/memory/memory_words.dart, on 45 pages |  |
| rs··j | `phonepart:KnowledgeRow` | part | screens/workforce/memory/memory_words.dart, on 3 pages |  |
| rs··j | `phonepart:HouseSheets` | part | screens/workforce/office/house_parts.dart, on 2 pages |  |
| rs··j | `phonepart:LookForm` | part | screens/workforce/office/look_screens.dart, on 2 pages |  |
| rs··j | `phonepart:PersonTile` | part | screens/workforce/office/office_pieces.dart, on 5 pages |  |
| ····· | `phonepart:StandsSo` | part | screens/workforce/office/office_pieces.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:QuietWords` | part | screens/workforce/office/office_pieces.dart, on 5 pages |  |
| rs··j | `phonepart:ChosenCard` | part | screens/workforce/office/office_pieces.dart, on 5 pages |  |
| rs··j | `phonepart:HourThatComes` | part | screens/workforce/ops/hours_of_day.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:TimesAhead` | part | screens/workforce/ops/ops_drawings.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DayEdge` | part | screens/workforce/ops/ops_drawings.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EachMinute` | part | screens/workforce/ops/ops_parts.dart, on 3 pages |  |
| rs··j | `phonepart:NextTimes` | part | screens/workforce/ops/ops_parts.dart, on 2 pages |  |
| rs··j | `phonepart:StepsDone` | part | screens/workforce/parts/amounts.dart, on 11 pages |  |
| rs··j | `phonepart:LimitLine` | part | screens/workforce/parts/amounts.dart, on 8 pages |  |
| rs··j | `phonepart:SpentParts` | part | screens/workforce/parts/amounts.dart, on 9 pages |  |
| rs··j | `phonepart:CountedDisc` | part | screens/workforce/parts/amounts.dart, on 34 pages, not reached: no press led to it |  |
| rs··j | `phonepart:QuietLine` | part | screens/workforce/parts/asking.dart, on 88 pages |  |
| rs··j | `phonepart:BehindIt` | part | screens/workforce/parts/behind_it.dart, on 10 pages |  |
| rs··j | `phonepart:FacedRow` | part | screens/workforce/parts/faced_row.dart, on 42 pages, not reached: no press led to it |  |
| rs··j | `phonepart:UsualLine` | part | screens/workforce/parts/faced_row.dart, on 16 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PanelOfFew` | part | screens/workforce/parts/few_rows.dart, on 10 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SaysItsActs` | part | screens/workforce/parts/foot.dart, on 32 pages |  |
| rs··j | `phonepart:FootBar` | part | screens/workforce/parts/foot.dart, on 32 pages |  |
| rs··j | `phonepart:FurtherPages` | part | screens/workforce/parts/further_pages.dart, on 9 pages |  |
| rs··j | `phonepart:SinceWhen` | part | screens/workforce/parts/moments.dart, on 18 pages |  |
| rs··j | `phonepart:EventLine` | part | screens/workforce/parts/moments.dart, on 5 pages |  |
| rs··j | `phonepart:Foreseen` | part | screens/workforce/parts/put_to_rest.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:AskHead` | part | screens/workforce/parts/questions.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SaidMark` | part | screens/workforce/parts/said_mark.dart, on 82 pages |  |
| rs··j | `phonepart:workforce/parts/StateMark` | part | screens/workforce/parts/states.dart, on 82 pages, not reached: no press led to it |  |
| rs··j | `phonepart:workforce/parts/WaysOut` | part | screens/workforce/parts/ways_out.dart, on 30 pages |  |
| rs··j | `phonepart:WhoFace` | part | screens/workforce/parts/who.dart, on 82 pages |  |
| rs··j | `phonepart:WhoLine` | part | screens/workforce/parts/who.dart, on 26 pages |  |
| rs··j | `phonepart:OrderRow` | part | screens/workforce/parts/work.dart, on 11 pages |  |
| rs··j | `phonepart:ReviewNote` | part | screens/workforce/parts/work.dart, on 11 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ResultCard` | part | screens/workforce/parts/work.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:OfficeApprovalRow` | part | screens/workforce/parts/work.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:DepartmentLead` | part | screens/workforce/people/departments.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LeadWanted` | part | screens/workforce/people/departments.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DepartmentRow` | part | screens/workforce/people/departments.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FacesOf` | part | screens/workforce/people/departments.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhoseHead` | part | screens/workforce/people/employee_lead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:workforce/people/StandingLead` | part | screens/workforce/people/employee_lead.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HeldLines` | part | screens/workforce/people/employee_lead.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LinkOrWords` | part | screens/workforce/people/employee_screen.dart, on 3 pages |  |
| rs··j | `phonepart:workforce/people/TermsPanel` | part | screens/workforce/people/employee_terms.dart, on 8 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EmployeesList` | part | screens/workforce/people/employees_screen.dart, on 3 pages |  |
| rs··j | `phonepart:HistoryPart` | part | screens/workforce/people/history_part.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhoWorksForWhom` | part | screens/workforce/people/org_tree.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PlacesToFill` | part | screens/workforce/people/org_tree.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FormerOf` | part | screens/workforce/people/org_tree.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EmployeeRow` | part | screens/workforce/people/staff_words.dart, on 3 pages |  |
| rs··j | `phonepart:StandingMark` | part | screens/workforce/people/staff_words.dart, on 6 pages |  |
| rs··j | `phonepart:ColleagueRow` | part | screens/workforce/people/staff_words.dart, on 3 pages |  |
| rs··j | `phonepart:Portrait` | part | screens/workforce/people/team_now.dart, on 8 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Portraits` | part | screens/workforce/people/team_now.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PlanShown` | part | screens/workforce/plan/plan_parts.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Understood` | part | screens/workforce/plan/plan_parts.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:PlanSteps` | part | screens/workforce/plan/plan_parts.dart, on 3 pages |  |
| rs··j | `phonepart:QuestionHere` | part | screens/workforce/plan/plan_parts.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhereItStands` | part | screens/workforce/plan/project_lead.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ProjectWay` | part | screens/workforce/plan/projects_way.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhichWork` | part | screens/workforce/quality/advised.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:DaysPick` | part | screens/workforce/quality/performance_screen.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ResultInWhole` | part | screens/workforce/quality/result_whole.dart, on 3 pages |  |
| rs··j | `phonepart:ReviewRow` | part | screens/workforce/quality/review_parts.dart, on 4 pages |  |
| rs··j | `phonepart:ReviewSaid` | part | screens/workforce/quality/review_parts.dart, on 3 pages |  |
| rs··j | `phonepart:CheckRows` | part | screens/workforce/quality/review_parts.dart, on 3 pages |  |
| rs··j | `phonepart:BookShelf` | part | screens/workforce/skills/skill_drawings.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:TakesAndGives` | part | screens/workforce/skills/skill_drawings.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SkillWay` | part | screens/workforce/skills/skill_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SkillTerms` | part | screens/workforce/skills/skill_parts.dart, on 2 pages |  |
| rs··j | `phonepart:SkillVersions` | part | screens/workforce/skills/skill_parts.dart, on 2 pages |  |
| ····· | `phonepart:workforce/studio/BeginWith` | part | screens/workforce/studio/begin_with.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LevelField` | part | screens/workforce/studio/level_field.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:LookField` | part | screens/workforce/studio/look_field.dart, on 2 pages |  |
| rs··j | `phonepart:SkillsField` | part | screens/workforce/studio/skills_field.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:OpenDepartment` | part | screens/workforce/studio/skills_field.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:StepsCard` | part | screens/workforce/studio/steps.dart, on 3 pages |  |
| rs··j | `phonepart:ReachField` | part | screens/workforce/studio/studio_drawings.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LevelSteps` | part | screens/workforce/studio/studio_drawings.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Mould` | part | screens/workforce/studio/studio_drawings.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FullOrEmpty` | part | screens/workforce/studio/studio_drawings.dart, on 9 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SaysPart` | part | screens/workforce/studio/studio_parts.dart, on 3 pages |  |
| rs··j | `phonepart:MarkedLine` | part | screens/workforce/studio/studio_parts.dart, on 18 pages |  |
| rs··j | `phonepart:RoleStands` | part | screens/workforce/studio/studio_parts.dart, on 4 pages |  |
| rs··j | `phonepart:StepFields` | part | screens/workforce/studio/studio_parts.dart, on 9 pages |  |
| rs··j | `phonepart:workforce/studio/VersionChanges` | part | screens/workforce/studio/studio_parts.dart, on 18 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MeetingTable` | part | screens/workforce/talk/meeting_table.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MessageRow` | part | screens/workforce/talk/message_parts.dart, on 6 pages |  |
| rs··j | `phonepart:MessagesAbout` | part | screens/workforce/talk/message_parts.dart, on 6 pages |  |
| rs··j | `phonepart:TalkWith` | part | screens/workforce/talk/talk_with.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:EarlierTalks` | part | screens/workforce/talk/talk_with.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RefLines` | part | screens/workforce/talk/talk_words.dart, on 6 pages |  |
| rs··j | `phonepart:CameOut` | part | screens/workforce/talk/talk_words.dart, on 8 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FacesToChoose` | part | screens/workforce/work/give_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DuePick` | part | screens/workforce/work/give_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DayHead` | part | screens/workforce/work/result_days.dart, on 8 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ResultOpens` | part | screens/workforce/work/result_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ResultUntold` | part | screens/workforce/work/result_parts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ResultSpeaks` | part | screens/workforce/work/result_parts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ResultFolds` | part | screens/workforce/work/result_parts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ResultPart` | part | screens/workforce/work/result_parts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WorkOfSomebody` | part | screens/workforce/work/work_of_somebody.dart, on 2 pages |  |
| rs··j | `phonepart:WorkQuality` | part | screens/workforce/work/work_quality.dart, on 2 pages |  |
| rs··j | `phonepart:WorkLine` | part | screens/workforce/work/work_words.dart, on 7 pages |  |
| rs··j | `phonepart:ResultRow` | part | screens/workforce/work/work_words.dart, on 6 pages |  |

## Enterprise center (V7) (117 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `part:center/SeveralCompanies` | part | components/center/SeveralCompanies.vue, on 9 pages |  |
| rs··j | `part:enterprise/AboutView` | part | components/enterprise/AboutView.vue, on 9 pages |  |
| rs··j | `part:enterprise/ApprovalsLink` | part | components/enterprise/ApprovalsLink.vue, on 16 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/AreasOfTheCenter` | part | components/enterprise/AreasOfTheCenter.vue, on 9 pages |  |
| rs··j | `part:enterprise/CompaniesOfTheCenter` | part | components/enterprise/CompaniesOfTheCenter.vue, on 9 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/CoverageLine` | part | components/enterprise/CoverageLine.vue, on 9 pages |  |
| rs··j | `part:enterprise/EnterprisePage` | part | components/enterprise/EnterprisePage.vue, on 66 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/PlanAView` | part | components/enterprise/PlanAView.vue, on 9 pages |  |
| rs··j | `part:enterprise/SplitList` | part | components/enterprise/SplitList.vue, on 9 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/SplitView` | part | components/enterprise/SplitView.vue, on 9 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/StoppedWork` | part | components/enterprise/StoppedWork.vue, on 66 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/ViewContents` | part | components/enterprise/ViewContents.vue, on 9 pages |  |
| rs··j | `part:enterprise/ViewPage` | part | components/enterprise/ViewPage.vue, on 9 pages |  |
| rs··j | `part:enterprise/assure/WorthSaid` | part | components/enterprise/assure/WorthSaid.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/builder/PreviewResult` | part | components/enterprise/builder/PreviewResult.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/builder/WrittenValue` | part | components/enterprise/builder/WrittenValue.vue, on 2 pages, not reached: its page was not opened |  |
| rs··j | `part:enterprise/connect/DaysLine` | part | components/enterprise/connect/DaysLine.vue, on 3 pages |  |
| rs··j | `part:enterprise/connect/RefusedList` | part | components/enterprise/connect/RefusedList.vue, on 2 pages |  |
| rs··j | `part:enterprise/connect/RunList` | part | components/enterprise/connect/RunList.vue, on 2 pages |  |
| rs··j | `part:enterprise/connect/SourcesFound` | part | components/enterprise/connect/SourcesFound.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/connect/StreamList` | part | components/enterprise/connect/StreamList.vue, on 3 pages |  |
| rs··j | `part:enterprise/hub/DayField` | part | components/enterprise/hub/DayField.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/keep/FactsOf` | part | components/enterprise/keep/FactsOf.vue, on 6 pages |  |
| rs··j | `part:enterprise/keep/SaysAgainst` | part | components/enterprise/keep/SaysAgainst.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/keep/WhatItSays` | part | components/enterprise/keep/WhatItSays.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/keep/WriteProcedure` | part | components/enterprise/keep/WriteProcedure.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/links/EvidenceLines` | part | components/enterprise/links/EvidenceLines.vue, on 5 pages |  |
| rs··j | `part:enterprise/links/InHand` | part | components/enterprise/links/InHand.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/links/SaidValue` | part | components/enterprise/links/SaidValue.vue, on 2 pages |  |
| rs··j | `part:enterprise/links/SideNames` | part | components/enterprise/links/SideNames.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/marketing/DaysOfTrial` | part | components/enterprise/marketing/DaysOfTrial.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/marketing/NextOfTrial` | part | components/enterprise/marketing/NextOfTrial.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/marketing/SpanOfDifference` | part | components/enterprise/marketing/SpanOfDifference.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/opening/CompareHere` | part | components/enterprise/opening/CompareHere.vue, on 9 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/opening/CurrenciesOpening` | part | components/enterprise/opening/CurrenciesOpening.vue, on 9 pages |  |
| rs··j | `part:enterprise/opening/FactStrip` | part | components/enterprise/opening/FactStrip.vue, on 9 pages |  |
| rs··j | `part:enterprise/opening/FigureTile` | part | components/enterprise/opening/FigureTile.vue, on 9 pages |  |
| rs··j | `part:enterprise/opening/LongBars` | part | components/enterprise/opening/LongBars.vue, on 9 pages |  |
| rs··j | `part:enterprise/opening/NoAnswer` | part | components/enterprise/opening/NoAnswer.vue, on 10 pages |  |
| rs··j | `part:enterprise/opening/OpeningDrawing` | part | components/enterprise/opening/OpeningDrawing.vue, on 9 pages |  |
| rs··j | `part:enterprise/opening/OpeningNeeds` | part | components/enterprise/opening/OpeningNeeds.vue, on 10 pages |  |
| rs··j | `part:enterprise/opening/PartBands` | part | components/enterprise/opening/PartBands.vue, on 9 pages |  |
| rs··j | `part:enterprise/opening/RegisterOpening` | part | components/enterprise/opening/RegisterOpening.vue, on 9 pages |  |
| rs··j | `part:enterprise/opening/StandingByName` | part | components/enterprise/opening/StandingByName.vue, on 9 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/opening/TurnBands` | part | components/enterprise/opening/TurnBands.vue, on 9 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/opening/UnknownOpening` | part | components/enterprise/opening/UnknownOpening.vue, on 9 pages |  |
| rs··j | `part:enterprise/opening/ViewOpening` | part | components/enterprise/opening/ViewOpening.vue, on 9 pages |  |
| rs··j | `part:enterprise/opening/WaitingOpening` | part | components/enterprise/opening/WaitingOpening.vue, on 13 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/opening/WorthInTime` | part | components/enterprise/opening/WorthInTime.vue, on 9 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/ties/AskedTie` | part | components/enterprise/ties/AskedTie.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/ties/RequestCard` | part | components/enterprise/ties/RequestCard.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:enterprise/ties/SideLine` | part | components/enterprise/ties/SideLine.vue, on 3 pages |  |
| rs··j | `part:enterprise/ties/TieList` | part | components/enterprise/ties/TieList.vue, on 2 pages |  |
| rs··j | `part:marks/Facing` | part | components/marks/Facing.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `part:marks/Fan` | part | components/marks/Fan.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:marks/Threads` | part | components/marks/Threads.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:marks/Twins` | part | components/marks/Twins.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:marks/WayAround` | part | components/marks/WayAround.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhyWritten` | part | screens/enterprise/builder/builder_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CodeText` | part | screens/enterprise/builder/builder_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Cable` | part | screens/enterprise/builder/builder_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:enterprise/builder/WhatDiffers` | part | screens/enterprise/builder/what_differs.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SourcesFound` | part | screens/enterprise/connect/account_acts.dart, on 2 pages |  |
| rs··j | `phonepart:SourceEntry` | part | screens/enterprise/connect/account_acts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:enterprise/connect/SecretField` | part | screens/enterprise/connect/connect_parts.dart, on 15 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DaysLine` | part | screens/enterprise/connect/connect_parts.dart, on 3 pages |  |
| rs··j | `phonepart:Ways` | part | screens/enterprise/connect/connect_parts.dart, on 8 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StreamsOf` | part | screens/enterprise/connect/reading_parts.dart, on 3 pages |  |
| rs··j | `phonepart:RunsOf` | part | screens/enterprise/connect/reading_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RefusedOf` | part | screens/enterprise/connect/reading_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SocketMark` | part | screens/enterprise/connect/sockets.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WayThere` | part | screens/enterprise/connect/way_there.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhatItAsks` | part | screens/enterprise/connect/what_it_asks.dart, on 2 pages |  |
| rs··· | `phonepart:enterprise/connect/WhatPasses` | part | screens/enterprise/connect/what_passes.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RowsByDay` | part | screens/enterprise/hub/event_days.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SpanLead` | part | screens/enterprise/keep/keep_parts.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhatItSays` | part | screens/enterprise/keep/procedure_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RoadOfSteps` | part | screens/enterprise/keep/road_of_steps.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:enterprise/links/Reasons` | part | screens/enterprise/links/match_parts.dart, on 16 pages |  |
| rs··j | `phonepart:QuestionInHand` | part | screens/enterprise/links/match_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:enterprise/links/PartTile` | part | screens/enterprise/links/match_screen.dart, on 5 pages |  |
| rs··j | `phonepart:SidesMark` | part | screens/enterprise/links/two_sides.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:enterprise/links/Compared` | part | screens/enterprise/links/two_sides.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SpanLane` | part | screens/enterprise/marketing/trial_drawings.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SpanAxis` | part | screens/enterprise/marketing/trial_drawings.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:DaysOfTrial` | part | screens/enterprise/marketing/trial_drawings.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:NextOfTrial` | part | screens/enterprise/marketing/trial_drawings.dart, on 2 pages, not reached: no press led to it |  |
| rs··· | `phonepart:DaysAsked` | part | screens/enterprise/ops/process_parts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ThoughtTold` | part | screens/enterprise/ops/process_parts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:enterprise/ops/ForAndAgainst` | part | screens/enterprise/ops/process_parts.dart, on 4 pages, not reached: no press led to it |  |
| rs··j | `phonepart:enterprise/ops/WhatPasses` | part | screens/enterprise/ops/way_agreed.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:enterprise/RecordSection` | part | screens/enterprise/record_of.dart, on 100 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Stretches` | part | screens/enterprise/stretches.dart, on 21 pages, not reached: no press led to it |  |
| rs··j | `phonepart:HouseFront` | part | screens/enterprise/tech/skyline.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FloorKey` | part | screens/enterprise/tech/skyline.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Threads` | part | screens/enterprise/threads.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AskedTie` | part | screens/enterprise/ties/case_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:FirstRows` | part | screens/enterprise/ties/case_parts.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SideTile` | part | screens/enterprise/ties/money_parts.dart, on 9 pages |  |
| rs··j | `phonepart:CaseTile` | part | screens/enterprise/ties/money_parts.dart, on 2 pages |  |
| rs··j | `phonepart:TieTile` | part | screens/enterprise/ties/money_parts.dart, on 2 pages |  |
| rs··j | `phonepart:enterprise/ties/WaitingCard` | part | screens/enterprise/ties/money_parts.dart, on 9 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CoursePart` | part | screens/enterprise/views/course.dart, on 87 pages |  |
| rs··j | `phonepart:CourseLately` | part | screens/enterprise/views/course.dart, on 6 pages |  |
| rs··j | `phonepart:ViewFigure` | part | screens/enterprise/views/figures.dart, on 92 pages |  |
| rs··j | `phonepart:ToneMark` | part | screens/enterprise/views/figures.dart, on 87 pages |  |
| rs··j | `phonepart:LengthBar` | part | screens/enterprise/views/figures.dart, on 88 pages |  |
| rs··j | `phonepart:enterprise/views/StateMark` | part | screens/enterprise/views/opening.dart, on 82 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SourcesTold` | part | screens/enterprise/views/sources.dart, on 6 pages, not reached: no press led to it |  |
| rs··j | `phonepart:TableRowTile` | part | screens/enterprise/views/table.dart |  |
| rs··j | `phonepart:ViewBlockCard` | part | screens/enterprise/views/view_block.dart, on 6 pages |  |
| rs··j | `phonepart:CaseLane` | part | screens/enterprise/whatif/cases_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:CasesLead` | part | screens/enterprise/whatif/cases_drawn.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:LinesOfCases` | part | screens/enterprise/whatif/cases_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:WhatMoves` | part | screens/enterprise/whatif/cases_drawn.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ToldBlocks` | part | screens/enterprise/whatif/what_if_parts.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AgainstIt` | part | screens/enterprise/whatif/what_if_parts.dart, on 2 pages, not reached: no press led to it |  |

## Settings and administration (9 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs·kj | `part:access/InSheet` | part | components/access/InSheet.vue, on 4 pages, not reached: no press led to it |  |
| rs·kj | `part:access/Outlets` | part | components/access/Outlets.vue, on 2 pages |  |
| rs··j | `part:legal/AskOnce` | part | components/legal/AskOnce.vue, on 8 pages, not reached: no press led to it |  |
| rs··j | `part:odoo/AccountHealth` | part | components/odoo/AccountHealth.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:recovery/AskedOfYou` | part | components/recovery/AskedOfYou.vue, on 2 pages |  |
| rs·kj | `part:recovery/RecoveryLink` | part | components/recovery/RecoveryLink.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:recovery/WayBack` | part | components/recovery/WayBack.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:RecoveryHours` | part | screens/recovery_pieces.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Lamps` | part | screens/settings_pieces.dart, on 3 pages, not reached: no press led to it |  |

## Between the centers (1006 lines, 0 surfaces within them)

| | Surface | Kind | Where | States |
|---|---|---|---|---|
| rs··j | `part:App` | part | App.vue |  |
| rs··j | `part:AlertBanner` | part | components/AlertBanner.vue, on 385 pages |  |
| ····· | `part:AnalysisChart` | drawing | components/AnalysisChart.vue, on 7 pages |  |
| rs·kj | `part:AnswerOffer` | part | components/AnswerOffer.vue, on 8 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:AskButton` | part | components/AskButton.vue, on 12 pages |  |
| rs··j | `part:ChangeBadge` | part | components/ChangeBadge.vue, on 197 pages |  |
| rs··j | `part:ClosedPart` | part | components/ClosedPart.vue, on 9 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:CompanyChip` | part | components/CompanyChip.vue, on 423 pages |  |
| rs··j | `part:CompanyMark` | part | components/CompanyMark.vue, on 423 pages |  |
| rs··j | `part:CopyButton` | part | components/CopyButton.vue, on 7 pages, not reached: no press led to it |  |
| rs··j | `part:DataTable` | table | components/DataTable.vue, on 176 pages |  |
| rs··j | `part:DateFilterSheet` | part | components/DateFilterSheet.vue, on 423 pages |  |
| rs··j | `part:DateRangePill` | part | components/DateRangePill.vue, on 418 pages |  |
| rs··j | `part:DayLine` | part | components/DayLine.vue, on 21 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:DictationNote` | part | components/DictationNote.vue, on 9 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:EstimateMark` | part | components/EstimateMark.vue, on 346 pages |  |
| rs··j | `part:ExplainNotes` | part | components/ExplainNotes.vue, on 160 pages |  |
| rs··j | `part:FigureStrip` | part | components/FigureStrip.vue, on 8 pages |  |
| rs··j | `part:FigureValue` | part | components/FigureValue.vue, on 90 pages |  |
| rs··j | `part:FileNeeds` | part | components/FileNeeds.vue, on 14 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:FirstFew` | part | components/FirstFew.vue, on 89 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:ForecastChart` | drawing | components/ForecastChart.vue, on 6 pages, not reached: its page has more to press than one visit presses |  |
| rs·k· | `part:FreshnessBanners` | part | components/FreshnessBanners.vue, on 4 pages |  |
| rs·k· | `part:FreshnessLine` | part | components/FreshnessLine.vue, on 4 pages |  |
| rs··j | `part:LeaveSheet` | part | components/LeaveSheet.vue, not reached: it is no part of a page |  |
| rs·k· | `part:MetricHint` | part | components/MetricHint.vue, on 6 pages |  |
| rs·k· | `part:MetricNotes` | part | components/MetricNotes.vue, on 6 pages |  |
| rs··j | `part:MoneyText` | part | components/MoneyText.vue, on 116 pages |  |
| rs··j | `part:MoreRows` | part | components/MoreRows.vue, on 241 pages |  |
| rs··j | `part:OpenableName` | part | components/OpenableName.vue, on 292 pages |  |
| rs··j | `part:PageBody` | part | components/PageBody.vue, on 424 pages |  |
| rs·kj | `part:PageCertainty` | part | components/PageCertainty.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:PageHeader` | part | components/PageHeader.vue, on 415 pages |  |
| rs··j | `part:PageSection` | part | components/PageSection.vue, on 118 pages |  |
| rs·kj | `part:ProgressBar` | drawing | components/ProgressBar.vue, on 24 pages |  |
| rs··j | `part:ResourceState` | part | components/ResourceState.vue, on 375 pages |  |
| ····· | `part:RowNotes` | part | components/RowNotes.vue, on 7 pages |  |
| rs··j | `part:ScopePill` | part | components/ScopePill.vue, on 423 pages |  |
| rs··j | `part:SegmentedTabs` | part | components/SegmentedTabs.vue, on 424 pages |  |
| rs··j | `part:SideNav` | part | components/SideNav.vue |  |
| rs··j | `part:StateBlock` | part | components/StateBlock.vue, on 425 pages |  |
| ····j | `part:StatementTable` | table | components/StatementTable.vue, on 2 pages |  |
| rs··j | `part:StatusChip` | part | components/StatusChip.vue, on 338 pages |  |
| rs··j | `part:StepGraph` | drawing | components/StepGraph.vue, on 12 pages |  |
| rs··j | `part:TablePager` | table | components/TablePager.vue, on 145 pages |  |
| rs·kj | `part:Threads` | part | components/Threads.vue, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:ToastHost` | part | components/ToastHost.vue |  |
| rs··j | `part:TopBar` | part | components/TopBar.vue |  |
| rs··j | `part:TrendChart` | drawing | components/TrendChart.vue, on 8 pages |  |
| rs··j | `part:UiButton` | part | components/UiButton.vue, on 428 pages |  |
| rs··j | `part:UiField` | part | components/UiField.vue, on 426 pages |  |
| rs··j | `part:UiIcon` | part | components/UiIcon.vue, on 428 pages |  |
| rs··j | `part:UiInput` | part | components/UiInput.vue, on 426 pages |  |
| rs··j | `part:UiModal` | part | components/UiModal.vue, on 424 pages |  |
| rs··j | `part:UiSelect` | part | components/UiSelect.vue, on 424 pages |  |
| rs··j | `part:UiSwitch` | part | components/UiSwitch.vue, on 22 pages |  |
| rs··j | `part:UiTextArea` | part | components/UiTextArea.vue, on 286 pages |  |
| rs··j | `part:WaitedFile` | part | components/WaitedFile.vue, on 12 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:WaterfallChart` | drawing | components/WaterfallChart.vue, on 13 pages |  |
| rs·kj | `part:assistant/QuestionStreams` | part | components/assistant/QuestionStreams.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:assistant/SourcesRead` | part | components/assistant/SourcesRead.vue, on 8 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:center/CenterFrame` | part | components/center/CenterFrame.vue |  |
| rs··j | `part:center/CenterNav` | part | components/center/CenterNav.vue |  |
| rs··j | `part:center/CenterNavSheet` | part | components/center/CenterNavSheet.vue |  |
| rs·kj | `part:center/CenterSwitch` | part | components/center/CenterSwitch.vue, on 3 pages |  |
| rs··j | `part:center/ClosedCenter` | part | components/center/ClosedCenter.vue |  |
| rs··j | `part:charts/Bars` | part | components/charts/Bars.vue, on 19 pages |  |
| rs··j | `part:charts/Bullet` | part | components/charts/Bullet.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:charts/ChartFrame` | part | components/charts/ChartFrame.vue, on 61 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:charts/Columns` | part | components/charts/Columns.vue, on 11 pages |  |
| rs··j | `part:charts/Course` | part | components/charts/Course.vue, on 33 pages |  |
| rs·kj | `part:charts/Dots` | part | components/charts/Dots.vue, on 3 pages |  |
| rs··j | `part:charts/FrameActs` | part | components/charts/FrameActs.vue, on 61 pages |  |
| rs·kj | `part:charts/Gauge` | part | components/charts/Gauge.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| ···k· | `part:charts/HeatScale` | part | components/charts/HeatScale.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:charts/HueDefs` | part | components/charts/HueDefs.vue |  |
| rs··j | `part:charts/Network` | part | components/charts/Network.vue, on 12 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:charts/Plot` | part | components/charts/Plot.vue, on 38 pages |  |
| rs··j | `part:charts/Points` | part | components/charts/Points.vue, on 14 pages |  |
| rs··j | `part:charts/Range` | part | components/charts/Range.vue, on 5 pages |  |
| rs··j | `part:charts/RangeStrip` | part | components/charts/RangeStrip.vue, on 37 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:charts/SmallMultiples` | part | components/charts/SmallMultiples.vue, on 7 pages |  |
| rs··j | `part:charts/Spark` | part | components/charts/Spark.vue, on 7 pages |  |
| rs··j | `part:charts/Stacks` | part | components/charts/Stacks.vue, on 7 pages |  |
| rs··j | `part:charts/Treemap` | part | components/charts/Treemap.vue, on 7 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:current/Falls` | part | components/current/Falls.vue, on 12 pages |  |
| rs··j | `part:current/Rose` | part | components/current/Rose.vue, on 16 pages |  |
| rs··j | `part:current/Streams` | part | components/current/Streams.vue, on 7 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:current/Weave` | part | components/current/Weave.vue, on 11 pages |  |
| rs··j | `part:enterprise/AsTable` | table | components/enterprise/AsTable.vue, on 13 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/AxisUnit` | part | components/enterprise/AxisUnit.vue, on 12 pages |  |
| rs··j | `part:enterprise/CourseChart` | drawing | components/enterprise/CourseChart.vue, on 12 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/EnterpriseNav` | part | components/enterprise/EnterpriseNav.vue, not reached: it is no part of a page |  |
| rs··j | `part:enterprise/SourcesCovered` | part | components/enterprise/SourcesCovered.vue, on 12 pages |  |
| rs··j | `part:enterprise/ToneMark` | part | components/enterprise/ToneMark.vue, on 13 pages |  |
| rs··j | `part:enterprise/ViewBlock` | part | components/enterprise/ViewBlock.vue, on 12 pages |  |
| rs··j | `part:enterprise/ViewFigure` | part | components/enterprise/ViewFigure.vue, on 37 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/WhyMissing` | part | components/enterprise/WhyMissing.vue, on 12 pages |  |
| rs··j | `part:enterprise/blocks/BarsBlock` | part | components/enterprise/blocks/BarsBlock.vue, on 12 pages |  |
| rs··j | `part:enterprise/blocks/BesideBlock` | part | components/enterprise/blocks/BesideBlock.vue, on 12 pages |  |
| rs··j | `part:enterprise/blocks/CohortsBlock` | part | components/enterprise/blocks/CohortsBlock.vue, on 12 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/blocks/CourseBlock` | part | components/enterprise/blocks/CourseBlock.vue, on 12 pages |  |
| rs··j | `part:enterprise/blocks/FiguresBlock` | part | components/enterprise/blocks/FiguresBlock.vue, on 12 pages |  |
| rs··j | `part:enterprise/blocks/FoundBlock` | part | components/enterprise/blocks/FoundBlock.vue, on 12 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/blocks/FunnelBlock` | part | components/enterprise/blocks/FunnelBlock.vue, on 12 pages |  |
| rs··j | `part:enterprise/blocks/LeadsBlock` | part | components/enterprise/blocks/LeadsBlock.vue, on 12 pages |  |
| rs··j | `part:enterprise/blocks/NoughtsBlock` | part | components/enterprise/blocks/NoughtsBlock.vue, on 12 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/blocks/PathsBlock` | part | components/enterprise/blocks/PathsBlock.vue, on 12 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/blocks/PointsBlock` | part | components/enterprise/blocks/PointsBlock.vue, on 12 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/blocks/RowFacts` | part | components/enterprise/blocks/RowFacts.vue, on 12 pages |  |
| rs··j | `part:enterprise/blocks/SaidBlock` | part | components/enterprise/blocks/SaidBlock.vue, on 12 pages |  |
| rs··j | `part:enterprise/blocks/SharesBlock` | part | components/enterprise/blocks/SharesBlock.vue, on 12 pages |  |
| rs··j | `part:enterprise/blocks/StepsBlock` | part | components/enterprise/blocks/StepsBlock.vue, on 12 pages |  |
| rs··j | `part:enterprise/blocks/TableBlock` | table | components/enterprise/blocks/TableBlock.vue, on 12 pages |  |
| rs··j | `part:enterprise/blocks/TimelineBlock` | part | components/enterprise/blocks/TimelineBlock.vue, on 12 pages |  |
| rs··j | `part:enterprise/blocks/TrustBlock` | part | components/enterprise/blocks/TrustBlock.vue, on 12 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:enterprise/opening/BigFigure` | part | components/enterprise/opening/BigFigure.vue, on 19 pages |  |
| rs··j | `part:frame/BarField` | part | components/frame/BarField.vue, on 157 pages |  |
| rs··j | `part:frame/CenterLight` | part | components/frame/CenterLight.vue |  |
| rs·k· | `part:frame/DataState` | part | components/frame/DataState.vue, on 4 pages |  |
| rs··j | `part:frame/InBar` | part | components/frame/InBar.vue, on 423 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:frame/KeptMark` | part | components/frame/KeptMark.vue |  |
| rs··j | `part:frame/PageAbout` | part | components/frame/PageAbout.vue, on 415 pages |  |
| rs··j | `part:frame/PageMap` | part | components/frame/PageMap.vue |  |
| rs··j | `part:frame/PagesRow` | part | components/frame/PagesRow.vue, on 101 pages |  |
| rs··j | `part:layout/DotCount` | part | components/layout/DotCount.vue, on 89 pages |  |
| rs··j | `part:layout/FoldedLines` | part | components/layout/FoldedLines.vue, on 5 pages, not reached: no press led to it |  |
| rs··j | `part:layout/Gripping` | part | components/layout/Gripping.vue, on 353 pages |  |
| rs·k· | `part:layout/Later` | part | components/layout/Later.vue, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:layout/LeadArea` | part | components/layout/LeadArea.vue, on 77 pages |  |
| rs··j | `part:layout/ListAndReading` | part | components/layout/ListAndReading.vue, on 43 pages |  |
| rs··j | `part:layout/NeedsYou` | part | components/layout/NeedsYou.vue, on 40 pages |  |
| rs··j | `part:layout/PageComing` | part | components/layout/PageComing.vue, on 199 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:layout/Piece` | part | components/layout/Piece.vue, on 414 pages |  |
| rs··j | `part:layout/RecordActs` | part | components/layout/RecordActs.vue, on 157 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:layout/RecordHead` | part | components/layout/RecordHead.vue, on 157 pages |  |
| rs··j | `part:layout/Register` | part | components/layout/Register.vue, on 54 pages |  |
| rs··j | `part:layout/RegisterNarrow` | part | components/layout/RegisterNarrow.vue, on 54 pages |  |
| rs··· | `part:layout/Related` | part | components/layout/Related.vue, on 6 pages |  |
| rs··j | `part:layout/RoundWay` | part | components/layout/RoundWay.vue, on 394 pages |  |
| rs··j | `part:layout/RowLine` | part | components/layout/RowLine.vue, on 31 pages |  |
| rs··j | `part:layout/SheetPart` | part | components/layout/SheetPart.vue, on 114 pages |  |
| rs··j | `part:layout/Story` | part | components/layout/Story.vue, on 10 pages |  |
| rs··j | `part:layout/StoryPart` | part | components/layout/StoryPart.vue, on 10 pages |  |
| rs··j | `part:layout/Tile` | part | components/layout/Tile.vue, on 364 pages |  |
| rs··j | `part:layout/TileGrid` | table | components/layout/TileGrid.vue, on 236 pages |  |
| rs··j | `part:legal/ApprovalDialog` | part | components/legal/ApprovalDialog.vue, on 47 pages |  |
| rs··j | `part:legal/BoxedRegion` | part | components/legal/BoxedRegion.vue |  |
| rs··j | `part:legal/DaysAway` | part | components/legal/DaysAway.vue, on 39 pages |  |
| rs·kj | `part:legal/DueDay` | part | components/legal/DueDay.vue, on 10 pages |  |
| rs··j | `part:legal/FactGrid` | table | components/legal/FactGrid.vue, on 12 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/FactList` | part | components/legal/FactList.vue, on 124 pages |  |
| rs··j | `part:legal/FileChoice` | part | components/legal/FileChoice.vue, on 5 pages |  |
| rs··j | `part:legal/FileField` | part | components/legal/FileField.vue, on 266 pages |  |
| rs··j | `part:legal/FilterBar` | part | components/legal/FilterBar.vue, on 119 pages |  |
| rs··j | `part:legal/FoldedPart` | part | components/legal/FoldedPart.vue, on 144 pages |  |
| rs··j | `part:legal/FormFields` | part | components/legal/FormFields.vue, on 266 pages |  |
| rs··j | `part:legal/HiddenByOpening` | part | components/legal/HiddenByOpening.vue, on 29 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:legal/LegalBasis` | part | components/legal/LegalBasis.vue, on 8 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/LegalDialog` | part | components/legal/LegalDialog.vue, on 219 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/LegalNav` | part | components/legal/LegalNav.vue, not reached: it is no part of a page |  |
| rs··j | `part:legal/LegalPage` | part | components/legal/LegalPage.vue, on 137 pages |  |
| rs··j | `part:legal/LegalTrail` | part | components/legal/LegalTrail.vue, on 362 pages |  |
| rs·kj | `part:legal/LinkOnce` | part | components/legal/LinkOnce.vue, on 5 pages, not reached: no press led to it |  |
| rs··j | `part:legal/ListNotes` | part | components/legal/ListNotes.vue, on 177 pages |  |
| rs··j | `part:legal/ModuleTabs` | part | components/legal/ModuleTabs.vue, on 92 pages |  |
| rs··j | `part:legal/NothingYet` | part | components/legal/NothingYet.vue, on 252 pages |  |
| rs··j | `part:legal/OpenableLink` | part | components/legal/OpenableLink.vue, on 251 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/OpeningRows` | part | components/legal/OpeningRows.vue, on 9 pages |  |
| rs··j | `part:legal/RecordState` | part | components/legal/RecordState.vue, on 81 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:legal/RecordTrail` | part | components/legal/RecordTrail.vue, on 4 pages |  |
| rs··j | `part:legal/RefusalNote` | part | components/legal/RefusalNote.vue, on 318 pages |  |
| rs··j | `part:legal/RequestSummary` | part | components/legal/RequestSummary.vue, on 49 pages |  |
| rs··j | `part:legal/RowList` | part | components/legal/RowList.vue, on 117 pages |  |
| rs··j | `part:legal/RowsField` | part | components/legal/RowsField.vue, on 266 pages |  |
| rs··j | `part:legal/TickList` | part | components/legal/TickList.vue, on 16 pages |  |
| rs··j | `part:legal/TwoLanguages` | part | components/legal/TwoLanguages.vue, on 268 pages |  |
| rs··j | `part:legal/WhatItNeeds` | part | components/legal/WhatItNeeds.vue, on 137 pages |  |
| ···k· | `part:legal/audit/RecordLink` | part | components/legal/audit/RecordLink.vue, on 3 pages |  |
| rs·kj | `part:legal/documents/DocumentChoice` | part | components/legal/documents/DocumentChoice.vue, on 5 pages |  |
| rs·kj | `part:legal/duty/MissingPieces` | part | components/legal/duty/MissingPieces.vue, on 4 pages |  |
| rs··j | `part:legal/entity/BookDays` | part | components/legal/entity/BookDays.vue, on 2 pages |  |
| rs··j | `part:legal/entity/ClosedAccounts` | part | components/legal/entity/ClosedAccounts.vue, on 2 pages |  |
| rs··j | `part:legal/letters/LetterRequest` | part | components/legal/letters/LetterRequest.vue, on 47 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:legal/letters/ProofFields` | part | components/legal/letters/ProofFields.vue, on 5 pages |  |
| rs··j | `part:legal/products/ProductQuantity` | part | components/legal/products/ProductQuantity.vue, on 2 pages |  |
| ···k· | `part:legal/work/FinishWork` | part | components/legal/work/FinishWork.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/work/HandOn` | part | components/legal/work/HandOn.vue, on 18 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:legal/work/HandOver` | part | components/legal/work/HandOver.vue, on 19 pages |  |
| rs·kj | `part:legal/work/WorkOn` | part | components/legal/work/WorkOn.vue, on 10 pages |  |
| rs·kj | `part:marks/Abacus` | part | components/marks/Abacus.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:marks/Arches` | part | components/marks/Arches.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:marks/Blocks` | part | components/marks/Blocks.vue, on 10 pages |  |
| rs··j | `part:marks/Bubbles` | part | components/marks/Bubbles.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:marks/DayThreads` | part | components/marks/DayThreads.vue, on 2 pages, not reached: no press led to it |  |
| rs··· | `part:marks/Dial` | part | components/marks/Dial.vue, on 4 pages |  |
| rs·kj | `part:marks/DoorMark` | part | components/marks/DoorMark.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:marks/DotLine` | part | components/marks/DotLine.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:marks/Hundred` | part | components/marks/Hundred.vue, on 22 pages |  |
| rs··j | `part:marks/KindShape` | part | components/marks/KindShape.vue, on 3 pages, not reached: no press led to it |  |
| rs·kj | `part:marks/KnownRing` | part | components/marks/KnownRing.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:marks/Legend` | part | components/marks/Legend.vue, on 3 pages |  |
| rs··j | `part:marks/NearField` | part | components/marks/NearField.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:marks/OpenThreads` | part | components/marks/OpenThreads.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:marks/Pair` | part | components/marks/Pair.vue, on 9 pages |  |
| rs·kj | `part:marks/Passing` | part | components/marks/Passing.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:marks/Posts` | part | components/marks/Posts.vue, on 18 pages |  |
| ···k· | `part:marks/Ring` | part | components/marks/Ring.vue, on 2 pages |  |
| rs··j | `part:marks/Split` | part | components/marks/Split.vue, on 12 pages |  |
| rs··j | `part:marks/StandMark` | part | components/marks/StandMark.vue, on 5 pages, not reached: no press led to it |  |
| rs··j | `part:marks/Stretch` | part | components/marks/Stretch.vue, on 135 pages |  |
| rs··j | `part:marks/TaskArc` | part | components/marks/TaskArc.vue, on 4 pages |  |
| rs··j | `part:marks/Tiny` | part | components/marks/Tiny.vue, on 15 pages |  |
| rs··j | `part:marks/ValueCourse` | part | components/marks/ValueCourse.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:marks/VisitMark` | part | components/marks/VisitMark.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:motion/MovingRows` | part | components/motion/MovingRows.vue, not reached: it is no part of a page |  |
| rs··j | `part:motion/OpensUnder` | part | components/motion/OpensUnder.vue, on 11 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:motion/SlidingMark` | part | components/motion/SlidingMark.vue, not reached: it is no part of a page |  |
| rs·kj | `part:notices/NoticeRow` | part | components/notices/NoticeRow.vue, on 2 pages |  |
| rs·kj | `part:office/HouseFront` | part | components/office/HouseFront.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:office/LeadLines` | part | components/office/LeadLines.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:office/MarkSign` | part | components/office/MarkSign.vue, on 3 pages |  |
| rs·kj | `part:office/PlanDrawing` | part | components/office/PlanDrawing.vue, on 6 pages |  |
| rs·kj | `part:office/PlanMarks` | part | components/office/PlanMarks.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rsw·· | `part:planning/DueRows` | part | components/planning/DueRows.vue, on 2 pages |  |
| rsw·· | `part:planning/WaitingRequest` | part | components/planning/WaitingRequest.vue, on 3 pages |  |
| rs·kj | `part:records/Beads` | part | components/records/Beads.vue, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··· | `part:records/ColumnsMenu` | part | components/records/ColumnsMenu.vue, on 5 pages |  |
| rs··j | `part:records/HeadFigure` | part | components/records/HeadFigure.vue, on 11 pages |  |
| rs··· | `part:records/Lanes` | part | components/records/Lanes.vue, on 7 pages |  |
| rs··· | `part:records/NothingFound` | part | components/records/NothingFound.vue, on 9 pages |  |
| rs··· | `part:records/PartsBand` | part | components/records/PartsBand.vue, on 6 pages |  |
| rs··j | `part:records/Party` | part | components/records/Party.vue, on 5 pages |  |
| rs··j | `part:records/Passage` | part | components/records/Passage.vue, on 2 pages, not reached: no press led to it |  |
| rs··· | `part:records/RecordAway` | part | components/records/RecordAway.vue, on 13 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:records/RecordFacts` | part | components/records/RecordFacts.vue, on 18 pages |  |
| rs··j | `part:records/Share` | part | components/records/Share.vue, on 177 pages |  |
| rs··j | `part:records/Shelves` | part | components/records/Shelves.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| ····j | `part:records/Sides` | part | components/records/Sides.vue, on 2 pages |  |
| rs··j | `part:records/Slabs` | part | components/records/Slabs.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:records/Sums` | part | components/records/Sums.vue, on 6 pages |  |
| rs··j | `part:records/Tally` | part | components/records/Tally.vue, on 2 pages, not reached: no press led to it |  |
| rs··· | `part:records/Way` | part | components/records/Way.vue, on 15 pages |  |
| rs··j | `part:strategy/BesideLanes` | part | components/strategy/BesideLanes.vue, on 3 pages |  |
| rs··j | `part:strategy/CasesRange` | part | components/strategy/CasesRange.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/CenterFigure` | part | components/strategy/CenterFigure.vue, on 2 pages |  |
| rs··j | `part:strategy/CenterRegion` | part | components/strategy/CenterRegion.vue, on 51 pages |  |
| rs··j | `part:strategy/CenterRegister` | part | components/strategy/CenterRegister.vue, on 6 pages |  |
| rs··j | `part:strategy/ChartFigure` | part | components/strategy/ChartFigure.vue, on 8 pages |  |
| rs··j | `part:strategy/CompareTable` | table | components/strategy/CompareTable.vue, on 29 pages |  |
| rs··j | `part:strategy/ConfidenceNote` | part | components/strategy/ConfidenceNote.vue, on 36 pages |  |
| rs·kj | `part:strategy/CoverageNote` | part | components/strategy/CoverageNote.vue, on 8 pages |  |
| rs··j | `part:strategy/DecisionBar` | part | components/strategy/DecisionBar.vue, on 35 pages |  |
| rs··j | `part:strategy/EvidenceDialog` | part | components/strategy/EvidenceDialog.vue, on 14 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/EvidenceList` | part | components/strategy/EvidenceList.vue, on 27 pages |  |
| rs··j | `part:strategy/FactValue` | part | components/strategy/FactValue.vue, on 31 pages |  |
| rs··j | `part:strategy/FormerAnswers` | part | components/strategy/FormerAnswers.vue, on 7 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/FreshNote` | part | components/strategy/FreshNote.vue, on 55 pages |  |
| rs··j | `part:strategy/GapsNote` | part | components/strategy/GapsNote.vue, on 6 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/HangsOnPlans` | part | components/strategy/HangsOnPlans.vue, on 2 pages |  |
| rs··j | `part:strategy/LawCard` | part | components/strategy/LawCard.vue, on 11 pages |  |
| rs··j | `part:strategy/LawLink` | part | components/strategy/LawLink.vue, on 4 pages |  |
| rs··j | `part:strategy/ModelWords` | part | components/strategy/ModelWords.vue, on 8 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/NothingHere` | part | components/strategy/NothingHere.vue, on 21 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/ProjectFigures` | part | components/strategy/ProjectFigures.vue, on 9 pages |  |
| rs··j | `part:strategy/RowsByKind` | part | components/strategy/RowsByKind.vue, on 7 pages |  |
| rs··j | `part:strategy/SaidLines` | part | components/strategy/SaidLines.vue, on 83 pages |  |
| rs··j | `part:strategy/SaidRecord` | part | components/strategy/SaidRecord.vue, on 5 pages |  |
| rs··j | `part:strategy/ScatterPlot` | drawing | components/strategy/ScatterPlot.vue, on 14 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/ScoreBar` | part | components/strategy/ScoreBar.vue, on 8 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/ScoreCard` | drawing | components/strategy/ScoreCard.vue, on 7 pages |  |
| rs··j | `part:strategy/ScoreRose` | part | components/strategy/ScoreRose.vue, on 6 pages |  |
| rs·kj | `part:strategy/SeverityChip` | part | components/strategy/SeverityChip.vue, on 7 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/StageBar` | drawing | components/strategy/StageBar.vue, on 5 pages |  |
| rs··j | `part:strategy/StandingChip` | part | components/strategy/StandingChip.vue, on 51 pages |  |
| rs··j | `part:strategy/StatementList` | part | components/strategy/StatementList.vue, on 2 pages |  |
| rs··j | `part:strategy/StepMatrix` | table | components/strategy/StepMatrix.vue, on 2 pages |  |
| rs··j | `part:strategy/StrategyNav` | part | components/strategy/StrategyNav.vue, not reached: it is no part of a page |  |
| rs··j | `part:strategy/StrategyPage` | part | components/strategy/StrategyPage.vue, on 74 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/TheRest` | part | components/strategy/TheRest.vue, on 3 pages, not reached: no press led to it |  |
| rs·kj | `part:strategy/TowerCard` | part | components/strategy/TowerCard.vue, on 2 pages |  |
| rs··j | `part:strategy/UsualLine` | part | components/strategy/UsualLine.vue, on 49 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/WaysOut` | part | components/strategy/WaysOut.vue, on 3 pages |  |
| rs·kj | `part:strategy/board/AlongDays` | part | components/strategy/board/AlongDays.vue, on 2 pages |  |
| rs··j | `part:strategy/board/BoardAnswer` | part | components/strategy/board/BoardAnswer.vue, on 2 pages |  |
| rs··j | `part:strategy/board/BoardFacts` | part | components/strategy/board/BoardFacts.vue, on 2 pages |  |
| rs·kj | `part:strategy/board/BoardInbox` | part | components/strategy/board/BoardInbox.vue, on 2 pages |  |
| rs··j | `part:strategy/board/BoardMarks` | part | components/strategy/board/BoardMarks.vue, on 2 pages |  |
| rs··j | `part:strategy/board/BoardMatrix` | table | components/strategy/board/BoardMatrix.vue, on 2 pages |  |
| rs··j | `part:strategy/board/BoardOpenPoints` | part | components/strategy/board/BoardOpenPoints.vue, on 2 pages |  |
| rs··j | `part:strategy/board/BoardTurns` | part | components/strategy/board/BoardTurns.vue, on 2 pages |  |
| rs··j | `part:strategy/board/BoardVoices` | part | components/strategy/board/BoardVoices.vue, on 2 pages |  |
| rs··j | `part:strategy/board/BoardWords` | part | components/strategy/board/BoardWords.vue, on 2 pages |  |
| rs··j | `part:strategy/board/CalibrationRows` | part | components/strategy/board/CalibrationRows.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/board/CameOf` | part | components/strategy/board/CameOf.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/board/CarriedOut` | part | components/strategy/board/CarriedOut.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:strategy/board/CountUnder` | part | components/strategy/board/CountUnder.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/board/DecisionContent` | part | components/strategy/board/DecisionContent.vue, on 3 pages |  |
| rs·kj | `part:strategy/board/DecisionHearings` | part | components/strategy/board/DecisionHearings.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:strategy/board/DecisionHistory` | part | components/strategy/board/DecisionHistory.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:strategy/board/DecisionStanding` | part | components/strategy/board/DecisionStanding.vue, on 2 pages |  |
| rs·kj | `part:strategy/board/DecisionWork` | part | components/strategy/board/DecisionWork.vue, on 2 pages |  |
| rs·kj | `part:strategy/board/FirstToAnswer` | part | components/strategy/board/FirstToAnswer.vue, on 2 pages |  |
| rs·kj | `part:strategy/board/HearingInShort` | part | components/strategy/board/HearingInShort.vue, on 2 pages |  |
| rs··j | `part:strategy/board/HeldTrue` | part | components/strategy/board/HeldTrue.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:strategy/board/LessonRows` | part | components/strategy/board/LessonRows.vue, on 3 pages |  |
| rs··j | `part:strategy/board/MoneyOfOptions` | part | components/strategy/board/MoneyOfOptions.vue, on 3 pages |  |
| rs··j | `part:strategy/board/OptionsBeside` | part | components/strategy/board/OptionsBeside.vue, on 3 pages |  |
| rs··j | `part:strategy/board/OptionsDrawn` | part | components/strategy/board/OptionsDrawn.vue, on 3 pages |  |
| rs··j | `part:strategy/board/OptionsScale` | part | components/strategy/board/OptionsScale.vue, on 2 pages |  |
| rs·kj | `part:strategy/board/OutcomeFacts` | part | components/strategy/board/OutcomeFacts.vue, on 2 pages |  |
| rs··j | `part:strategy/board/ResearchReport` | part | components/strategy/board/ResearchReport.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:strategy/board/VersionDifferences` | part | components/strategy/board/VersionDifferences.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/board/WorkRows` | part | components/strategy/board/WorkRows.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/chances/ChanceBasis` | part | components/strategy/chances/ChanceBasis.vue, on 2 pages |  |
| rs··j | `part:strategy/chances/ChanceBoard` | part | components/strategy/chances/ChanceBoard.vue, on 2 pages |  |
| rs··j | `part:strategy/chances/ChanceFirst` | part | components/strategy/chances/ChanceFirst.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/chances/ChanceFound` | part | components/strategy/chances/ChanceFound.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/chances/ChanceLessons` | part | components/strategy/chances/ChanceLessons.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/chances/ChanceList` | part | components/strategy/chances/ChanceList.vue, on 2 pages |  |
| rs··j | `part:strategy/chances/ChanceLook` | part | components/strategy/chances/ChanceLook.vue, on 2 pages |  |
| rs··j | `part:strategy/chances/ChanceNext` | part | components/strategy/chances/ChanceNext.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/chances/ChancePapers` | part | components/strategy/chances/ChancePapers.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/chances/ChancePicture` | part | components/strategy/chances/ChancePicture.vue, on 2 pages |  |
| rs··j | `part:strategy/chances/ChanceSide` | part | components/strategy/chances/ChanceSide.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/chances/ChanceSides` | part | components/strategy/chances/ChanceSides.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/chances/ChanceSign` | part | components/strategy/chances/ChanceSign.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/chances/ChanceTasks` | part | components/strategy/chances/ChanceTasks.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/chances/ChanceWaits` | part | components/strategy/chances/ChanceWaits.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/chances/ChanceWay` | part | components/strategy/chances/ChanceWay.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/chances/ChanceWhy` | part | components/strategy/chances/ChanceWhy.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/chances/ChanceWork` | part | components/strategy/chances/ChanceWork.vue, on 2 pages |  |
| rs··j | `part:strategy/chances/ChanceWorth` | part | components/strategy/chances/ChanceWorth.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/chances/PaperList` | part | components/strategy/chances/PaperList.vue, on 3 pages |  |
| rs··j | `part:strategy/chances/PaperMoney` | part | components/strategy/chances/PaperMoney.vue, on 2 pages |  |
| rs··j | `part:strategy/chances/PaperOutcome` | part | components/strategy/chances/PaperOutcome.vue, on 2 pages |  |
| rs··j | `part:strategy/chances/PaperStanding` | part | components/strategy/chances/PaperStanding.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/chances/PaperTake` | part | components/strategy/chances/PaperTake.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/chances/PaperVersions` | part | components/strategy/chances/PaperVersions.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/chances/PaperWaits` | part | components/strategy/chances/PaperWaits.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/chances/PaperWays` | part | components/strategy/chances/PaperWays.vue, on 2 pages |  |
| rs··j | `part:strategy/chances/PaperWriting` | part | components/strategy/chances/PaperWriting.vue, on 2 pages |  |
| rs··j | `part:strategy/fetch/PublicLists` | part | components/strategy/fetch/PublicLists.vue, on 2 pages |  |
| rs··j | `part:strategy/fetch/ReadSites` | part | components/strategy/fetch/ReadSites.vue, on 2 pages |  |
| rs··j | `part:strategy/fetch/SaidOnPage` | part | components/strategy/fetch/SaidOnPage.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/fetch/SiteRules` | part | components/strategy/fetch/SiteRules.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/fetch/SiteStanding` | part | components/strategy/fetch/SiteStanding.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/fetch/SiteVisits` | part | components/strategy/fetch/SiteVisits.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/fetch/WaysToTheWeb` | part | components/strategy/fetch/WaysToTheWeb.vue, on 2 pages |  |
| rs··j | `part:strategy/fetch/WebRoads` | part | components/strategy/fetch/WebRoads.vue, on 2 pages |  |
| rs··j | `part:strategy/group/AheadBeside` | part | components/strategy/group/AheadBeside.vue, on 2 pages |  |
| rs··j | `part:strategy/group/AskedFor` | part | components/strategy/group/AskedFor.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/CashCourse` | part | components/strategy/group/CashCourse.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/CollaborationRecord` | part | components/strategy/group/CollaborationRecord.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/CommonGround` | part | components/strategy/group/CommonGround.vue, on 2 pages |  |
| rs··j | `part:strategy/group/CompaniesBeside` | part | components/strategy/group/CompaniesBeside.vue, on 2 pages |  |
| rs··j | `part:strategy/group/CompaniesCounted` | part | components/strategy/group/CompaniesCounted.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/CompaniesEarn` | part | components/strategy/group/CompaniesEarn.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/CompaniesHealth` | part | components/strategy/group/CompaniesHealth.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/CompaniesHold` | part | components/strategy/group/CompaniesHold.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/CompaniesWait` | part | components/strategy/group/CompaniesWait.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/ComparisonRecord` | part | components/strategy/group/ComparisonRecord.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/FactCell` | part | components/strategy/group/FactCell.vue, on 2 pages |  |
| rs··j | `part:strategy/group/FigureThen` | part | components/strategy/group/FigureThen.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/GroupHead` | part | components/strategy/group/GroupHead.vue, on 5 pages |  |
| rs··j | `part:strategy/group/GroupNotes` | part | components/strategy/group/GroupNotes.vue, on 5 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/LaidOptions` | part | components/strategy/group/LaidOptions.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/LaidOrder` | part | components/strategy/group/LaidOrder.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/LinesBeside` | part | components/strategy/group/LinesBeside.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/OptionStanding` | part | components/strategy/group/OptionStanding.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/OptionTies` | part | components/strategy/group/OptionTies.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/OptionWaits` | part | components/strategy/group/OptionWaits.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/RecordStanding` | part | components/strategy/group/RecordStanding.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/RecordVersions` | part | components/strategy/group/RecordVersions.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/RegionsBeside` | part | components/strategy/group/RegionsBeside.vue, on 2 pages |  |
| rs··j | `part:strategy/group/ReportTotals` | part | components/strategy/group/ReportTotals.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/ReportsOfTheGroup` | part | components/strategy/group/ReportsOfTheGroup.vue, on 2 pages |  |
| rs··j | `part:strategy/group/ScenarioRecord` | part | components/strategy/group/ScenarioRecord.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/SelectionRecord` | part | components/strategy/group/SelectionRecord.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/WeighedBy` | part | components/strategy/group/WeighedBy.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/WhoTheyAre` | part | components/strategy/group/WhoTheyAre.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/WriteDown` | part | components/strategy/group/WriteDown.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/group/WrittenRows` | part | components/strategy/group/WrittenRows.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/ForecastLead` | part | components/strategy/guard/ForecastLead.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/ForecastTrust` | part | components/strategy/guard/ForecastTrust.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/GuardFirst` | part | components/strategy/guard/GuardFirst.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/GuardianHistory` | part | components/strategy/guard/GuardianHistory.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/GuardianLearned` | part | components/strategy/guard/GuardianLearned.vue, on 2 pages |  |
| rs··j | `part:strategy/guard/GuardianNext` | part | components/strategy/guard/GuardianNext.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/GuardianQuestions` | part | components/strategy/guard/GuardianQuestions.vue, on 2 pages |  |
| rs··j | `part:strategy/guard/IncidentBeside` | part | components/strategy/guard/IncidentBeside.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/IncidentDays` | part | components/strategy/guard/IncidentDays.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/IncidentFindings` | part | components/strategy/guard/IncidentFindings.vue, on 2 pages |  |
| rs··j | `part:strategy/guard/IncidentFirst` | part | components/strategy/guard/IncidentFirst.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/IncidentHistory` | part | components/strategy/guard/IncidentHistory.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/IncidentLead` | part | components/strategy/guard/IncidentLead.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/IncidentParts` | part | components/strategy/guard/IncidentParts.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/IncidentRows` | part | components/strategy/guard/IncidentRows.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/IncidentTold` | part | components/strategy/guard/IncidentTold.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/IncidentWays` | part | components/strategy/guard/IncidentWays.vue, on 2 pages |  |
| rs··j | `part:strategy/guard/IncidentWhy` | part | components/strategy/guard/IncidentWhy.vue, on 2 pages |  |
| rs··j | `part:strategy/guard/OpenCounts` | part | components/strategy/guard/OpenCounts.vue, on 2 pages |  |
| rs··j | `part:strategy/guard/RemedyResult` | part | components/strategy/guard/RemedyResult.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/RemedyTracks` | part | components/strategy/guard/RemedyTracks.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/RemedyWaits` | part | components/strategy/guard/RemedyWaits.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/guard/RemedyWork` | part | components/strategy/guard/RemedyWork.vue, on 2 pages |  |
| rs·kj | `part:strategy/guard/SourceTable` | table | components/strategy/guard/SourceTable.vue, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/guard/WatchLanes` | part | components/strategy/guard/WatchLanes.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:strategy/know/AskTheBooks` | part | components/strategy/know/AskTheBooks.vue, on 2 pages |  |
| rs··j | `part:strategy/know/AssetBoard` | part | components/strategy/know/AssetBoard.vue, on 2 pages |  |
| rs··j | `part:strategy/know/AssetRecord` | part | components/strategy/know/AssetRecord.vue, on 2 pages |  |
| rs··j | `part:strategy/know/BrandField` | part | components/strategy/know/BrandField.vue, on 2 pages |  |
| rs··j | `part:strategy/know/BrandLands` | part | components/strategy/know/BrandLands.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/know/BroughtPapers` | part | components/strategy/know/BroughtPapers.vue, on 3 pages |  |
| rs··j | `part:strategy/know/BroughtTables` | table | components/strategy/know/BroughtTables.vue, on 2 pages |  |
| rs··j | `part:strategy/know/ChangeHistory` | part | components/strategy/know/ChangeHistory.vue, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/know/ConflictPairs` | part | components/strategy/know/ConflictPairs.vue, on 2 pages |  |
| rs··j | `part:strategy/know/DecideBeside` | part | components/strategy/know/DecideBeside.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/know/DecideChosen` | part | components/strategy/know/DecideChosen.vue, on 4 pages |  |
| rs··j | `part:strategy/know/DifferenceList` | part | components/strategy/know/DifferenceList.vue, on 2 pages |  |
| rs··j | `part:strategy/know/FactRecord` | part | components/strategy/know/FactRecord.vue, on 2 pages |  |
| rs··j | `part:strategy/know/FactTable` | table | components/strategy/know/FactTable.vue, on 2 pages |  |
| rs··j | `part:strategy/know/KnownParts` | part | components/strategy/know/KnownParts.vue, on 2 pages |  |
| rs··j | `part:strategy/know/OfferRecord` | part | components/strategy/know/OfferRecord.vue, on 2 pages |  |
| rs··j | `part:strategy/know/OpenedRecord` | part | components/strategy/know/OpenedRecord.vue, on 10 pages |  |
| rs··j | `part:strategy/know/PaperRecord` | part | components/strategy/know/PaperRecord.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/know/ProfileStanding` | part | components/strategy/know/ProfileStanding.vue, on 2 pages |  |
| rs··j | `part:strategy/know/ProfileVersions` | part | components/strategy/know/ProfileVersions.vue, on 2 pages |  |
| rs·kj | `part:strategy/know/ProposalList` | part | components/strategy/know/ProposalList.vue, on 2 pages |  |
| rs··j | `part:strategy/know/RecordHead` | part | components/strategy/know/RecordHead.vue, on 5 pages |  |
| rs··j | `part:strategy/know/RecordSides` | part | components/strategy/know/RecordSides.vue, on 5 pages |  |
| rs··j | `part:strategy/know/RowCounts` | part | components/strategy/know/RowCounts.vue, on 2 pages |  |
| rs··j | `part:strategy/know/SectionStatements` | part | components/strategy/know/SectionStatements.vue, on 2 pages |  |
| rs··j | `part:strategy/know/TickShelves` | part | components/strategy/know/TickShelves.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/know/VersionLine` | part | components/strategy/know/VersionLine.vue, on 3 pages |  |
| rs··j | `part:strategy/look/ChangeRows` | part | components/strategy/look/ChangeRows.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/FitField` | part | components/strategy/look/FitField.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/FoundClaims` | part | components/strategy/look/FoundClaims.vue, on 2 pages |  |
| rs··j | `part:strategy/look/FoundPlaces` | part | components/strategy/look/FoundPlaces.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/HeldOut` | part | components/strategy/look/HeldOut.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/ListBoard` | part | components/strategy/look/ListBoard.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/MovedField` | part | components/strategy/look/MovedField.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/OriginKey` | part | components/strategy/look/OriginKey.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/OriginWords` | part | components/strategy/look/OriginWords.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/ReadPlaces` | part | components/strategy/look/ReadPlaces.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/ResearchAsk` | part | components/strategy/look/ResearchAsk.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/ResearchPlanned` | part | components/strategy/look/ResearchPlanned.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/RunColumns` | part | components/strategy/look/RunColumns.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/RunFlow` | part | components/strategy/look/RunFlow.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/RunsByKind` | part | components/strategy/look/RunsByKind.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/SearchesThatLeft` | part | components/strategy/look/SearchesThatLeft.vue, on 2 pages |  |
| rs··j | `part:strategy/look/SeenLanes` | part | components/strategy/look/SeenLanes.vue, on 4 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/SentWords` | part | components/strategy/look/SentWords.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/StandColumns` | part | components/strategy/look/StandColumns.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/UseScales` | part | components/strategy/look/UseScales.vue, on 5 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/look/ValueBeside` | part | components/strategy/look/ValueBeside.vue, on 2 pages |  |
| rs··j | `part:strategy/look/WatchedRows` | part | components/strategy/look/WatchedRows.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/CouldOffer` | part | components/strategy/markets/CouldOffer.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/EntryAsks` | part | components/strategy/markets/EntryAsks.vue, on 2 pages |  |
| rs··j | `part:strategy/markets/EntryCash` | part | components/strategy/markets/EntryCash.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/EntryNext` | part | components/strategy/markets/EntryNext.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/EntryPaper` | part | components/strategy/markets/EntryPaper.vue, on 2 pages |  |
| rs··j | `part:strategy/markets/EntryStops` | part | components/strategy/markets/EntryStops.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/GapNames` | part | components/strategy/markets/GapNames.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/GapRecord` | part | components/strategy/markets/GapRecord.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/GapShelves` | part | components/strategy/markets/GapShelves.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/LineMonths` | part | components/strategy/markets/LineMonths.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/MarketEntryList` | part | components/strategy/markets/MarketEntryList.vue, on 3 pages |  |
| rs··j | `part:strategy/markets/MarketHolds` | part | components/strategy/markets/MarketHolds.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/MarketLanes` | part | components/strategy/markets/MarketLanes.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/MarketNext` | part | components/strategy/markets/MarketNext.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/MarketNumbers` | part | components/strategy/markets/MarketNumbers.vue, on 2 pages |  |
| rs··j | `part:strategy/markets/MarketOffers` | part | components/strategy/markets/MarketOffers.vue, on 2 pages |  |
| rs··j | `part:strategy/markets/MarketRanking` | part | components/strategy/markets/MarketRanking.vue, on 2 pages |  |
| rs··j | `part:strategy/markets/MarketSeries` | part | components/strategy/markets/MarketSeries.vue, on 2 pages |  |
| rs··j | `part:strategy/markets/MarketWeave` | part | components/strategy/markets/MarketWeave.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/OfferStock` | part | components/strategy/markets/OfferStock.vue, on 2 pages |  |
| rs··j | `part:strategy/markets/OpenPlace` | part | components/strategy/markets/OpenPlace.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/PartnerFit` | part | components/strategy/markets/PartnerFit.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/PartnerNext` | part | components/strategy/markets/PartnerNext.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/PartnerPoints` | part | components/strategy/markets/PartnerPoints.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/PartnerThreads` | part | components/strategy/markets/PartnerThreads.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/markets/RawBeside` | part | components/strategy/markets/RawBeside.vue, on 2 pages |  |
| rs·kj | `part:strategy/office/BriefBody` | part | components/strategy/office/BriefBody.vue, on 3 pages |  |
| rs·kj | `part:strategy/office/BriefHead` | part | components/strategy/office/BriefHead.vue, on 3 pages |  |
| rs·kj | `part:strategy/office/BriefLines` | part | components/strategy/office/BriefLines.vue, on 3 pages |  |
| rs·kj | `part:strategy/office/BriefPoints` | part | components/strategy/office/BriefPoints.vue, on 4 pages |  |
| rs·kj | `part:strategy/office/BriefingSettings` | part | components/strategy/office/BriefingSettings.vue, on 2 pages |  |
| rs·kj | `part:strategy/office/CompanyTower` | part | components/strategy/office/CompanyTower.vue, on 2 pages |  |
| rs·kj | `part:strategy/office/GraveEvents` | part | components/strategy/office/GraveEvents.vue, on 2 pages |  |
| rs·kj | `part:strategy/office/GravityField` | part | components/strategy/office/GravityField.vue, on 3 pages |  |
| rs·kj | `part:strategy/office/GravityMark` | part | components/strategy/office/GravityMark.vue, on 6 pages |  |
| rs·kj | `part:strategy/office/GroupTower` | part | components/strategy/office/GroupTower.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:strategy/office/MeetingAnswers` | part | components/strategy/office/MeetingAnswers.vue, on 2 pages |  |
| rs·kj | `part:strategy/office/MeetingReports` | part | components/strategy/office/MeetingReports.vue, on 2 pages |  |
| rs·kj | `part:strategy/office/MeetingRoom` | part | components/strategy/office/MeetingRoom.vue, on 2 pages |  |
| rs·kj | `part:strategy/office/MeetingTalk` | part | components/strategy/office/MeetingTalk.vue, on 2 pages |  |
| rs·kj | `part:strategy/office/NotKnown` | part | components/strategy/office/NotKnown.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:strategy/office/SentToMe` | part | components/strategy/office/SentToMe.vue, on 2 pages |  |
| rs·kj | `part:strategy/office/StandMark` | part | components/strategy/office/StandMark.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:strategy/office/TodaysBrief` | part | components/strategy/office/TodaysBrief.vue, on 2 pages |  |
| ···k· | `part:strategy/office/UnknownMatters` | part | components/strategy/office/UnknownMatters.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:strategy/office/WaitingList` | part | components/strategy/office/WaitingList.vue, on 4 pages |  |
| rs·kj | `part:strategy/office/WriteBrief` | part | components/strategy/office/WriteBrief.vue, on 4 pages |  |
| rs·kj | `part:strategy/officer/AsksFirst` | part | components/strategy/officer/AsksFirst.vue, on 2 pages |  |
| rs·kj | `part:strategy/officer/DayLights` | part | components/strategy/officer/DayLights.vue, on 2 pages |  |
| rs·kj | `part:strategy/officer/MandateWaiting` | part | components/strategy/officer/MandateWaiting.vue, on 2 pages |  |
| rs·kj | `part:strategy/officer/OfficerDay` | part | components/strategy/officer/OfficerDay.vue, on 2 pages |  |
| rs·kj | `part:strategy/officer/OfficerDays` | part | components/strategy/officer/OfficerDays.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:strategy/officer/OfficerLists` | part | components/strategy/officer/OfficerLists.vue, on 2 pages |  |
| rs·kj | `part:strategy/officer/OfficerMandate` | part | components/strategy/officer/OfficerMandate.vue, on 2 pages |  |
| rs·kj | `part:strategy/officer/OfficerStands` | part | components/strategy/officer/OfficerStands.vue, on 2 pages |  |
| rs·kj | `part:strategy/officer/WorkLines` | part | components/strategy/officer/WorkLines.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/AnalysisFirst` | part | components/strategy/plans/AnalysisFirst.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/plans/AnalysisKinds` | part | components/strategy/plans/AnalysisKinds.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/plans/AnalysisRows` | part | components/strategy/plans/AnalysisRows.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/plans/CapitalOptions` | part | components/strategy/plans/CapitalOptions.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/plans/DifferenceLines` | part | components/strategy/plans/DifferenceLines.vue, on 2 pages |  |
| rs·kj | `part:strategy/plans/FarthestBehind` | part | components/strategy/plans/FarthestBehind.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/GoalLines` | part | components/strategy/plans/GoalLines.vue, on 3 pages |  |
| rs··j | `part:strategy/plans/GoalWay` | part | components/strategy/plans/GoalWay.vue, on 3 pages |  |
| rs··j | `part:strategy/plans/LaidAmounts` | part | components/strategy/plans/LaidAmounts.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/plans/MarketFields` | part | components/strategy/plans/MarketFields.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/plans/PlaceMap` | part | components/strategy/plans/PlaceMap.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/plans/PlanAsks` | part | components/strategy/plans/PlanAsks.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/PlanDoubts` | part | components/strategy/plans/PlanDoubts.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/PlanFacts` | part | components/strategy/plans/PlanFacts.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/PlanFrame` | part | components/strategy/plans/PlanFrame.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/PlanGoals` | part | components/strategy/plans/PlanGoals.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/PlanLinks` | part | components/strategy/plans/PlanLinks.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/PlanReviews` | part | components/strategy/plans/PlanReviews.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/PlanTop` | part | components/strategy/plans/PlanTop.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/PlanVersions` | part | components/strategy/plans/PlanVersions.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/PlanWork` | part | components/strategy/plans/PlanWork.vue, on 2 pages |  |
| rs·kj | `part:strategy/plans/PlansCompared` | part | components/strategy/plans/PlansCompared.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:strategy/plans/PlansInTime` | part | components/strategy/plans/PlansInTime.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/PointBody` | part | components/strategy/plans/PointBody.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/plans/PointField` | part | components/strategy/plans/PointField.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/plans/PointRows` | part | components/strategy/plans/PointRows.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/plans/PointsWait` | part | components/strategy/plans/PointsWait.vue, on 2 pages, not reached: no press led to it |  |
| rs·kj | `part:strategy/plans/ResultsBar` | part | components/strategy/plans/ResultsBar.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/ResultsRun` | part | components/strategy/plans/ResultsRun.vue, on 3 pages |  |
| rs··j | `part:strategy/plans/RoadmapBars` | part | components/strategy/plans/RoadmapBars.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/ScenarioCases` | part | components/strategy/plans/ScenarioCases.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/plans/WorkInFull` | part | components/strategy/plans/WorkInFull.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/plans/WorkLines` | part | components/strategy/plans/WorkLines.vue, on 2 pages |  |
| rs··j | `part:strategy/plans/WorkMonths` | part | components/strategy/plans/WorkMonths.vue, on 2 pages, not reached: no press led to it |  |
| rsw·j | `part:strategy/presence/AdviceDraft` | part | components/strategy/presence/AdviceDraft.vue, on 2 pages |  |
| rsw·j | `part:strategy/presence/AdviceField` | part | components/strategy/presence/AdviceField.vue, on 2 pages |  |
| rsw·j | `part:strategy/presence/AdviceList` | part | components/strategy/presence/AdviceList.vue, on 2 pages |  |
| rs··j | `part:strategy/presence/ChannelBeside` | part | components/strategy/presence/ChannelBeside.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/presence/ChannelLanes` | part | components/strategy/presence/ChannelLanes.vue, on 2 pages |  |
| rs··j | `part:strategy/presence/ChannelPosts` | part | components/strategy/presence/ChannelPosts.vue, on 2 pages |  |
| rs··j | `part:strategy/presence/ChannelRecord` | part | components/strategy/presence/ChannelRecord.vue, on 2 pages |  |
| rs··j | `part:strategy/presence/ChannelStatistics` | part | components/strategy/presence/ChannelStatistics.vue, on 2 pages |  |
| rs··j | `part:strategy/presence/ChannelVoices` | part | components/strategy/presence/ChannelVoices.vue, on 2 pages |  |
| rs··j | `part:strategy/presence/FindingList` | part | components/strategy/presence/FindingList.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/presence/FindingRecord` | part | components/strategy/presence/FindingRecord.vue, on 2 pages |  |
| rs··j | `part:strategy/presence/LookNow` | part | components/strategy/presence/LookNow.vue, on 3 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/presence/MentionList` | part | components/strategy/presence/MentionList.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/presence/MentionMonths` | part | components/strategy/presence/MentionMonths.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/presence/MentionRecord` | part | components/strategy/presence/MentionRecord.vue, on 2 pages |  |
| rsw·j | `part:strategy/presence/ScoreCourse` | part | components/strategy/presence/ScoreCourse.vue, on 2 pages |  |
| rs··j | `part:strategy/presence/SeenChannels` | part | components/strategy/presence/SeenChannels.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/presence/SiteAnswers` | part | components/strategy/presence/SiteAnswers.vue, on 2 pages |  |
| rs··j | `part:strategy/presence/SiteBeside` | part | components/strategy/presence/SiteBeside.vue, on 2 pages |  |
| rs··j | `part:strategy/presence/SiteLights` | part | components/strategy/presence/SiteLights.vue, on 2 pages |  |
| rs··j | `part:strategy/presence/SiteSpeed` | part | components/strategy/presence/SiteSpeed.vue, on 2 pages |  |
| rs··j | `part:strategy/presence/VisitDays` | part | components/strategy/presence/VisitDays.vue, on 2 pages |  |
| rs··j | `part:strategy/presence/WebLink` | part | components/strategy/presence/WebLink.vue, on 4 pages |  |
| rs··j | `part:strategy/presence/WorstFinding` | part | components/strategy/presence/WorstFinding.vue, on 3 pages |  |
| rs··j | `part:strategy/rivals/BesideOurs` | part | components/strategy/rivals/BesideOurs.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/ClosenessTile` | part | components/strategy/rivals/ClosenessTile.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/rivals/CompareCell` | part | components/strategy/rivals/CompareCell.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/EffectFigures` | part | components/strategy/rivals/EffectFigures.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/EffectRecord` | part | components/strategy/rivals/EffectRecord.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/MatchRows` | part | components/strategy/rivals/MatchRows.vue, on 3 pages |  |
| rs··j | `part:strategy/rivals/MoveLine` | part | components/strategy/rivals/MoveLine.vue, on 3 pages |  |
| rs··j | `part:strategy/rivals/OfferBeside` | part | components/strategy/rivals/OfferBeside.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/OursCell` | part | components/strategy/rivals/OursCell.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/PriceLines` | part | components/strategy/rivals/PriceLines.vue, on 3 pages |  |
| rs··j | `part:strategy/rivals/PriceMove` | part | components/strategy/rivals/PriceMove.vue, on 5 pages |  |
| rs··j | `part:strategy/rivals/PriceStep` | part | components/strategy/rivals/PriceStep.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/rivals/PriceTrack` | part | components/strategy/rivals/PriceTrack.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/rivals/ResponseChoices` | part | components/strategy/rivals/ResponseChoices.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/ResponseRecord` | part | components/strategy/rivals/ResponseRecord.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/RivalItem` | part | components/strategy/rivals/RivalItem.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/RivalItems` | part | components/strategy/rivals/RivalItems.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/RivalOverview` | part | components/strategy/rivals/RivalOverview.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/RivalPages` | part | components/strategy/rivals/RivalPages.vue, on 2 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/rivals/RivalPrice` | part | components/strategy/rivals/RivalPrice.vue, on 3 pages |  |
| rs··j | `part:strategy/rivals/RivalSightings` | part | components/strategy/rivals/RivalSightings.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/RivalStanding` | part | components/strategy/rivals/RivalStanding.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/SidesSeen` | part | components/strategy/rivals/SidesSeen.vue, on 2 pages |  |
| rs··j | `part:strategy/rivals/WatchOutlook` | part | components/strategy/rivals/WatchOutlook.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:strategy/spend/BudgetRow` | part | components/strategy/spend/BudgetRow.vue, on 2 pages |  |
| rs··j | `part:strategy/spend/CompaniesBeside` | part | components/strategy/spend/CompaniesBeside.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/spend/EveryCompany` | part | components/strategy/spend/EveryCompany.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/spend/LimitsClose` | part | components/strategy/spend/LimitsClose.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/spend/ModelAdvice` | part | components/strategy/spend/ModelAdvice.vue, on 2 pages |  |
| rs··j | `part:strategy/spend/MonthRoom` | part | components/strategy/spend/MonthRoom.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/spend/ResearchBudgets` | part | components/strategy/spend/ResearchBudgets.vue, on 2 pages |  |
| rs··j | `part:strategy/spend/ResearchSources` | part | components/strategy/spend/ResearchSources.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/spend/ResearchUse` | part | components/strategy/spend/ResearchUse.vue, on 2 pages |  |
| rs··j | `part:strategy/spend/SpendSignal` | part | components/strategy/spend/SpendSignal.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:strategy/spend/WorkTook` | part | components/strategy/spend/WorkTook.vue, on 2 pages, not reached: no press led to it |  |
| rs··j | `part:ui/ChoiceCards` | part | components/ui/ChoiceCards.vue, on 272 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:ui/CodeInput` | part | components/ui/CodeInput.vue, on 267 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:ui/DateRange` | part | components/ui/DateRange.vue, on 423 pages |  |
| rs··j | `part:ui/DirectionMark` | part | components/ui/DirectionMark.vue, on 201 pages |  |
| rs··j | `part:ui/DropMenu` | part | components/ui/DropMenu.vue, on 415 pages |  |
| rs··j | `part:ui/FigureText` | part | components/ui/FigureText.vue, on 346 pages |  |
| rs··j | `part:ui/FileDrop` | part | components/ui/FileDrop.vue, on 267 pages |  |
| rs··j | `part:ui/FirstShape` | part | components/ui/FirstShape.vue, on 425 pages, not reached: its page has more to press than one visit presses |  |
| rs··· | `part:ui/LongValue` | part | components/ui/LongValue.vue, on 19 pages |  |
| rs··j | `part:ui/NoteLine` | part | components/ui/NoteLine.vue, on 423 pages |  |
| rs··j | `part:ui/NoteMark` | part | components/ui/NoteMark.vue, on 186 pages |  |
| rs··j | `part:ui/Progression` | part | components/ui/Progression.vue |  |
| rs··j | `part:ui/RangeInput` | part | components/ui/RangeInput.vue, not reached: it is no part of a page |  |
| rs··j | `part:ui/StateScene` | part | components/ui/StateScene.vue, on 426 pages |  |
| rs··· | `part:ui/Untold` | part | components/ui/Untold.vue, on 15 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:workforce/ClosedOffice` | part | components/workforce/ClosedOffice.vue |  |
| rs··j | `part:workforce/HeldNote` | part | components/workforce/HeldNote.vue, not reached: it is no part of a page |  |
| rs··j | `part:workforce/WorkforceNav` | part | components/workforce/WorkforceNav.vue, not reached: it is no part of a page |  |
| rs··j | `part:workforce/WorkforcePage` | part | components/workforce/WorkforcePage.vue, on 72 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:workforce/WorkforceRegion` | part | components/workforce/WorkforceRegion.vue, on 47 pages |  |
| rs··j | `part:workforce/academy/AcademyTabs` | part | components/workforce/academy/AcademyTabs.vue, on 6 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:workforce/academy/AddedByOffice` | part | components/workforce/academy/AddedByOffice.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/academy/AnswerPoints` | part | components/workforce/academy/AnswerPoints.vue, on 3 pages |  |
| rs··j | `part:workforce/academy/ExerciseForm` | part | components/workforce/academy/ExerciseForm.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:workforce/academy/ExerciseRows` | part | components/workforce/academy/ExerciseRows.vue, on 3 pages |  |
| rs··j | `part:workforce/academy/ForWhom` | part | components/workforce/academy/ForWhom.vue, on 3 pages |  |
| rs·kj | `part:workforce/academy/HoldsNow` | part | components/workforce/academy/HoldsNow.vue, on 3 pages |  |
| rs·kj | `part:workforce/academy/LessonRead` | part | components/workforce/academy/LessonRead.vue, on 4 pages |  |
| rs·kj | `part:workforce/academy/LessonRow` | part | components/workforce/academy/LessonRow.vue, on 3 pages |  |
| rs·kj | `part:workforce/academy/LessonTold` | part | components/workforce/academy/LessonTold.vue, on 5 pages |  |
| rs·kj | `part:workforce/academy/NeverTested` | part | components/workforce/academy/NeverTested.vue, on 3 pages |  |
| rs··j | `part:workforce/academy/OwnCurriculum` | part | components/workforce/academy/OwnCurriculum.vue, on 3 pages |  |
| rs··j | `part:workforce/academy/OwnExercise` | part | components/workforce/academy/OwnExercise.vue, on 3 pages |  |
| rs·kj | `part:workforce/academy/PaperRead` | part | components/workforce/academy/PaperRead.vue, on 4 pages |  |
| rs·kj | `part:workforce/academy/PaperRow` | part | components/workforce/academy/PaperRow.vue, on 3 pages |  |
| rs··j | `part:workforce/academy/PracticeBooks` | part | components/workforce/academy/PracticeBooks.vue, on 4 pages |  |
| rs·kj | `part:workforce/academy/RemarkRead` | part | components/workforce/academy/RemarkRead.vue, on 3 pages |  |
| rs·kj | `part:workforce/academy/RemarkRow` | part | components/workforce/academy/RemarkRow.vue, on 3 pages |  |
| rs··j | `part:workforce/academy/SkillNames` | part | components/workforce/academy/SkillNames.vue, on 6 pages |  |
| rs·kj | `part:workforce/academy/SkillTowers` | part | components/workforce/academy/SkillTowers.vue, on 3 pages |  |
| rs·kj | `part:workforce/academy/StandingRow` | part | components/workforce/academy/StandingRow.vue, on 3 pages |  |
| rs··j | `part:workforce/academy/TestedOn` | part | components/workforce/academy/TestedOn.vue, on 3 pages |  |
| rs·kj | `part:workforce/academy/TestedPart` | part | components/workforce/academy/TestedPart.vue, on 3 pages |  |
| rs··j | `part:workforce/academy/TestsBefore` | part | components/workforce/academy/TestsBefore.vue, on 3 pages |  |
| rs·kj | `part:workforce/academy/TrialAnswer` | part | components/workforce/academy/TrialAnswer.vue, on 3 pages |  |
| rs·kj | `part:workforce/academy/WhatCame` | part | components/workforce/academy/WhatCame.vue, on 5 pages |  |
| rs··j | `part:workforce/academy/WhatStands` | part | components/workforce/academy/WhatStands.vue, on 5 pages |  |
| rs·kj | `part:workforce/arrange/ArrangeStage` | part | components/workforce/arrange/ArrangeStage.vue, on 3 pages |  |
| rs·kj | `part:workforce/arrange/ByHand` | part | components/workforce/arrange/ByHand.vue, on 4 pages |  |
| rs·kj | `part:workforce/arrange/CataloguePart` | part | components/workforce/arrange/CataloguePart.vue, on 3 pages |  |
| rs·kj | `part:workforce/arrange/DraftStands` | part | components/workforce/arrange/DraftStands.vue, on 3 pages |  |
| rs·kj | `part:workforce/arrange/FigureStage` | part | components/workforce/arrange/FigureStage.vue, on 4 pages |  |
| rs·kj | `part:workforce/arrange/FloorsPart` | part | components/workforce/arrange/FloorsPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/arrange/HousePlan` | part | components/workforce/arrange/HousePlan.vue, on 4 pages |  |
| rs·kj | `part:workforce/arrange/IconAct` | part | components/workforce/arrange/IconAct.vue, on 3 pages |  |
| rs·kj | `part:workforce/arrange/KeysHelp` | part | components/workforce/arrange/KeysHelp.vue, on 3 pages |  |
| rs·kj | `part:workforce/arrange/MeasureField` | part | components/workforce/arrange/MeasureField.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/arrange/ModesPart` | part | components/workforce/arrange/ModesPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/arrange/NameFields` | part | components/workforce/arrange/NameFields.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/arrange/ProblemList` | part | components/workforce/arrange/ProblemList.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/arrange/PublishDialog` | part | components/workforce/arrange/PublishDialog.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/arrange/RoomSetsPart` | part | components/workforce/arrange/RoomSetsPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/arrange/SeatsPart` | part | components/workforce/arrange/SeatsPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/arrange/StageBar` | drawing | components/workforce/arrange/StageBar.vue, on 3 pages |  |
| rs·kj | `part:workforce/cost/BudgetCard` | part | components/workforce/cost/BudgetCard.vue, on 3 pages |  |
| rs·kj | `part:workforce/cost/CallsOfMonth` | part | components/workforce/cost/CallsOfMonth.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/cost/CostLine` | part | components/workforce/cost/CostLine.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/cost/CostTabs` | part | components/workforce/cost/CostTabs.vue, on 6 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/cost/DaysOfCalls` | part | components/workforce/cost/DaysOfCalls.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/cost/DivisionPart` | part | components/workforce/cost/DivisionPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/cost/LimitRows` | part | components/workforce/cost/LimitRows.vue, on 8 pages |  |
| rs·kj | `part:workforce/cost/LimitsDrawn` | part | components/workforce/cost/LimitsDrawn.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/cost/OutlookPart` | part | components/workforce/cost/OutlookPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/cost/PartsOfCost` | part | components/workforce/cost/PartsOfCost.vue, on 7 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/cost/RoomLeft` | part | components/workforce/cost/RoomLeft.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/cost/RoomOfEach` | part | components/workforce/cost/RoomOfEach.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/cost/SavingsPart` | part | components/workforce/cost/SavingsPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/cost/StagesDrawn` | part | components/workforce/cost/StagesDrawn.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/cost/UsedLine` | part | components/workforce/cost/UsedLine.vue, on 7 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/cost/WaitingForMoney` | part | components/workforce/cost/WaitingForMoney.vue, on 3 pages |  |
| rs·kj | `part:workforce/gov/DecidesPart` | part | components/workforce/gov/DecidesPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/gov/EvidencePart` | part | components/workforce/gov/EvidencePart.vue, on 3 pages |  |
| rs·kj | `part:workforce/gov/GrantRow` | part | components/workforce/gov/GrantRow.vue, on 3 pages |  |
| rs·kj | `part:workforce/gov/HoldRow` | part | components/workforce/gov/HoldRow.vue, on 3 pages |  |
| rs·kj | `part:workforce/gov/LentNow` | part | components/workforce/gov/LentNow.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/gov/LevelsPart` | part | components/workforce/gov/LevelsPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/gov/NeverDone` | part | components/workforce/gov/NeverDone.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/gov/OfficeDoors` | part | components/workforce/gov/OfficeDoors.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/gov/PolicyRow` | part | components/workforce/gov/PolicyRow.vue, on 3 pages |  |
| rs·kj | `part:workforce/gov/PutToRest` | part | components/workforce/gov/PutToRest.vue, on 3 pages |  |
| rs·kj | `part:workforce/gov/RulesHere` | part | components/workforce/gov/RulesHere.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/gov/SwitchList` | part | components/workforce/gov/SwitchList.vue, on 3 pages |  |
| rs·kj | `part:workforce/gov/TrailDays` | part | components/workforce/gov/TrailDays.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/gov/TrailScore` | part | components/workforce/gov/TrailScore.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/gov/VersionChanges` | part | components/workforce/gov/VersionChanges.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/gov/WaitingByCenter` | part | components/workforce/gov/WaitingByCenter.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/CommonRead` | part | components/workforce/memory/CommonRead.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/CommonShelf` | part | components/workforce/memory/CommonShelf.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/ItemStanding` | part | components/workforce/memory/ItemStanding.vue, on 3 pages |  |
| rs·kj | `part:workforce/memory/KeptElsewhere` | part | components/workforce/memory/KeptElsewhere.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/KnowledgeRow` | part | components/workforce/memory/KnowledgeRow.vue, on 4 pages |  |
| rs·kj | `part:workforce/memory/KnownOfIt` | part | components/workforce/memory/KnownOfIt.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/KnownRow` | part | components/workforce/memory/KnownRow.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/LifeOfIt` | part | components/workforce/memory/LifeOfIt.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/MayItBeRelied` | part | components/workforce/memory/MayItBeRelied.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/ReadsOfDay` | part | components/workforce/memory/ReadsOfDay.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/TermsDrawn` | part | components/workforce/memory/TermsDrawn.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/TermsPart` | part | components/workforce/memory/TermsPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/memory/WaitsToBeKept` | part | components/workforce/memory/WaitsToBeKept.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/WhoHolds` | part | components/workforce/memory/WhoHolds.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/WhoWasTold` | part | components/workforce/memory/WhoWasTold.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/WhoseWord` | part | components/workforce/memory/WhoseWord.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/WishesKept` | part | components/workforce/memory/WishesKept.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/memory/WishesOpen` | part | components/workforce/memory/WishesOpen.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/office/CountsBar` | part | components/workforce/office/CountsBar.vue, on 3 pages |  |
| rs·kj | `part:workforce/office/FirstDesk` | part | components/workforce/office/FirstDesk.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/office/FlatPlan` | part | components/workforce/office/FlatPlan.vue, on 3 pages |  |
| rs·kj | `part:workforce/office/FloorsList` | part | components/workforce/office/FloorsList.vue, on 3 pages |  |
| rs·kj | `part:workforce/office/HousesCard` | part | components/workforce/office/HousesCard.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/office/HousesTable` | table | components/workforce/office/HousesTable.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/office/ManagementList` | part | components/workforce/office/ManagementList.vue, on 3 pages |  |
| rs·kj | `part:workforce/office/MeetingsNow` | part | components/workforce/office/MeetingsNow.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/office/NeedsPiece` | part | components/workforce/office/NeedsPiece.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/office/NeedsRow` | part | components/workforce/office/NeedsRow.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/office/OfficeModel` | part | components/workforce/office/OfficeModel.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/office/OfficeStage` | part | components/workforce/office/OfficeStage.vue, on 3 pages |  |
| rs·kj | `part:workforce/office/PeopleCard` | part | components/workforce/office/PeopleCard.vue, on 3 pages |  |
| rs·kj | `part:workforce/office/PersonRow` | part | components/workforce/office/PersonRow.vue, on 3 pages |  |
| rs·kj | `part:workforce/office/RollCall` | part | components/workforce/office/RollCall.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/office/RoomPlate` | part | components/workforce/office/RoomPlate.vue, on 3 pages |  |
| rs·kj | `part:workforce/office/SideCard` | part | components/workforce/office/SideCard.vue, on 3 pages |  |
| rs·kj | `part:workforce/office/StageTools` | part | components/workforce/office/StageTools.vue, on 3 pages |  |
| rs·kj | `part:workforce/office/StandingLegend` | part | components/workforce/office/StandingLegend.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/ComingLine` | part | components/workforce/ops/ComingLine.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/ComingPart` | part | components/workforce/ops/ComingPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/ops/CountLinks` | part | components/workforce/ops/CountLinks.vue, on 3 pages |  |
| rs·kj | `part:workforce/ops/DayAhead` | part | components/workforce/ops/DayAhead.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/DayRows` | part | components/workforce/ops/DayRows.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/DueDays` | part | components/workforce/ops/DueDays.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/FinishedPart` | part | components/workforce/ops/FinishedPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/FitsPart` | part | components/workforce/ops/FitsPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/ops/HealthOf` | part | components/workforce/ops/HealthOf.vue, on 3 pages |  |
| rs·kj | `part:workforce/ops/HoursOfDay` | part | components/workforce/ops/HoursOfDay.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/LastTime` | part | components/workforce/ops/LastTime.vue, on 3 pages |  |
| rs·kj | `part:workforce/ops/MissedTimes` | part | components/workforce/ops/MissedTimes.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/MoreOf` | part | components/workforce/ops/MoreOf.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/NextOnes` | part | components/workforce/ops/NextOnes.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| ···k· | `part:workforce/ops/OfficeClock` | part | components/workforce/ops/OfficeClock.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/OpenByState` | part | components/workforce/ops/OpenByState.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/RestsOn` | part | components/workforce/ops/RestsOn.vue, on 3 pages |  |
| rs·kj | `part:workforce/ops/RunningWay` | part | components/workforce/ops/RunningWay.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/ScheduleForm` | part | components/workforce/ops/ScheduleForm.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/ScheduleNext` | part | components/workforce/ops/ScheduleNext.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/ScheduleRow` | part | components/workforce/ops/ScheduleRow.vue, on 4 pages |  |
| rs·kj | `part:workforce/ops/ScheduleTold` | part | components/workforce/ops/ScheduleTold.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/SkillsUsed` | part | components/workforce/ops/SkillsUsed.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/ThisTower` | part | components/workforce/ops/ThisTower.vue, on 3 pages |  |
| rs·kj | `part:workforce/ops/ToTurnOn` | part | components/workforce/ops/ToTurnOn.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/TowersBeside` | part | components/workforce/ops/TowersBeside.vue, on 3 pages |  |
| rs·kj | `part:workforce/ops/WeekOfIt` | part | components/workforce/ops/WeekOfIt.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/WhoHolds` | part | components/workforce/ops/WhoHolds.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/WorkWay` | part | components/workforce/ops/WorkWay.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/ops/WrongNow` | part | components/workforce/ops/WrongNow.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/ByDepartment` | part | components/workforce/people/ByDepartment.vue, on 3 pages |  |
| rs·kj | `part:workforce/people/CarriesNow` | part | components/workforce/people/CarriesNow.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/ColleagueBranch` | part | components/workforce/people/ColleagueBranch.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/ColleagueWall` | part | components/workforce/people/ColleagueWall.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/DepartmentsPart` | part | components/workforce/people/DepartmentsPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/EmployeeHead` | part | components/workforce/people/EmployeeHead.vue, on 3 pages |  |
| rs·kj | `part:workforce/people/FellShort` | part | components/workforce/people/FellShort.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/FormerPart` | part | components/workforce/people/FormerPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/people/GapsPart` | part | components/workforce/people/GapsPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:workforce/people/HistoryPart` | part | components/workforce/people/HistoryPart.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/LinesPart` | part | components/workforce/people/LinesPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/MayApprove` | part | components/workforce/people/MayApprove.vue, on 3 pages |  |
| rs·kj | `part:workforce/people/MemoryPart` | part | components/workforce/people/MemoryPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/people/MineActs` | part | components/workforce/people/MineActs.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/MineFirst` | part | components/workforce/people/MineFirst.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/MineGroups` | part | components/workforce/people/MineGroups.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/MineRow` | part | components/workforce/people/MineRow.vue, on 3 pages |  |
| rs·kj | `part:workforce/people/NowPart` | part | components/workforce/people/NowPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/OfficerPart` | part | components/workforce/people/OfficerPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/OrgNode` | part | components/workforce/people/OrgNode.vue, on 3 pages |  |
| rs·kj | `part:workforce/people/PerformancePart` | part | components/workforce/people/PerformancePart.vue, on 3 pages |  |
| rs·kj | `part:workforce/people/RecordOf` | part | components/workforce/people/RecordOf.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/ResultsPart` | part | components/workforce/people/ResultsPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/people/SkillsPart` | part | components/workforce/people/SkillsPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/people/StandingMark` | part | components/workforce/people/StandingMark.vue, on 3 pages |  |
| rs·kj | `part:workforce/people/StandingNow` | part | components/workforce/people/StandingNow.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/TeamPicture` | part | components/workforce/people/TeamPicture.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/people/TermsPart` | part | components/workforce/people/TermsPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/people/WorkPart` | part | components/workforce/people/WorkPart.vue, on 4 pages |  |
| rs·kj | `part:workforce/plan/MissingPart` | part | components/workforce/plan/MissingPart.vue, on 4 pages |  |
| rs·kj | `part:workforce/plan/PlanAnswer` | part | components/workforce/plan/PlanAnswer.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/plan/PlanCourse` | part | components/workforce/plan/PlanCourse.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/plan/PlanPart` | part | components/workforce/plan/PlanPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/plan/ProjectAbout` | part | components/workforce/plan/ProjectAbout.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/plan/ProjectFirst` | part | components/workforce/plan/ProjectFirst.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/plan/ProjectRow` | part | components/workforce/plan/ProjectRow.vue, on 3 pages |  |
| rs·kj | `part:workforce/plan/ProjectStands` | part | components/workforce/plan/ProjectStands.vue, on 3 pages |  |
| rs·kj | `part:workforce/plan/ProjectsOnTheirWay` | part | components/workforce/plan/ProjectsOnTheirWay.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/plan/QuestionPart` | part | components/workforce/plan/QuestionPart.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/plan/StepCard` | part | components/workforce/plan/StepCard.vue, on 4 pages |  |
| rs·kj | `part:workforce/plan/TermsPart` | part | components/workforce/plan/TermsPart.vue, on 4 pages |  |
| rs·kj | `part:workforce/plan/UnderstoodPart` | part | components/workforce/plan/UnderstoodPart.vue, on 4 pages |  |
| rs·kj | `part:workforce/plan/VersionsPart` | part | components/workforce/plan/VersionsPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/plan/WaysAtOnce` | part | components/workforce/plan/WaysAtOnce.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/plan/WaysPart` | part | components/workforce/plan/WaysPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/quality/AdviceDrawn` | part | components/workforce/quality/AdviceDrawn.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/AdviceFollowed` | part | components/workforce/quality/AdviceFollowed.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/BesidePart` | part | components/workforce/quality/BesidePart.vue, on 3 pages |  |
| rs·kj | `part:workforce/quality/ChecksByWeight` | part | components/workforce/quality/ChecksByWeight.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/ChecksPart` | part | components/workforce/quality/ChecksPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/DesksWaiting` | part | components/workforce/quality/DesksWaiting.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/FellShort` | part | components/workforce/quality/FellShort.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/GiveReview` | part | components/workforce/quality/GiveReview.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/HowCounted` | part | components/workforce/quality/HowCounted.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/MeasureTable` | table | components/workforce/quality/MeasureTable.vue, on 3 pages |  |
| rs·kj | `part:workforce/quality/MeasuresDrawn` | part | components/workforce/quality/MeasuresDrawn.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/MeasuresOfAll` | part | components/workforce/quality/MeasuresOfAll.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/ModelEvidence` | part | components/workforce/quality/ModelEvidence.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/ModelLevels` | part | components/workforce/quality/ModelLevels.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/OnTheirTables` | table | components/workforce/quality/OnTheirTables.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/QualityTabs` | part | components/workforce/quality/QualityTabs.vue, on 7 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/ResultInWhole` | part | components/workforce/quality/ResultInWhole.vue, on 3 pages |  |
| rs·kj | `part:workforce/quality/ReviewDays` | part | components/workforce/quality/ReviewDays.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/ReviewList` | part | components/workforce/quality/ReviewList.vue, on 5 pages |  |
| rs·kj | `part:workforce/quality/ReviewRow` | part | components/workforce/quality/ReviewRow.vue, on 5 pages |  |
| rs·kj | `part:workforce/quality/TwoResults` | part | components/workforce/quality/TwoResults.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/VerdictPart` | part | components/workforce/quality/VerdictPart.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/Verdicts` | part | components/workforce/quality/Verdicts.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/VersionLines` | part | components/workforce/quality/VersionLines.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/quality/WayOfResult` | part | components/workforce/quality/WayOfResult.vue, on 4 pages |  |
| rs·kj | `part:workforce/quality/WhoLooks` | part | components/workforce/quality/WhoLooks.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/shared/ApprovalRow` | part | components/workforce/shared/ApprovalRow.vue, on 4 pages |  |
| rs·kj | `part:workforce/shared/CheckRows` | part | components/workforce/shared/CheckRows.vue, on 5 pages |  |
| rs·kj | `part:workforce/shared/ChooseWho` | part | components/workforce/shared/ChooseWho.vue, on 10 pages |  |
| rs·kj | `part:workforce/shared/CostOf` | part | components/workforce/shared/CostOf.vue, on 6 pages |  |
| rs·kj | `part:workforce/shared/DueDay` | part | components/workforce/shared/DueDay.vue, on 11 pages |  |
| rs··j | `part:workforce/shared/EventLine` | part | components/workforce/shared/EventLine.vue, on 6 pages |  |
| rs·kj | `part:workforce/shared/HowGood` | part | components/workforce/shared/HowGood.vue, on 3 pages |  |
| rs··j | `part:workforce/shared/LeadTile` | part | components/workforce/shared/LeadTile.vue |  |
| rs·kj | `part:workforce/shared/LevelNote` | part | components/workforce/shared/LevelNote.vue, on 5 pages |  |
| rs·kj | `part:workforce/shared/LimitLine` | part | components/workforce/shared/LimitLine.vue, on 8 pages |  |
| rs·kj | `part:workforce/shared/LineRows` | part | components/workforce/shared/LineRows.vue, on 23 pages |  |
| rs··j | `part:workforce/shared/LookChoice` | part | components/workforce/shared/LookChoice.vue, on 7 pages |  |
| rs·kj | `part:workforce/shared/MessagesAbout` | part | components/workforce/shared/MessagesAbout.vue, on 5 pages |  |
| rs·kj | `part:workforce/shared/MoveChanges` | part | components/workforce/shared/MoveChanges.vue, on 5 pages |  |
| rs·kj | `part:workforce/shared/MoveDialog` | part | components/workforce/shared/MoveDialog.vue, on 5 pages |  |
| rs·kj | `part:workforce/shared/OneLine` | part | components/workforce/shared/OneLine.vue, on 23 pages |  |
| rs·kj | `part:workforce/shared/OrderRow` | part | components/workforce/shared/OrderRow.vue, on 9 pages |  |
| rs·kj | `part:workforce/shared/RestDialog` | part | components/workforce/shared/RestDialog.vue, on 4 pages |  |
| rs··j | `part:workforce/shared/ResultCard` | part | components/workforce/shared/ResultCard.vue, not reached: it is no part of a page |  |
| rs··j | `part:workforce/shared/ReviewNote` | part | components/workforce/shared/ReviewNote.vue, not reached: it is no part of a page |  |
| rs·kj | `part:workforce/shared/ReviewSaid` | part | components/workforce/shared/ReviewSaid.vue, on 5 pages |  |
| rs·kj | `part:workforce/shared/SinceWhen` | part | components/workforce/shared/SinceWhen.vue, on 18 pages |  |
| rs··j | `part:workforce/shared/StateMark` | part | components/workforce/shared/StateMark.vue, on 59 pages |  |
| rs·kj | `part:workforce/shared/StepsDone` | part | components/workforce/shared/StepsDone.vue, on 11 pages |  |
| rs·kj | `part:workforce/shared/StopDialog` | part | components/workforce/shared/StopDialog.vue, on 4 pages |  |
| rs·kj | `part:workforce/shared/WayTo` | part | components/workforce/shared/WayTo.vue, on 6 pages |  |
| rs··j | `part:workforce/shared/WaysOut` | part | components/workforce/shared/WaysOut.vue, on 19 pages |  |
| rs··j | `part:workforce/shared/WhoFace` | part | components/workforce/shared/WhoFace.vue, on 72 pages |  |
| rs··j | `part:workforce/shared/WhoLine` | part | components/workforce/shared/WhoLine.vue, on 43 pages |  |
| rs··j | `part:workforce/shared/WhoWorksOn` | part | components/workforce/shared/WhoWorksOn.vue, on 14 pages |  |
| rs·kj | `part:workforce/shared/WorkBehind` | part | components/workforce/shared/WorkBehind.vue, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/shared/WorkQuality` | part | components/workforce/shared/WorkQuality.vue, on 4 pages |  |
| rs·kj | `part:workforce/skills/ShelfOfSkills` | part | components/workforce/skills/ShelfOfSkills.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/skills/SkillRead` | part | components/workforce/skills/SkillRead.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/skills/SkillShelves` | part | components/workforce/skills/SkillShelves.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/skills/SkillStands` | part | components/workforce/skills/SkillStands.vue, on 3 pages |  |
| rs·kj | `part:workforce/skills/SkillTerms` | part | components/workforce/skills/SkillTerms.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/skills/SkillUses` | part | components/workforce/skills/SkillUses.vue, on 3 pages |  |
| rs·kj | `part:workforce/skills/SkillVersions` | part | components/workforce/skills/SkillVersions.vue, on 4 pages |  |
| rs·kj | `part:workforce/skills/SkillWay` | part | components/workforce/skills/SkillWay.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:workforce/studio/ActReach` | part | components/workforce/studio/ActReach.vue, on 3 pages |  |
| rs··j | `part:workforce/studio/ApproversPart` | part | components/workforce/studio/ApproversPart.vue, on 3 pages |  |
| rs··j | `part:workforce/studio/BeginWith` | part | components/workforce/studio/BeginWith.vue, on 3 pages |  |
| rs··j | `part:workforce/studio/Colleague` | part | components/workforce/studio/Colleague.vue, on 7 pages |  |
| rs··j | `part:workforce/studio/LevelChoice` | part | components/workforce/studio/LevelChoice.vue, on 5 pages |  |
| rs··j | `part:workforce/studio/NextStage` | part | components/workforce/studio/NextStage.vue, on 3 pages |  |
| rs··j | `part:workforce/studio/OpenDepartment` | part | components/workforce/studio/OpenDepartment.vue, on 5 pages |  |
| rs··j | `part:workforce/studio/ProposalOne` | part | components/workforce/studio/ProposalOne.vue, on 3 pages |  |
| rs··j | `part:workforce/studio/ProposalsPart` | part | components/workforce/studio/ProposalsPart.vue, on 3 pages |  |
| rs··j | `part:workforce/studio/RoleStands` | part | components/workforce/studio/RoleStands.vue, on 6 pages |  |
| rs··j | `part:workforce/studio/SaysPart` | part | components/workforce/studio/SaysPart.vue, on 5 pages |  |
| rs··j | `part:workforce/studio/StageRoad` | part | components/workforce/studio/StageRoad.vue, on 3 pages |  |
| rs··j | `part:workforce/studio/StepsBoard` | part | components/workforce/studio/StepsBoard.vue, on 4 pages |  |
| rs··j | `part:workforce/studio/TemplateRead` | part | components/workforce/studio/TemplateRead.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:workforce/studio/TemplateRow` | part | components/workforce/studio/TemplateRow.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs··j | `part:workforce/studio/TwoVersions` | part | components/workforce/studio/TwoVersions.vue, on 3 pages |  |
| rs·kj | `part:workforce/talk/AskWho` | part | components/workforce/talk/AskWho.vue, on 4 pages |  |
| rs·kj | `part:workforce/talk/AssistantTalk` | part | components/workforce/talk/AssistantTalk.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/talk/CallMeeting` | part | components/workforce/talk/CallMeeting.vue, on 3 pages |  |
| rs·kj | `part:workforce/talk/CameOfIt` | part | components/workforce/talk/CameOfIt.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/talk/CameOut` | part | components/workforce/talk/CameOut.vue, on 7 pages |  |
| rs·kj | `part:workforce/talk/InShort` | part | components/workforce/talk/InShort.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/talk/InviteMore` | part | components/workforce/talk/InviteMore.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/talk/MeetingRow` | part | components/workforce/talk/MeetingRow.vue, on 3 pages |  |
| rs·kj | `part:workforce/talk/MeetingStands` | part | components/workforce/talk/MeetingStands.vue, on 3 pages |  |
| rs·kj | `part:workforce/talk/MeetingTable` | table | components/workforce/talk/MeetingTable.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/talk/MeetingsAhead` | part | components/workforce/talk/MeetingsAhead.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/talk/MessageHead` | part | components/workforce/talk/MessageHead.vue, on 7 pages |  |
| rs·kj | `part:workforce/talk/MessageReading` | part | components/workforce/talk/MessageReading.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/talk/MessageRow` | part | components/workforce/talk/MessageRow.vue, on 7 pages |  |
| rs·kj | `part:workforce/talk/MessageWhole` | part | components/workforce/talk/MessageWhole.vue, on 4 pages |  |
| rs·kj | `part:workforce/talk/PointItem` | part | components/workforce/talk/PointItem.vue, on 3 pages |  |
| rs·kj | `part:workforce/talk/PointList` | part | components/workforce/talk/PointList.vue, on 3 pages |  |
| rs·kj | `part:workforce/talk/RecordPart` | part | components/workforce/talk/RecordPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/talk/RefList` | part | components/workforce/talk/RefList.vue, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/talk/WaitsForMe` | part | components/workforce/talk/WaitsForMe.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/talk/WhatIsHeard` | part | components/workforce/talk/WhatIsHeard.vue, on 5 pages |  |
| rs·kj | `part:workforce/talk/WhoWasThere` | part | components/workforce/talk/WhoWasThere.vue, on 3 pages |  |
| rs·kj | `part:workforce/work/AimPart` | part | components/workforce/work/AimPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/work/AroundPart` | part | components/workforce/work/AroundPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/work/GiveWork` | part | components/workforce/work/GiveWork.vue, on 8 pages |  |
| rs·kj | `part:workforce/work/InHand` | part | components/workforce/work/InHand.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/work/ResultAnswer` | part | components/workforce/work/ResultAnswer.vue, on 5 pages |  |
| rs·kj | `part:workforce/work/ResultBasis` | part | components/workforce/work/ResultBasis.vue, on 5 pages |  |
| rs··j | `part:workforce/work/ResultFigures` | part | components/workforce/work/ResultFigures.vue |  |
| rs·kj | `part:workforce/work/ResultLead` | part | components/workforce/work/ResultLead.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/work/ResultNow` | part | components/workforce/work/ResultNow.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/work/ResultOpens` | part | components/workforce/work/ResultOpens.vue, on 5 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/work/ResultPart` | part | components/workforce/work/ResultPart.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/work/ResultRest` | part | components/workforce/work/ResultRest.vue, on 4 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/work/ResultRow` | part | components/workforce/work/ResultRow.vue, on 5 pages |  |
| rs·kj | `part:workforce/work/ResultValue` | part | components/workforce/work/ResultValue.vue, on 5 pages |  |
| rs·kj | `part:workforce/work/RunCost` | part | components/workforce/work/RunCost.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/work/RunsBefore` | part | components/workforce/work/RunsBefore.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/work/SaidPart` | part | components/workforce/work/SaidPart.vue, on 3 pages |  |
| rs·kj | `part:workforce/work/StandsNow` | part | components/workforce/work/StandsNow.vue, on 3 pages |  |
| rs·kj | `part:workforce/work/StepBeads` | part | components/workforce/work/StepBeads.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/work/WorkBoard` | part | components/workforce/work/WorkBoard.vue, on 3 pages |  |
| rs·kj | `part:workforce/work/WorkIsHeld` | part | components/workforce/work/WorkIsHeld.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/work/WorkLanes` | part | components/workforce/work/WorkLanes.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/work/WorkRow` | part | components/workforce/work/WorkRow.vue, on 3 pages, not reached: its page has more to press than one visit presses |  |
| rs·kj | `part:workforce/work/YoursPart` | part | components/workforce/work/YoursPart.vue, on 3 pages |  |
| rs··j | `part:consolidation/GroupCenter` | part | pages/consolidation/GroupCenter.vue, not reached: it is no part of a page |  |
| rs··j | `part:enterprise/EnterpriseCenter` | part | pages/enterprise/EnterpriseCenter.vue, not reached: it is no part of a page |  |
| rs··j | `part:legal/LegalCenter` | part | pages/legal/LegalCenter.vue, not reached: it is no part of a page |  |
| rs··j | `part:strategy/StrategyCenter` | part | pages/strategy/StrategyCenter.vue, not reached: it is no part of a page |  |
| rs··j | `part:workforce/WorkforceCenter` | part | pages/workforce/WorkforceCenter.vue |  |
| rs··j | `phonepart:MetricFigure` | part | widgets/analysis.dart, on 9 pages |  |
| rs··j | `phonepart:AnalysisRanking` | drawing | widgets/analysis.dart, on 9 pages |  |
| rs··j | `phonepart:AnalysisLead` | part | widgets/analysis.dart, on 5 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AnalysisSeries` | drawing | widgets/analysis.dart, on 9 pages |  |
| rs··j | `phonepart:AnalysisFigures` | part | widgets/analysis.dart, on 9 pages |  |
| rs··j | `phonepart:AnalysisTotals` | part | widgets/analysis.dart, on 9 pages |  |
| rs··j | `phonepart:AnalysisConditionsNote` | part | widgets/analysis.dart, on 9 pages |  |
| rs··j | `phonepart:AnalysisBlock` | part | widgets/analysis.dart, on 5 pages |  |
| rs··j | `phonepart:TradingCalendar` | drawing | widgets/calendar.dart, on 3 pages |  |
| rs··j | `phonepart:ChoiceMenu` | part | widgets/choice_menu.dart |  |
| rs··j | `phonepart:CompanyChip` | part | widgets/company_chip.dart, on 6 pages |  |
| rs··j | `phonepart:CustomerProductsPanel` | part | widgets/customer/customer_products_panel.dart, on 2 pages |  |
| rs··j | `phonepart:RowNotes` | part | widgets/figures.dart, on 35 pages |  |
| rs··j | `phonepart:LeadFigure` | part | widgets/figures.dart, on 3 pages |  |
| rs··j | `phonepart:ExplainNotes` | part | widgets/figures.dart, on 24 pages |  |
| rs··j | `phonepart:widgets/FileNeeds` | part | widgets/file_needs.dart, on 11 pages |  |
| rs··j | `phonepart:ForecastChart` | drawing | widgets/forecast.dart, on 494 pages |  |
| rs··j | `phonepart:ItemPlaces` | part | widgets/inventory/item_places.dart, on 3 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StockItemRow` | part | widgets/inventory/stock_item_row.dart, on 3 pages |  |
| rs··j | `phonepart:MetricDictionaryScope` | part | widgets/metric_hint.dart, on 494 pages |  |
| rs··j | `phonepart:MetricHint` | part | widgets/metric_hint.dart, on 174 pages |  |
| rs··j | `phonepart:MetricHintGroup` | part | widgets/metric_hint.dart, on 494 pages |  |
| rs··j | `phonepart:MetricDefinitionBody` | part | widgets/metric_hint.dart, on 494 pages, not reached: no press led to it |  |
| rs··j | `phonepart:MetricText` | part | widgets/metrics.dart, on 163 pages |  |
| rs··j | `phonepart:MetricTile` | part | widgets/metrics.dart |  |
| rs··j | `phonepart:MetricGrid` | part | widgets/metrics.dart |  |
| rs··j | `phonepart:FreshnessBanners` | part | widgets/metrics.dart, on 5 pages |  |
| rs··j | `phonepart:TrendChart` | drawing | widgets/metrics.dart, on 13 pages |  |
| rs··j | `phonepart:BarList` | drawing | widgets/metrics.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:ChartReveal` | part | widgets/motion.dart, on 87 pages |  |
| rs··j | `phonepart:ChartSweep` | part | widgets/motion.dart, on 87 pages |  |
| rs··j | `phonepart:OldNote` | part | widgets/old_note.dart, on 8 pages |  |
| rs··j | `phonepart:OwnPage` | part | widgets/own_page.dart, on 10 pages |  |
| rs··j | `phonepart:ClosedPage` | part | widgets/own_page.dart, on 22 pages, not reached: no press led to it |  |
| rs··j | `phonepart:ClosedSection` | part | widgets/own_page.dart, on 8 pages |  |
| rs··j | `phonepart:ProseText` | part | widgets/primitives.dart, on 494 pages |  |
| rs··j | `phonepart:ScreenTitle` | part | widgets/primitives.dart, on 494 pages |  |
| rs··j | `phonepart:FactsLine` | part | widgets/primitives.dart, on 15 pages |  |
| rs··j | `phonepart:UprightIcon` | part | widgets/primitives.dart, on 119 pages |  |
| rs··j | `phonepart:MoneyText` | part | widgets/primitives.dart, on 494 pages |  |
| rs··j | `phonepart:ChangeBadge` | part | widgets/primitives.dart, on 494 pages |  |
| rs··j | `phonepart:StatusChip` | part | widgets/primitives.dart, on 25 pages |  |
| rs··j | `phonepart:FigureRow` | part | widgets/primitives.dart, on 494 pages |  |
| rs··j | `phonepart:SectionCard` | part | widgets/primitives.dart, on 494 pages |  |
| rs··j | `phonepart:ProgressBar` | drawing | widgets/primitives.dart, on 44 pages |  |
| rs··j | `phonepart:RankingPanel` | drawing | widgets/ranking.dart, on 3 pages |  |
| rs··j | `phonepart:ReadingScope` | part | widgets/reading.dart, not reached: it is on no screen that is known |  |
| rs··j | `phonepart:StatementView` | part | widgets/report_tables.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SegmentCard` | part | widgets/standing.dart, on 2 pages |  |
| rs··j | `phonepart:PaymentCard` | part | widgets/standing.dart, on 2 pages |  |
| rs··j | `phonepart:SegmentBars` | part | widgets/standing.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:SegmentRulesPanel` | part | widgets/standing.dart, on 2 pages, not reached: no press led to it |  |
| rs··j | `phonepart:AsyncView` | part | widgets/states.dart |  |
| rs··j | `phonepart:SectionedPage` | part | widgets/states.dart, on 317 pages |  |
| rs··j | `phonepart:AsyncSection` | part | widgets/states.dart, on 375 pages |  |
| rs··j | `phonepart:StaleNotice` | part | widgets/states.dart, on 375 pages, not reached: no press led to it |  |
| rs··j | `phonepart:StateBlock` | part | widgets/states.dart, on 375 pages |  |
| rs··j | `phonepart:PanelSkeleton` | part | widgets/states.dart, on 375 pages, not reached: no press led to it |  |
| rs··j | `phonepart:Skeleton` | part | widgets/states.dart, on 375 pages |  |
