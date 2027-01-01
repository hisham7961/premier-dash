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
import '../../../models/json.dart';
import '../../../models/registration_limits.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/own_page.dart';
import '../../widgets/primitives.dart' show ProseText, isolated;
import '../../widgets/states.dart';
import 'area_pieces.dart' show LeadsOn, SmallWords, gripped;
import 'compliance_pieces.dart' show LeadWord;
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'legal_rates.dart';
import 'limit_pieces.dart';
import 'market_pieces.dart' show Rights, openAndReturn;
import 'period_words.dart' show windowText;
import 'published_rates.dart' show broughtIn;
import 'risk_words.dart' show amountIn;
import 'tax_pieces.dart' show basesOf, whyMissing;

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
    hasSides: true,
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
            mayRegister: auth.user?.can('tax.manage_registrations') ?? false,
            onRegistrations: auth.opens(LegalModule.taxRegistrations)
                ? () => openAndReturn(context, LegalModule.taxRegistrations.screen(auth, filters))
                : null,
            link: (address) => legalLink(context, address, auth: auth, filters: filters),
          ),
        ),
      ),
      if (auth.user?.closedPart('legal.thresholds', 'forecast') != null)
        ClosedSection(auth: auth, page: 'legal.thresholds', part: 'forecast'),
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
    required this.mayRegister,
    required this.link,
    required this.onRegistrations,
  });

  /// This reader is the one who registers the company.
  final bool mayRegister;

  /// The registrations on record. Null for a reader they stay closed to.
  final VoidCallback? onRegistrations;

  final Map<String, dynamic> position;
  final Map<String, dynamic>? forecast;
  final bool forecastFailed;
  final _Link link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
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

    final registrations = onRegistrations == null
        ? null
        : LeadsOn(strings('legal.threshold.openRegistrations'), onRegistrations);
    // What the figures rest on, whose books were read and at which rate, once for the page.
    final notes = ExplainNotes([
      (strings.isArabic ? books['said_ar'] : null) ?? books['said'],
      if (nearest?.packVersion case final version?)
        strings('legal.tax.fromPack', {'version': isolated(version)}),
      if (nearest != null) ...basesOf(strings, [nearest.figure]),
      if (books['read_from'] != 'own_entries')
        strings.plural(
          'legal.frame.companiesCounted',
          (data['companies_counted'] as num?)?.toInt() ?? 0,
        ),
      if (excluded > 0) strings.plural('legal.frame.companiesExcluded', excluded),
      if (nearest?.state != LimitState.crossed) meta['crossing_note'],
      ...?nearest?.method(strings.isArabic),
      mapOf(forecast?['meta'])['estimate_note'],
    ]);

    return Sides([
      if (nearest == null)
        Tile(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              StateBlock(
                state: LoadState.empty,
                title: strings('legal.threshold.none'),
                body: '${(strings.isArabic ? data['problem_ar'] : null) ?? data['problem'] ?? ''}',
              ),
              ?registrations,
            ],
          ),
        )
      else if (nearest.state == LimitState.unknown &&
          nearest.dutyLink == null &&
          nearest.days(strings.isArabic).isEmpty) ...[
        // Nothing is known of this limit but that it was not compared, which the lead says.
        _Nearest(
          limit: nearest,
          grip: null,
          outlook: forecastFailed
              ? strings('legal.threshold.outlookFailed')
              : _outlook(strings, nearest),
        ),
        if (registrations != null) Tile(child: registrations),
      ] else
        ...gripped(
          context,
          above: (grip) => _Nearest(
            limit: nearest,
            grip: grip,
            outlook: forecastFailed
                ? strings('legal.threshold.outlookFailed')
                : _outlook(strings, nearest),
          ),
          below: (grip) => _Stands(
            limit: nearest,
            grip: grip,
            notes: meta,
            mayRegister: mayRegister,
            openDuty: link(nearest.dutyLink),
            registrations: registrations,
          ),
        ),
      if (contested.isNotEmpty) ContestedRules(contested),
      if (others.isNotEmpty)
        Aside(
          RowPanel(
            title: strings('legal.threshold.others'),
            children: [
              for (final limit in others)
                _OtherLimit(limit, link: link, saidAbove: nearest?.reason(strings.isArabic)),
            ],
          ),
        ),
      if (leftOut.isNotEmpty)
        Aside(
          RowPanel(
            title: strings('legal.threshold.leftOut'),
            children: [
              for (final limit in leftOut)
                EntryRow(
                  name: isolated(limit.title),
                  about: limit.whose,
                  beneath: SmallWords([limit.why]),
                ),
            ],
          ),
        ),
      if (RegistrationLimit.notSaid(data, strings.isArabic).toList() case final said
          when said.isNotEmpty)
        // Alone beside the limit it would hold a whole column for one sentence.
        if (others.isEmpty && leftOut.isEmpty)
          Tile(child: SmallWords(said))
        else
          Aside(Tile(child: SmallWords(said))),
      notes,
    ]);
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

