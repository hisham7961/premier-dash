/// Outlook — نظرة مستقبلية.
///
/// One figure, extended. The reader picks a figure, a bucket size and how far ahead; the
/// server reads the history through the same engine the dashboard uses, scores every method
/// the history is long enough for against held-out buckets of that very series, and projects
/// with whichever was least wrong.
///
/// The screen is built around the part a forecast usually leaves out. The line is the
/// smallest thing on it: beside it sit the method that was chosen, how wrong that method has
/// been on this history, what the methods it beat scored, and a sentence saying what a
/// projection is not. An owner who cannot see those four things cannot tell a useful line
/// from a confident one — and that holds on a phone as much as on a desk.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/analysis.dart';
import '../../models/forecast.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/signs.dart';
import '../widgets/forecast.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';

/// What the screen needs in one go: the answer, and the figures this reader may project.
typedef _Answer = ({Forecast forecast, List<MetricInfo> metrics});

class OutlookScreen extends StatefulWidget {
  const OutlookScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<OutlookScreen> createState() => _OutlookScreenState();
}

/// Only a figure that adds up over the days can be carried on: no balance, and no share of another.
List<MetricInfo> _projected(List<MetricInfo> metrics) =>
    metrics.where((m) => m.aggregation == 'additive' && m.valueType != 'percent').toList();

class _OutlookScreenState extends State<OutlookScreen> {
  String _metric = 'revenue';

  /// Empty means "whatever the period deserves". Thirty days asked monthly is two points,
  /// and a forecasting screen whose first answer is "not enough history" is a screen nobody
  /// opens twice. The server picks from the range and the chip says what it picked.
  String _grain = '';
  int _horizon = 6;
  String _method = '';

  static const _horizons = [3, 6, 12];
  static const _grains = ['day', 'week', 'month', 'quarter', 'year'];

  // Typed to the exact answer: a GlobalKey of the wrong type is accepted by `key` and
  // then resolves to a null state, so every chip would change nothing.
  final _view = GlobalKey<AsyncViewState<_Answer>>();

  Map<String, dynamic> get _question => {
    ...widget.filters.analyticsQuery,
    'metric': _metric,
    if (_grain.isNotEmpty) 'grain': _grain,
    'horizon': _horizon,
    if (_method.isNotEmpty) 'method': _method,
  };

