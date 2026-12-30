/// The Statistics Centre — مركز الإحصاء.
///
/// Not a second dashboard. The dashboard answers "does anything need me today"; this answers
/// "what has the business been doing", over whatever history has been imported, at whatever
/// grain the period deserves. Its panels are declared on the server, so this screen knows
/// how to draw a panel without knowing which panels exist.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/analysis.dart';
import '../../models/ask_about.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/analysis.dart';
import '../widgets/choice_menu.dart' show showChoiceSheet;
import '../widgets/primitives.dart' show ProseText, ScreenTitle;
import '../widgets/states.dart';
import 'ask_sheet.dart';
import 'explorer_screen.dart';
import 'filter_sheet.dart';

class StatisticsScreen extends StatefulWidget {
  const StatisticsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<StatisticsScreen> createState() => _StatisticsScreenState();
}

class _StatisticsScreenState extends State<StatisticsScreen> {
  final _view = GlobalKey<AsyncViewState<StatisticsCentre>>();
  String? _section;

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  void _reload() => _view.currentState?.refresh();

  /// Every panel re-reads when the filters change, so the whole Centre is one filter set.
  /// The key changes with the filters, which is what makes the panel cards reload.
  String get _stamp {
    final filters = widget.filters;
    return '${filters.preset}|${filters.tax}|${filters.currency}|'
        '${(filters.companyIds.toList()..sort()).join(',')}|'
        '${filters.customStart}|${filters.customEnd}';
  }

  Future<void> _chooseTax(StatisticsCentre centre) async {
    final strings = Strings.of(context);
    final chosen = await showChoiceSheet<String>(
      context,
      title: strings('statistics.taxPresentation'),
      value: widget.filters.tax,
      choices: [
        for (final one in centre.taxPresentations) (one.id, one.name(strings.isArabic), null),
      ],
    );
    if (chosen != null && mounted) widget.filters.setTax(chosen);
  }

  Future<void> _chooseSection(List<StatisticsSection> sections, String current) async {
    final strings = Strings.of(context);
    final chosen = await showChoiceSheet<String>(
      context,
      title: strings('statistics.sections'),
      value: current,
      choices: [
        for (final one in sections)
          (one.id, one.name(strings.isArabic), one.about(strings.isArabic)),
      ],
    );
    if (chosen != null && mounted) setState(() => _section = chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(strings.locale.languageCode);

    return CenterLight(
      HouseCenter.sales,
      child: Scaffold(
        appBar: HeadBar(
          title: ScreenTitle(strings('statistics.title')),
          actions: [
            AskAboutButton(
              auth: widget.auth,
              filters: widget.filters,
              subject: AskSubject(kind: AskSubject.dashboard, label: strings('statistics.title')),
              compact: true,
            ),
            FilterButton(filters: widget.filters),
          ],
        ),
        body: AsyncView<StatisticsCentre>(
          key: _view,
          skeleton: const PageShape(hasDrawing: true),
          load: () => widget.auth.intelligence.centre(widget.filters.analyticsQuery),
          builder: (context, centre, state) {
            final sections = centre.sections.where((one) => one.panels.isNotEmpty).toList();
            if (sections.isEmpty) {
              return PageBody(
                pieces: [
                  Blank(
                    title: strings('statistics.nothingPermitted'),
                    body: strings('statistics.nothingPermittedBody'),
                  ),
                ],
              );
            }

            final current = sections.firstWhere(
              (one) => one.id == _section,
              orElse: () => sections.first,
            );
            Widget panel(int at) => StatisticsPanelCard(
              key: ValueKey('${current.panels[at].id}:$_stamp'),
              auth: widget.auth,
              filters: widget.filters,
              panel: current.panels[at],
              leads: at == 0,
            );

            return PageBody(
              hasSides: true,
              scope: ScopeLine([
                ScopePick(
                  label: strings('statistics.sections'),
                  value: current.name(arabic),
                  onTap: sections.length < 2 ? null : () => _chooseSection(sections, current.id),
                ),
                ScopePick(
                  label: strings('statistics.taxPresentation'),
                  value: strings('taxPresentation.${widget.filters.tax}'),
                  onTap: () => _chooseTax(centre),
                ),
              ]),
              // What nobody asked beforehand is asked in the explorer.
              doings: [
                Doing(
                  strings('explorer.title'),
                  Signs.insight,
                  () =>
                      openPage(context, ExplorerScreen(auth: widget.auth, filters: widget.filters)),
                ),
              ],
              pieces: [
                Sides([
                  for (final at in Iterable<int>.generate(current.panels.length))
                    at.isOdd ? Aside(panel(at)) : panel(at),
                  // How far back there is anything to ask about.
                  Tile(
                    child: centre.hasCoverage
                        ? EntryRow(
                            name: strings('range.all_time'),
                            about: strings('statistics.coverage', {
                              'from': formats.date(centre.coverageEarliest),
                              'to': formats.date(centre.coverageLatest),
                            }),
                            goesOn: true,
                            onTap: () => widget.filters.setCustom(
                              DateTime.parse(centre.coverageEarliest!),
                              DateTime.parse(centre.coverageLatest!),
                            ),
                          )
                        : ProseText(strings('statistics.noCoverage')),
                  ),
                ]),
              ],
            );
          },
        ),
      ),
    );
  }
}

/// One declared panel, loaded on its own.
///
/// Each panel is its own request, so one whose data is not there says so without taking the rest of the section down
/// with it, and a slow one does not hold up the fast ones. The first of a section [leads]: its figure over the whole
/// period on the dark tile, drawn over its days or by whom it comes from.
class StatisticsPanelCard extends StatefulWidget {
  const StatisticsPanelCard({
    super.key,
    required this.auth,
    required this.filters,
    required this.panel,
    this.previewRows = 6,
    this.leads = false,
  });

