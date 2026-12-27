/// Dashboards somebody built for themselves — V3 §38.
///
/// A dashboard is a LAYOUT: widget kinds and registry identifiers, with no figure, company
/// or permission stored in it. The server answers it against whoever opened it, which is why
/// one shared by a colleague is safe to open and why a widget on it may come back refused.
///
/// These classes read that answer. They compute nothing: every figure here arrived in the
/// payload, and a widget the server would not answer stays a refusal all the way to the
/// screen rather than becoming a blank tile.
library;

import 'analysis.dart';
import 'metric.dart';
import 'json.dart';

/// One dashboard in the list: enough to choose it, never its contents.
class DashboardSummary {
  const DashboardSummary({
    required this.id,
    required this.name,
    this.nameAr,
    this.owner,
    this.mine = true,
    this.shared = false,
    this.isDefault = false,
    this.template,
    this.companyName,
    this.connectionName,
    this.widgetCount = 0,
  });

  final int id;
  final String name;
  final String? nameAr;
  final String? owner;
  final bool mine;
  final bool shared;
  final bool isDefault;
  final String? template;
  final String? companyName;
  final String? connectionName;
  final int widgetCount;

  String title(bool arabic) {
    final arabicName = nameAr;
    if (arabic && arabicName != null && arabicName.trim().isNotEmpty) return arabicName;
    return name;
  }

  factory DashboardSummary.from(Map<String, dynamic> node) => DashboardSummary(
    id: node['id'] as int? ?? 0,
    name: '${node['name'] ?? ''}',
    nameAr: node['name_ar'] as String?,
    owner: node['owner'] as String?,
    mine: node['mine'] as bool? ?? true,
    shared: node['shared'] as bool? ?? false,
    isDefault: node['is_default'] as bool? ?? false,
    template: node['template'] as String?,
    companyName: (mapOf(node['company'])['name'])?.toString(),
    connectionName: (mapOf(node['connection'])['name'])?.toString(),
    widgetCount: node['widget_count'] as int? ?? 0,
  );
}

/// One kind of widget, as the server's own registry describes it.
///
/// The names and the sentence come from the server rather than from this app's dictionary:
/// a picker that kept its own copy would drift from the registry the first time a widget was
/// added, and the drift would show as an English identifier in an Arabic sheet.
class WidgetKindInfo {
  const WidgetKindInfo({
    required this.key,
    required this.shape,
    required this.label,
    required this.labelAr,
    required this.description,
    required this.descriptionAr,
    required this.permitted,
    this.minMetrics = 0,
    this.maxMetrics = 0,
    this.minDimensions = 0,
    this.maxDimensions = 0,
    this.hasGrain = false,
    this.width = 1,
    this.height = 1,
  });

  final String key;
  final String shape;
  final String label;
  final String labelAr;
  final String description;
  final String descriptionAr;

  /// Whether this reader may use it at all. A kind they may not use is still listed, so the
  /// owner can see the product has one.
  final bool permitted;

  final int minMetrics;
  final int maxMetrics;
  final int minDimensions;
  final int maxDimensions;
  final bool hasGrain;
  final int width;
  final int height;

  bool get isQuery => shape == 'query';

  String name(bool arabic) => arabic && labelAr.isNotEmpty ? labelAr : label;

  String about(bool arabic) => arabic && descriptionAr.isNotEmpty ? descriptionAr : description;

