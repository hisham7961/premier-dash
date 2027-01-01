/// Dashboards somebody built for themselves — V3 §38. لوحاتي.
///
/// Not the desktop grid shrunk. The first figure of the arrangement leads, drawn over its days
/// where the dashboard holds its course as well; the figures after it stand two in a row, which
/// is one glance instead of four screens of scrolling; and the arranging is a drag.
///
/// Two rules this screen keeps, both about honesty rather than layout:
///
///   A widget the reader may not see is DRAWN, saying so. Hiding it would leave them
///   believing they had seen the whole dashboard.
///
///   Nothing here computes a figure. Every number arrived in the payload, resolved by the
///   server against this reader's own companies and permissions, on every render.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/analysis.dart';
import '../../models/dashboards.dart';
import '../../models/metric.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/analysis.dart';
import '../widgets/own_page.dart';
import '../widgets/primitives.dart' show FactsLine, ProseText, ScreenTitle;
import '../widgets/states.dart';
import 'analytics_screens.dart';
import 'cash_flow_screen.dart';
import 'concentration_screen.dart';
import 'data_quality_screen.dart';
import 'filter_sheet.dart';
import 'insights_screen.dart';
import 'enterprise/views/dashboard_part.dart';
import 'legal/control_tower_screen.dart';
import 'legal/legal_brief.dart';
import 'outlook_screen.dart';
import 'reorder_screen.dart';
import 'strategy/office/tower_in_short.dart';
import 'strategy/strategy_modules.dart' show wayIntoStrategy;
import 'subscriptions_screen.dart';
import 'targets_screen.dart';

/// How many rows of a ranking one widget draws.
const _rowsShown = 8;

/// What the screen needs before it can draw anything.
typedef _Opening = ({
  List<DashboardSummary> dashboards,
  DashboardCatalogue catalogue,
  RenderedDashboard? rendered,
});

class DashboardsScreen extends StatefulWidget {
  const DashboardsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<DashboardsScreen> createState() => _DashboardsScreenState();
}

class _DashboardsScreenState extends State<DashboardsScreen> {
  final _view = GlobalKey<AsyncViewState<_Opening>>();

  int? _open;
  bool _arranging = false;
  bool _busy = false;

  /// The STORED layout, which is what an arrangement edits. The rendered widgets are the
  /// answers to it and carry no configuration, so rearranging has to work on this.
  List<Map<String, dynamic>> _layout = [];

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

  Future<_Opening> _load() async {
    final repository = widget.auth.dashboards;
    final dashboards = await repository.list();
    final catalogue = await repository.catalogue();

    if (dashboards.isEmpty) {
      _open = null;
      _layout = const <Map<String, dynamic>>[];
      return (dashboards: dashboards, catalogue: catalogue, rendered: null);
    }

    final chosen = dashboards.any((d) => d.id == _open)
        ? _open!
        : (dashboards.firstWhere((d) => d.isDefault && d.mine, orElse: () => dashboards.first)).id;

    _open = chosen;
    final rendered = await repository.render(chosen, widget.filters.analyticsQuery);
    _layout = _arranging ? await repository.layout(chosen) : const <Map<String, dynamic>>[];

    return (dashboards: dashboards, catalogue: catalogue, rendered: rendered);
  }

  Future<void> _choose(int id) async {
    setState(() {
      _open = id;
      _arranging = false;
    });
    await _view.currentState?.refresh();
  }

