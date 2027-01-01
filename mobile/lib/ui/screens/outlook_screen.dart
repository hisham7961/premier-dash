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
import '../../models/metric.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/choice_menu.dart';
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
        skeleton: const PageShape(hasDrawing: true),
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

  Metric _metricOf(String? raw, {bool isEstimate = false}) => Metric.from({
    'state': raw == null || raw.isEmpty
        ? 'unavailable'
        : isEstimate
        ? 'estimated'
        : 'ok',
    'value': raw,
    if (_chosen?.isMoney ?? false) ...{
      'currency': forecast.currency,
      'decimals': forecast.currencyDecimals,
    },
  });

  String _on(Formats formats, String bucket) =>
      formats.bucket(bucket.replaceAll(' ', 'T'), forecast.grain);

  /// The same in a row: a day goes without its year where nobody needs it, a month is never said without one.
  String _inRow(Formats formats, String bucket) => switch (forecast.grain) {
    'hour' || 'month' || 'quarter' || 'year' => _on(formats, bucket),
    _ => formats.dayInList(bucket.replaceAll(' ', 'T')),
  };

  /// The figure, how far it is carried and in what steps: one line, each behind its own sheet.
  Widget _scope(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;

    return ScopeLine([
      ScopePick(
        label: strings('outlook.figure'),
        value: _chosen?.name(arabic) ?? metric,
        onTap: () async {
          final one = await showChoiceSheet<String>(
            context,
            title: strings('outlook.figure'),
            value: metric,
            choices: [for (final option in _projectable) (option.id, option.name(arabic), null)],
          );
          if (one != null && one != metric) onMetric(one);
        },
      ),
      ScopePick(
        label: strings('outlook.horizon'),
        value: strings.plural('outlook.ahead', horizon),
        onTap: () async {
          final one = await showChoiceSheet<int>(
            context,
            title: strings('outlook.horizon'),
            value: horizon,
            choices: [
              for (final option in horizons)
                (option, strings.plural('outlook.ahead', option), null),
            ],
          );
          if (one != null && one != horizon) onHorizon(one);
        },
      ),
      ScopePick(
        label: strings('outlook.bucket'),
        value: strings('grain.${forecast.grain}'),
        onTap: () async {
          final one = await showChoiceSheet<String>(
            context,
            title: strings('outlook.bucket'),
            value: grain,
            choices: [
              (
                '',
                strings('outlook.automaticBucket'),
                grain.isEmpty ? strings('grain.${forecast.grain}') : null,
              ),
              for (final option in grains) (option, strings('grain.$option'), null),
            ],
          );
          if (one != null && one != grain) onGrain(one);
        },
      ),
    ]);
  }

  /// The way it is done, beside how far it missed: another one is another error. Left alone, it is the one that missed least.
  Widget _way(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final chosen = forecast.methods.where((one) => one.id == method).firstOrNull;

    return ScopePick(
      label: strings('outlook.method'),
      value: chosen?.name(arabic) ?? strings('outlook.automatic'),
      onTap: () async {
        final one = await showChoiceSheet<String>(
          context,
          title: strings('outlook.method'),
          value: method,
          choices: [
            ('', strings('outlook.automatic'), null),
            for (final option in forecast.methods)
              (
                option.id,
                option.name(arabic),
                // A method the history is too short for is still offered, with what it would need: that tells the reader
                // what to widen the days to.
                forecast.observations < option.minimumObservations
                    ? strings.plural('outlook.needs', option.minimumObservations)
                    : null,
              ),
          ],
        );
        if (one != null && one != method) onMethod(one);
      },
    );
  }

  /// What is to be known of the line itself, in the order it narrows: what was not measured, what has not ended, what
  /// did not fit on one page, what the fit was moved off, and why nothing could be called unusual.
  List<Caution> _known(Strings strings) {
    final said = [
      strings('outlook.intro'),
      if (forecast.bucketsNotMeasured > 0)
        strings.plural('outlook.gaps', forecast.bucketsNotMeasured),
      for (final note in forecast.notes) ?note[strings.isArabic ? 'ar' : 'en'],
      if (forecast.bucketsIncomplete > 0)
        strings.plural('outlook.incomplete', forecast.bucketsIncomplete),
      if (forecast.bucketsDropped > 0) strings.plural('outlook.dropped', forecast.bucketsDropped),
      ?forecast.projection.excludedText(strings.isArabic),
      ?forecast.noBaseline[strings.isArabic ? 'ar' : 'en'],
    ];
    return [
      Caution(
        title: strings('outlook.aboutTheLine'),
        points: said,
        news: News.calm,
        sign: Signs.info,
      ),
    ];
  }

  Widget _lead(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final projection = forecast.projection;
    final next = projection.available ? projection.points.firstOrNull : null;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Headline(
                // Which figure it is stands in the line over it.
                next == null ? _chosen?.name(arabic) ?? metric : strings('outlook.projected'),
                about: next == null ? null : _on(formats, next.bucket),
              ),
              const SizedBox(height: Space.two),
              if (next != null) ...[
                Figure(_metricOf(next.value, isEstimate: true), size: FigureSize.lead),
                if (next.hasBand)
                  Text(
                    strings('outlook.between', {
                      'low': _printed(context, next.lower),
                      'high': _printed(context, next.upper),
                    }),
                    style: quiet,
                  ),
              ] else ...[
                Text(
                  projection.reasonText(arabic) ?? strings('metric.noData'),
                  style: context.type.titleMedium,
                ),
                // Where nothing could be carried forward another way is what may help, and no piece below asks for it.
                const SizedBox(height: Space.three),
                Align(alignment: AlignmentDirectional.centerStart, child: _way(context)),
              ],
              const SizedBox(height: Space.three),
              ForecastChart(forecast: forecast, waitsForFinger: next != null),
              AboveGrip(grip),
            ],
          );
        },
      ),
    );
  }

  /// How far the way in use has missed on days it had not seen: the measure of how far to lean on the figure over it.
  Widget _howSure(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final projection = forecast.projection;
    final accuracy = projection.accuracy;

    return Tile(
      grip: grip,
      block: (hues) => hues.sky,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Headline(strings('outlook.howSure'))),
            const SizedBox(height: Space.two),
            Text(strings('outlook.mae'), style: context.type.bodySmall),
            if (accuracy?.mae case final String missed when missed.isNotEmpty)
              Figure(_metricOf(missed), size: FigureSize.head)
            else
              Text('—', style: FigureSize.head.style(context)),
            Text(
              '${strings('outlook.folds')}: ${accuracy?.folds ?? 0}',
              style: context.type.bodySmall,
            ),
            // A dash alone would read as a way nobody has checked. The sentence is the server's.
            if (accuracy?.reasonText(arabic) case final String why) ...[
              const SizedBox(height: Space.two),
              Text(why, style: context.type.bodySmall),
            ],
            const SizedBox(height: Space.three),
            Align(alignment: AlignmentDirectional.centerStart, child: _way(context)),
            // The sentence the whole page exists to keep honest.
            if (projection.caveatText(arabic) case final String caveat) ...[
              const SizedBox(height: Space.three),
              Text(caveat, style: context.type.bodyMedium),
            ],
          ],
        ),
      ),
    );
  }

  /// How it was done, and what else was tried: each a line that names the answer and opens on the rest.
  Widget _how(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final projection = forecast.projection;
    final accuracy = projection.accuracy;
    final shared = _shared(arabic);

    return RowPanel(
      children: [
        if (projection.available)
          FoldRow(
            name: strings('outlook.howItWasMade'),
            about: projection.methodName(arabic),
            within: (context) {
              final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  EntryRow(
                    name: strings('outlook.measuredBuckets'),
                    figureText: '${forecast.observations - forecast.bucketsEstimated}',
                  ),
                  if (forecast.bucketsEstimated > 0)
                    EntryRow(
                      name: strings('outlook.estimatedBuckets'),
                      figureText: '${forecast.bucketsEstimated}',
                    ),
                  for (final said in [
                    // What the error is an error in, where that is not one period.
                    ?accuracy?.basisText(arabic),
                    ?projection.methodologyText(arabic),
                    projection.intervalText(arabic) ?? strings('outlook.noBand'),
                    if ((accuracy?.withoutPercentage ?? 0) > 0)
                      strings.plural('outlook.noPercentage', accuracy!.withoutPercentage),
                  ])
                    Text(said, style: quiet),
                ],
              );
            },
          ),
        if (projection.considered.length > 1)
          FoldRow(
            name: strings('outlook.considered'),
            figureText: '${projection.considered.length}',
            within: (context) {
              final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  Text(strings('outlook.consideredNote'), style: quiet),
                  // Where every one was held back for the same reason it is said once.
                  if (shared != null) Text(shared, style: quiet),
                  for (final one in projection.considered)
                    _Tried(
                      name: one.name(arabic),
                      isUsed: one.method == projection.method,
                      error: (one.accuracy?.published ?? false)
                          ? _printed(context, one.accuracy!.mae)
                          : '—',
                      share: one.accuracy?.mape,
                      note: (one.accuracy?.published ?? false) || shared != null
                          ? null
                          : one.accuracy?.reasonText(arabic) ?? strings('outlook.notScored'),
                      length: _lengthOf(one.accuracy),
                    ),
                ],
              );
            },
          ),
      ],
    );
  }

  /// The error of one way against the largest of all, for the length of its bar.
  double? _lengthOf(ForecastAccuracy? accuracy) {
    double? sizeOf(ForecastAccuracy? one) =>
        (one?.published ?? false) ? double.tryParse('${one!.mae}') : null;
    final own = sizeOf(accuracy);
    final most = [for (final one in forecast.projection.considered) ?sizeOf(one.accuracy)]
        .fold(0.0, (most, one) => one > most ? one : most);

    return own == null || most == 0 ? null : own / most;
  }

  Widget _unusual(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final found = forecast.anomalies;

    // Nothing unusual is an answer, and takes one line.
    if (found.isEmpty) {
      return RowPanel(
        children: [
          // What is looked for is said where nothing was found as well: it is what the word unusual means here.
          EntryRow(
            name: strings('outlook.anomalies'),
            about: [strings('outlook.nothingUnusual'), strings('outlook.anomaliesNote')].join(' '),
          ),
        ],
      );
    }

    final isOneWay = found.length > 1 && {for (final one in found) one.direction}.length == 1;

    return RowPanel(
      title: strings('outlook.anomalies'),
      about: [
        if (isOneWay) '${strings('outlook.${found.first.direction}')}.',
        strings('outlook.anomaliesNote'),
      ].join(' '),
      children: [
        for (final one in found)
          EntryRow(
            name: _inRow(formats, one.bucket),
            state: isOneWay
                ? null
                : NewsMark(
                    strings('outlook.${one.direction}'),
                    news: one.direction == 'unusually_low' ? News.critical : News.watch,
                    sign: one.direction == 'unusually_low' ? Signs.south : Signs.north,
                  ),
            about: '${strings('outlook.expected')} ${isolated(_printed(context, one.expected))}',
            figure: Figure(_metricOf(one.observed), marked: false),
            under: '${strings('outlook.gap')} ${isolated(_printed(context, one.deviation))}',
          ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final projection = forecast.projection;

    return PageBody(
      scope: _scope(context),
      cautions: _known(strings),
      pieces: [
        Sides([
          if (projection.available && Gripping.isFor(context))
            Gripping(
              above: (grip) => _lead(context, grip),
              below: (grip) => _howSure(context, grip),
            )
          else ...[
            _lead(context, null),
            if (projection.available) _howSure(context, null),
          ],
          Aside(_unusual(context)),
          if (projection.available || projection.considered.length > 1) Aside(_how(context)),
        ]),
      ],
    );
  }
}

/// One way that was tried: how far it missed on days it had not seen, or why nobody can say.
class _Tried extends StatelessWidget {
  const _Tried({
    required this.name,
    required this.isUsed,
    required this.error,
    required this.share,
    required this.note,
    required this.length,
  });

  final String name;
  final bool isUsed;
  final String error;
  final String? share;

  /// Why it has no figure. Null where it has one.
  final String? note;
  final double? length;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return EntryRow(
      name: isUsed ? '$name (${strings('outlook.chosen')})' : name,
      about: note,
      figureText: error,
      under: share == null ? null : '\u2066$share%\u2069',
      beneath: length == null
          ? null
          : InHue(
              (hues) => isUsed ? hues.violet : hues.mute,
              child: Bullet(value: length, of: 1, high: 6),
            ),
    );
  }
}
