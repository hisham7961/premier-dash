/// What needs you — ما يستحق الانتباه.
///
/// The same six detectors the web dashboard runs, read through the same endpoint, in the
/// same order. Nothing is computed here: a finding arrives with its title written, its
/// sentence written and its figures already carrying their units, because a handset that
/// formatted a dinar its own way would be a second opinion about money.
///
/// The screen's hardest job is the empty state. An empty list reads as "all is well", so
/// this page never shows one on its own: it says how many checks ran, how many finished,
/// which could not, and which this reader's role does not open. "Nothing found" and "we did
/// not look" are different sentences and both are written here.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/insights.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/figure_text.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';
import 'notice_pieces.dart' show accountLink;

class InsightsScreen extends StatefulWidget {
  const InsightsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<InsightsScreen> createState() => _InsightsScreenState();
}

class _InsightsScreenState extends State<InsightsScreen> {
  final _view = GlobalKey<AsyncViewState<InsightsAnswer>>();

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

  /// Files what the owner decided about a finding, or withdraws it when the same choice is
  /// pressed again.
  Future<void> _decide(Insight insight, String state) async {
    final isDone = insight.decision?.state == state
        ? await withdrawDecision(context, widget.auth, insight)
        : await fileDecision(context, widget.auth, insight, state);
    if (isDone && mounted) await _view.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(strings('insights.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<InsightsAnswer>(
        key: _view,
        skeleton: const PageShape(),
        load: () => widget.auth.intelligence.insights(widget.filters.analyticsQuery),
        builder: (context, answer, state) =>
            _Body(answer: answer, auth: widget.auth, onDecide: _decide),
      ),
    );
  }
}

/// Files what the owner decided about a finding, and says so. True where it was taken.
///
/// What is stored is the finding's identity, never its figures — opening it next week
/// measures the period afresh. A follow-up may carry a date or not, and declining the date
/// files a follow-up without one rather than cancelling the decision.
Future<bool> fileDecision(
  BuildContext context,
  AuthController auth,
  Insight insight,
  String state, {
  VoidCallback? onUndo,
}) async {
  if (insight.periodStart == null || insight.periodEnd == null) return false;
  final strings = Strings.of(context);
  final messenger = ScaffoldMessenger.of(context);

  final followUp = state == 'follow_up' ? await _askForDate(context) : null;
  if (!context.mounted) return false;

  try {
    await auth.intelligence.decide(
      kind: insight.kind,
      subject: insight.subject,
      state: state,
      periodStart: insight.periodStart!,
      periodEnd: insight.periodEnd!,
      companies: insight.companyIds,
      followUpOn: followUp,
    );
    if (context.mounted) {
      toast(context, strings('insights.decision.filed.$state'), on: messenger, onUndo: onUndo);
    }

    return true;
  } on ApiException catch (cause) {
    if (context.mounted) toast(context, cause.message, on: messenger, isRefused: true);

    return false;
  }
}

/// Takes back what was decided about a finding, which is then found again the next time the checks run.
Future<bool> withdrawDecision(BuildContext context, AuthController auth, Insight insight) async {
  final strings = Strings.of(context);
  final messenger = ScaffoldMessenger.of(context);

  try {
    // Withdrawing needs the stored row's id, which a finding does not carry: the book is
    // asked for the row with this finding's own fingerprint.
    final book = await auth.intelligence.decisions();
    final row = book.decisions
        .where((candidate) => candidate.fingerprint == insight.fingerprint)
        .firstOrNull;
    if (row != null) await auth.intelligence.forget(row.id);
    if (context.mounted) toast(context, strings('insights.decision.withdrawn'), on: messenger);

    return true;
  } on ApiException catch (cause) {
    if (context.mounted) toast(context, cause.message, on: messenger, isRefused: true);

    return false;
  }
}

