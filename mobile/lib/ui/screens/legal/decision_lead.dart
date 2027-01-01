/// The piece a decision begins with: the figure, the share or the day it is about, how it stands, and how long it has
/// stood so. What grips into it is chosen in [belowOf].
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'company_pieces.dart';
import 'company_words.dart';
import 'compliance_pieces.dart' show RecordName;
import 'decision_dividend.dart';
import 'decision_screen.dart';
import 'law_pieces.dart' show IfAny;
import 'paper_pieces.dart';

/// What grips into the lead of a decision, so that the page does not show it a second time.
enum DecisionBelow { draft, request, replaced, answer, payment, owners, words }

/// The step this reader can take comes first, then what somebody else has to do, then what it says.
DecisionBelow belowOf(CompanyDesk desk, Json act) {
  final dividend = mapOrNull(act['dividend']);
  final isRecorded = act['record_state'] == 'recorded';

  return switch (act) {
    {'record_state': 'drafted'}
        when desk.mayWrite || mapOf(act['asked'])['is_this_version'] == true =>
      DecisionBelow.draft,
    _ when rowsOf(act['requests']).isNotEmpty => DecisionBelow.request,
    _ when isRecorded && desk.mayWrite && standsInPlaceOf(act) => DecisionBelow.replaced,
    _ when isRecorded && mapOf(act['effect'])['state'] == 'awaiting_registration' =>
      DecisionBelow.answer,
    _ when dividend != null && isOverdue(dividend) && mayWritePayment(desk, dividend) =>
      DecisionBelow.payment,
    _ when dividend != null => DecisionBelow.owners,
    _ => DecisionBelow.words,
  };
}

/// It was written to replace one that still stands, which nobody has marked as replaced.
bool standsInPlaceOf(Json act) =>
    !takesBack(act) && mapOf(act['supersedes'])['record_state'] == 'recorded';

double? _amount(Object? value) => double.tryParse('$value');

DateTime? _day(Object? value) => DateTime.tryParse('$value');

/// What the lead of [act] tells already, by the names the server gives it. No piece below says it again.
Set<String> toldInLead(Json act) => {
  if (act['dividend'] != null) ...{'total_amount', 'currency'},
  if (_capital(act) != null) ...{'previous_amount', 'new_amount', 'currency', 'direction'},
  ...?_course(act)?.tells,
  if (_saysDay(act)) _saidDay(act)!,
};

/// What the server calls one of the details of [act].
String _nameIn(Strings strings, Json act, String key) =>
    nameOf(strings, rowsOf(act['details']).where((detail) => detail['key'] == key).firstOrNull) ??
    '';

/// Both amounts of a change of capital, where both are told.
({double was, double now})? _capital(Json act) {
  if (act['kind'] != 'capital_change') return null;
  final said = {for (final detail in rowsOf(act['details'])) detail['key']: detail['value']};
  final (was, now) = (_amount(said['previous_amount']), _amount(said['new_amount']));

  return was == null || now == null || was < 0 || now < 0 || was + now == 0
      ? null
      : (was: was, now: now);
}

/// The day its term ends, else the one it begins or was decided on, is what is left to say: no authority is waited for, and there is no figure in it.
bool _saysDay(Json act) =>
    act['dividend'] == null &&
    _capital(act) == null &&
    act['record_state'] != 'drafted' &&
    mapOf(mapOf(act['meeting'])['represented'])['percentage'] == null &&
    !const {
      'registered',
      'refused',
      'awaiting_registration',
    }.contains(mapOf(act['effect'])['state']) &&
    _saidDay(act) != null;

String? _saidDay(Json act) => _course(act)?.to == 'operative_to'
    ? 'operative_to'
    : const ['operative_from', 'decided_on'].where((key) => _day(act[key]) != null).firstOrNull;

/// The days between which it goes its way, what happened on it, and the day that is looked at: today wherever it lies inside.
typedef _Course = ({
  DateTime from,
  DateTime to,
  String starts,
  String ends,
  List<DateTime> happened,
  DateTime? on,
  DateTime? late,
  Set<String> tells,
});

/// What of the course can be known without words, so that the pieces below can ask what it tells.
({String from, String to, Set<String> tells})? _course(Json act) {
  final dividend = mapOrNull(act['dividend']);
  final proof = rowsOf(act['registrations'])
      .where((one) => one['outcome'] == 'registered' && one['withdrawn_at'] == null)
      .lastOrNull;
  bool runs(Object? from, Object? to) =>
      _day(from) != null && _day(to) != null && _day(to)!.isAfter(_day(from)!);
  final decided = act['decided_on'];

  if (act['record_state'] != 'recorded') return null;
  if (dividend != null && runs(decided, dividend['payable_on'])) {
    // Once the day has passed the line ends today, so the day itself is said below, among what was decided.
    return (
      from: 'decided_on',
      to: 'payable_on',
      tells: {'decided_on', if (!isOverdue(dividend)) 'payment_date'},
    );
  }
  if (proof != null && runs(decided, proof['registered_on'])) {
    return (from: 'decided_on', to: 'registered_on', tells: {'decided_on'});
  }
  if (mapOf(act['effect'])['state'] == 'awaiting_registration' &&
      runs(decided, DateTime.now().toIso8601String())) {
    return (from: 'decided_on', to: 'today', tells: {'decided_on'});
  }
  if (runs(act['operative_from'], act['operative_to'])) {
    return (from: 'operative_from', to: 'operative_to', tells: {'operative_from', 'operative_to'});
  }

  return null;
}