  @override
  void initState() {
    super.initState();
    // The period, the companies and the currency live in the filter sheet, which this screen
    // opens from its app bar. Without this the sheet closed on a new period, the chip read the
    // new period, and the forecast underneath was still the old one's (FLU-01).
    widget.filters.addListener(_reload);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_reload);
    super.dispose();
  }

  void _reload() => _view.currentState?.refresh();

  void _change(VoidCallback mutate) {
    setState(mutate);
    _view.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('outlook.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<_Answer>(
        key: _view,
        also: () => '$_question',
        load: () async {
          final query = widget.filters.analyticsQuery;
          final metrics = await widget.auth.intelligence.metrics(query);
          // The list leaves out what this reader may not see, and the page begins with the first that is
          // left. Another choice of theirs that was taken away since goes the same way.
          final own = _projected(metrics);
          if (own.isNotEmpty && !own.any((one) => one.id == _metric)) _metric = own.first.id;
          final forecast = await widget.auth.intelligence.forecast(_question);
          return (forecast: forecast, metrics: metrics);
        },
        builder: (context, loaded, state) => _Body(
          forecast: loaded.forecast,
          metrics: loaded.metrics,
          metric: _metric,
          grain: _grain,
          horizon: _horizon,
          method: _method,
          horizons: _horizons,
          grains: _grains,
          onMetric: (value) => _change(() => _metric = value),
          onGrain: (value) => _change(() => _grain = value),
          onHorizon: (value) => _change(() => _horizon = value),
          onMethod: (value) => _change(() => _method = value),
        ),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({
    required this.forecast,
    required this.metrics,
    required this.metric,
    required this.grain,
    required this.horizon,
    required this.method,
    required this.horizons,
    required this.grains,
    required this.onMetric,
    required this.onGrain,
    required this.onHorizon,
    required this.onMethod,
  });

  final Forecast forecast;
  final List<MetricInfo> metrics;
  final String metric;
  final String grain;
  final int horizon;
  final String method;
  final List<int> horizons;
  final List<String> grains;
  final void Function(String) onMetric;
  final void Function(String) onGrain;
  final void Function(int) onHorizon;
  final void Function(String) onMethod;

  /// Only figures that make sense extended. A balance is a position at a moment and a ratio
  /// is not additive over time; projecting either from a run of buckets would be arithmetic
  /// about nothing. The catalogue already excludes anything this reader may not see.
  List<MetricInfo> get _projectable => _projected(metrics);

  MetricInfo? get _chosen {
    for (final option in metrics) {
      if (option.id == metric) return option;
    }
    return null;
  }

  /// The one sentence every candidate shares, when they all share one.
  String? _shared(bool arabic) {
    final candidates = forecast.projection.considered;
    final first = candidates.isEmpty ? null : candidates.first.accuracy?.reasonText(arabic);

    if (candidates.length < 2 || first == null) return null;

    return candidates.every((c) => c.accuracy?.reasonText(arabic) == first) ? first : null;
  }

  String _printed(BuildContext context, String? raw) {
    if (raw == null || raw.isEmpty) return '—';
    final money = _chosen?.isMoney ?? false;
    final value = Decimal.tryParse(raw);
    if (value == null) return raw;

    final amount = const MoneyFormat().format(
      value,
      decimals: money ? forecast.currencyDecimals : 0,
    );
    return money && forecast.currency != null ? '$amount ${forecast.currency}' : amount;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final colors = PremierColors.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final projection = forecast.projection;
    final small = Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted);

    return ListView(
      padding: pageRoom(context),
      children: [
        Text(strings('outlook.intro'), style: small),
        const SizedBox(height: 14),

        _Chips(
          label: strings('outlook.figure'),
          options: [for (final option in _projectable) (id: option.id, label: option.name(arabic))],
          selected: metric,
          onSelect: onMetric,
        ),
        const SizedBox(height: 10),
        _Chips(
          label: strings('outlook.bucket'),
          options: [
            (
              id: '',
              label: grain.isEmpty
                  ? '${strings('grain.${forecast.grain}')} (${strings('outlook.automaticBucket')})'
                  : strings('outlook.automaticBucket'),
            ),
            for (final option in grains) (id: option, label: strings('grain.$option')),
          ],
          selected: grain,
          onSelect: onGrain,
        ),
        const SizedBox(height: 10),
        _Chips(
          label: strings('outlook.horizon'),
          options: [
            for (final option in horizons)
              (id: '$option', label: strings.plural('outlook.ahead', option)),
          ],
          selected: '$horizon',
          onSelect: (value) => onHorizon(int.parse(value)),
        ),
        const SizedBox(height: 10),
        _Chips(
          label: strings('outlook.method'),
          options: [
            (id: '', label: strings('outlook.automatic')),
            for (final option in forecast.methods)
              (
                id: option.id,
                // A method the history is too short for is still offered, with what it would
                // need written beside it: that tells the reader what to widen the date to.
                label: forecast.observations < option.minimumObservations
                    ? '${option.name(arabic)} — ${strings.plural('outlook.needs', option.minimumObservations)}'
                    : option.name(arabic),
              ),
          ],
          selected: method,
          onSelect: onMethod,
        ),

        const SizedBox(height: 16),
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              // Said before the line, not after it.
              if (!projection.available) ...[
                Text(
                  projection.reasonText(arabic) ?? strings('metric.noData'),
                  style: Theme.of(context).textTheme.bodyMedium,
                ),
                const SizedBox(height: 12),
              ],
              ForecastChart(forecast: forecast),
              // Three sentences about one chart, in the order they narrow: what the window
              // could not measure, what has not finished yet, and then what the fit was left
              // with. The first two are facts about the measured line and are printed whether
              // or not a projection was made — where every bucket was unmeasurable the first
              // of them is the only account of why the chart is empty.
              if (forecast.bucketsNotMeasured > 0) ...[
                const SizedBox(height: 10),
                Text(strings.plural('outlook.gaps', forecast.bucketsNotMeasured), style: small),
              ],
              // Which of these periods nobody measured, and why. Their points are hollow.
              for (final note in forecast.notes) ...[
                const SizedBox(height: 10),
                ProseText(note[arabic ? 'ar' : 'en'] ?? '', style: small),
              ],
              if (forecast.bucketsIncomplete > 0) ...[
                const SizedBox(height: 10),
                Text(
                  strings.plural('outlook.incomplete', forecast.bucketsIncomplete),
                  style: small,
                ),
              ],
              // And a window too long for one page of the engine. The server takes the page
              // from the recent end, so the chart starts later than the window asked for and
              // nothing on the axis says why.
              if (forecast.bucketsDropped > 0) ...[
                const SizedBox(height: 10),
                Text(strings.plural('outlook.dropped', forecast.bucketsDropped), style: small),
              ],
              // The third is about the line itself, and it cannot wait for the methodology
              // card below: a fit moved off five measured buckets because of a hole draws
              // exactly like one that read all thirteen, so a reader who stops at the chart
              // has still been told. The engine writes it in both languages — nothing is
              // phrased here.
              if (projection.excludedText(arabic) != null) ...[
                const SizedBox(height: 10),
                Text(projection.excludedText(arabic)!, style: small),
              ],
              // And the rings, or rather their absence: a chart with none reads as a period
              // with no surprises in it, and over a mostly-closed period the truth is that
              // there was no typical bucket to measure an unusual one against. The server
              // writes this one too.
              if (forecast.noBaseline[arabic ? 'ar' : 'en'] != null) ...[
                const SizedBox(height: 10),
                Text(forecast.noBaseline[arabic ? 'ar' : 'en']!, style: small),
              ],
            ],
          ),
        ),

        if (projection.available) ...[
          const SizedBox(height: 14),
          SectionCard(
            title: strings('outlook.howItWasMade'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                _Fact(
                  label: strings('outlook.method'),
                  value: projection.methodName(arabic) ?? '—',
                ),
                _Fact(
                  label: strings('outlook.measuredBuckets'),
                  value: '${forecast.observations - forecast.bucketsEstimated}',
                ),
                if (forecast.bucketsEstimated > 0)
                  _Fact(
                    label: strings('outlook.estimatedBuckets'),
                    value: '${forecast.bucketsEstimated}',
                  ),
                _Fact(
                  label: strings('outlook.mae'),
                  value: _printed(context, projection.accuracy?.mae),
                ),
                _Fact(label: strings('outlook.folds'), value: '${projection.accuracy?.folds ?? 0}'),
                // Why the error above is a dash, as the first thing under it. A method
                // measured on one held-out window and deliberately not published reads, with
                // only the dash, as a method nobody checked — which is the opposite of what
                // happened. The sentence is the server's, in both languages.
                if (projection.accuracy?.reasonText(arabic) != null) ...[
                  const SizedBox(height: 6),
                  Text(projection.accuracy!.reasonText(arabic)!, style: small),
                ],
                // And what the error above is an error IN, where that is not one bucket. On a
                // sparse series it is the total over a held-out window of several, and a figure
                // of nought under a label reading only "MAE" reads as a method that is never
                // wrong. The sentence is the server's, in both languages.
                if (projection.accuracy?.basisText(arabic) != null) ...[
                  const SizedBox(height: 6),
                  Text(projection.accuracy!.basisText(arabic)!, style: small),
                ],
                const SizedBox(height: 10),
                Text(projection.methodologyText(arabic) ?? '', style: small),
                const SizedBox(height: 8),
                Text(
                  // Where the server says why no band was drawn, that sentence stands in for the
                  // generic line: on a sparse series it is the same sentence that explains the
                  // error figures above.
                  projection.intervalText(arabic) ?? strings('outlook.noBand'),
                  style: small,
                ),
                if ((projection.accuracy?.withoutPercentage ?? 0) > 0) ...[
                  const SizedBox(height: 8),
                  Text(
                    strings.plural('outlook.noPercentage', projection.accuracy!.withoutPercentage),
                    style: small,
                  ),
                ],
                const SizedBox(height: 12),

                // The sentence the whole screen exists to keep honest.
                Container(
                  padding: const EdgeInsetsDirectional.only(start: 10),
                  decoration: BoxDecoration(
                    border: BorderDirectional(
                      start: BorderSide(color: colors.subtle.withValues(alpha: 0.5), width: 2),
                    ),
                  ),
                  child: Text(
                    projection.caveatText(arabic) ?? '',
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ),
              ],
            ),
          ),
        ],

        if (projection.considered.length > 1) ...[
          const SizedBox(height: 14),
          SectionCard(
            title: strings('outlook.considered'),
            subtitle: strings('outlook.consideredNote'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                // Where every candidate was withheld for the same reason, in the same words —
                // which is what a history between one and two held-out windows long produces
                // — the sentence is said once above the rows rather than copied onto each of
                // them. Forty words five times is a wall, not a disclosure.
                if (_shared(arabic) != null) ...[
                  Text(_shared(arabic)!, style: small),
                  const SizedBox(height: 6),
                ],
                for (final candidate in projection.considered)
                  _Candidate(
                    name:
                        candidate.name(arabic) +
                        (candidate.method == projection.method
                            ? ' (${strings('outlook.chosen')})'
                            : ''),
                    error: candidate.accuracy?.published ?? false
                        ? _printed(context, candidate.accuracy!.mae)
                        : '—',
                    // A row with no figure says which of the two reasons it has, under the
                    // method's own name where there is room for a sentence — the figure
                    // column stays a column of figures. `notScored` is the fallback for an
                    // answer that carries no sentence at all.
                    note: (candidate.accuracy?.published ?? false) || _shared(arabic) != null
                        ? null
                        : candidate.accuracy?.reasonText(arabic) ?? strings('outlook.notScored'),
                    percentage: candidate.accuracy?.mape == null
                        ? null
                        : '${candidate.accuracy!.mape}%',
                    chosen: candidate.method == projection.method,
                  ),
              ],
            ),
          ),
        ],

        const SizedBox(height: 14),
        SectionCard(
          title: strings('outlook.anomalies'),
          subtitle: strings('outlook.anomaliesNote'),
          child: forecast.anomalies.isEmpty
              // Said in a line rather than through an empty state: nothing unusual is an
              // answer, and an empty-state panel would read as missing data.
              ? Text(strings('outlook.nothingUnusual'), style: small)
              : Column(
                  children: [
                    for (final anomaly in forecast.anomalies)
                      _Anomaly(
                        when: formats.date(anomaly.bucket.replaceAll(' ', 'T')),
                        direction: strings('outlook.${anomaly.direction}'),
                        observed: _printed(context, anomaly.observed),
                        expected: _printed(context, anomaly.expected),
                        gap: _printed(context, anomaly.deviation),
                        low: anomaly.direction == 'unusually_low',
                      ),
                  ],
                ),
        ),
      ],
    );
  }
}

