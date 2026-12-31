/// What is driving the period — ranked, re-sorted and drilled into without leaving the page.
///
/// The same panel the web carries, asking the same door: section 9 wants rankings by any of
/// the headline figures, over any of the business dimensions, ordered highest, lowest,
/// alphabetically or by how far the figure moved, in pages of five to a hundred, "across the
/// entire filtered dataset, not merely the current pagination page". None of that is computed
/// here. The phone sends identifiers to /analytics/query; the server assembles the question
/// from its own registries, ranks the whole filtered set and hands back the page.
///
/// The comparison is always asked for, so every row says which way it moved. A row leads
/// wherever there is more to see: a customer or a product has a page of its own and opens it;
/// a brand, a category, a city has none, so the panel ranks what is inside it and keeps it as
/// a chip, and the chips are the way back.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:share_plus/share_plus.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../core/formats.dart';
import '../../core/api_client.dart';
import '../../l10n/strings.dart';
import '../../models/papers.dart' show amidLine;
import '../../models/analysis.dart';
import '../../models/metric.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart' hide Figure;
import '../screens/customers_screen.dart';
import '../screens/record_detail_screens.dart';
import 'analysis.dart';
import 'choice_menu.dart';
import 'figures.dart' show RowNotes;
import 'primitives.dart';
import 'reading.dart';
import 'states.dart';

/// An order is a sort key and a direction together: "largest rise" and "steepest fall" are
/// the same key read from opposite ends. The four movement orders are only meaningful with a
/// comparison, which this panel always asks for.
typedef _Order = ({String sort, String direction});

_Order _orderFor(String order, String metric) => switch (order) {
  'lowest' => (sort: metric, direction: 'asc'),
  'rising' => (sort: 'change:$metric', direction: 'desc'),
  'falling' => (sort: 'change:$metric', direction: 'asc'),
  'growing' => (sort: 'change_percent:$metric', direction: 'desc'),
  'shrinking' => (sort: 'change_percent:$metric', direction: 'asc'),
  'alphabetical' => (sort: 'label', direction: 'asc'),
  _ => (sort: metric, direction: 'desc'),
};

const _orders = ['highest', 'lowest', 'rising', 'falling', 'growing', 'shrinking', 'alphabetical'];

const _sizes = [5, 10, 20, 50, 100];

/// Where a drilled row leads next, so the trail reads like a question being narrowed.
const _next = {
  'company': 'customer',
  'brand': 'product',
  'category': 'product',
  'customer': 'product',
  'salesperson': 'customer',
  'sales_team': 'salesperson',
  'country': 'customer',
  'customer_state': 'customer',
  'city': 'customer',
  'customer_kind': 'customer',
  'warehouse': 'product',
  'product': 'customer',
};

/// Dimensions whose rows have a record screen of their own.
const _records = {'product', 'customer'};

/// One step of the drill trail.
typedef _Step = ({String dimension, Object key, String label});

class RankingPanel extends StatefulWidget {
  const RankingPanel({
    super.key,
    required this.auth,
    required this.filters,
    required this.dimensions,
    required this.metrics,
    required this.storageKey,
    this.title,
  });

  final AuthController auth;
  final FiltersController filters;

  /// The breakdowns this screen offers, in the order they should be listed.
  final List<String> dimensions;

  /// The figures this screen offers, in the order they should be listed.
  final List<String> metrics;

  /// Where the reader's choice is remembered between visits.
  final String storageKey;
  final String? title;

  @override
  State<RankingPanel> createState() => _RankingPanelState();
}

class _RankingPanelState extends State<RankingPanel> with FollowsReading<RankingPanel> {
  late String _dimension = widget.dimensions.first;
  late String _metric = widget.metrics.first;
  String _order = 'highest';
  int _size = 10;
  List<_Step> _trail = const [];

  List<MetricInfo> _metricInfo = const [];
  List<DimensionInfo> _dimensionInfo = const [];

  AnalysisResult? _result;
  ApiException? _error;
  bool _loading = true;

  /// The question in flight, so a slow answer to a question the reader has moved on from is
  /// dropped instead of overwriting the one they are now looking at.
  int _asked = 0;