_Course? _courseIn(BuildContext context, Json act) {
  final course = _course(act);
  if (course == null) return null;
  final strings = Strings.of(context);
  final today = DateUtils.dateOnly(DateTime.now());
  final dividend = mapOf(act['dividend']);
  final proofs = [
    for (final one in rowsOf(act['registrations']))
      if (one['withdrawn_at'] == null) one,
  ];
  final registered = proofs.where((one) => one['outcome'] == 'registered').lastOrNull;
  String line(String label, Object? on) => '$label: ${dayIn(strings, on)}';

  _Course made(
    Object? from,
    DateTime to,
    String starts,
    String ends, {
    List<Object?> happened = const [],
    DateTime? on,
    DateTime? late,
  }) => (
    from: _day(from)!,
    to: to,
    starts: starts,
    ends: ends,
    happened: [for (final one in happened) ?_day(one)],
    on: on,
    late: late,
    tells: course.tells,
  );

  final decided = line(strings('legal.governance.decidedOn'), act['decided_on']);

  switch (course.to) {
    case 'payable_on':
      final due = _day(dividend['payable_on'])!;
      final isLate = isOverdue(dividend);
      final paid = [
        for (final owner in rowsOf(dividend['owners']))
          for (final one in rowsOf(owner['payments'])) one['paid_on'],
      ];

      return made(
        act['decided_on'],
        isLate ? today : due,
        decided,
        isLate
            ? strings('legal.shared.today')
            : line(_nameIn(strings, act, 'payment_date'), dividend['payable_on']),
        happened: paid,
        on: !isLate && due.isAfter(today) ? today : null,
        late: isLate ? due : null,
      );
    case 'registered_on':
      return made(
        act['decided_on'],
        _day(registered!['registered_on'])!,
        decided,
        line(strings('legal.decision.proof.registered'), registered['registered_on']),
        happened: [for (final one in proofs) one['filed_on']],
      );
    case 'today':
      return made(
        act['decided_on'],
        today,
        decided,
        strings('legal.shared.today'),
        happened: [for (final one in proofs) one['filed_on']],
        on: today,
      );
  }
  final to = _day(act['operative_to'])!;

  return made(
    act['operative_from'],
    to,
    line(strings('legal.decision.form.from'), act['operative_from']),
    // The day itself is what the lead says large.
    _saysDay(act)
        ? strings('legal.decision.form.to')
        : line(strings('legal.decision.form.to'), act['operative_to']),
    on: today.isAfter(_day(act['operative_from'])!) && today.isBefore(to) ? today : null,
  );
}

/// What the page says first, on black.
class DecidedLead extends StatelessWidget {
  const DecidedLead(this.act, {super.key, this.grip, this.acts = const [], required this.written});

  final Json act;
  final Cuts? grip;

