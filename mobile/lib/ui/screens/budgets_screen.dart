/// Budgets — الموازنات. V3 §37 on the handset.
///
/// Two columns of one row: what you planned, against what the ledger recorded. The screen's
/// only real job is keeping the two from being read as the same kind of number, so:
///
///  - The plan is labelled as the owner's own, never as an accounting figure, and the
///    server's standing sentence about that is one line under the figures that lead.
///  - "Expected by today" is straight-line — what share of the period has passed — and is
///    badged as the estimate it is, beside the plan rather than in place of it.
///  - A year shows how many of its periods carry a plan at all, because a year with one month
///    budgeted is being compared against one month.
///  - Over and under are not good and bad. A figure you SPEND against is favourable when it
///    is under; one you EARN against is favourable when it is over. The server decides which,
///    and the screen prints the word as well as the colour.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/budgets.dart';
import '../../models/metric.dart';
import '../../models/papers.dart' show amidLine;
import '../../state/app_state.dart';
import '../widgets/primitives.dart';
import '../kit/kit.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';
import 'legal/legal_links.dart';
import 'record_news.dart';

class BudgetsScreen extends StatefulWidget {
  const BudgetsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<BudgetsScreen> createState() => _BudgetsScreenState();
}

class _BudgetsScreenState extends State<BudgetsScreen> {
  final _view = GlobalKey<AsyncViewState<BudgetBook>>();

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

  bool get _mayOpenLegalCosts => [
    'finance.view_expenses',
    'legal.view_financial_exposure',
  ].every((one) => widget.auth.user?.can(one) ?? false);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(
        title: Text(strings('budgets.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<BudgetBook>(
        key: _view,
        skeleton: const PageShape(hasDrawing: true),
        load: () => widget.auth.targets.budgets(widget.filters.analyticsQuery),
        builder: (context, book, state) => _Body(
          book: book,
          opens: (link) => legalLink(context, link, auth: widget.auth, filters: widget.filters),
          // The page on which the one for legal and compliance costs is set and changed.
          legalCosts: _mayOpenLegalCosts
              ? legalLink(
                  context,
                  '/legal/controls/legal_cost_forecast',
                  auth: widget.auth,
                  filters: widget.filters,
                )
              : null,
        ),
      ),
    );
  }
}

class _Body extends StatelessWidget {
  const _Body({required this.book, required this.opens, this.legalCosts});

  final BudgetBook book;

  /// Leads to an address of this app. Null where it is not this reader's.
  final VoidCallback? Function(String link) opens;

  /// Opens the page of legal costs. Null for whoever may not open it.
  final VoidCallback? legalCosts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(Localizations.localeOf(context).languageCode);

    if (book.rows.isEmpty) {
      return PageBody(
        pieces: [
          Tile(
            child: Blank(
              title: strings('budgets.emptyTitle'),
              body: strings('budgets.emptyBody'),
              act: legalCosts == null
                  ? null
                  : Act(strings('budgets.legalCosts'), kind: ActKind.main, onPressed: legalCosts),
            ),
          ),
        ],
      );
    }

    // What is past its plan first, then what is close to it, and the rest as the server has them.
    final rows = [
      for (final urgent in const ['over', 'at_risk', null])
        for (final row in book.rows)
          if (switch (_now(row)?.status) {
                final String said when said == 'over' || said == 'at_risk' => said,
                _ => null,
              } ==
              urgent)
            row,
    ];
    final first = rows.first;
    final now = _now(first);
    final others = [
      for (final period in first.periods)
        if (period != now) period,
    ];
    final isOfOne = {for (final row in rows) row.subject.companyId}.length == 1;
    bool isNamed(BudgetRow row) => !isOfOne || row.subject.scope != 'company';
    VoidCallback? setOn(BudgetRow row) => row.subject.isLegalCosts ? legalCosts : null;

    Widget lead(Cuts? grip) =>
        _Lead(row: first, period: now, grip: grip, opens: opens, onOpen: setOn(first));
    Widget year(Cuts? grip) => _YearBlock(year: first.year!, grip: grip);