  /// Saves the arrangement and asks for the answers again.
  ///
  /// The server re-validates every widget and drops anything it was not asked for, so this
  /// client is never the thing keeping a stored layout safe.
  Future<void> _save(List<Map<String, dynamic>> widgets) async {
    final id = _open;
    if (id == null) return;

    setState(() => _busy = true);
    try {
      await widget.auth.dashboards.rearrange(id, widgets);
      _layout = widgets;
      await _view.currentState?.refresh();
    } on ApiException catch (cause) {
      if (mounted) _say(cause.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _say(String message) => toast(context, message);

  @override
  Widget build(BuildContext context) => CenterLight(
    HouseCenter.overview,
    child: Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(Strings.of(context)('builder.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<_Opening>(
        key: _view,
        skeleton: const PageShape(hasDrawing: true),
        load: _load,
        builder: (context, opening, state) => _Page(
          opening: opening,
          arranging: _arranging,
          busy: _busy,
          layout: _layout,
          filters: widget.filters,
          auth: widget.auth,
          onChoose: _choose,
          onArrange: (on) async {
            setState(() => _arranging = on);
            await _view.currentState?.refresh();
          },
          onSave: _save,
          say: _say,
        ),
      ),
    ),
  );
}

class _Page extends StatelessWidget {
  const _Page({
    required this.opening,
    required this.arranging,
    required this.busy,
    required this.layout,
    required this.filters,
    required this.auth,
    required this.onChoose,
    required this.onArrange,
    required this.onSave,
    required this.say,
  });

  final _Opening opening;
  final bool arranging;
  final bool busy;
  final List<Map<String, dynamic>> layout;
  final FiltersController filters;
  final AuthController auth;
  final void Function(int id) onChoose;
  final Future<void> Function(bool on) onArrange;
  final Future<void> Function(List<Map<String, dynamic>> widgets) onSave;
  final void Function(String message) say;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final rendered = opening.rendered;

    if (rendered == null) {
      return PageBody(
        pieces: [
          // The way in: there is nothing here yet, and what a first one can be made of is the page.
          Tile(
            rank: Rank.lead,
            title: strings('builder.noneTitle'),
            child: Builder(
              builder: (context) =>
                  ProseText(strings('builder.noneBody'), style: context.type.bodyLarge),
            ),
          ),
          Tile(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final template in opening.catalogue.templates)
                  EntryRow(
                    name: template.name(arabic),
                    about: template.about(arabic),
                    way: Signs.add,
                    goesOn: true,
                    onTap: () => _create(context, template),
                  ),
              ],
            ),
          ),
        ],
      );
    }

    final dashboard = rendered.dashboard;
    final canAdd = !busy && layout.length < opening.catalogue.maxWidgets;