  /// What this decision leads to next, where it is not on the signal.
  final List<RecordAct> acts;
  final Future<void> Function() written;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final standing = decisionStanding(strings, act);
    final stands = RecordFold.stateOf(standing);
    // In order needs no mark, but a decision an authority registered is what a reader comes to make sure of.
    final isLed = _isLedByWord;
    final said = textIn(strings, act['effect']);
    // Its ink is that of the piece it stands on.
    final effect = Builder(
      builder: (context) =>
          ProseText(said, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
    );
    // Beside the corner there is room for one short line; a sentence takes the whole width above it.
    final isShort = said.length <= 40;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            RecordName(
              isolated(decisionTitle(strings, act)),
              about: [
                decisionKind(strings, act),
                // The usual state is one word beside the kind, and no mark.
                if (standing.mark == Mark.none && !isLed) amidLine(standing.label),
              ],
            ),
            ..._answer(context, standing),
            if (!isLed && standing.mark != Mark.none)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: stands ?? NewsMark(standing.label, news: News.good),
              ),
            ?_line(context),
            if (acts.isNotEmpty) ActRow(acts, done: (_) => written()),
            if (isShort)
              AboveGrip(grip, child: effect)
            else ...[
              effect,
              if (grip != null) AboveGrip(grip),
            ],
          ],
        ),
      ),
    );
  }

  bool get _isLedByWord =>
      act['dividend'] == null &&
      _capital(act) == null &&
      mapOf(mapOf(act['meeting'])['represented'])['percentage'] == null &&
      !_saysDay(act);

  /// The way of a draft to the record: written, agreed to by a second person, put on record.
  List<String> get _way {
    final asked = mapOf(act['asked']);
    final isAgreed = asked['is_this_version'] == true && asked['status'] == 'approved';

    return ['done', isAgreed ? 'done' : 'now', isAgreed ? 'now' : 'open'];
  }

  Widget _named(BuildContext context, String name, Widget figure) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.one,
    children: [
      Text(name, style: context.type.bodyMedium?.copyWith(color: context.shades.text2)),
      // No digit of it is broken onto the next line, however large the letters are.
      FittedBox(fit: BoxFit.scaleDown, child: figure),
    ],
  );

  List<Widget> _answer(BuildContext context, Standing standing) {
    final strings = Strings.of(context);

    if (mapOrNull(act['dividend']) case final dividend?) {
      final totals = mapOf(dividend['totals']).isEmpty
          ? mapOf(act['dividend_paid'])
          : mapOf(dividend['totals']);
      final total = Metric.from(dividend['total']);
      final (paid, left) = (Metric.from(totals['paid']), Metric.from(totals['left']));

      return [
        _named(context, strings('legal.dividend.declared'), Figure(total, size: FigureSize.hero)),
        if (paid.isAvailable &&
            total.isAvailable &&
            (_amount(total.raw) ?? 0) > 0 &&
            (_amount(paid.raw) ?? 0) > 0)
          InHue(
            (hues) => hues.teal,
            child: Bullet(value: _amount(paid.raw), of: _amount(total.raw)!, high: Space.five),
          ),
        if (totals.isNotEmpty)
          Pairs([
            (strings('legal.dividend.paid'), Figure(paid)),
            (strings('legal.dividend.left'), Figure(left)),
          ]),
      ];
    }

    if (_capital(act) case final capital?) {
      final details = {for (final detail in rowsOf(act['details'])) detail['key']: detail['value']};
      final isDone = mapOf(act['effect'])['state'] == 'registered';
      final (least, most) = capital.was < capital.now
          ? (capital.was, capital.now)
          : (capital.now, capital.was);
      final currency = '${details['currency'] ?? ''}'.ifAny;
      final direction = rowsOf(act['details'])
          .where((detail) => detail['key'] == 'direction')
          .firstOrNull;

      return [
        _named(
          context,
          [
            _nameIn(strings, act, 'new_amount'),
            if (nameOf(
                  strings,
                  rowsOf(direction?['choices'])
                      .where((choice) => choice['key'] == direction?['value'])
                      .firstOrNull,
                )
                case final way?)
              amidLine(way),
          ].join(strings.isArabic ? '، ' : ', '),
          Digits(
            Decimal.tryParse('${details['new_amount']}'),
            currency: currency,
            style: FigureSize.hero.style(context),
          ),
        ),
        // What was added or taken off stands beside what stays, and is hatched until it has effect in law.
        InHue(
          (hues) => hues.azure,
          child: ShareBand(
            isDone ? [least, most - least] : [least],
            unknown: isDone ? 0 : most - least,
            high: Space.six,
          ),
        ),
        EntryRow(
          name: _nameIn(strings, act, 'previous_amount'),
          figure: Digits(
            Decimal.tryParse('${details['previous_amount']}'),
            currency: currency,
            style: EntryRow.figureStyle(context),
          ),
        ),
      ];
    }

    if (mapOf(mapOf(act['meeting'])['represented'])['percentage'] case final share?) {
      final said = shareText(share) ?? '';
      final name = strings('legal.decision.meeting.represented');
      final places = RegExp(r'\.(\d*[1-9])').firstMatch('$share')?[1]?.length ?? 0;

      return [
        _named(
          context,
          name,
          // Kept with six places; as many are written as say something.
          Digits(
            Decimal.tryParse('$share'),
            unit: '%',
            decimals: places,
            style: FigureSize.hero.style(context),
          ),
        ),
        InHue((hues) => hues.orchid, child: ShareDots(_amount(share) ?? 0, says: '$name: $said')),
      ];
    }

    if (_isLedByWord) {
      return [
        Text(standing.label, style: FigureSize.high.words(context)),
        if (act['record_state'] == 'drafted') WayMarks(_way),
      ];
    }
    final said = _saidDay(act)!;

    return [
      _named(context, switch (said) {
        'decided_on' => strings('legal.governance.decidedOn'),
        'operative_to' => strings('legal.decision.form.to'),
        _ => strings('legal.decision.form.${takesBack(act) ? 'endsFrom' : 'from'}'),
      }, Text(dayIn(strings, act[said]) ?? '', style: FigureSize.high.words(context))),
    ];
  }

  Widget? _line(BuildContext context) {
    final course = _courseIn(context, act);
    if (course == null) return null;
    final isAwaited = mapOf(act['effect'])['state'] == 'awaiting_registration';

    return InHue(
      (hues) => isAwaited ? hues.amber : hues.teal,
      child: LifeLine(
        from: course.from,
        to: course.to,
        starts: course.starts,
        ends: course.ends,
        happened: course.happened,
        on: course.on,
        late: course.late,
      ),
    );
  }
}
