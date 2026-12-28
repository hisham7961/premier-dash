/// How near one legal entity is to each registration limit an approved rule states, wherever it is,
/// deals or sells, and since when it is over one it has passed.
///
/// A figure over a limit is not a duty to register: residency, activities and exemptions decide
/// that, and the page says so wherever a limit was passed. A projected month is an estimate from
/// another question, asked on its own and drawn quieter than what the books measured.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/registration_limits.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../../widgets/own_page.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'legal_rates.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart' show LinkText;
import 'period_words.dart' show windowText;
import 'published_rates.dart' show broughtIn;
import 'risk_words.dart' show amountIn;

class ThresholdsScreen extends StatelessWidget {
  const ThresholdsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.thresholds,
    title: Strings.of(context)('legal.threshold.title'),
    auth: auth,
    filters: filters,
    entity: true,
    regions: (context, subject) => [
      AsyncSection<Map<String, dynamic>>(
        rows: 4,
        panel: true,
        load: () => LegalRepository(auth.api).thresholds(entityId: subject.entityId),
        builder: (context, position) => _Forecast(
          position: position,
          // It is read from the figures of the business, which the page itself does not ask for.
          load: () => auth.user?.closedPart('legal.thresholds', 'forecast') == null
              ? LegalRepository(auth.api).thresholdForecast(entityId: subject.entityId)
              : Future.value(const {}),
          builder: (forecast, {required failed}) => _Limits(
            position: position,
            forecast: forecast,
            forecastFailed: failed,
            link: (address) => legalLink(context, address, auth: auth, filters: filters),
          ),
        ),
      ),
      if (auth.user?.closedPart('legal.thresholds', 'forecast') != null)
        ClosedSection(auth: auth, page: 'legal.thresholds', part: 'forecast'),
      WaysOn([
        if (auth.opens(LegalModule.taxRegistrations))
          (
            title: Strings.of(context)('legal.threshold.openRegistrations'),
            figure: null,
            signal: Signal.none,
            page: () => LegalModule.taxRegistrations.screen(auth, filters),
          ),
      ]),
    ],
  );
}

/// What the page is complete without and better for: when each limit is projected to be reached.
///
/// A question of its own, because a measurement and an extrapolation are not one answer. The limits
/// do not wait for it, and it is asked again whenever they are.
class _Forecast extends StatefulWidget {
  _Forecast({required Map<String, dynamic> position, required this.load, required this.builder})
    : super(key: ObjectKey(position));

  final Future<Map<String, dynamic>> Function() load;
  final Widget Function(Map<String, dynamic>? forecast, {required bool failed}) builder;

  @override
  State<_Forecast> createState() => _ForecastState();
}

class _ForecastState extends State<_Forecast> {
  late final Future<Map<String, dynamic>> _asked = widget.load();

  @override
  Widget build(BuildContext context) => FutureBuilder<Map<String, dynamic>>(
    future: _asked,
    builder: (context, answer) => widget.builder(
      answer.data,
      // A reader who may not see the figures is told so beside the figure.
      failed: switch (answer.error) {
        null => false,
        final ApiException cause => !cause.isForbidden,
        _ => true,
      },
    ),
  );
}

/// What opens an address, or null where it leads nowhere for this reader.
typedef _Link = VoidCallback? Function(String? address);

class _Limits extends StatelessWidget {
  const _Limits({
    required this.position,
    required this.forecast,
    required this.forecastFailed,
    required this.link,
  });

  final Map<String, dynamic> position;
  final Map<String, dynamic>? forecast;
  final bool forecastFailed;
  final _Link link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;

    final data = mapOf(position['data']);
    final meta = mapOf(position['meta']);
    final contested = listOf(data['rules_ambiguous']);
    // Whose books are read: Odoo's, or the entries of a company that is not there.
    final books = mapOf(data['books']);
    final excluded = (data['companies_excluded_unverified'] as num?)?.toInt() ?? 0;

    final limits = RegistrationLimit.all(data, mapOf(forecast?['data']));
    final nearest = limits.isEmpty ? null : RegistrationLimit.nearest(limits);
    final others = [
      for (final limit in limits)
        if (limit != nearest) limit,
    ];
    final leftOut = RegistrationLimit.leftOut(data, strings);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (contested.isNotEmpty) ContestedRules(contested),
        if (nearest == null)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 20),
            child: StateBlock(
              state: LoadState.empty,
              title: strings('legal.threshold.none'),
              body: '${(strings.isArabic ? data['problem_ar'] : null) ?? data['problem'] ?? ''}',
            ),
          )
        else ...[
          _Nearest(limit: nearest, notes: meta, forecastFailed: forecastFailed, link: link),
          if (others.isNotEmpty)
            SectionCard(
              title: strings('legal.threshold.others'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final (index, limit) in others.indexed) ...[
                    if (index > 0) const Divider(),
                    _OtherLimit(limit, link: link),
                  ],
                ],
              ),
            ),
        ],
        for (final said in RegistrationLimit.notSaid(data, strings.isArabic))
          ProseText(said, style: small),
        if (leftOut.isNotEmpty)
          SectionCard(
            title: strings('legal.threshold.leftOut'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final (index, limit) in leftOut.indexed) ...[
                  if (index > 0) const Divider(),
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 11),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: 4,
                      children: [
                        Text(isolated(limit.title), style: Theme.of(context).textTheme.bodyLarge),
                        if (limit.whose case final whose?) Text(whose, style: small),
                        ProseText(limit.why, style: small),
                      ],
                    ),
                  ),
                ],
              ],
            ),
          ),
        ExplainNotes([
          (strings.isArabic ? books['said_ar'] : null) ?? books['said'],
          if (books['read_from'] != 'own_entries')
            strings.plural(
              'legal.frame.companiesCounted',
              (data['companies_counted'] as num?)?.toInt() ?? 0,
            ),
          if (excluded > 0) strings.plural('legal.frame.companiesExcluded', excluded),
          meta['crossing_note'],
          ...?nearest?.method(strings.isArabic),
          mapOf(forecast?['meta'])['estimate_note'],
        ]),
      ],
    );
  }
}