class _Fact extends StatelessWidget {
  const _Fact({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 6),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(
          child: Text(
            label,
            style: Theme.of(context).textTheme.bodySmall
                ?.copyWith(color: PremierColors.of(context).muted),
          ),
        ),
        const SizedBox(width: 12),
        Flexible(
          child: Text(
            value,
            textAlign: TextAlign.end,
            style: Theme.of(context).textTheme.bodyMedium?.copyWith(
              fontWeight: FontWeight.w500,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ),
      ],
    ),
  );
}

class _Candidate extends StatelessWidget {
  const _Candidate({
    required this.name,
    required this.error,
    required this.note,
    required this.percentage,
    required this.chosen,
  });

  final String name;
  final String error;

  /// Why this row has no figure, when it has none. Null where one is published.
  final String? note;
  final String? percentage;
  final bool chosen;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 5),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                name,
                style: Theme.of(context).textTheme.bodySmall
                    ?.copyWith(fontWeight: chosen ? FontWeight.w500 : FontWeight.w400),
              ),
              if (note != null)
                Padding(
                  padding: const EdgeInsets.only(top: 2),
                  child: Text(
                    note!,
                    style: Theme.of(context).textTheme.labelSmall
                        ?.copyWith(color: PremierColors.of(context).muted),
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(width: 10),
        Column(
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            Text(
              error,
              style: Theme.of(context).textTheme.bodySmall
                  ?.copyWith(fontFeatures: const [FontFeature.tabularFigures()]),
            ),
            if (percentage != null)
              Text(
                percentage!,
                style: Theme.of(context).textTheme.labelSmall?.copyWith(
                  color: PremierColors.of(context).subtle,
                  fontFeatures: const [FontFeature.tabularFigures()],
                ),
              ),
          ],
        ),
      ],
    ),
  );
}