    return PageBody(
      // The sentence that keeps a plan from being read as a record stands with what the page compares, under the lead.
      cautions: [
        Caution(
          title: strings('budgets.subtitle'),
          news: News.calm,
          sign: Signs.info,
          points: [
            for (final warning in book.warnings) ?warning.text(arabic),
            if (rows.any((row) => (row.year?.periodsBudgeted ?? 0) > 0))
              strings('budgets.yearPartial'),
          ],
        ),
      ],
      pieces: [
        Sides([
          if (first.year != null && Gripping.isFor(context))
            Gripping(above: lead, below: year)
          else ...[
            lead(null),
            if (first.year != null) year(null),
          ],
          if (others.isNotEmpty)
            Aside(
              RowPanel(
                title: first.subject.measureText(arabic),
                children: [
                  for (final period in others)
                    _PeriodRow(period: period, subject: first.subject, opens: opens),
                ],
              ),
            ),
          if (rows.length > 1)
            Aside(
              RowPanel(
                children: [
                  for (final row in rows.skip(1))
                    _PlanRow(row: row, opens: opens, isNamed: isNamed(row), onOpen: setOn(row)),
                ],
              ),
            ),
          if (book.syncedAt case final String at)
            Text(
              strings('budgets.synced', {'at': formats.dateTime(at)}),
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
        ]),
      ],
    );
  }
}

/// The period a plan is in: the last one that has begun.
BudgetPeriod? _now(BudgetRow row) {
  BudgetPeriod? found;
  for (final one in row.periods) {
    if (one.window.isFuture) continue;
    if (found == null || (one.window.start ?? '').compareTo(found.window.start ?? '') > 0) {
      found = one;
    }
  }
  return found ?? row.periods.firstOrNull;
}

/// Met and on track are what a budget is supposed to do, so they are words and no more. The two that are not are the
/// reason anybody opens this screen.
News _newsOf(String status) => switch (status) {
  'at_risk' => News.watch,
  'over' => News.critical,
  _ => News.calm,
};

NewsMark _markOf(Strings strings, String status) =>
    NewsMark(strings.or('budgets.status.$status', status), news: _newsOf(status));

/// On a row only what is news has a mark; the rest is a word on its quiet line.
NewsMark? _newsMark(Strings strings, String status) =>
    _newsOf(status) == News.calm ? null : _markOf(strings, status);

String? _usual(Strings strings, String status) =>
    _newsOf(status) == News.calm ? strings.or('budgets.status.$status', status) : null;

/// The matter of a plan as it stands: past it, close to it, in order.
HueStep _hueOf(Spectrum hues, String status) => switch (status) {
  'over' => hues.coral,
  'at_risk' => hues.amber,
  'met' || 'on_track' => hues.teal,
  _ => hues.mute,
};

/// A whole month, quarter or year by its name; any other stretch by its two days.
String _when(Formats formats, BudgetWindow window, String type) {
  final from = DateTime.tryParse(window.start ?? '');
  final to = DateTime.tryParse(window.end ?? '');
  final months = switch (type) {
    'month' => 1,
    'quarter' => 3,
    'year' => 12,
    _ => 0,
  };
  final isWhole =
      from != null &&
      to != null &&
      months > 0 &&
      from.day == 1 &&
      (from.month - 1) % months == 0 &&
      to == DateTime(from.year, from.month + months, 0);

  return isWhole
      ? formats.bucket(window.start, type)
      : '${isolated(formats.date(window.start ?? ''))} – ${isolated(formats.date(window.end ?? ''))}';
}

/// How much of the plan there is, in percent. For a length alone: what is written comes from the server.
double? _shareOf(BudgetPeriod period) => switch (period.share?.raw) {
  null => null,
  final said => double.tryParse('$said'),
};

/// Where an even pace would stand today, for the mark on a drawing.
double? _paceOf(BudgetPeriod period) => period.window.isComplete || period.window.daysTotal == 0
    ? null
    : period.window.daysElapsed / period.window.daysTotal * 100;