/// Why nothing was compared, said once: the figure that is missing gives its own reason.
Iterable<String> _whyNot(Strings strings, RegistrationLimit limit) {
  final missing = limit.atLeast ? const <String>{} : whyMissing(strings, [limit.figure]);

  return missing.isNotEmpty
      ? missing
      : [if (limit.state == LimitState.unknown) ?limit.reason(strings.isArabic)];
}

String? _shareSaid(Strings strings, RegistrationLimit limit) => switch (limit.share) {
  null => null,
  final share => strings(
    limit.atLeast ? 'legal.threshold.shareAtLeast' : 'legal.threshold.shareUsed',
    {
      'share':
          '${Formats(strings.locale.languageCode).decimal(Decimal.tryParse(share.toStringAsFixed(1)), places: 1)}%',
    },
  ),
};

String _roomName(Strings strings, RegistrationLimit limit) => strings(
  'legal.threshold.${limit.over ? 'passedBy' : 'headroom'}${limit.atLeast ? 'AtLeast' : ''}',
);

/// The limit this business is nearest to: what it has done, and how far that is on the way to the limit.
class _Nearest extends StatelessWidget {
  const _Nearest({required this.limit, required this.grip, required this.outlook});

  final RegistrationLimit limit;
  final Cuts? grip;

  /// When it is projected to be reached, or why nothing is said of that.
  final String? outlook;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final window = Formats(strings.locale.languageCode).range(limit.windowFrom, limit.windowTo);
    final share = _shareSaid(strings, limit);

    return Tile(
      title: isolated(limit.title(strings.isArabic) ?? ''),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (_whose(strings, limit) case final whose?) SmallWords([whose]),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(_measured(strings, limit), style: context.type.bodyMedium),
                if (limit.state == LimitState.unknown && !limit.atLeast)
                  LeadWord(strings('legal.threshold.state.unknown'))
                else
                  Figure(limit.figure, kind: _kindOf(limit), size: FigureSize.lead),
                if (share != null) ProseText(share, style: context.type.titleMedium),
              ],
            ),
            WayToLimit(
              limit,
              high: 52,
              sign: Wrap(
                spacing: Space.one,
                crossAxisAlignment: WrapCrossAlignment.center,
                alignment: WrapAlignment.end,
                children: [
                  Text(strings('legal.threshold.limit'), style: context.type.bodySmall),
                  Figure(limit.limit),
                ],
              ),
            ),
            if (limit.room case final room?)
              EntryRow(name: _roomName(strings, limit), figure: Figure(room)),
            SmallWords([
              if (limit.atLeast) _apart(strings, limit),
              ..._whyNot(strings, limit),
              _converted(strings, limit),
              if (window != null) '${strings('legal.threshold.windowLabel')}: $window',
            ]),
            if (outlook case final said?)
              Wrap(
                spacing: Space.two,
                runSpacing: Space.one,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: [
                  ProseText(said, style: context.type.bodyMedium),
                  if (limit.outlook.month != null || limit.outlook.monthsExamined != null)
                    NewsMark(strings('metric.estimate')),
                ],
              ),
            if (grip != null) AboveGrip(grip),
          ],
        ),
      ),
    );
  }
}

/// How it stands and the days that hang on it, with the way to the duty. On the signal where somebody has to look and
/// this reader is the one who registers.
class _Stands extends StatelessWidget {
  const _Stands({
    required this.limit,
    required this.grip,
    required this.notes,
    required this.mayRegister,
    required this.openDuty,
    required this.registrations,
  });

  final RegistrationLimit limit;
  final Cuts? grip;