/// Asks for a date to come back on. An empty answer is a follow-up without one, which the
/// book sorts after the dated rows rather than treating as overdue.
Future<String?> _askForDate(BuildContext context) async {
  // The business day, for the same reason the decisions book uses it: `firstDate` is what
  // decides whether today itself can be picked, and a reader in a timezone ahead of the
  // business was offered a "today" the business has not reached.
  final today = Formats.toBusiness(DateTime.now());

  final chosen = await pickDay(
    context,
    title: Strings.of(context)('insights.decision.whenPrompt'),
    act: Strings.of(context)('insights.decision.whenTake'),
    opensOn: today.add(const Duration(days: 7)),
    first: today,
    last: DateTime(today.year + 2, today.month, today.day),
  );

  if (chosen == null) return null;
  final month = '${chosen.month}'.padLeft(2, '0');
  final day = '${chosen.day}'.padLeft(2, '0');
  return '${chosen.year}-$month-$day';
}

class _Body extends StatelessWidget {
  const _Body({required this.answer, required this.auth, required this.onDecide});

  final InsightsAnswer answer;
  final AuthController auth;
  final Future<void> Function(Insight, String) onDecide;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    if (answer.noCompanies) {
      return PageBody(
        pieces: [StateBlock(state: LoadState.forbidden, title: strings('insights.noCompanies'))],
      );
    }

    final formats = Formats(strings.locale.languageCode);
    final (first, rest) = (answer.insights.firstOrNull, answer.insights.skip(1).toList());
    // Looked at and quiet.
    final quiet = !answer.quiet
        ? null
        : Tile(
            block: answer.unavailable.isEmpty ? (hues) => hues.teal : null,
            child: Blank(
              title: strings(
                answer.unavailable.isEmpty ? 'insights.quietTitle' : 'insights.quietPartialTitle',
              ),
              body: strings.plural('insights.quietBody', answer.completed, {
                'n': '${answer.completed}',
              }),
              sign: Signs.check,
            ),
          );
    // What could not be checked. Never folded away: its absence is what lets an empty
    // list read as reassurance.
    final gaps = answer.unavailable.isEmpty && answer.withheld.isEmpty
        ? null
        : Tile(
            title: strings('insights.notCheckedTitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final gap in answer.unavailable)
                  EntryRow(
                    name: strings.or('insights.kind.${gap.kind}', gap.kind),
                    about: gap.explain(strings.locale.languageCode),
                  ),
                // What this account may not read is one reason for all of them, and is said once.
                if (answer.withheld.isNotEmpty)
                  EntryRow(
                    name: formats.list([
                      for (final kind in answer.withheld) strings.or('insights.kind.$kind', kind),
                    ]),
                    about: strings('insights.notPermitted'),
                    lead: const Icon(Signs.lock, size: 18),
                  ),
              ],
            ),
          );
    Widget looked([Cuts? grip]) => _Looked(answer: answer, grip: grip);
    Widget foremost([Cuts? grip]) =>
        _Finding(insight: first!, auth: auth, onDecide: onDecide, isFirst: true, grip: grip);

    return PageBody(
      hasSides: true,
      pieces: [
        Sides([
          if (first == null)
            looked()
          else if (Gripping.isFor(context))
            Gripping(above: looked, below: foremost)
          else ...[
            looked(),
            foremost(),
          ],
          ?quiet,
          // The others wait under it, a line for each, and one opens where it stands.
          if (rest.isNotEmpty)
            Aside(
              Tile(
                title: strings('insights.alsoWaiting'),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final insight in rest)
                      _Finding(insight: insight, auth: auth, onDecide: onDecide),
                  ],
                ),
              ),
            ),
          ?gaps,
        ]),
      ],
    );
  }
}

/// What was looked at, before what was found: it is the frame the findings sit in.
class _Looked extends StatelessWidget {
  const _Looked({required this.answer, this.grip});