  /// The format being written, while it is being written.
  String? _taking;

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_reload);
    _restore();
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  Future<void> _restore() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final saved = prefs.getStringList(widget.storageKey);
      if (saved != null && saved.length == 4 && mounted) {
        setState(() {
          if (widget.dimensions.contains(saved[0])) _dimension = saved[0];
          if (widget.metrics.contains(saved[1])) _metric = saved[1];
          if (_orders.contains(saved[2])) _order = saved[2];
          final size = int.tryParse(saved[3]);
          if (size != null && _sizes.contains(size)) _size = size;
        });
      }
    } on Exception {
      // A preference that cannot be read is a preference, not a failure of the panel.
    }
    await _catalogues();
    await _run();
  }

  Future<void> _remember() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setStringList(widget.storageKey, [_dimension, _metric, _order, '$_size']);
    } on Exception {
      // Nothing on this screen depends on the preference being written.
    }
  }

  /// What this reader may ask for. The catalogues already exclude a figure whose components
  /// are out of reach and a breakdown the mirror cannot supply, so an option that would only
  /// ever answer "not permitted" is never offered.
  Future<void> _catalogues() async {
    try {
      final metrics = await widget.auth.intelligence.metrics(widget.filters.query);
      final dimensions = await widget.auth.intelligence.dimensions(widget.filters.query);
      if (!mounted) return;
      setState(() {
        _metricInfo = metrics;
        _dimensionInfo = dimensions;
      });
    } catch (_) {
      // The panel still works from the identifiers it was given; only the names are the
      // server's, and those arrive with the answer as well.
    }
  }

  void _reload() {
    unawaited(_run());
  }

  /// What may be ranked, and by what, is a company's own as well.
  @override
  Future<void> refresh() async {
    await Future.wait([_catalogues(), _run()]);
  }

  @override
  void forgetAnswer() {
    _asked++;
    _result = null;
    _error = null;
    _loading = true;
  }

  /*
   * Taking the list away.
   *
   * The same question, sent to the same engine, written into a file by the server — not a
   * spreadsheet assembled here out of the rows in memory. That file would lose every figure
   * the engine withheld as unavailable, round money to whatever Dart thinks a dinar is, and
   * carry none of the period, currency, order or comparison window a file is read out of
   * context without.
   *
   * Three formats and two scopes, offered in a sheet rather than as four more controls in a
   * card that already holds four: a phone has the room for one of those, not both.
   */
  Future<void> _take() async {
    final strings = Strings.of(context);
    final result = _result;

    if (result == null || result.rows.isEmpty) return;

    final everything = ValueNotifier(false);
    final more = result.totalGroups > result.rows.length;

    final format = await openBareSheet<String>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Padding(
              padding: const EdgeInsetsDirectional.only(start: 20, end: 20, bottom: 6),
              child: Text(
                strings('ranking.export'),
                style: Theme.of(sheetContext).textTheme.titleMedium,
              ),
            ),
            if (more)
              ValueListenableBuilder<bool>(
                valueListenable: everything,
                builder: (_, all, _) => SwitchListTile.adaptive(
                  value: all,
                  onChanged: (value) => everything.value = value,
                  title: Text(
                    strings('ranking.exportAll', {
                      'total': Formats(strings.isArabic ? 'ar' : 'en').count(result.totalGroups),
                    }),
                  ),
                ),
              ),
            for (final format in const ['csv', 'xlsx', 'pdf'])
              EntryRow(
                name: format.toUpperCase(),
                lead: const SignMark(Signs.download),
                onTap: () => Navigator.of(sheetContext).pop(format),
              ),
            const SizedBox(height: 8),
          ],
        ),
      ),
    );

    if (format == null || !mounted) return;

    final scope = everything.value && more ? 'all' : 'page';
    final messenger = ScaffoldMessenger.of(context);

    setState(() => _taking = format);

    try {
      final file = await widget.auth.intelligence.exportQuery(
        _question,
        format: format,
        scope: scope,
      );

      final saved = await widget.auth.downloads.fetch(file.path, filename: file.filename);

      if (!mounted) return;

      // iPadOS anchors the share sheet to a rectangle and throws without one.
      final box = context.findRenderObject() as RenderBox?;

      await SharePlus.instance.share(
        ShareParams(
          files: [XFile(saved.path)],
          fileNameOverrides: [file.filename],
          sharePositionOrigin: box == null ? null : box.localToGlobal(Offset.zero) & box.size,
        ),
      );
    } on ApiException catch (cause) {
      messenger.showSnackBar(
        SnackBar(
          content: Text(cause.message.isEmpty ? strings('ranking.exportFailed') : cause.message),
        ),
      );
    } finally {
      if (mounted) setState(() => _taking = null);
    }
  }

  Map<String, dynamic> get _question {
    final order = _orderFor(_order, _metric);
    final filters = <String, dynamic>{
      for (final step in _trail) step.dimension: [step.key],
    };

    return {
      ...widget.filters.query,
      'metrics': [_metric],
      'dimensions': [_dimension],
      if (filters.isNotEmpty) 'filters': filters,
      'sort': order.sort,
      'direction': order.direction,
      'limit': _size,
      'totals': true,
      // Always, whatever the order: a ranking that cannot say which way each row moved
      // answers half the question, and the engine pairs both periods before it pages.
      'compare': 'previous_period',
    };
  }

  Future<void> _run() async {
    // The page may have been closed while its choices were on their way.
    if (!mounted) return;
    final another = asksAnother();
    final ticket = ++_asked;
    setState(() {
      if (another) _result = null;
      _loading = true;
      _error = null;
    });

    try {
      final result = await widget.auth.intelligence.query(_question);
      if (!mounted || ticket != _asked) return;
      setState(() {
        _result = result;
        _loading = false;
      });
    } catch (cause) {
      if (!mounted || ticket != _asked) return;
      setState(() {
        _error = cause is ApiException
            ? cause
            : ApiException(status: 500, code: 'client', message: '$cause');
        _loading = false;
      });
    }
  }

  void _choose({String? dimension, String? metric, String? order, int? size}) {
    // The sheet stays open while the page under it is read again.
    if (!mounted) return;
    setState(() {
      if (dimension != null && dimension != _dimension) {
        _dimension = dimension;
        // A trail is a path through one chain of groupings. Choosing a different grouping
        // outright starts again rather than keeping chips that no longer narrow anything.
        _trail = const [];
      }
      if (metric != null) _metric = metric;
      if (order != null) _order = order;
      if (size != null) _size = size;
    });
    unawaited(_remember());
    unawaited(_run());
  }

  /// A row of a customer or a product leads to its page, for whom that page is theirs. For anybody else it
  /// is a line of figures.
  bool get _leadsToARecord => _records.contains(_dimension) && widget.auth.opensPage(_dimension);

  bool get _canDrill =>
      _next.containsKey(_dimension) &&
      widget.dimensions.contains(_next[_dimension]) &&
      !_records.contains(_dimension);

  void _open(AnalysisRow row) {
    final key = row.keys[_dimension];
    final label = row.labelFor(Strings.of(context).isArabic) ?? '—';

    if (_records.contains(_dimension)) {
      // The two record dimensions are keyed differently and have to be read differently. A
      // product is an Odoo id and is a number. A customer is a counterparty identity —
      // `"<connectionId>:<odooId>"`, e.g. `"2:901"` — because two connected Odoo accounts
      // both number their partners from 1, so the id alone names two businesses. Parsing
      // both through `int.tryParse` returned null for every customer key and the drilldown
      // silently did nothing at all.
      if (_dimension == 'product') {
        final id = key is int ? key : int.tryParse('$key');
        if (id == null) return;

        openPage<void>(
          context,
          RecordDetailScreen.product(
            auth: widget.auth,
            id: id,
            title: label,
            filters: widget.filters,
          ),
        );
        return;
      }

      final identity = key == null ? '' : '$key';
      if (identity.isEmpty) return;

      openPage<void>(
        context,
        CustomerDetailScreen(
          auth: widget.auth,
          filters: widget.filters,
          id: identity,
          title: label,
        ),
      );
      return;
    }

    if (!_canDrill || key == null) return;
    setState(() {
      _trail = [..._trail, (dimension: _dimension, key: key, label: label)];
      _dimension = _next[_dimension]!;
    });
    unawaited(_run());
  }

  void _backTo(int depth) {
    setState(() {
      _trail = _trail.sublist(0, depth);
      _dimension = depth == 0 ? widget.dimensions.first : _next[_trail.last.dimension]!;
    });
    unawaited(_run());
  }

  String _dimensionName(String id, bool arabic) {
    for (final info in _dimensionInfo) {
      if (info.id == id) return info.name(arabic);
    }
    return Strings.of(context).or('dimension.$id', id);
  }

  String _metricName(String id, bool arabic) {
    for (final info in _metricInfo) {
      if (info.id == id) return info.name(arabic);
    }
    return _result?.definition(id)?.name(arabic) ?? id;
  }

  Future<void> _pick({
    required String title,
    required List<({String id, String label})> options,
    required String selected,
    required void Function(String) onPick,
  }) async {
    final chosen = await showChoiceSheet<String>(
      context,
      title: title,
      value: selected,
      choices: [for (final option in options) (option.id, option.label, null)],
    );
    if (chosen != null) onPick(chosen);
  }

  /// In which order the rows stand and how many of them: both change how the same answer is read, so they are asked
  /// together, away from what it is about.
  Future<void> _pickOrder() {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);

    return openSheet<void>(
      context,
      title: strings('ranking.order'),
      fits: true,
      builder: (sheet) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Choices<String>(
            choices: [for (final id in _orders) (id, strings('ranking.$id'), null)],
            chosen: _order,
            onChoose: (id) {
              Navigator.of(sheet).pop();
              _choose(order: id);
            },
          ),
          const SizedBox(height: Space.three),
          Headline(strings('ranking.size')),
          const SizedBox(height: Space.two),
          Segments<int>(
            choices: [for (final size in _sizes) (size, formats.count(size))],
            chosen: _size,
            isWide: true,
            onChoose: (size) {
              Navigator.of(sheet).pop();
              _choose(size: size);
            },
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final result = _result;

    // Not every figure is recorded by every grouping. What is chosen stays, and the server says why not.
    final recorded =
        _metricInfo.where((info) => info.id == _metric).firstOrNull?.dimensions ?? const <String>[];
    final dimensionOptions = [
      for (final id in widget.dimensions)
        if (_dimensionInfo.isEmpty || _dimensionInfo.any((info) => info.id == id && info.available))
          if (id == _dimension || recorded.isEmpty || recorded.contains(id))
            (id: id, label: _dimensionName(id, arabic)),
    ];
    final metricOptions = [
      for (final id in widget.metrics)
        if (_metricInfo.isEmpty || _metricInfo.any((info) => info.id == id))
          (id: id, label: _metricName(id, arabic)),
    ];

    return Tile(
      title: widget.title ?? strings('ranking.title'),
      beside: ScopePick(
        label: strings('ranking.order'),
        value: strings('ranking.$_order'),
        onTap: _pickOrder,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          NamedPicks([
            NamedPick(
              label: strings('ranking.group'),
              value: _dimensionName(_dimension, arabic),
              onTap: () => _pick(
                title: strings('ranking.group'),
                options: dimensionOptions,
                selected: _dimension,
                onPick: (id) => _choose(dimension: id),
              ),
            ),
            NamedPick(
              label: strings('ranking.by'),
              value: _metricName(_metric, arabic),
              onTap: () => _pick(
                title: strings('ranking.by'),
                options: metricOptions,
                selected: _metric,
                onPick: (id) => _choose(metric: id),
              ),
            ),
          ]),
          if (_trail.isNotEmpty) ...[
            const SizedBox(height: 12),
            Semantics(
              label: strings('ranking.trail'),
              child: Wrap(
                spacing: 6,
                runSpacing: 4,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  ActionChip(
                    label: Text(strings('ranking.everything')),
                    onPressed: () => _backTo(0),
                  ),
                  for (var i = 0; i < _trail.length; i++) ...[
                    Icon(Signs.onward, size: 16, color: colors.subtle),
                    i == _trail.length - 1
                        ? Chip(label: Text(_trail[i].label))
                        : ActionChip(label: Text(_trail[i].label), onPressed: () => _backTo(i + 1)),
                  ],
                ],
              ),
            ),
          ],

          const SizedBox(height: 12),

          if (_error != null)
            StateBlock(state: LoadState.error, body: _error!.message, onRetry: _run)
          else if (result == null && _loading)
            const Column(
              children: [
                Skeleton(height: 16),
                SizedBox(height: 10),
                Skeleton(height: 16),
                SizedBox(height: 10),
                Skeleton(height: 16),
                SizedBox(height: 10),
                Skeleton(height: 16),
              ],
            )
          else if (result == null || result.isEmpty)
            StateBlock(
              state: LoadState.empty,
              body: strings('ranking.nothing', {'group': _dimensionName(_dimension, arabic)}),
            )
          else ...[
            for (var i = 0; i < result.rows.length; i++)
              _RankedRow(
                index: i + 1,
                row: result.rows[i],
                metric: _metric,
                info: result.definition(_metric),
                share: _share(result, result.rows[i]),
                onTap: _leadsToARecord || _canDrill ? () => _open(result.rows[i]) : null,
              ),
            // A row says why its figure is not there; why one is an estimate takes a sentence.
            RowNotes(
              figures: [
                (
                  label: _metricName(_metric, arabic),
                  total: result.totals[_metric],
                  of: (AnalysisRow row) => row.metrics[_metric],
                ),
                (
                  label: strings('metric.change'),
                  total: result.changes[_metric]?.movement,
                  of: (AnalysisRow row) => row.series[_metric]?.movement,
                ),
              ],
              rows: result.rows,
              nameOf: (row) => row.labelFor(arabic) ?? '—',
            ),
            const SizedBox(height: Space.two),
            // How the answer is to be read, in one quiet paragraph.
            Text(
              [
                strings('ranking.summary', {
                  'shown': Formats(arabic ? 'ar' : 'en').count(result.rows.length),
                  'total': Formats(arabic ? 'ar' : 'en').count(result.totalGroups),
                  'metric': amidLine(_metricName(_metric, arabic)),
                  'order': amidLine(strings('ranking.$_order')),
                }),
                if ((result.definition(_metric)?.isMoney ?? false) &&
                    result.conditions.currency != null)
                  strings('ranking.currencyNote', {
                    'currency': result.conditions.currency,
                    'days': Formats(arabic ? 'ar' : 'en').count(_days(result)),
                  }),
              ].join(' '),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
            Text(
              _canDrill
                  ? strings('ranking.drillHint', {
                      'group': _dimensionName(_next[_dimension]!, arabic),
                    })
                  : strings('ranking.openHint'),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
            if (widget.auth.user?.can('reports.export') ?? false) ...[
              const SizedBox(height: Space.three),
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Act(
                  _taking == null ? strings('ranking.export') : strings('ranking.exporting'),
                  sign: Signs.share,
                  isUnderWay: _taking != null,
                  onPressed: _taking == null ? _take : null,
                ),
              ),
            ],
          ],
        ],
      ),
    );
  }

  /// How long the period is, so the sentence can name what the comparison is against. The
  /// server states both ends; nothing here guesses a length.
  int _days(AnalysisResult result) {
    final start = DateTime.tryParse('${result.conditions.start}');
    final end = DateTime.tryParse('${result.conditions.end}');
    if (start == null || end == null) return 0;
    return end.difference(start).inDays + 1;
  }

  /// The bar behind each row is a share of the largest, so one giant does not flatten the
  /// rest into a row of empty tracks.
  double _share(AnalysisResult result, AnalysisRow row) {
    var largest = 0.0;
    for (final other in result.rows) {
      final value = double.tryParse('${other.metrics[_metric]?.raw}')?.abs();
      if (value != null && value > largest) largest = value;
    }
    final value = double.tryParse('${row.metrics[_metric]?.raw}')?.abs();
    if (value == null || largest <= 0) return 0;
    return (value / largest) * 100;
  }
}

