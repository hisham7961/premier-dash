/// The parts of one case: its two sides against each other, the two records that are asked to be one, what was kept
/// back on the way, what is tied to it, what it could be and what happened.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../strategy/parts/lights.dart' show LargeSentence;
import '../links/match_parts.dart' show Reasons, saidBy;
import 'money_parts.dart';

double? _sized(Object? amount) =>
    amount == null ? null : double.tryParse('${mapOf(amount)['value']}')?.abs();

/// What was expected and what was seen, from the middle outward on one scale. What one side lacks is hatched at its
/// end: coral where it is missing, azure where it came and nobody expected it, aqua where it is only on its way.
class BothSides extends StatelessWidget {
  const BothSides(this.one, {super.key});

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (expected, observed) = (_sized(one['expected']) ?? 0, _sized(one['observed']) ?? 0);
    final most = math.max(expected, observed);
    Widget side(String key, {required bool isFirst}) => Expanded(
      child: Column(
        crossAxisAlignment: isFirst ? CrossAxisAlignment.end : CrossAxisAlignment.start,
        children: [
          Text(moneySay(strings, key), style: context.type.bodySmall),
          if (one[key] == null)
            Text(moneySay(strings, 'none'), style: context.type.titleSmall)
          else
            FittedBox(
              fit: BoxFit.scaleDown,
              child: Figure(Metric.from(one[key]), size: FigureSize.row),
            ),
        ],
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (most > 0)
          ExcludeSemantics(
            child: CustomPaint(
              painter: _Facing(context, expected / most, observed / most, switch (mapOf(
                one['state'],
              )['key']) {
                'explained' => context.hues.aqua,
                'settled' || 'accepted' => context.hues.teal,
                _ => expected < observed ? context.hues.azure : context.hues.coral,
              }, isTurned: Directionality.of(context) == TextDirection.rtl),
              size: const Size(double.infinity, 52),
            ),
          ),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.six,
          children: [side('expected', isFirst: true), side('observed', isFirst: false)],
        ),
      ],
    );
  }
}

class _Facing extends Painted {
  _Facing(super.context, this.expected, this.observed, this.gap, {required this.isTurned})
    : there = context.hues.azure.hue,
      middle = context.shades.line;

  final double expected;
  final double observed;
  final HueStep gap;
  final Color there;
  final Color middle;
  final bool isTurned;

  @override
  List<Object?> get drawn => [expected, observed, gap, there, isTurned];

  @override
  void paint(Canvas canvas, Size size) {
    const apart = 5.0;
    const corner = Radius.circular(Corner.small);
    final half = size.width / 2 - apart;
    void side(double share, {required bool isLeft}) {
      Rect lane(double from, double to) => isLeft
          ? Rect.fromLTRB(half - to * half, 6, half - from * half, size.height - 6)
          : Rect.fromLTRB(
              size.width - half + from * half,
              6,
              size.width - half + to * half,
              size.height - 6,
            );
      if (share > 0) {
        canvas.drawRRect(RRect.fromRectAndRadius(lane(0, share), corner), Paint()..color = there);
      }
      final from = share == 0 ? 0.0 : share + 3 / half;
      if (share < 1) {
        // A difference too small to be seen on this scale keeps a mark all the same.
        final area = RRect.fromRectAndRadius(
          lane(math.min(from, 1 - 4 / half), 1),
          Radius.circular(math.min(Corner.small, math.max(2, (1 - share) * half / 3))),
        );
        canvas.drawRRect(area, Paint()..color = gap.hue.withValues(alpha: 0.22));
        hatch(canvas, area, color: gap.hue);
      }
    }

    side(isTurned ? observed : expected, isLeft: true);
    side(isTurned ? expected : observed, isLeft: false);
    canvas.drawRRect(
      RRect.fromLTRBR(
        size.width / 2 - 1,
        0,
        size.width / 2 + 1,
        size.height,
        const Radius.circular(1),
      ),
      Paint()..color = middle,
    );
  }
}

/// Two records nobody has said to be one yet, on a thread that is still broken, with what speaks for them and against.
class AskedTie extends StatelessWidget {
  const AskedTie(this.tie, {super.key, required this.about, this.difference});

  final Json tie;
  final Json about;