    return PageBody(
      hasSides: true,
      // Which dashboard, and who shared it.
      scope: ScopeLine([
        ScopePick(
          label: strings('builder.dashboard'),
          value: dashboard.title(arabic),
          onTap: () => _switchSheet(context),
        ),
      ]),
      cautions: [
        // How much of it is closed to this reader, rather than leaving it to be noticed.
        if (rendered.refused > 0 && !arranging)
          Caution(
            title: strings.plural('builder.refusedTitle', rendered.refused, {
              'n': '${rendered.refused}',
            }),
            body: strings('builder.refusedBody'),
            news: News.calm,
            sign: Signs.lock,
          ),
      ],
      doings: [
        if (dashboard.mine && arranging) ...[
          Doing(strings('builder.addWidget'), Signs.add, canAdd ? () => _addSheet(context) : null),
          Doing(strings('builder.done'), Signs.check, busy ? null : () => onArrange(false)),
        ] else if (dashboard.mine)
          Doing(strings('builder.edit'), Signs.tune, busy ? null : () => onArrange(true)),
      ],
      pieces: [
        if (arranging) ...[
          Tile(
            title: strings('builder.editingTitle'),
            about: strings('builder.phoneEditingBody'),
            child: layout.isEmpty
                ? Blank(title: strings('builder.emptyTitle'), room: Room.row)
                : _Arranging(
                    layout: layout,
                    catalogue: opening.catalogue,
                    busy: busy,
                    onSave: onSave,
                  ),
          ),
          StateLine([
            Caution(
              title: strings('builder.phoneConfigureNote'),
              news: News.calm,
              sign: Signs.info,
            ),
          ]),
        ] else if (rendered.widgets.isEmpty)
          Tile(
            child: Blank(
              title: strings('builder.emptyTitle'),
              body: dashboard.mine ? strings('builder.emptyBody') : strings('builder.emptyShared'),
              sign: Signs.grid,
            ),
          )
        else
          _built(context, rendered),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 6),
          child: FactsLine([
            if (!dashboard.mine) strings('builder.sharedBy', {'name': dashboard.owner ?? ''}),
            ?dashboard.companyName,
            strings.plural('builder.widgets', rendered.widgets.length, {
              'n': '${rendered.widgets.length}',
            }),
          ], style: context.type.bodySmall?.copyWith(color: context.shades.text3)),
        ),
      ],
    );
  }

  /// The widgets in the order they were arranged in. The first figure leads, and where the dashboard draws the course
  /// of that same figure the course stands in the leading tile; figures that follow each other share their lines.
  Widget _built(BuildContext context, RenderedDashboard rendered) {
    final arabic = Strings.of(context).isArabic;
    bool isFigures(BuiltWidget one) =>
        one.answer != null && (one.kind == 'kpi' || one.kind == 'scorecard');
    final first = rendered.widgets.where((one) => one.answer != null).firstOrNull;
    final leading = first != null && isFigures(first) ? first.metrics.firstOrNull : null;
    final course = leading == null
        ? null
        : rendered.widgets
              .where(
                (one) =>
                    one.answer != null &&
                    one.answer!.metrics.firstOrNull == leading &&
                    one.answer!.isSeries &&
                    !one.answer!.hasSeveralLines &&
                    one.answer!.rows.length <= AnalysisSeries.mostColumns &&
                    // One day alone is no course: its own card says so.
                    one.answer!.rows
                            .where((row) => row.metrics[leading]?.isAvailable ?? false)
                            .length >
                        1,
              )
              .firstOrNull;
    final pieces = <Widget>[];
    var figures = <Widget>[];
    void closeFigures() {
      if (figures.isEmpty) return;
      pieces.add(Aside(Bento(figures)));
      figures = [];
    }

    for (final one in rendered.widgets) {
      if (one == course) continue;
      if (isFigures(one)) {
        for (final id in one.metrics) {
          final name = one.metrics.length == 1
              ? one.heading(arabic) ?? one.answer!.definition(id)?.name(arabic) ?? id
              : one.answer!.definition(id)?.name(arabic) ?? id;
          if (one == first && id == leading) {
            pieces.add(_Leading(one, id, name: name, course: course));
          } else {
            figures.add(
              Span(
                Wide.pair,
                child: Block(
                  name: name,
                  series:
                      one.series(id) ??
                      MetricSeries(
                        current: one.figure(id),
                        previous: Metric.missing,
                        change: Metric.missing,
                        percent: Metric.missing,
                      ),
                  kind: _kindOf(one.answer!, id, one.figure(id)),
                  isPreviousShown: true,
                  foot: one.figure(id).isEstimate ? (_) => Basis([(name, one.figure(id))]) : null,
                  block: figures.isEmpty ? _hueOf(id) : null,
                ),
              ),
            );
          }
        }
        continue;
      }
      closeFigures();
      final card = WidgetCard(
        built: one,
        spec: opening.catalogue.kind(one.kind),
        auth: auth,
        filters: filters,
        leads: one == first,
      );
      // What a page of the app says of itself in a few words stands beside what is drawn here.
      pieces.add(one.answer == null ? Aside(card) : card);
    }
    closeFigures();

    return Sides(pieces);
  }

  Future<void> _create(BuildContext context, DashboardTemplateInfo template) async {
    final strings = Strings.of(context);
    try {
      final created = await auth.dashboards.create(
        name: template.label,
        nameAr: template.labelAr,
        template: template.key,
      );
      onChoose(created.id);
    } on ApiException catch (cause) {
      say(cause.message.isEmpty ? strings('builder.saveFailed') : cause.message);
    }
  }

  /// Which dashboard to open, and the way to a new one.
  void _switchSheet(BuildContext context) {
    final strings = Strings.of(context);

    openSheet<void>(
      context,
      title: strings('builder.dashboard'),
      fits: opening.dashboards.length < 7,
      builder: (sheet) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final row in opening.dashboards)
            ChoiceRow(
              row.title(strings.isArabic),
              about: Formats(strings.locale.languageCode).facts([
                if (!row.mine) strings('builder.sharedBy', {'name': row.owner ?? ''}),
                strings.plural('builder.widgets', row.widgetCount),
                if (row.isDefault) strings('builder.isDefault'),
              ]),
              isChosen: row.id == opening.rendered?.dashboard.id,
              onTap: () {
                Navigator.of(sheet).pop();
                onChoose(row.id);
              },
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(Space.three, Space.five, Space.three, Space.two),
            child: Semantics(
              header: true,
              child: Text(strings('builder.new'), style: sheet.type.titleMedium),
            ),
          ),
          for (final template in opening.catalogue.templates)
            ChoiceRow(
              template.name(strings.isArabic),
              about: template.about(strings.isArabic),
              lead: const Icon(Signs.add, size: 20),
              isChosen: false,
              onTap: () {
                Navigator.of(sheet).pop();
                _create(context, template);
              },
            ),
        ],
      ),
    );
  }

  /// Adding a widget, in the two steps a phone can hold: which kind, then which figures.
  Future<void> _addSheet(BuildContext context) async {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;

    final chosen = await openSheet<WidgetKindInfo>(
      context,
      title: strings('builder.addTitle'),
      builder: (sheet) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final spec in opening.catalogue.kinds)
            ChoiceRow(
              spec.name(arabic),
              about: spec.permitted
                  ? spec.about(arabic)
                  : '${strings('builder.closed')} · ${spec.about(arabic)}',
              isChosen: false,
              onTap: spec.permitted ? () => Navigator.of(sheet).pop(spec) : null,
            ),
        ],
      ),
    );

    if (chosen == null || !context.mounted) return;

    final addition = <String, dynamic>{
      'id': _freeId(),
      'kind': chosen.key,
      'width': chosen.width,
      'height': chosen.height,
    };

    if (chosen.isQuery) {
      final figures = await _pickFigures(context, chosen);
      if (figures == null || !context.mounted) return;
      addition['metrics'] = figures.metrics;
      addition['dimensions'] = figures.dimensions;
      if (chosen.hasGrain) addition['grain'] = 'month';
    }

    if (chosen.key == 'enterprise_view') {
      final part = await choosePart(context, auth, filters);
      if (part == null || !context.mounted) return;
      addition['view'] = part.view;
      addition['block'] = part.block;
    }

    await onSave([...layout, addition]);
  }

  String _freeId() {
    final taken = layout.map((w) => '${w['id']}').toSet();
    for (var n = 1; n < 200; n++) {
      if (!taken.contains('w$n')) return 'w$n';
    }
    return 'w${DateTime.now().millisecondsSinceEpoch}';
  }

  /// The figures and the grouping a new widget asks about.
  ///
  /// The catalogue it offers is the server's, already filtered to what this reader may see,
  /// so the picker cannot offer a question that would only ever answer "not permitted".
  Future<({List<String> metrics, List<String> dimensions})?> _pickFigures(
    BuildContext context,
    WidgetKindInfo spec,
  ) async {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;

    List<MetricInfo> metrics;
    List<DimensionInfo> dimensions;

    try {
      metrics = await auth.intelligence.metrics(filters.analyticsQuery);
      dimensions = spec.maxDimensions > 0
          ? await auth.intelligence.dimensions(filters.analyticsQuery)
          : <DimensionInfo>[];
    } on ApiException catch (cause) {
      if (context.mounted) say(cause.message);
      return null;
    }

    if (!context.mounted) return null;

    return openSheet<({List<String> metrics, List<String> dimensions})>(
      context,
      title: spec.name(arabic),
      about: spec.about(arabic),
      half: 0.8,
      builder: (sheet) => _Figures(spec: spec, metrics: metrics, dimensions: dimensions),
    );
  }
}