/// One ranked row: its place, its name, its figure, and which way it moved.
///
/// The name takes a line of its own. Squeezed into a column beside the figures a Latin name
/// in a right-to-left layout is clipped at its front — "…ra Trading Co." — which is the half
/// a reader needs.
class _RankedRow extends StatelessWidget {
  const _RankedRow({
    required this.index,
    required this.row,
    required this.metric,
    required this.info,
    required this.share,
    this.onTap,
  });

  final int index;
  final AnalysisRow row;
  final String metric;
  final MetricInfo? info;
  final double share;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final label = row.labelFor(strings.isArabic) ?? '—';
    final series = row.series[metric];
    final figure = row.metrics[metric] ?? Metric.missing;

    final isNew = series?.movement == null && series?.percent.reason == 'new_activity';

    return EntryRow(
      name: label,
      lead: SizedBox(
        width: MediaQuery.textScalerOf(context).scale(18),
        child: Text(
          '$index',
          style: context.type.labelSmall?.copyWith(
            color: context.shades.text3,
            fontFeatures: tabular,
          ),
        ),
      ),
      figure: MetricFigure(metric: figure, info: info, strong: true, fontSize: TypeStep.two),
      onTap: onTap,
      goesOn: onTap != null,
      // The bar and how far it moved are one line: a name, its figure, and under both what the figure is worth.
      beneath: Row(
        spacing: Space.three,
        children: [
          Expanded(child: Bullet(value: share, of: 100, high: 8)),
          // A figure that moved says how far; one that had nothing to move from says "New". Whether a rise
          // is good comes off the row, which is the registry's own verdict.
          // It has the same room in every row, so that the bars stay on one scale.
          SizedBox(
            width: MediaQuery.textScalerOf(context).scale(78),
            child: Align(
              alignment: AlignmentDirectional.centerEnd,
              child: series?.movement != null
                  ? ChangeBadge(
                      series!.percent,
                      points: series.points,
                      direction: series.direction,
                      favourable: series.favourable,
                      compact: true,
                    )
                  : isNew
                  ? Text(
                      strings('ranking.new'),
                      style: context.type.labelSmall?.copyWith(color: context.shades.text3),
                    )
                  : null,
            ),
          ),
        ],
      ),
    );
  }
}