MetricKind _kindOf(RegistrationLimit limit) =>
    limit.isANumber ? MetricKind.count : MetricKind.money;

/// What is measured and over which window, in the server's own name for the figure.
String _measured(Strings strings, RegistrationLimit limit) {
  final name = limit.measured(strings.isArabic) ?? strings('legal.threshold.figure');

  return limit.measuredOver == null
      ? name
      : strings('legal.threshold.over', {
          'figure': name,
          'window': windowText(strings, limit.measuredOver),
        });
}

/// Why the figure is not the whole of it, and how much more there may be.
String _apart(Strings strings, RegistrationLimit limit) => switch (limit.upTo) {
  null => strings('legal.threshold.atLeast'),
  final most => [
    strings('legal.threshold.upTo', {'most': amountIn(strings, most)}),
    ?limit.because(strings.isArabic),
  ].join(' '),
};

/// When the limit is projected to be reached, or why nothing is said about that where the limit has
/// not said it.
String? _outlook(Strings strings, RegistrationLimit limit) {
  final (:month, :monthsExamined, :reason, :reasonAr) = limit.outlook;

  if (month != null) {
    return strings('legal.threshold.reachedIn', {
      'month': isolated(Formats(strings.locale.languageCode).bucket(month, 'month')),
    });
  }
  if (monthsExamined != null) return strings.plural('legal.threshold.notReached', monthsExamined);

  final why = (strings.isArabic ? reasonAr : null) ?? reason;

  return why == limit.reason(strings.isArabic) ? null : why;
}

/// At which day's exchange rate books in another currency were brought into the limit's own.
String? _converted(Strings strings, RegistrationLimit limit) =>
    broughtIn(strings, Formats(strings.locale.languageCode), limit.converted);

/// The tax and the place of a limit, and why it is listed where that place is not the company's own.
String? _whose(Strings strings, RegistrationLimit limit) {
  final said = [?limit.whose(strings), ?limit.whyHere(strings.isArabic)];

  return said.isEmpty ? null : said.join('. ');
}

/// A day of a limit in words: the date, the stretches of days, or why there is none.
String _dayIn(Strings strings, LimitDay day) {
  final formats = Formats(strings.locale.languageCode);

  return switch (day) {
    (on: final on?, key: _, metric: _, times: _, why: _) => isolated(formats.date(on)),
    _ when day.times.isNotEmpty => formats.list([
      for (final time in day.times)
        if (formats.range(time['from'] as String?, time['to'] as String?) case final days?)
          time['from_is_exact'] == true && time['to_is_exact'] == true
              ? days
              : strings('legal.threshold.atLeastFor', {'days': days}),
    ]),
    _ => day.why ?? strings('legal.threshold.noFirstDay'),
  };
}

Widget _stateChip(BuildContext context, LimitState state) => StatusChip(
  Strings.of(context)('legal.threshold.state.${state.name}'),
  tone: switch (state) {
    LimitState.crossed => PremierColors.of(context).warning,
    LimitState.near => PremierColors.of(context).info,
    _ => null,
  },
);

/// The limit this business is nearest to, and how near.
class _Nearest extends StatelessWidget {
  const _Nearest({
    required this.limit,
    required this.notes,
    required this.forecastFailed,
    required this.link,
  });

  final RegistrationLimit limit;

  /// What the server says about a limit that was reached, and about one that is near.
  final Map<String, dynamic> notes;
  final bool forecastFailed;
  final _Link link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final small = theme.textTheme.bodySmall;

    final share = limit.share;
    final outlook = forecastFailed
        ? strings('legal.threshold.outlookFailed')
        : _outlook(strings, limit);
    final window = Formats(strings.locale.languageCode).range(limit.windowFrom, limit.windowTo);
    // The server words one refusal for the figure and for the limit; the figure has said it already.
    final saidByFigure = !limit.atLeast && figureNotes([('', limit.figure)], strings).isNotEmpty;
    final said = switch (limit.state) {
      LimitState.crossed => notes['crossing_note'] as String?,
      LimitState.near => notes['near_note'] as String?,
      _ => saidByFigure ? null : limit.reason(strings.isArabic),
    };