String? _ofPlan(Strings strings, BudgetPeriod period) => switch (period.share?.raw) {
  null => null,
  final said => strings('budgets.ofPlan', {'percent': said}),
};

/// Why what was reached is not known, in the words of the reason the server gave.
String? _whyUnknown(Strings strings, BudgetPeriod period) => period.actual.isAvailable
    ? null
    : period.actual.reasonText(strings.isArabic, strings.or, strings('metric.unavailable'));

String? _elapsed(Strings strings, BudgetWindow window) => window.isComplete
    ? strings('budgets.periodComplete')
    : window.daysTotal > 0
    ? strings('budgets.daysElapsed', {'elapsed': window.daysElapsed, 'total': window.daysTotal})
    : null;

/// How far something is from its plan, and whether that is welcome. The server says which: over and under are not
/// good and bad, so the sign colours nothing.
class _Distance extends StatelessWidget {
  const _Distance({required this.name, required this.metric, this.isWelcome, this.isInked = false});

  final String name;
  final Metric metric;
  final bool? isWelcome;

  /// On a block of colour, which has one ink.
  final bool isInked;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final tone = switch (isWelcome) {
      _ when isInked || !metric.isAvailable => null,
      true => context.shades.inflow,
      false => context.shades.outflow,
      null => null,
    };

    return EntryRow(
      name: name,
      about: whyUnknown(strings, metric),
      figure: Column(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Figure(metric, signed: true, tone: tone, marked: false),
          if (isWelcome case final bool said when metric.isAvailable)
            Text(
              strings(said ? 'budgets.favourable' : 'budgets.unfavourable'),
              style: context.type.bodySmall?.copyWith(color: tone),
            ),
        ],
      ),
    );
  }
}

/// The plan that is furthest from what it should be, or the first: what was reached in the period that runs, how
/// often the plan fits into it, and how far that is from the plan.
class _Lead extends StatelessWidget {
  const _Lead({
    required this.row,
    required this.period,
    required this.grip,
    required this.opens,
    this.onOpen,
  });

  final BudgetRow row;
  final BudgetPeriod? period;
  final Cuts? grip;
  final VoidCallback? Function(String link) opens;
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final subject = row.subject;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => _hueOf(hues, period?.status ?? 'unknown'),
        child: Builder(
          builder: (context) {
            final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Headline(
                  subject.measureText(arabic),
                  about: formats.facts([
                    subject.subjectText(arabic),
                    if (period case final BudgetPeriod one)
                      _when(formats, one.window, subject.periodType),
                  ]),
                  beside: period == null ? null : _markOf(strings, period!.status),
                ),
                if (period case final BudgetPeriod one) ...[
                  const SizedBox(height: Space.three),
                  Text(strings('budgets.actual'), style: quiet),
                  Figure(one.actual, size: FigureSize.lead),
                  if (_whyUnknown(strings, one) case final String why) Text(why, style: quiet),
                  if (_shareOf(one) case final double share) ...[
                    const SizedBox(height: Space.three),
                    Capsules(share, pace: _paceOf(one), says: _ofPlan(strings, one)!, high: 40),
                    const SizedBox(height: Space.one),
                    Text(
                      formats.facts([
                        _ofPlan(strings, one),
                        amidLine(_elapsed(strings, one.window)),
                      ]),
                      style: quiet,
                    ),
                  ] else if (_elapsed(strings, one.window) case final String said)
                    Text(said, style: quiet),
                  const SizedBox(height: Space.two),
                  _PeriodFacts(period: one, of: subject.measureText(arabic), opens: opens),
                ],
                if (onOpen != null)
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: WordLink.on(strings('budgets.legalCosts'), onPressed: onOpen),
                  ),
                AboveGrip(
                  grip,
                  child: switch (period?.version) {
                    final BudgetVersionOf version => _VersionOf(version, opens: opens),
                    null => null,
                  },
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}

/// A plan beside what was measured, and what each of them rests on.
class _PeriodFacts extends StatelessWidget {
  const _PeriodFacts({
    required this.period,
    required this.of,
    required this.opens,
    this.isWhole = false,
  });

  final BudgetPeriod period;

  /// What the plan is for: by this name its measured figure says that it is an estimate, for "actual" would deny it.
  final String of;
  final VoidCallback? Function(String link) opens;

  /// How much of the period is over and which version holds are said here too: nothing over it does.
  final bool isWhole;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        EntryRow(
          name: strings('budgets.planned'),
          about: whyUnknown(strings, period.budget),
          figure: Figure(period.budget, marked: false),
        ),
        // Once a period is over, what was to be there by today is the plan itself.
        if (period.expectedToDate case final Metric expected
            when !period.window.isComplete || expected.raw != period.budget.raw)
          EntryRow(
            name: strings('budgets.expectedToDate'),
            about: whyUnknown(strings, expected),
            figure: Figure(expected, marked: false),
          ),
        _Distance(
          name: strings('budgets.variance'),
          metric: period.variance,
          isWelcome: period.favourable,
        ),
        if (isWhole)
          if (_elapsed(strings, period.window) case final String said) Text(said, style: quiet),
        Basis([
          (of, period.actual),
          if (period.expectedToDate case final Metric expected)
            (strings('budgets.expectedToDate'), expected),
        ]),
        if (period.note case final String note) Text(note, style: quiet),
        if (isWhole && period.version != null) _VersionOf(period.version!, opens: opens),
      ],
    );
  }
}