  factory WidgetKindInfo.from(Map<String, dynamic> node) {
    List<int> bounds(Object? raw) {
      final list = (raw as List?) ?? const [];
      return [
        list.isNotEmpty ? (list[0] as num).toInt() : 0,
        list.length > 1 ? (list[1] as num).toInt() : 0,
      ];
    }

    final metrics = bounds(node['metrics']);
    final dimensions = bounds(node['dimensions']);
    final size = mapOf(node['size']);

    return WidgetKindInfo(
      key: '${node['key']}',
      shape: '${node['shape']}',
      label: '${node['label'] ?? ''}',
      labelAr: '${node['label_ar'] ?? ''}',
      description: '${node['description'] ?? ''}',
      descriptionAr: '${node['description_ar'] ?? ''}',
      permitted: node['permitted'] as bool? ?? false,
      minMetrics: metrics[0],
      maxMetrics: metrics[1],
      minDimensions: dimensions[0],
      maxDimensions: dimensions[1],
      hasGrain: node['grain'] as bool? ?? false,
      width: (size['w'] as num?)?.toInt() ?? 1,
      height: (size['h'] as num?)?.toInt() ?? 1,
    );
  }
}

/// A named starting point: the widgets a kind of business usually wants.
class DashboardTemplateInfo {
  const DashboardTemplateInfo({
    required this.key,
    required this.label,
    required this.labelAr,
    required this.description,
    required this.descriptionAr,
    required this.widgetCount,
  });

  final String key;
  final String label;
  final String labelAr;
  final String description;
  final String descriptionAr;
  final int widgetCount;

  String name(bool arabic) => arabic && labelAr.isNotEmpty ? labelAr : label;

  String about(bool arabic) => arabic && descriptionAr.isNotEmpty ? descriptionAr : description;

  factory DashboardTemplateInfo.from(Map<String, dynamic> node) => DashboardTemplateInfo(
    key: '${node['key']}',
    label: '${node['label'] ?? ''}',
    labelAr: '${node['label_ar'] ?? ''}',
    description: '${node['description'] ?? ''}',
    descriptionAr: '${node['description_ar'] ?? ''}',
    widgetCount: node['widget_count'] as int? ?? 0,
  );
}

/// Everything a dashboard can be built out of.
class DashboardCatalogue {
  const DashboardCatalogue({required this.kinds, required this.templates, this.maxWidgets = 24});

  final List<WidgetKindInfo> kinds;
  final List<DashboardTemplateInfo> templates;
  final int maxWidgets;

  WidgetKindInfo? kind(String key) {
    for (final candidate in kinds) {
      if (candidate.key == key) return candidate;
    }
    return null;
  }

  factory DashboardCatalogue.from(Map<String, dynamic> body) {
    final data = mapOf(body['data']);
    final meta = mapOf(body['meta']);

    return DashboardCatalogue(
      kinds: ((data['widgets'] as List?) ?? const [])
          .whereType<Map>()
          .map((w) => WidgetKindInfo.from(w.cast<String, dynamic>()))
          .toList(),
      templates: ((data['templates'] as List?) ?? const [])
          .whereType<Map>()
          .map((t) => DashboardTemplateInfo.from(t.cast<String, dynamic>()))
          .toList(),
      maxWidgets: meta['max_widgets'] as int? ?? 24,
    );
  }
}

/// How one widget came back.
///
/// `refused` and `failed` are not the same thing and neither is empty: a reader is entitled
/// to know that a tile is closed to them rather than being shown a page with a hole in it.
enum BuiltWidgetState {
  ok,
  panel,
  notPermitted,
  noCompany,
  failed;

  static BuiltWidgetState parse(Object? raw) => switch ('$raw') {
    'ok' => BuiltWidgetState.ok,
    'panel' => BuiltWidgetState.panel,
    'not_permitted' => BuiltWidgetState.notPermitted,
    'no_company_in_scope' => BuiltWidgetState.noCompany,
    _ => BuiltWidgetState.failed,
  };

  bool get isRefusal => this == BuiltWidgetState.notPermitted || this == BuiltWidgetState.noCompany;
}

/// One widget, as the server answered it for this reader.
class BuiltWidget {
  const BuiltWidget({
    required this.id,
    required this.kind,
    required this.state,
    this.title,
    this.titleAr,
    this.width = 1,
    this.height = 1,
    this.reason,
    this.source,
    this.companies = const [],
    this.answer,
    this.totals = const {},
    this.metrics = const [],
    this.view,
    this.block,
    this.days,
  });