/// Which figures a new widget is asked for, and by what they are grouped.
class _Figures extends StatefulWidget {
  const _Figures({required this.spec, required this.metrics, required this.dimensions});

  final WidgetKindInfo spec;
  final List<MetricInfo> metrics;
  final List<DimensionInfo> dimensions;

  @override
  State<_Figures> createState() => _FiguresState();
}

class _FiguresState extends State<_Figures> {
  final _metrics = <String>[];
  final _dimensions = <String>[];

  void _metric(String id) => setState(() {
    if (_metrics.contains(id)) {
      _metrics.remove(id);
    } else if (widget.spec.maxMetrics == 1) {
      // One slot: picking another swaps, rather than refusing the press, which reads as a broken control.
      _metrics
        ..clear()
        ..add(id);
    } else if (_metrics.length < widget.spec.maxMetrics) {
      _metrics.add(id);
    }
  });

  void _dimension(String id) => setState(() {
    if (_dimensions.contains(id)) {
      _dimensions.remove(id);
    } else if (_dimensions.length < widget.spec.maxDimensions) {
      _dimensions.add(id);
    }
  });

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final spec = widget.spec;
    final isEnough =
        _metrics.length >= spec.minMetrics &&
        _metrics.length <= spec.maxMetrics &&
        _dimensions.length >= spec.minDimensions &&
        _dimensions.length <= spec.maxDimensions;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.five,
      children: [
        NamedField(
          strings('builder.figures'),
          child: Wrap(
            spacing: Space.two,
            runSpacing: Space.two,
            children: [
              for (final one in widget.metrics)
                Choice(
                  one.name(arabic),
                  isOn: _metrics.contains(one.id),
                  onChange: (_) => _metric(one.id),
                ),
            ],
          ),
        ),
        if (spec.maxDimensions > 0)
          NamedField(
            strings('builder.grouping'),
            child: Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                for (final one in widget.dimensions)
                  Choice(
                    one.name(arabic),
                    isOn: _dimensions.contains(one.id),
                    // A grouping the chosen figures are not recorded against is offered greyed rather than refused
                    // after the fact.
                    onChange: one.available && _carries(widget.metrics, _metrics, one.id)
                        ? (_) => _dimension(one.id)
                        : null,
                  ),
              ],
            ),
          ),
        Act(
          strings('builder.addWidget'),
          kind: ActKind.main,
          sign: Signs.add,
          isWide: true,
          onPressed: isEnough
              ? () => Navigator.of(context).pop((metrics: _metrics, dimensions: _dimensions))
              : null,
        ),
      ],
    );
  }

  static bool _carries(List<MetricInfo> catalogue, List<String> chosen, String dimension) {
    for (final id in chosen) {
      for (final metric in catalogue) {
        if (metric.id == id && !metric.dimensions.contains(dimension)) return false;
      }
    }
    return true;
  }
}