  final InsightsAnswer answer;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final notch = grip?.bottomEnd;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      padding: notch == null ? Tile.room : Tile.room.copyWith(bottom: 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Text(
              strings.plural('insights.ranChecks', answer.ran),
              style: context.type.headlineSmall,
            ),
            Text(
              strings('insights.subtitle'),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
            if (answer.urgent + answer.notable > 0)
              CountDots([
                (strings('insights.severity.urgent'), answer.urgent, (hues) => hues.coral),
                (strings('insights.severity.notable'), answer.notable, (hues) => hues.amber),
              ], says: strings('insights.subtitle')),
            Container(
              constraints: BoxConstraints(minHeight: notch?.height ?? 0),
              padding: EdgeInsetsDirectional.only(
                end: notch?.width ?? 0,
                bottom: notch == null ? 0 : 14,
              ),
              alignment: AlignmentDirectional.topStart,
              child: Wrap(
                spacing: Space.four,
                runSpacing: Space.one,
                children: [
                  for (final (count, words, hue) in [
                    (
                      answer.urgent,
                      strings.plural('insights.urgentCount', answer.urgent),
                      (Spectrum hues) => hues.coral,
                    ),
                    (
                      answer.notable,
                      strings.plural('insights.notableCount', answer.notable),
                      (Spectrum hues) => hues.amber,
                    ),
                  ])
                    if (count > 0)
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        spacing: Space.two,
                        children: [
                          HueMark(hue),
                          Flexible(child: Text(words, style: context.type.labelLarge)),
                        ],
                      ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Finding extends StatefulWidget {
  const _Finding({
    required this.insight,
    required this.auth,
    required this.onDecide,
    this.isFirst = false,
    this.grip,
  });

  /// The one to begin with: large, with a drawing of its own, and on the one block of lime where it is urgent.
  final bool isFirst;

  /// The corner taken out of its head for the foot of what leads.
  final Cuts? grip;

  final Insight insight;
  final AuthController auth;
  final Future<void> Function(Insight, String) onDecide;

  @override
  State<_Finding> createState() => _FindingState();
}

/// Figure keys the card does not print, kept in step with `PLUMBING` in `InsightsPage.vue`
/// so the two screens show the owner the same rows.
const _notForTheCard = {
  'customer_id', 'metric', 'grain', 'sort', 'view', 'direction', 'dataset', //
  'basis', 'scenario', 'chain', 'spread_basis',
  // Which budget it was measured against: the title names the company and the line in words.
  'measure',
  'scope',
  'member_key',
  'period_type',
  'cover_basis',
  'ceiling_basis',
  'beyond_forecast',
  'affected_figures',
  // Which of the rates or movements was the greatest: the title and the sentence say it in words.
  'leading_rate',
  'largest_component',
  // Stands behind each amount.
  'currency',
};

/// Figures the server sends bare: these are of a hundred, and those that end in `recurring` are money.
const _ofAHundred = {
  'revenue_churn', 'revenue_churn_before', 'customer_churn', 'customer_churn_before', //
  'net_revenue_retention', 'gross_revenue_retention', 'recurring_change_percent', 'share_of_window',
};
final _isMoney = RegExp(r'(^|_)recurring(_change|_monthly)?$');

/// A value that is a name of the code and no word or figure: `beyond_horizon`, `None`, `True`.
final _isACode = RegExp(r'^(None|True|False|null|[a-z]+(_[a-z0-9]+)+)$');

String _unsigned(String value) => value.replaceAll(RegExp('[-\u2212+]'), '').trim();

class _FindingState extends State<_Finding> {
  bool _method = false;

  Future<void> Function()? _accountOf(BuildContext context, Insight insight) {
    final account = insight.query['connection'];

    return accountLink(
      context,
      account == null ? '${insight.route}' : '${insight.route}?connection=$account',
      widget.auth,
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final insight = widget.insight;
    if (widget.isFirst) {
      return Tile(
        rank: insight.isUrgent ? Rank.signal : Rank.usual,
        grip: widget.grip,
        padding: Tile.room.copyWith(top: widget.grip == null ? null : 0),
        child: Builder(builder: _told),
      );
    }

    return FoldRow(
      lead: _Way(insight.direction, hue: _hue(insight)),
      name: _prose(context, insight.finding),
      about: [
        ?insight.whose,
        strings('insights.severity.${insight.severity}'),
        strings.or('insights.kind.${insight.kind}', insight.kind),
        if (insight.decision case final InsightDecision decided)
          strings.or('insights.decision.is.${decided.state}', decided.state),
      ].join('  ·  '),
      within: _told,
    );
  }

  static HueStep Function(Spectrum hues) _hue(Insight insight) => switch (insight.severity) {
    'urgent' => (hues) => hues.coral,
    'notable' => (hues) => hues.amber,
    _ => (hues) => hues.teal,
  };

  /// A sentence the server composed, with its figures fenced off.
  ///
  /// The detectors isolate the money they write and do not isolate the percentages, so in Arabic "نمت 129.9%" is drawn
  /// with the sign at the wrong end of the number. This puts the same U+2066/U+2069 pair the server uses around
  /// whatever arrived without one; a figure that already has it is left as it came. Only where the card is laid out
  /// right to left: in English the characters would be in every string a reader copies out.
  static String _prose(BuildContext context, String text) =>
      Directionality.of(context) == TextDirection.rtl ? isolateFiguresInProse(text) : text;

  /// A day as every other day of the app is written, a severity in its word, and nothing for the rest.
  static String? _inWords(Strings strings, String value) =>
      RegExp(r'^\d{4}-\d{2}-\d{2}$').hasMatch(value)
      ? Formats(strings.locale.languageCode).date(value)
      : RegExp(r'^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}').hasMatch(value)
      ? Formats(strings.locale.languageCode).dateTime(value)
      : const {'critical', 'high', 'medium', 'low'}.contains(value)
      ? strings('quality.severity.$value')
      : null;

  /// A figure as the sentence over it writes one: its thousands apart, with its currency or its sign.
  String _written(Strings strings, String key, String value) {
    if (_inWords(strings, value) case final said?) return said;
    final bare = RegExp(r'^-?\d+(\.(\d+))?$').firstMatch(value);
    final currency = widget.insight.figures.where((one) => one.key == 'currency').firstOrNull;
    if (bare == null) return value;
    if (_ofAHundred.contains(key)) return '$value%';
    if (!_isMoney.hasMatch(key) || currency == null) return value;

    final places = bare.group(2)?.length ?? 0;
    return '${const MoneyFormat().format(Decimal.tryParse(value)!, decimals: places)} ${currency.value}';
  }

  /// Whether [text] says it already: the same words, the same digits, or the same day written out. What a sentence says
  /// is not said again under it. A count is two digits that stand in a day or a share as well, so these do not count as
  /// saying it, nor does one number that could be [alike] figures.
  static bool _says(String text, String value, {int alike = 1}) {
    final day = RegExp(r'(?<!\d)0?(\d{1,2})\D+(\d{4})(?!\d)').firstMatch(value);
    if (day != null && RegExp(r'^\d{1,2}\s').hasMatch(value)) {
      return RegExp('(?<!\\d)0?${day.group(1)}\\D{1,16}${day.group(2)}').hasMatch(text);
    }
    final digits = RegExp(r'\d[\d,.]*').firstMatch(value)?.group(0);
    if (digits == null) {
      return text.toLowerCase().contains(value.toLowerCase().replaceAll('_', ' '));
    }

    final same = RegExp('(?<![\\d,.])${RegExp.escape(digits)}(?![\\d,]|\\.\\d)');
    if (!RegExp(r'^\d+$').hasMatch(value)) return same.hasMatch(text);
    final counted = text.replaceAll(
      RegExp(r'\d{4}-\d{2}-\d{2}|(?<!\d)\d{1,2}\s+[^\d\s]+\s+\d{4}(?!\d)|\d[\d,.]*\s*[%٪]'),
      ' ',
    );

    return same.allMatches(counted).length >= alike;
  }

  Widget _told(BuildContext context) {
    final strings = Strings.of(context);
    final shades = context.shades;
    final insight = widget.insight;
    final isFirst = widget.isFirst;
    final quiet = context.type.bodySmall?.copyWith(color: shades.text2);

    String prose(String text) => _prose(context, text);

    final drawn = isFirst ? twoAmountsOf(insight) : null;
    // Where the two amounts are drawn, the sentence that says them goes with how it was decided.
    final told = drawn == null ? '${insight.title} ${insight.body}' : insight.title;

    // The figures a reader reads, which is not every figure the finding carries. The rest are
    // the identifiers the drilldown needs, `direction`, the enum behind the arrow and the
    // title, and the names of how it was worked out, which the method says in a sentence:
    // 'unusually_low' and 'records_only' have no spelling in either dictionary and would print
    // as themselves. The payload keeps them for an export. Nor is a figure told twice: what the
    // sentence or the drawing says is not listed again under it.
    final read = [
      for (final one in insight.figures)
        if (!_notForTheCard.contains(one.key) &&
            !_isACode.hasMatch(one.value) &&
            !(drawn != null && _drawn.contains(one.key)) &&
            !_says(
              told,
              _written(strings, one.key, one.value),
              alike: insight.figures
                  .where((other) => other.value == one.value && !_notForTheCard.contains(other.key))
                  .length,
            ))
          one,
    ];
    // The one that leads says three of them; the others come with how it was decided.
    // What was gone over is a word about the check, and what is left is the variance once more under another sign.
    final figures = isFirst && !_method
        ? [
            for (final (at, one) in read.indexed)
              if (!one.key.endsWith('_found') &&
                  !read.take(at).any((before) => _unsigned(before.value) == _unsigned(one.value)))
                one,
          ].take(3).toList()
        : read;

    final kind = Text(
      [
        strings('insights.severity.${insight.severity}'),
        strings.or('insights.kind.${insight.kind}', insight.kind),
      ].join('  ·  '),
      style: quiet,
    );
    final title = Text(prose(insight.finding), style: context.type.headlineSmall);
    final follow = _accountOf(context, insight);
    final mayDecide = insight.periodStart != null && insight.periodEnd != null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (isFirst) ...[
          if (widget.grip == null) kind else BesideGrip(widget.grip, child: kind),
          const SizedBox(height: Space.one),
          title,
          if (insight.whose case final whose?)
            Padding(
              padding: const EdgeInsets.only(top: Space.one),
              child: Text(
                whose,
                textDirection: directionOf(whose),
                textAlign: readersEdge(context),
                style: context.type.labelLarge,
              ),
            ),
        ],
        if (drawn != null)
          Padding(
            padding: const EdgeInsets.only(top: Space.four),
            child: _TwoAmounts(drawn, insight: insight),
          )
        else
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: Text(
              prose(insight.body),
              style: context.type.bodyMedium?.copyWith(color: shades.text2),
            ),
          ),
        if (figures.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: Wrap(
              spacing: Space.five,
              runSpacing: Space.two,
              children: [
                for (final figure in figures)
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(strings.or('insights.figure.${figure.key}', figure.key), style: quiet),
                      // Left to right whichever way the page runs: without the isolation a
                      // currency code or a minus sign lands at the wrong end of the figure.
                      Directionality(
                        textDirection: _inWords(strings, figure.value) == null
                            ? TextDirection.ltr
                            : Directionality.of(context),
                        child: Text(
                          _written(strings, figure.key, figure.value),
                          style: context.type.titleSmall,
                        ),
                      ),
                    ],
                  ),
              ],
            ),
          ),
        if (_method)
          Padding(
            padding: const EdgeInsets.only(top: Space.three),
            child: Text(
              prose(drawn == null ? insight.method : '${insight.body}\n\n${insight.method}'),
              style: quiet,
            ),
          ),
        const SizedBox(height: Space.two),

        // What the owner decided. A finding is a computation; a decision is theirs, and the
        // same choice pressed again withdraws it. Only offered where the finding carries
        // the period and scope the server files a decision against.
        if (isFirst && mayDecide)
          Wrap(
            spacing: Space.two,
            children: [
              for (final (choice, _) in _choices)
                Choice(
                  strings('insights.decision.$choice'),
                  isOn: insight.decision?.state == choice,
                  onChange: (_) => widget.onDecide(insight, choice),
                ),
            ],
          ),
        // On one line where both have room, and under one another where not.
        Wrap(
          alignment: WrapAlignment.spaceBetween,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Wrap(
              children: [
                // A finding about one Odoo account leads to that account.
                if (follow != null) WordLink.on(strings('insights.look'), onPressed: follow),
                WordLink.folds(
                  strings('insights.how'),
                  isOpen: _method,
                  onPressed: () => setState(() => _method = !_method),
                ),
              ],
            ),
            if (!isFirst && mayDecide)
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  for (final (choice, sign) in _choices)
                    Semantics(
                      selected: insight.decision?.state == choice,
                      child: RoundAct(
                        sign,
                        ground: shades.tile.withValues(alpha: 0),
                        isChosen: insight.decision?.state == choice,
                        says: strings('insights.decision.$choice'),
                        onPressed: () => widget.onDecide(insight, choice),
                      ),
                    ),
                ],
              ),
          ],
        ),
        if (insight.decision case final InsightDecision decided when isFirst)
          Text(strings.or('insights.decision.is.${decided.state}', decided.state), style: quiet),
      ],
    );
  }

  static const _choices = [
    ('saved', Signs.bookmark),
    ('follow_up', Signs.clock),
    ('dismissed', Signs.close),
  ];

  /// What the two amounts are drawn with.
  static const _drawn = {'current', 'previous', 'as_at', 'previously_as_at'};
}