/// Which version of the plan this is held against, with the way to all of them.
class _VersionOf extends StatelessWidget {
  const _VersionOf(this.version, {required this.opens});

  final BudgetVersionOf version;
  final VoidCallback? Function(String link) opens;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(switch (version.approvedAt) {
          final String at => strings('budgets.version', {
            'number': version.number,
            'day': formats.dayInList(at),
          }),
          null => strings('budgets.versionWasThere', {'number': version.number}),
        }, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
        if (opens(version.link) case final open?)
          WordLink.on(strings('budgets.versions'), onPressed: open),
      ],
    );
  }
}

/// Where the year ends if it goes on like this, against the periods that carry a plan.
class _YearBlock extends StatelessWidget {
  const _YearBlock({required this.year, required this.grip});

  final BudgetYear year;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      block: switch (year.forecastFavourable) {
        true => (hues) => hues.teal,
        false => (hues) => hues.coral,
        null => (hues) => hues.sky,
      },
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(
              grip,
              child: Headline(strings('budgets.yearTitle', {'year': year.fiscalYear})),
            ),
            const SizedBox(height: Space.two),
            _YearFacts(year: year, isInked: true),
          ],
        ),
      ),
    );
  }
}

class _YearFacts extends StatelessWidget {
  const _YearFacts({required this.year, this.isInked = false});