/// Arranging, on a phone: drag to reorder, swipe-free delete, nothing clever.
class _Arranging extends StatefulWidget {
  const _Arranging({
    required this.layout,
    required this.catalogue,
    required this.busy,
    required this.onSave,
  });

  final List<Map<String, dynamic>> layout;
  final DashboardCatalogue catalogue;
  final bool busy;
  final Future<void> Function(List<Map<String, dynamic>> widgets) onSave;

  @override
  State<_Arranging> createState() => _ArrangingState();
}

class _ArrangingState extends State<_Arranging> {
  late List<Map<String, dynamic>> _order = [...widget.layout];

  @override
  void didUpdateWidget(_Arranging old) {
    super.didUpdateWidget(old);
    if (widget.layout != old.layout) _order = [...widget.layout];
  }

  String _name(Map<String, dynamic> stored) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final given = arabic ? stored['title_ar'] : stored['title'];
    if (given is String && given.trim().isNotEmpty) return given;

    final spec = widget.catalogue.kind('${stored['kind']}');
    if (spec != null) return spec.name(arabic);
    return '${stored['kind']}';
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ReorderableListView.builder(
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      buildDefaultDragHandles: false,
      itemCount: _order.length,
      // onReorderItem, not onReorder: the newer callback hands over an index that already
      // accounts for the dragged row having left its old place, so there is no off-by-one
      // correction to get wrong here.
      onReorderItem: (from, to) {
        setState(() {
          final moved = _order.removeAt(from);
          _order.insert(to, moved);
        });
        widget.onSave([..._order]);
      },
      itemBuilder: (context, index) {
        final stored = _order[index];
        final spec = widget.catalogue.kind('${stored['kind']}');

        final name = _name(stored);
        final kind = spec?.name(strings.isArabic);

        return Row(
          key: ValueKey('${stored['id']}'),
          children: [
            ReorderableDragStartListener(
              index: index,
              child: SizedBox(
                width: 48,
                height: 52,
                child: Icon(Signs.grip, size: 20, color: context.shades.text3),
              ),
            ),
            Expanded(
              child: EntryRow(name: name, about: kind == name ? null : kind),
            ),
            RoundAct(
              Signs.close,
              says: strings('builder.removeWidget'),
              ink: context.shades.critical,
              onPressed: widget.busy
                  ? null
                  : () {
                      setState(() => _order.removeAt(index));
                      widget.onSave([..._order]);
                    },
            ),
          ],
        );
      },
    );
  }
}