/// Which way it went: a filled triangle, or a flag where nothing rose or fell. The word stands in the title beside it.
class _Way extends StatelessWidget {
  const _Way(this.way, {required this.hue});

  final String way;
  final HueStep Function(Spectrum hues) hue;

  @override
  Widget build(BuildContext context) {
    final arrow = switch (way) {
      'up' => '▲',
      'down' => '▼',
      _ => null,
    };
    if (arrow == null) return SignMark(Signs.flag, size: 44, hue: hue);
    final own = hue(context.hues);

    return ExcludeSemantics(
      child: Container(
        width: 44,
        height: 44,
        alignment: Alignment.center,
        decoration: BoxDecoration(
          color: Color.lerp(context.shades.tile, own.hue, 0.2),
          borderRadius: BorderRadius.circular(Corner.small),
        ),
        child: Text(
          arrow,
          textScaler: TextScaler.noScaling,
          style: context.type.headlineSmall?.copyWith(color: own.ink, height: 1),
        ),
      ),
    );
  }
}

final _amount = RegExp(r'^(-?[\d,]+(?:\.\d+)?) [A-Z]{3}$');

/// The two amounts a finding compares, now and before, where it compares two of one currency and neither is below
/// nought.
(Decimal, Decimal)? twoAmountsOf(Insight one) {
  Decimal? amount(String key) {
    final text = one.figures.where((own) => own.key == key).firstOrNull?.value ?? '';
    final found = _amount.firstMatch(text)?.group(1);

    return found == null ? null : Decimal.tryParse(found.replaceAll(',', ''));
  }

  final (now, was) = (amount('current'), amount('previous'));

  return now == null || was == null || now.negative || was.negative ? null : (now, was);
}