  /// What the case is about: the tie says its own amount where that is another.
  final Object? difference;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final other = otherOf(tie, about);
    final rate = rateSaid(context, tie);
    final amount = amountSaid(strings, tie['amount'] ?? other['amount']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            CustomPaint(
              painter: _Thread(context, isTurned: Directionality.of(context) == TextDirection.rtl),
              child: Padding(
                padding: const EdgeInsetsDirectional.only(start: Space.six),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(sideName(strings, about), style: context.type.titleMedium),
                    const SizedBox(height: Space.four),
                    Text(sideName(strings, other), style: context.type.titleMedium),
                  ],
                ),
              ),
            ),
            Padding(
              padding: const EdgeInsetsDirectional.only(start: Space.six),
              child: Text(
                together(strings, [
                  if (amount != amountSaid(strings, difference)) amount,
                  placeAndDay(context, other),
                ]),
                style: context.type.bodySmall,
              ),
            ),
          ],
        ),
        Reasons(evidenceOf(tie['for']), flows: true),
        if (rowsOf(tie['against']).isNotEmpty)
          Reasons(evidenceOf(tie['against']), against: true, flows: true),
        if (rate != null) Text(rate, style: context.type.bodySmall),
      ],
    );
  }
}

/// A bead beside the first line and one beside the last, and a broken line between them.
class _Thread extends Painted {
  _Thread(super.context, {required this.isTurned}) : ink = context.shades.text;

  final Color ink;
  final bool isTurned;

  @override
  List<Object?> get drawn => [ink, isTurned];

  @override
  void paint(Canvas canvas, Size size) {
    final x = isTurned ? size.width - 8 : 8.0;
    final (first, last) = (Offset(x, 12), Offset(x, size.height - 12));
    final paint = Paint()
      ..color = ink
      ..strokeWidth = 2
      ..strokeCap = StrokeCap.round;
    for (var y = first.dy + 11; y < last.dy - 9; y += 6) {
      canvas.drawLine(Offset(x, y), Offset(x, y + 2), paint);
    }
    for (final at in [first, last]) {
      canvas.drawCircle(at, 6, Paint()..color = ink);
    }
  }
}

/// From what was taken in down to what was expected, each part hanging where the one before it ended. Where nobody
/// says what was taken in, there is nothing to hang from and the parts are rows.
class KeptBack extends StatelessWidget {
  const KeptBack(this.one, {super.key});

  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => moneySay(strings, key);
    final gross = one['gross'] == null ? null : Metric.from(one['gross']);
    final way = rowsOf(one['way']);
    if (gross?.decimal == null) {
      return RowPanel(
        title: t('wayTitle'),
        foot: ProseText(t('lessOf')),
        children: [
          for (final part in way)
            EntryRow(name: titleIn(strings, part), figure: Figure(Metric.from(part['amount']))),
        ],
      );
    }
    final expected = one['expected'] == null ? null : Metric.from(one['expected']);

    var left = double.tryParse('${mapOf(one['gross'])['value']}') ?? 0;
    final whole = math.max(left, 1.0);
    Widget line(String name, Metric amount, double from, double to, {bool isPart = false}) =>
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            Row(
              spacing: Space.three,
              children: [
                Expanded(
                  child: Text(
                    name,
                    style: isPart ? context.type.bodyMedium : context.type.titleSmall,
                  ),
                ),
                Figure(amount),
              ],
            ),
            Bullet(
              value: math.max(from, to),
              from: math.max(0, math.min(from, to)),
              of: whole,
              color: isPart ? context.hues.coral.hue : context.hues.azure.hue,
            ),
          ],
        );

    return Tile(
      title: t('wayTitle'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          line(t('gross'), gross!, 0, left),
          for (final part in way)
            () {
              final before = left;
              left -= double.tryParse('${mapOf(part['amount'])['value']}') ?? 0;

              return line(
                titleIn(strings, part),
                Metric.from(part['amount']),
                left,
                before,
                isPart: true,
              );
            }(),
          if (expected?.decimal != null)
            line(t('expected'), expected!, 0, _sized(one['expected'])!),
          Text(t('lessOf'), style: context.type.bodySmall),
        ],
      ),
    );
  }
}

/// The first few of many rows, and all of them one press further.
class FirstRows extends StatefulWidget {
  const FirstRows(this.rows, {super.key, this.first = 4});

  final List<Widget> rows;
  final int first;

  @override
  State<FirstRows> createState() => _FirstRowsState();
}

class _FirstRowsState extends State<FirstRows> {
  bool _isWhole = false;

  @override
  Widget build(BuildContext context) {
    // Two more than fit are shown at once: a press for a row or two is dearer than they are.
    final hides = widget.rows.length > widget.first + 2;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ...hides && !_isWhole ? widget.rows.take(widget.first) : widget.rows,
        if (hides)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.folds(
              '${Strings.of(context)('legal.inbox.showAll')} (${widget.rows.length})',
              isOpen: _isWhole,
              onPressed: () => setState(() => _isWhole = !_isWhole),
            ),
          ),
      ],
    );
  }
}

/// What happened, one step after another. The two sums stand at the first, and again only where they moved.
class CaseSteps extends StatelessWidget {
  const CaseSteps(this.steps, {super.key});