MetricKind _kindOf(AnalysisResult answer, String id, Metric metric) =>
    (answer.definition(id)?.isPercent ?? metric.isPercent)
    ? MetricKind.percent
    : metric.currency != null
    ? MetricKind.money
    : MetricKind.count;

/// The figure the dashboard was arranged to begin with, drawn over its days where another widget of it is their course.
class _Leading extends StatelessWidget {
  const _Leading(this.built, this.id, {required this.name, this.course});

  final BuiltWidget built;
  final String id;
  final String name;
  final BuiltWidget? course;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final metric = built.figure(id);
    final days = course?.answer;

    return LeadTile(
      name: name,
      about: days == null ? null : course!.heading(arabic),
      metric: metric,
      kind: _kindOf(built.answer!, id, metric),
      moved: switch (built.series(id)) {
        final series? => Moved(series),
        null => null,
      },
      plots: days == null
          ? const []
          : AnalysisSeries.plotsOf(Formats(strings.locale.languageCode), days, id),
      says: course?.heading(arabic) ?? name,
      foot: AnalysisConditionsNote(
        result: days ?? built.answer!,
        plotted: days == null ? null : id,
      ),
    );
  }
}

/// One widget on a built dashboard.
class WidgetCard extends StatelessWidget {
  const WidgetCard({
    super.key,
    required this.built,
    required this.spec,
    required this.auth,
    required this.filters,
    this.leads = false,
  });

  /// The first of the dashboard that has an answer.
  final bool leads;
  final BuiltWidget built;
  final WidgetKindInfo? spec;
  final AuthController auth;
  final FiltersController filters;

  /// A page of the app, for as long as it is this reader's.
  OwnPage _own(String page, String name, Widget screen) =>
      OwnPage(auth: auth, page: page, called: name, child: screen);