/// The two amounts of the first finding, each as the server wrote it over a bar as long as it is.
class _TwoAmounts extends StatelessWidget {
  const _TwoAmounts(this.each, {required this.insight});

  final (Decimal, Decimal) each;
  final Insight insight;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String? of(String key) => insight.figures.where((one) => one.key == key).firstOrNull?.value;
    final (now, was) = (double.parse('${each.$1}'), double.parse('${each.$2}'));
    final most = math.max(now, was);
    Widget bar(String name, String? day, String says, double value, {required bool isNow}) =>
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 6,
          children: [
            Wrap(
              alignment: WrapAlignment.spaceBetween,
              crossAxisAlignment: WrapCrossAlignment.end,
              spacing: Space.three,
              children: [
                Text(
                  [
                    name,
                    if (day != null) Formats(strings.locale.languageCode).date(day),
                  ].join('  ·  '),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
                Text(
                  inOwnOrder(says),
                  textDirection: TextDirection.ltr,
                  style: isNow ? context.type.titleLarge : context.type.titleSmall,
                ),
              ],
            ),
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: FractionallySizedBox(
                widthFactor: most == 0 ? 0.02 : math.max(0.02, value / most),
                child: Container(
                  height: isNow ? 26 : 14,
                  decoration: BoxDecoration(
                    color: isNow ? context.shades.bone : context.shades.text3,
                    borderRadius: BorderRadius.circular(Corner.mark),
                  ),
                ),
              ),
            ),
          ],
        );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        bar(strings('current.now'), of('as_at'), of('current')!, now, isNow: true),
        bar(strings('current.was'), of('previously_as_at'), of('previous')!, was, isNow: false),
      ],
    );
  }
}