  final AuthController auth;
  final FiltersController filters;
  final StatisticsPanelInfo panel;
  final int previewRows;
  final bool leads;

  @override
  State<StatisticsPanelCard> createState() => _StatisticsPanelCardState();
}

class _StatisticsPanelCardState extends State<StatisticsPanelCard> {
  late Future<AnalysisResult> _answer = _load();

  Future<AnalysisResult> _load() =>
      widget.auth.intelligence.panel(widget.panel.id, widget.filters.analyticsQuery);

  void _open() => openPage<void>(
    context,
    PanelScreen(auth: widget.auth, filters: widget.filters, panel: widget.panel),
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final (name, about) = (widget.panel.name(arabic), widget.panel.about(arabic));

    return FutureBuilder<AnalysisResult>(
      future: _answer,
      builder: (context, snapshot) {
        if (snapshot.connectionState != ConnectionState.done) {
          return Tile(title: name, about: about, child: Shape.drawing());
        }
        final result = snapshot.data;
        if (result == null) {
          return Tile(
            title: name,
            about: about,
            child: Align(
              alignment: AlignmentDirectional.centerStart,
              child: Again(
                strings('app.retry'),
                onPressed: () => setState(() => _answer = _load()),
              ),
            ),
          );
        }

        final leads = widget.leads && AnalysisLead.isFor(result);
        final isCourse = AnalysisBlock.isCourse(result, widget.panel.visualisation);
        final hidden = result.totalGroups - widget.previewRows;
        final all = isCourse || hidden <= 0
            ? null
            : Act(
                strings.plural('statistics.showAll', result.totalGroups),
                kind: ActKind.plain,
                onPressed: _open,
              );
        final note = AnalysisConditionsNote(
          result: result,
          shown: isCourse ? null : result.rows.length,
          plotted: isCourse ? result.metrics.firstOrNull : null,
          saysScope: false,
          andSources: true,
          about: about,
        );
        if (!leads) {
          return Tile(
            title: name,
            about: about,
            block: result.isSingleFigure ? (hues) => hues.sky : null,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                AnalysisBlock(
                  result: result,
                  view: widget.panel.visualisation,
                  maxRows: isCourse ? null : widget.previewRows,
                  saysScope: false,
                  andSources: true,
                ),
                if (all != null) Align(alignment: AlignmentDirectional.centerStart, child: all),
              ],
            ),
          );
        }

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            AnalysisLead(
              result: result,
              title: name,
              onOpen: (_) => _open(),
              openSays: strings.plural('statistics.showAll', result.totalGroups),
            ),
            Tile(
              // Where how it was counted is all there is under the drawing, it takes a line and not the room of a piece.
              padding: (isCourse || result.isSingleFigure) && all == null
                  ? const EdgeInsets.symmetric(horizontal: 18, vertical: Space.one)
                  : Tile.room,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  // What the drawing stands for, by name and figure.
                  if (!isCourse && !result.isSingleFigure)
                    AnalysisRanking(result: result, maxRows: widget.previewRows),
                  ?all,
                  note,
                ],
              ),
            ),
          ],
        );
      },
    );
  }
}