  final BudgetYear year;
  final bool isInked;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final forecast = year.forecast;
    double? sizeOf(Metric? one) => double.tryParse('${one?.raw}');
    final plan = sizeOf(year.budget);
    final done = sizeOf(year.actualToDate);
    final ends = sizeOf(forecast);
    final most = [?plan, ?done, ?ends].fold(0.0, (most, one) => one > most ? one : most);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (forecast != null)
          if (isInked) ...[
            Text(strings('budgets.yearForecast'), style: context.type.bodySmall),
            Figure(forecast, size: FigureSize.head, marked: false),
            if (whyUnknown(strings, forecast) case final why?)
              Text(why, style: context.type.bodySmall),
          ] else
            EntryRow(
              name: strings('budgets.yearForecast'),
              about: whyUnknown(strings, forecast),
              figure: Figure(forecast, marked: false),
            ),
        // What is there is whole, what the rest of the year would bring is hatched, and the mark is the plan.
        if (isInked && ends != null && most > 0) ...[
          const SizedBox(height: Space.two),
          Stack(
            children: [
              Bullet(value: ends, of: most, goal: plan, isNotYet: true),
              if (done != null) Bullet(value: done, of: most, goal: plan),
            ],
          ),
          const SizedBox(height: Space.one),
        ],
        // A year that is over ends where it stands.
        if (year.actualToDate case final Metric reached
            when !reached.isAvailable || reached.raw != forecast?.raw)
          EntryRow(
            name: strings('budgets.yearActual'),
            about: whyUnknown(strings, reached),
            figure: Figure(reached, marked: false),
          ),
        if (year.budget case final Metric planned)
          EntryRow(
            name: strings('budgets.yearPlanned'),
            about: whyUnknown(strings, planned),
            figure: Figure(planned, marked: false),
          ),
        if (year.forecastVariance case final Metric away)
          _Distance(
            name: strings('budgets.yearForecastVariance'),
            metric: away,
            isWelcome: year.forecastFavourable,
            isInked: isInked,
          ),
        Text(
          strings('budgets.yearSubtitle', {
            'periods': year.periodsBudgeted,
            'elapsed': year.daysElapsed,
            'total': year.daysTotal,
          }),
          style: context.type.bodySmall,
        ),
        Basis([
          if (forecast != null) (strings('budgets.yearForecast'), forecast),
          // What a year has reached is an estimate as well where its months are.
          if (year.actualToDate case final Metric reached when reached.raw != forecast?.raw)
            (strings('budgets.yearActual'), reached),
        ]),
      ],
    );
  }
}

/// The bar of a period: all of it is the plan or, where more was reached, that, with a mark where the plan ends.
Widget? _bar(BudgetPeriod period) => switch (_shareOf(period)) {
  null => null,
  final share => InHue(
    (hues) => _hueOf(hues, period.status),
    child: Bullet(value: share, of: share > 100 ? share : 100, goal: 100, high: 8),
  ),
};

/// Another plan: how it stands now, and under it the rest of what is known of it.
class _PlanRow extends StatelessWidget {
  const _PlanRow({required this.row, required this.opens, required this.isNamed, this.onOpen});

  final BudgetRow row;
  final VoidCallback? Function(String link) opens;

  /// Whose it is, or what in it, is said: not where every plan is of the one company the lead names.
  final bool isNamed;
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final subject = row.subject;
    final now = _now(row);

    return FoldRow(
      name: subject.measureText(arabic),
      about: formats.facts([
        if (now != null) ?_usual(strings, now.status),
        if (isNamed) subject.subjectText(arabic),
        if (now != null) _when(formats, now.window, subject.periodType),
      ]),
      state: now == null ? null : _newsMark(strings, now.status),
      figure: now == null ? null : Figure(now.actual),
      under: now == null ? null : _ofPlan(strings, now) ?? _whyUnknown(strings, now),
      beneath: now == null ? null : _bar(now),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (now != null)
            _PeriodFacts(period: now, of: subject.measureText(arabic), opens: opens, isWhole: true),
          for (final period in row.periods)
            if (period != now) _PeriodRow(period: period, subject: subject, opens: opens),
          if (row.year case final BudgetYear year) ...[
            Headline(strings('budgets.yearTitle', {'year': year.fiscalYear})),
            _YearFacts(year: year),
          ],
          if (onOpen != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(strings('budgets.legalCosts'), onPressed: onOpen),
            ),
        ],
      ),
    );
  }
}

/// Another period of the same plan.
class _PeriodRow extends StatelessWidget {
  const _PeriodRow({required this.period, required this.subject, required this.opens});

  final BudgetPeriod period;
  final BudgetSubject subject;
  final VoidCallback? Function(String link) opens;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

    return FoldRow(
      name: _when(formats, period.window, subject.periodType),
      about: _usual(strings, period.status),
      state: _newsMark(strings, period.status),
      figure: Figure(period.actual),
      under: _ofPlan(strings, period) ?? _whyUnknown(strings, period),
      beneath: _bar(period),
      within: (context) => _PeriodFacts(
        period: period,
        of: subject.measureText(strings.isArabic),
        opens: opens,
        isWhole: true,
      ),
    );
  }
}
