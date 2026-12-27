/// Dashboards somebody built for themselves — V3 §38. لوحاتي.
///
/// Not the desktop grid shrunk. §38 asks for a layout adapted to the phone and for editing
/// that suits one, so this is a single column — the one place a two-up grid earns its keep is
/// a row of figures, where side by side is one glance instead of four screens of scrolling —
/// and the arranging is a long-press drag, which is what reordering is on a handset.
///
/// Two rules this screen keeps, both about honesty rather than layout:
///
///   A widget the reader may not see is DRAWN, saying so. Hiding it would leave them
///   believing they had seen the whole dashboard.
///
///   Nothing here computes a figure. Every number arrived in the payload, resolved by the
///   server against this reader's own companies and permissions, on every render.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../l10n/strings.dart';
import '../../models/analysis.dart';
import '../../models/dashboards.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/analysis.dart';
import '../widgets/metrics.dart';
import '../widgets/own_page.dart';
import '../widgets/primitives.dart';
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

  void _say(String message) =>
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message)));

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(
        title: ScreenTitle(strings('builder.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<_Opening>(
        key: _view,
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
    );
  }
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
    final colors = PremierColors.of(context);
    final rendered = opening.rendered;

    if (rendered == null) {
      return ListView(
        padding: const EdgeInsets.all(20),
        children: [
          const SizedBox(height: 40),
          StateBlock(
            state: LoadState.empty,
            title: strings('builder.noneTitle'),
            body: strings('builder.noneBody'),
          ),
          const SizedBox(height: 18),
          for (final template in opening.catalogue.templates)
            Card(
              child: ListTile(
                title: Text(template.name(strings.isArabic)),
                subtitle: Text(template.about(strings.isArabic)),
                trailing: const UprightIcon(Icons.add_rounded),
                onTap: () => _create(context, template),
              ),
            ),
        ],
      );
    }

    final dashboard = rendered.dashboard;

    return ListView(
      padding: const EdgeInsets.fromLTRB(14, 10, 14, 36),
      children: [
        // Which dashboard, who shared it, and how much of it this reader is being shown.
        Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    dashboard.title(strings.isArabic),
                    style: Theme.of(context).textTheme.titleLarge,
                  ),
                  const SizedBox(height: 2),
                  FactsLine([
                    if (!dashboard.mine)
                      strings('builder.sharedBy', {'name': dashboard.owner ?? ''}),
                    if (dashboard.companyName != null) dashboard.companyName!,
                    strings.plural('builder.widgets', rendered.widgets.length, {
                      'n': '${rendered.widgets.length}',
                    }),
                  ], style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted)),
                ],
              ),
            ),
            IconButton(
              tooltip: strings('builder.dashboard'),
              onPressed: () => _switchSheet(context),
              icon: const UprightIcon(Icons.dashboard_customize_outlined),
            ),
            if (dashboard.mine)
              IconButton(
                tooltip: strings(arranging ? 'builder.done' : 'builder.edit'),
                onPressed: busy ? null : () => onArrange(!arranging),
                icon: UprightIcon(arranging ? Icons.check_rounded : Icons.tune_rounded),
              ),
          ],
        ),
        const SizedBox(height: 10),

        if (rendered.refused > 0 && !arranging) ...[
          _Note(
            title: strings.plural('builder.refusedTitle', rendered.refused, {
              'n': '${rendered.refused}',
            }),
            body: strings('builder.refusedBody'),
          ),
          const SizedBox(height: 10),
        ],

        if (arranging) ...[
          _Note(title: strings('builder.editingTitle'), body: strings('builder.phoneEditingBody')),
          const SizedBox(height: 10),
        ],

        if (rendered.widgets.isEmpty)
          StateBlock(
            state: LoadState.empty,
            title: strings('builder.emptyTitle'),
            body: dashboard.mine ? strings('builder.emptyBody') : strings('builder.emptyShared'),
          )
        else if (arranging)
          _Arranging(layout: layout, catalogue: opening.catalogue, busy: busy, onSave: onSave)
        else
          for (final built in rendered.widgets)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: WidgetCard(
                built: built,
                spec: opening.catalogue.kind(built.kind),
                auth: auth,
                filters: filters,
              ),
            ),

        if (arranging && dashboard.mine) ...[
          const SizedBox(height: 6),
          FilledButton.tonalIcon(
            onPressed: busy || layout.length >= opening.catalogue.maxWidgets
                ? null
                : () => _addSheet(context),
            icon: const UprightIcon(Icons.add_rounded),
            label: Text(strings('builder.addWidget')),
          ),
          const SizedBox(height: 6),
          Text(
            strings('builder.phoneConfigureNote'),
            style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
          ),
        ],
      ],
    );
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

    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      builder: (sheetContext) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          padding: const EdgeInsets.only(bottom: 10),
          children: [
            for (final row in opening.dashboards)
              ListTile(
                leading: UprightIcon(
                  row.isDefault ? Icons.push_pin_rounded : Icons.space_dashboard_outlined,
                  size: 20,
                ),
                title: Text(row.title(strings.isArabic)),
                subtitle: FactsLine([
                  if (!row.mine) strings('builder.sharedBy', {'name': row.owner ?? ''}),
                  strings.plural('builder.widgets', row.widgetCount),
                ]),
                selected: row.id == opening.rendered?.dashboard.id,
                onTap: () {
                  Navigator.of(sheetContext).pop();
                  onChoose(row.id);
                },
              ),
            const Divider(height: 18),
            for (final template in opening.catalogue.templates)
              ListTile(
                dense: true,
                leading: const UprightIcon(Icons.add_rounded, size: 20),
                title: Text(template.name(strings.isArabic)),
                subtitle: Text(template.about(strings.isArabic)),
                onTap: () {
                  Navigator.of(sheetContext).pop();
                  _create(context, template);
                },
              ),
          ],
        ),
      ),
    );
  }

  /// Adding a widget, in the two steps a phone can hold: which kind, then which figures.
  Future<void> _addSheet(BuildContext context) async {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;

    final chosen = await showModalBottomSheet<WidgetKindInfo>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      builder: (sheetContext) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.7,
        maxChildSize: 0.95,
        builder: (context, controller) => ListView(
          controller: controller,
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 20),
          children: [
            Text(strings('builder.addTitle'), style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 10),
            for (final spec in opening.catalogue.kinds)
              ListTile(
                dense: true,
                enabled: spec.permitted,
                title: Text(spec.name(arabic)),
                subtitle: Text(spec.about(arabic)),
                trailing: spec.permitted ? null : StatusChip(strings('builder.closed')),
                onTap: spec.permitted ? () => Navigator.of(sheetContext).pop(spec) : null,
              ),
          ],
        ),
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

    final pickedMetrics = <String>[];
    final pickedDimensions = <String>[];

    return showModalBottomSheet<({List<String> metrics, List<String> dimensions})>(
      context: context,
      showDragHandle: true,
      isScrollControlled: true,
      builder: (sheetContext) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.8,
        maxChildSize: 0.95,
        builder: (context, controller) => StatefulBuilder(
          builder: (context, refresh) {
            final enough =
                pickedMetrics.length >= spec.minMetrics &&
                pickedMetrics.length <= spec.maxMetrics &&
                pickedDimensions.length >= spec.minDimensions &&
                pickedDimensions.length <= spec.maxDimensions;

            return Column(
              children: [
                Expanded(
                  child: ListView(
                    controller: controller,
                    padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
                    children: [
                      Text(
                        strings('builder.figures'),
                        style: Theme.of(context).textTheme.titleMedium,
                      ),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: [
                          for (final metric in metrics)
                            FilterChip(
                              label: Text(metric.name(arabic)),
                              selected: pickedMetrics.contains(metric.id),
                              onSelected: (_) => refresh(() {
                                if (pickedMetrics.contains(metric.id)) {
                                  pickedMetrics.remove(metric.id);
                                } else if (spec.maxMetrics == 1) {
                                  // One slot: picking another swaps, rather than refusing the
                                  // press, which reads as a broken control.
                                  pickedMetrics
                                    ..clear()
                                    ..add(metric.id);
                                } else if (pickedMetrics.length < spec.maxMetrics) {
                                  pickedMetrics.add(metric.id);
                                }
                              }),
                            ),
                        ],
                      ),
                      if (spec.maxDimensions > 0) ...[
                        const SizedBox(height: 18),
                        Text(
                          strings('builder.grouping'),
                          style: Theme.of(context).textTheme.titleMedium,
                        ),
                        const SizedBox(height: 8),
                        Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          children: [
                            for (final dimension in dimensions)
                              FilterChip(
                                label: Text(dimension.name(arabic)),
                                // A grouping the chosen figures are not recorded against is
                                // offered greyed rather than refused after the fact.
                                onSelected:
                                    dimension.available &&
                                        _carries(metrics, pickedMetrics, dimension.id)
                                    ? (_) => refresh(() {
                                        if (pickedDimensions.contains(dimension.id)) {
                                          pickedDimensions.remove(dimension.id);
                                        } else if (pickedDimensions.length < spec.maxDimensions) {
                                          pickedDimensions.add(dimension.id);
                                        }
                                      })
                                    : null,
                                selected: pickedDimensions.contains(dimension.id),
                              ),
                          ],
                        ),
                      ],
                    ],
                  ),
                ),
                SafeArea(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
                    child: SizedBox(
                      width: double.infinity,
                      child: FilledButton(
                        onPressed: enough
                            ? () => Navigator.of(sheetContext).pop((
                                metrics: List<String>.from(pickedMetrics),
                                dimensions: List<String>.from(pickedDimensions),
                              ))
                            : null,
                        child: Text(strings('builder.addWidget')),
                      ),
                    ),
                  ),
                ),
              ],
            );
          },
        ),
      ),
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
    final colors = PremierColors.of(context);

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

        return Card(
          key: ValueKey('${stored['id']}'),
          margin: const EdgeInsets.only(bottom: 8),
          child: ListTile(
            leading: ReorderableDragStartListener(
              index: index,
              child: Icon(Icons.drag_indicator_rounded, color: colors.subtle),
            ),
            title: Text(_name(stored)),
            subtitle: spec == null ? null : Text(spec.name(strings.isArabic)),
            trailing: IconButton(
              tooltip: strings('builder.removeWidget'),
              onPressed: widget.busy
                  ? null
                  : () {
                      setState(() => _order.removeAt(index));
                      widget.onSave([..._order]);
                    },
              icon: Icon(Icons.close_rounded, color: PremierColors.of(context).negative),
            ),
          ),
        );
      },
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
  });

  final BuiltWidget built;
  final WidgetKindInfo? spec;
  final AuthController auth;
  final FiltersController filters;

  /// A page of the app, for as long as it is this reader's.
  OwnPage _own(String page, Widget screen) => OwnPage(auth: auth, page: page, child: screen);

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
    'insights' => _own('insights', InsightsScreen(auth: auth, filters: filters)),
    'analytics.forecast' => _own('outlook', OutlookScreen(auth: auth, filters: filters)),
    'targets' => _own('targets', TargetsScreen(auth: auth, filters: filters)),
    'finance' || 'finance.expenses' => _own('finance', FinanceScreen(auth: auth, filters: filters)),
    'subscriptions.movement' => _own(
      'subscriptions',
      SubscriptionsScreen(auth: auth, filters: filters),
    ),
    'cash-flow.statement' => _own('cash-flow', CashFlowScreen(auth: auth, filters: filters)),
    'analytics.abc' => _own('abc', ConcentrationScreen(auth: auth, filters: filters)),
    'analytics.reorder' => _own('reorder', ReorderScreen(auth: auth, filters: filters)),
    'admin.data-quality' => _own(
      'admin.dataQuality',
      DataQualityScreen(auth: auth, filters: filters),
    ),
    'legal.control-tower' => _own(
      'legal.overview',
      ControlTowerScreen(auth: auth, filters: filters),
    ),
    // The control tower of the center, or the first page of it that is this reader's.
    'strategy.control-tower' => switch (wayIntoStrategy(auth.user)) {
      final way? => _own(way.page, way.opens(auth, filters, const {})),
      _ => null,
    },
    // The pages of the connectivity center are not on the phone yet, so it opens on the web.
    'enterprise.view' => null,
    _ => null,
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final arabic = strings.isArabic;
    final heading = built.heading(arabic) ?? spec?.name(arabic) ?? built.kind;

    if (built.state.isRefusal || built.state == BuiltWidgetState.failed) {
      return SectionCard(
        title: heading,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            StatusChip(
              switch (built.state) {
                BuiltWidgetState.notPermitted => strings('builder.closed'),
                BuiltWidgetState.noCompany => strings('builder.outOfScope'),
                _ => strings('builder.notAnswered'),
              },
              tone: built.state == BuiltWidgetState.failed
                  ? PremierColors.of(context).warning
                  : null,
            ),
            if (built.reason != null) ...[
              const SizedBox(height: 6),
              Text(
                built.reason!,
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ],
          ],
        ),
      );
    }

    if (built.source == 'enterprise.view') {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Text(heading, style: Theme.of(context).textTheme.titleMedium),
          PartOfAView(built, auth: auth, filters: filters),
        ],
      );
    }

    if (built.state == BuiltWidgetState.panel) {
      final screen = _panelScreen();

      return SectionCard(
        title: heading,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            // What wants somebody there comes first, because the name alone would not say it.
            if (built.source == 'legal.control-tower')
              LegalBrief(companies: built.companies, auth: auth, filters: filters, beside: built)
            else if (built.source == 'strategy.control-tower')
              TowerInShort(companies: built.companies, auth: auth, filters: filters, beside: built)
            else
              Text(
                spec?.about(arabic) ?? '',
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            const SizedBox(height: 8),
            if (screen case OwnPage(:final page) when !auth.opensPage(page))
              Text(
                strings('state.forbidden'),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              )
            else if (screen != null)
              TextButton(
                onPressed: () =>
                    Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => screen)),
                child: Text(strings('builder.openPanel', {'name': heading})),
              )
            else
              Text(
                strings('builder.webOnlyPanel'),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
              ),
          ],
        ),
      );
    }

    final answer = built.answer;
    if (answer == null) return const SizedBox.shrink();
    final line = answer.isSeries && !answer.hasSeveralLines;

    // A row of figures is the one place a grid earns its keep on a phone: four of them side
    // by side is one glance, and stacked it is most of a screen of scrolling.
    if (built.kind == 'kpi' || built.kind == 'scorecard') {
      return MetricGrid(
        children: [
          for (final id in built.metrics)
            MetricTile(
              label: answer.definition(id)?.name(arabic) ?? id,
              metric: built.figure(id),
              change: built.series(id),
              dense: true,
            ),
        ],
      );
    }

    return SectionCard(
      title: heading,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (line)
            AnalysisSeries(result: answer, filled: built.kind == 'area_chart')
          else if (answer.isSingleFigure)
            AnalysisTotals(result: answer)
          else
            AnalysisRanking(result: answer, maxRows: _rowsShown),
          const SizedBox(height: 6),
          AnalysisConditionsNote(
            result: answer,
            shown: line ? null : math.min(_rowsShown, answer.rows.length),
            plotted: line ? answer.metrics.firstOrNull : null,
          ),
        ],
      ),
    );
  }
}

/// A quiet line of explanation above the widgets.
class _Note extends StatelessWidget {
  const _Note({required this.title, required this.body});

  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    final colors = PremierColors.of(context);

    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: PremierColors.of(context).info.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: PremierColors.of(context).info.withValues(alpha: 0.25)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(title, style: Theme.of(context).textTheme.labelLarge),
          const SizedBox(height: 2),
          Text(body, style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted)),
        ],
      ),
    );
  }
}