class _Anomaly extends StatelessWidget {
  const _Anomaly({
    required this.when,
    required this.direction,
    required this.observed,
    required this.expected,
    required this.gap,
    required this.low,
  });

  final String when;
  final String direction;
  final String observed;
  final String expected;
  final String gap;
  final bool low;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final tone = low ? PremierColors.of(context).negative : PremierColors.of(context).warning;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              // A word as well as a colour: a printed page and a colour-blind reader get the
              // same finding.
              Icon(low ? Signs.south : Signs.north, size: 15, color: tone),
              const SizedBox(width: 6),
              Expanded(
                child: Text(
                  '$when: $direction',
                  style: Theme.of(context).textTheme.bodySmall
                      ?.copyWith(fontWeight: FontWeight.w500),
                ),
              ),
            ],
          ),
          const SizedBox(height: 2),
          Padding(
            padding: const EdgeInsetsDirectional.only(start: 21),
            child: FactsLine(
              [
                '${strings('outlook.observed')} $observed',
                '${strings('outlook.expected')} $expected',
                '${strings('outlook.gap')} $gap',
              ],
              style: Theme.of(context).textTheme.labelSmall?.copyWith(
                color: colors.muted,
                fontFeatures: const [FontFeature.tabularFigures()],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _Chips extends StatelessWidget {
  const _Chips({
    required this.label,
    required this.options,
    required this.selected,
    required this.onSelect,
  });

  final String label;
  final List<({String id, String label})> options;
  final String selected;
  final void Function(String) onSelect;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Text(label, style: Theme.of(context).textTheme.labelSmall),
      const SizedBox(height: 8),
      SingleChildScrollView(
        scrollDirection: Axis.horizontal,
        child: Row(
          children: [
            for (final option in options)
              Padding(
                padding: const EdgeInsetsDirectional.only(end: 8),
                child: ChoiceChip(
                  label: Text(option.label),
                  selected: option.id == selected,
                  onSelected: (_) => onSelect(option.id),
                ),
              ),
          ],
        ),
      ),
    ],
  );
}