  final List<Json> steps;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => moneySay(strings, key, args);
    final formats = formatsOf(context);
    String? sums(int at) {
      final step = steps[at];
      final said = [
        for (final key in const ['expected', 'observed'])
          if (step[key] != null) '${t(key)}: ${amountSaid(strings, step[key])}',
      ].join('\n');
      final before = at == 0 ? null : steps[at - 1];
      final same =
          before != null &&
          [
            'expected',
            'observed',
          ].every((key) => amountSaid(strings, step[key]) == amountSaid(strings, before[key]));

      return said.isEmpty || same ? null : said;
    }

    return TimeLine([
      for (final (at, step) in steps.indexed)
        Happening(
          isolated(formats.dateTime('${step['at']}')),
          titleIn(strings, step['what']),
          about: [
            if (step['reason'] != null) titleIn(strings, step['reason']),
            if (step['by'] != null) t('by', {'name': isolated('${step['by']}')}),
            if (step['why'] != null) isolated('${step['why']}'),
            ?sums(at),
          ].join('\n'),
        ),
    ]);
  }
}

/// What can be done about the case, or how it was closed: what is asked first, then what would close it by itself.
class CaseDecision extends StatelessWidget {
  const CaseDecision(
    this.one, {
    super.key,
    required this.acts,
    required this.may,
    required this.asked,
    required this.opens,
    this.grip,
  });

  final Json one;
  final MoneyActs acts;
  final bool may;

  /// The tie that is only asked, or null.
  final Json? asked;
  final VoidCallback? Function(Json side) opens;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => moneySay(strings, key, args);
    final request = mapOrNull(one['request']);
    final closes = saidBy(strings, one['closes']);
    final notes = [for (final note in rowsOf(one['notes'])) saidBy(strings, note) ?? ''];
    final accepted = mapOrNull(one['accepted']);
    final last = rowsOf(one['steps']).lastOrNull;
    if (request != null) {
      return WaitingCard(
        request,
        acts: acts,
        grip: grip,
        children: [
          if (closes != null) ProseText('${t('wouldClose')}: $closes'),
          for (final note in notes) ProseText(note),
        ],
      );
    }
    final isOnItsWay = mapOf(one['state'])['key'] == 'explained' && asked == null;
    final accept = may && closes != null
        ? acts.accept(one, caseName(context, mapOf(one['about'])))
        : null;

    return Tile(
      rank: closes != null && may && !isOnItsWay ? Rank.signal : Rank.usual,
      block: closes == null
          ? (hues) => hues.teal
          : isOnItsWay
          ? (hues) => hues.aqua
          : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(
                asked != null
                    ? titleIn(strings, asked!['state'])
                    : closes != null
                    ? t('wouldClose')
                    : titleIn(strings, one['state']),
                style: context.type.titleSmall,
              ),
            ),
            if (asked != null) ...[
              AskedTie(asked!, about: mapOf(one['side']), difference: one['difference']),
              if (may)
                ActBar(first: acts.confirm(asked!), others: [acts.undo(asked!)], isEven: true),
              if (opens(otherOf(asked!, mapOf(one['side']))) case final way?)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink.on(
                    '${t('pages.way')}: ${isolated('${otherOf(asked!, mapOf(one['side']))['name'] ?? ''}')}',
                    onPressed: way,
                  ),
                ),
              if (closes != null)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(t('wouldClose'), style: context.type.titleSmall),
                    ProseText(closes),
                    for (final note in notes) ProseText(note),
                  ],
                ),
            ] else if (closes != null) ...[
              LargeSentence(closes, style: context.type.titleLarge),
              for (final note in notes) ProseText(note),
            ],
            if (accept != null) ActBar(others: [accept]),
            if (accepted != null) ...[
              QuoteText('${accepted['why']}'),
              ProseText(t('acceptedBy', {'name': isolated('${accepted['by'] ?? t('somebody')}')})),
            ] else if (closes == null && last != null) ...[
              // The head of the piece says that it is settled: what is left to say is when.
              if (mapOf(last['what'])['key'] == mapOf(one['state'])['key'])
                LargeSentence(
                  isolated(formatsOf(context).dateTime('${last['at']}')),
                  style: context.type.titleLarge,
                )
              else ...[
                LargeSentence(titleIn(strings, last['what']), style: context.type.titleLarge),
                ProseText(isolated(formatsOf(context).dateTime('${last['at']}'))),
              ],
              if (last['reason'] != null &&
                  mapOf(last['reason'])['key'] != mapOf(one['reason'])['key'])
                ProseText(titleIn(strings, last['reason'])),
            ],
          ],
        ),
      ),
    );
  }
}