  /// What the server says about a limit that was reached, and about one that is near.
  final Map<String, dynamic> notes;
  final bool mayRegister;
  final VoidCallback? openDuty;
  final Widget? registrations;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final days = limit.days(strings.isArabic);
    final isRegistered = days.any((day) => day.key == 'registeredSince');
    final isUrgent =
        days.any((day) => day.key == 'lastDay' && day.on != null) ||
        !isRegistered && const {LimitState.crossed, LimitState.near}.contains(limit.state);
    // The day that counts now is the last of them, and stands large.
    final counts = switch (days.lastOrNull) {
      final day? when day.key == 'lastDay' || day.key == 'registeredSince' => day,
      _ => null,
    };
    final before = [
      for (final day in days)
        if (day != counts) day,
    ];
    final isKnown = limit.state != LimitState.unknown;
    final isSignal = isUrgent && mayRegister;

    return Tile(
      rank: isSignal ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                strings(
                  isKnown || counts == null
                      ? 'legal.threshold.state.${limit.state.name}'
                      : 'legal.threshold.${counts.key}',
                ),
              ),
            ),
            if (before.isNotEmpty)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [for (final day in before) ..._rowsOf(context, strings, day)],
              ),
            if (counts != null)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  if (isKnown)
                    Text(strings('legal.threshold.${counts.key}'), style: context.type.bodyMedium),
                  ProseText(
                    _dayIn(strings, counts),
                    style: counts.on == null
                        ? context.type.bodyLarge
                        : FigureSize.head.words(context),
                  ),
                  if (counts.on != null) SmallWords([counts.why]),
                ],
              ),
            SmallWords([
              switch (limit.state) {
                LimitState.crossed => notes['crossing_note'] as String?,
                LimitState.near => notes['near_note'] as String?,
                _ => null,
              },
            ]),
            if (openDuty case final open?)
              Act(
                strings('legal.threshold.openDuty'),
                kind: isSignal ? ActKind.main : ActKind.usual,
                onPressed: open,
              ),
            ?registrations,
          ],
        ),
      ),
    );
  }
}

/// A day of a limit as a row, with why it may have been another beneath it.
List<Widget> _rowsOf(BuildContext context, Strings strings, LimitDay day) => [
  EntryRow(
    name: strings('legal.threshold.${day.key}'),
    figure: day.metric == null ? null : Figure(day.metric!),
    figureText: day.metric == null && day.on != null ? _dayIn(strings, day) : null,
    beneath: day.metric != null
        ? null
        : SmallWords([day.on == null ? _dayIn(strings, day) : day.why]),
  ),
];

/// Another limit: its figure on the same way, small. What hangs on it opens beneath, and stands open where it was passed.
class _OtherLimit extends StatelessWidget {
  const _OtherLimit(this.limit, {required this.link, required this.saidAbove});

  final RegistrationLimit limit;
  final _Link link;

  /// Why the limit that leads was not compared, which is not said twice.
  final String? saidAbove;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final days = limit.days(strings.isArabic);
    final reason = limit.reason(strings.isArabic);
    final isKnown = limit.state != LimitState.unknown;

    return FoldRow(
      name: isolated(limit.title(strings.isArabic) ?? ''),
      about: _whose(strings, limit),
      isOpen: limit.state == LimitState.crossed,
      state: limit.state == LimitState.under
          ? null
          : NewsMark(
              strings('legal.threshold.state.${limit.state.name}'),
              news: isKnown ? News.watch : News.calm,
            ),
      figure: limit.figure.isAvailable ? Figure(limit.figure, kind: _kindOf(limit)) : null,
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          WayToLimit(limit),
          // Its share, and beside it what the server concluded, which the share alone does not say.
          Wrap(
            spacing: Space.three,
            children: [
              if (_shareSaid(strings, limit) case final share?)
                ProseText(share, style: context.type.bodySmall),
              if (limit.state == LimitState.under)
                Text(strings('legal.threshold.state.under'), style: context.type.bodySmall),
            ],
          ),
          if (!isKnown && reason != saidAbove) SmallWords([reason]),
        ],
      ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          EntryRow(name: strings('legal.threshold.limit'), figure: Figure(limit.limit)),
          for (final day in days)
            if (day.on != null) ..._rowsOf(context, strings, day),
          SmallWords([
            _measured(strings, limit),
            if (limit.atLeast) _apart(strings, limit),
            if (isKnown || reason == saidAbove) reason,
            _converted(strings, limit),
            _outlook(strings, limit),
          ]),
          if (link(limit.dutyLink) case final open?)
            LeadsOn(strings('legal.threshold.openDuty'), open),
        ],
      ),
    );
  }
}