/// One panel on its own screen: every row, and the controls to re-ask it differently.
class PanelScreen extends StatefulWidget {
  const PanelScreen({super.key, required this.auth, required this.filters, required this.panel});

  final AuthController auth;
  final FiltersController filters;
  final StatisticsPanelInfo panel;

  @override
  State<PanelScreen> createState() => _PanelScreenState();
}

class _PanelScreenState extends State<PanelScreen> {
  final _view = GlobalKey<AsyncViewState<AnalysisResult>>();
  String _direction = 'desc';
  int _limit = 50;
  String? _grain;

  static const _limits = [10, 20, 50, 100];

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  void _reload() => _view.currentState?.refresh();

  Map<String, dynamic> get _query => {
    ...widget.filters.analyticsQuery,
    'direction': _direction,
    'limit': _limit,
    if (_grain != null) 'grain': _grain,
  };

  /// Sorting happens on the server, across everything the filters cover, and not across the rows this screen happens to
  /// hold: each choice asks again.
  void _choose() {
    openSheet<void>(
      context,
      title: Strings.of(context)('explorer.ways'),
      fits: true,
      builder: (context) => StatefulBuilder(
        builder: (context, turn) {
          final strings = Strings.of(context);
          void set(VoidCallback change) {
            turn(() => setState(change));
            _reload();
          }

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.five,
            children: [
              NamedField(
                strings('explorer.order'),
                child: Segments<String>(
                  isWide: true,
                  choices: [
                    ('desc', strings('statistics.highestFirst')),
                    ('asc', strings('statistics.lowestFirst')),
                  ],
                  chosen: _direction,
                  onChoose: (value) => set(() => _direction = value),
                ),
              ),
              NamedField(
                strings('explorer.rows'),
                child: Segments<int>(
                  isWide: true,
                  choices: [
                    for (final one in _limits) (one, strings.plural('statistics.nRows', one)),
                  ],
                  chosen: _limit,
                  onChoose: (value) => set(() => _limit = value),
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;

    return CenterLight(
      HouseCenter.sales,
      child: Scaffold(
        appBar: HeadBar(
          title: ScreenTitle(widget.panel.name(arabic)),
          actions: [FilterButton(filters: widget.filters)],
        ),
        body: AsyncView<AnalysisResult>(
          key: _view,
          also: () => (_direction, _limit),
          skeleton: const PageShape(hasDrawing: true),
          load: () => widget.auth.intelligence.panel(widget.panel.id, _query),
          builder: (context, result, state) {
            final leads = AnalysisLead.isFor(result);
            final isCourse = AnalysisBlock.isCourse(result, widget.panel.visualisation);

            return PageBody(
              hasSides: true,
              scope: ScopeLine([
                ScopePick(
                  label: strings('explorer.ways'),
                  value: [
                    strings(
                      _direction == 'desc' ? 'statistics.highestFirst' : 'statistics.lowestFirst',
                    ),
                    strings.plural('statistics.nRows', _limit),
                  ].join(' · '),
                  sign: Signs.tune,
                  onTap: _choose,
                ),
              ]),
              pieces: [
                Sides([
                  if (leads) AnalysisLead(result: result),
                  _About(
                    widget.panel.about(arabic),
                    AnalysisConditionsNote(
                      result: result,
                      plotted: isCourse ? result.metrics.firstOrNull : null,
                      andSources: true,
                    ),
                  ),
                  if (!leads || !result.isSingleFigure)
                    Aside(
                      Tile(
                        child: leads && isCourse
                            ? AnalysisRanking(result: result, first: 12)
                            : result.isEmpty || result.isSingleFigure
                            ? AnalysisBlock(result: result, saysScope: false)
                            : AnalysisRanking(result: result, first: 12),
                      ),
                    ),
                ]),
              ],
            );
          },
        ),
      ),
    );
  }
}

/// What a panel shows and how it is counted.
class _About extends StatelessWidget {
  const _About(this.about, this.note);

  final String about;
  final Widget note;

  @override
  Widget build(BuildContext context) => Tile(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ProseText(about, style: context.type.bodyMedium),
        note,
      ],
    ),
  );
}