  /// Where a panel widget's own screen is on the phone, when this app has one.
  ///
  /// Read from the `source` the SERVER sent, which comes from its widget registry and never
  /// from the stored configuration, so a shared dashboard cannot send anybody anywhere its
  /// author chose. A panel with no screen here says so rather than offering a dead button.
  ///
  /// `WidgetKind::catalogue()` declared ten panel sources, and this switch mapped five of them
  /// — in four arms, because `finance` and `finance.expenses` share one — for as long as it
  /// took the other destinations to be built: Subscriptions, Cash flow, Concentration and
  /// Reorder each landed on the handset later in this branch, and Data quality with the change
  /// that added this sentence, without anybody coming back to re-read the mapping. So five of
  /// the ten told a reader their screen was on the web while it was on the phone they were
  /// holding, which is a worse lie than a panel honestly saying it has none. Every one resolves
  /// now, and another source added to the registry would land in `_ => null` and print
  /// that sentence: `backend/tests/Feature/Dashboards/PanelParityTest.php` reads this switch
  /// against the registry and fails when a panel source is not mapped here, which is where
  /// that would be caught.
  Widget? _panelScreen() => switch (built.source) {
    'insights' => _own('insights', 'nav.insights', InsightsScreen(auth: auth, filters: filters)),
    'analytics.forecast' => _own(
      'outlook',
      'nav.outlook',
      OutlookScreen(auth: auth, filters: filters),
    ),
    'targets' => _own('targets', 'nav.targets', TargetsScreen(auth: auth, filters: filters)),
    'finance' || 'finance.expenses' => _own(
      'finance',
      'nav.finance',
      FinanceScreen(auth: auth, filters: filters),
    ),
    'subscriptions.movement' => _own(
      'subscriptions',
      'nav.subscriptions',
      SubscriptionsScreen(auth: auth, filters: filters),
    ),
    'cash-flow.statement' => _own(
      'cash-flow',
      'nav.cashFlow',
      CashFlowScreen(auth: auth, filters: filters),
    ),
    'analytics.abc' => _own('abc', 'nav.abc', ConcentrationScreen(auth: auth, filters: filters)),
    'analytics.reorder' => _own(
      'reorder',
      'nav.reorder',
      ReorderScreen(auth: auth, filters: filters),
    ),
    'admin.data-quality' => _own(
      'admin.dataQuality',
      'nav.dataQuality',
      DataQualityScreen(auth: auth, filters: filters),
    ),
    'legal.control-tower' => _own(
      'legal.overview',
      'nav.legal',
      ControlTowerScreen(auth: auth, filters: filters),
    ),
    // The control tower of the center, or the first page of it that is this reader's.
    'strategy.control-tower' => switch (wayIntoStrategy(auth.user)) {
      final way? => _own(way.page, 'nav.strategy', way.opens(auth, filters, const {})),
      _ => null,
    },
    // The pages of the connectivity center are not on the phone yet, so it opens on the web.
    'enterprise.view' => null,
    _ => null,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final heading = built.heading(arabic) ?? spec?.name(arabic) ?? built.kind;
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    if (built.state.isRefusal || built.state == BuiltWidgetState.failed) {
      return Tile(
        title: heading,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            NewsMark(switch (built.state) {
              BuiltWidgetState.notPermitted => strings('builder.closed'),
              BuiltWidgetState.noCompany => strings('builder.outOfScope'),
              _ => strings('builder.notAnswered'),
            }, news: built.state == BuiltWidgetState.failed ? News.watch : News.calm),
            if (built.reason case final reason?) ProseText(reason, style: quiet),
          ],
        ),
      );
    }

    if (built.source == 'enterprise.view') {
      return Tile(
        title: heading,
        child: PartOfAView(built, auth: auth, filters: filters),
      );
    }

    if (built.state == BuiltWidgetState.panel) {
      final screen = _panelScreen();
      final isClosed = screen is OwnPage && !auth.opensPage(screen.page);
      final opens = screen != null && !isClosed;

      return Tile(
        title: heading,
        onOpen: opens ? (_) => openPage<void>(context, screen) : null,
        openSays: strings('builder.openPanel', {'name': heading}),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            // What wants somebody there comes first, because the name alone would not say it.
            if (built.source == 'legal.control-tower')
              LegalBrief(companies: built.companies, auth: auth, filters: filters, beside: built)
            else if (built.source == 'strategy.control-tower')
              TowerInShort(companies: built.companies, auth: auth, filters: filters, beside: built)
            else
              ProseText(spec?.about(arabic) ?? '', style: quiet),
            if (!opens)
              ProseText(
                strings(isClosed ? 'state.forbidden' : 'builder.webOnlyPanel'),
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
              ),
          ],
        ),
      );
    }

    final answer = built.answer;
    if (answer == null) return const SizedBox.shrink();
    if (!leads || !AnalysisLead.isFor(answer)) {
      return Tile(
        title: heading,
        child: AnalysisBlock(result: answer, first: _rowsShown, showTotals: false),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        AnalysisLead(result: answer, title: heading),
        Tile(
          child: AnalysisBlock(result: answer, first: _rowsShown, showTotals: false),
        ),
      ],
    );
  }
}

/// The hue of the matter a figure is of: what was taken in, what is owed, and else what was sold and earned.
HueStep Function(Spectrum hues) _hueOf(String id) => switch (id) {
  final one when one.contains('collected') || one.contains('collection') => (hues) => hues.azure,
  final one
      when one.contains('outstanding') || one.contains('overdue') || one.contains('receivable') =>
    (hues) => hues.coral,
  final one when one.contains('stock') || one.contains('inventory') => (hues) => hues.amber,
  final one when one.contains('customer') => (hues) => hues.orchid,
  _ => (hues) => hues.violet,
};