  final String id;
  final String kind;
  final BuiltWidgetState state;
  final String? title;
  final String? titleAr;
  final int width;
  final int height;

  /// Why it refused or failed, in the server's own words.
  final String? reason;

  /// For a panel widget: which engine owns it. Chosen by the server from its registry and
  /// never from the stored configuration, so a shared dashboard cannot aim anybody anywhere.
  final String? source;

  /// For a panel widget: the companies it is about, already held against this reader.
  final List<int> companies;

  final AnalysisResult? answer;

  /// The raw totals, kept because a comparison turns each one into a delta rather than a
  /// metric and the two have to be told apart.
  final Map<String, dynamic> totals;

  final List<String> metrics;

  /// For a part of a page of the connectivity center: which one, and the first and the last day it is about.
  final String? view;
  final String? block;
  final (String, String)? days;

  String? heading(bool arabic) {
    final given = arabic ? (titleAr ?? title) : (title ?? titleAr);
    return given == null || given.trim().isEmpty ? null : given;
  }

  /// One figure out of the totals, whichever shape arrived.
  ///
  /// With a comparison asked for, a total is `{current, comparison, percent, direction}`;
  /// without one it is the metric envelope itself. Reading one as the other is how a
  /// dashboard comes to show a percentage where a figure belongs.
  Metric figure(String id) {
    final total = totals[id];
    if (total is Map && total.containsKey('current') && total.containsKey('direction')) {
      return Metric.from(total['current']);
    }
    return Metric.from(total);
  }

  /// The two periods of a figure and how it moved between them, when a comparison was asked for.
  MetricSeries? series(String id) {
    final total = totals[id];
    if (total is! Map || !total.containsKey('direction')) return null;
    return MetricSeries.from(total);
  }

  /// The movement beside a figure: a percentage, or points for a figure that is itself one. The
  /// server sends both channels and fills one of them.
  Metric? movement(String id) => series(id)?.movement;

  factory BuiltWidget.from(Map<String, dynamic> node) {
    final state = BuiltWidgetState.parse(node['state']);

    return BuiltWidget(
      id: '${node['id'] ?? ''}',
      kind: '${node['kind'] ?? ''}',
      state: state,
      title: node['title'] as String?,
      titleAr: node['title_ar'] as String?,
      width: (node['width'] as num?)?.toInt() ?? 1,
      height: (node['height'] as num?)?.toInt() ?? 1,
      reason: node['reason'] as String?,
      source: node['source'] as String?,
      companies: [for (final id in (node['companies'] as List?) ?? const []) (id as num).toInt()],
      answer: state == BuiltWidgetState.ok ? AnalysisResult.from(node) : null,
      totals: mapOf(node['totals']),
      metrics: ((node['metrics'] as List?) ?? const []).map((m) => '$m').toList(),
      view: node['view'] is String ? node['view'] as String : null,
      block: node['block'] is String ? node['block'] as String : null,
      days: switch (node['range']) {
        {'start': final String start, 'end': final String end} => (start, end),
        _ => null,
      },
    );
  }
}

/// A dashboard and its answers.
class RenderedDashboard {
  const RenderedDashboard({required this.dashboard, required this.widgets, this.refused = 0});

  final DashboardSummary dashboard;
  final List<BuiltWidget> widgets;

  /// How many widgets this reader was refused. Said on the screen, not hidden.
  final int refused;

  factory RenderedDashboard.from(Map<String, dynamic> body) {
    final data = mapOf(body['data']);
    final meta = mapOf(body['meta']);

    return RenderedDashboard(
      dashboard: DashboardSummary.from(data),
      widgets: ((data['widgets'] as List?) ?? const [])
          .whereType<Map>()
          .map((w) => BuiltWidget.from(w.cast<String, dynamic>()))
          .toList(),
      refused: meta['refused'] as int? ?? 0,
    );
  }
}