    Widget line(String label, Widget value) => FigureRow(
      start: Text(label, style: theme.textTheme.bodyMedium),
      end: value,
    );

    return LeadFigure(
      label: _measured(strings, limit),
      metric: limit.figure,
      kind: _kindOf(limit),
      answer: [
        if (share != null)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 6,
            children: [
              ProgressBar(percent: share, tone: limit.over ? colors.warning : null),
              ProseText(
                strings(
                  limit.atLeast ? 'legal.threshold.shareAtLeast' : 'legal.threshold.shareUsed',
                  {
                    'share':
                        '${Formats(strings.locale.languageCode).decimal(Decimal.tryParse(share.toStringAsFixed(1)), places: 1)}%',
                  },
                ),
                style: theme.textTheme.bodyMedium?.copyWith(color: colors.text),
              ),
            ],
          ),
        if (limit.atLeast) ProseText(_apart(strings, limit), style: small),
        if (outlook != null)
          Wrap(
            spacing: 8,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              ProseText(outlook, style: small),
              if (limit.outlook.month != null || limit.outlook.monthsExamined != null)
                StatusChip(strings('metric.estimate')),
            ],
          ),
      ],
      scope: [
        Wrap(
          spacing: 10,
          runSpacing: 6,
          alignment: WrapAlignment.spaceBetween,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Text(isolated(limit.title(strings.isArabic) ?? ''), style: theme.textTheme.titleMedium),
            _stateChip(context, limit.state),
          ],
        ),
        if (_whose(strings, limit) case final whose?) ProseText(whose, style: small),
        const SizedBox(height: 2),
        line(strings('legal.threshold.limit'), MetricText(limit.limit, strong: true)),
        if (limit.room case final room?)
          line(
            strings(
              'legal.threshold.${limit.over ? 'passedBy' : 'headroom'}${limit.atLeast ? 'AtLeast' : ''}',
            ),
            MetricText(room, strong: true),
          ),
        if (window != null)
          line(
            strings('legal.threshold.windowLabel'),
            Text(window, style: theme.textTheme.bodyMedium?.copyWith(color: colors.text)),
          ),
        for (final day in limit.days(strings.isArabic)) ...[
          line(strings('legal.threshold.${day.key}'), switch (day.metric) {
            final metric? => MetricText(metric, strong: true),
            _ => ProseText(
              _dayIn(strings, day),
              style: theme.textTheme.bodyMedium?.copyWith(color: colors.text),
            ),
          }),
          // Why it may have been an earlier day, or what else is known of it.
          if (day.on != null && day.why != null) ProseText(day.why!, style: small),
        ],
        if (link(limit.dutyLink) case final open?)
          LinkText(strings('legal.threshold.openDuty'), onTap: open),
        if (limit.packVersion != null)
          Text(
            strings('legal.tax.fromPack', {'version': isolated(limit.packVersion!)}),
            style: small,
          ),
        if (_converted(strings, limit) case final at?) ProseText(at, style: small),
        if (said != null) ProseText(said, style: small),
      ],
    );
  }
}

class _OtherLimit extends StatelessWidget {
  const _OtherLimit(this.limit, {required this.link});

  final RegistrationLimit limit;
  final _Link link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final small = theme.textTheme.bodySmall;

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 11),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          FigureRow(
            start: Text(
              isolated(limit.title(strings.isArabic) ?? ''),
              style: theme.textTheme.bodyMedium?.copyWith(
                color: colors.text,
                fontWeight: FontWeight.w500,
              ),
            ),
            end: _stateChip(context, limit.state),
          ),
          if (_whose(strings, limit) case final whose?) ProseText(whose, style: small),
          ProseText(_measured(strings, limit), style: small),
          FigureRow(
            start: Text(strings('legal.threshold.figure'), style: theme.textTheme.bodyMedium),
            end: MetricText(limit.figure, strong: true, kind: _kindOf(limit)),
          ),
          if (limit.atLeast) ProseText(_apart(strings, limit), style: small),
          FigureRow(
            start: Text(strings('legal.threshold.limit'), style: theme.textTheme.bodyMedium),
            end: MetricText(limit.limit),
          ),
          for (final day in limit.days(strings.isArabic))
            if (day.on != null)
              FigureRow(
                start: Text(
                  strings('legal.threshold.${day.key}'),
                  style: theme.textTheme.bodyMedium,
                ),
                end: Text(
                  _dayIn(strings, day),
                  style: theme.textTheme.bodyMedium?.copyWith(color: colors.text),
                ),
              ),
          if (link(limit.dutyLink) case final open?)
            LinkText(strings('legal.threshold.openDuty'), onTap: open),
          for (final said in [
            limit.reason(strings.isArabic),
            _converted(strings, limit),
            _outlook(strings, limit),
          ])
            if (said != null) ProseText(said, style: small),
        ],
      ),
    );
  }
}
