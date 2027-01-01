/// How far a report of harm or a recall is, and what comes next in it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/legal_products.dart' show timeLeft;
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'common_asks.dart' show today;
import 'paper_pieces.dart';
import 'product_case_parts.dart' show settledDuties;

/// One step of the way: what it is called, and the day it was reached.
typedef CaseStep = ({String name, Object? on});

/// The steps of a recall, each on the day the history says it was reached. One that was not needed ended there.
List<CaseStep> wayOfRecall(Strings strings, Json recall) {
  Object? reached(String state) =>
      rowsOf(recall['history']).where((step) => step['to_state'] == state).lastOrNull?['at'];

  return [
    for (final state in [
      'open',
      'investigating',
      'acting',
      recall['state'] == 'not_needed' ? 'not_needed' : 'closed',
    ])
      (
        name: strings('legal.products.recalls.state.$state'),
        on: state == 'open' ? recall['opened_at'] : reached(state),
      ),
  ];
}

int stepOfRecall(Object? state) => switch (state) {
  'investigating' => 1,
  'acting' => 2,
  'closed' || 'not_needed' => 3,
  _ => 0,
};

/// The steps of a case from the first to the last, whole as far as it is, each with the day it was reached. Where a
/// name has no room under its mark only the steps that were reached are named.
class CaseWay extends StatelessWidget {
  const CaseWay(this.steps, {super.key, required this.at, this.isOver = false});

  final List<CaseStep> steps;
  final int at;

  /// It has come to its end, so nothing of it is still under way.
  final bool isOver;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final small = context.type.bodySmall!;
    // Of the same line as its neighbours, only heavier, so that the names stand on one line.
    final here = small.copyWith(fontWeight: context.type.labelMedium?.fontWeight);

    Text said(int index) => Text.rich(
      TextSpan(
        children: [
          TextSpan(
            text: steps[index].name,
            style: index == at ? here : small.copyWith(color: context.shades.text2),
          ),
          if (steps[index].on case final on?)
            TextSpan(
              text: '\n${formats.dayInList('$on')}',
              style: small.copyWith(color: context.shades.text2),
            ),
        ],
      ),
    );

    /// Every word of the names has room in a column of its own.
    bool isRoomFor(double wide) => steps.every((step) {
      final painter = TextPainter(
        text: TextSpan(text: step.name, style: here),
        textDirection: Directionality.of(context),
        textScaler: MediaQuery.textScalerOf(context),
      )..layout();
      final fits = painter.minIntrinsicWidth <= wide;
      painter.dispose();

      return fits;
    });

    return Semantics(
      label: strings('legal.shared.status'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          InHue(
            (hues) => hues.teal,
            child: WayMarks([
              for (final (index, _) in steps.indexed)
                index < at || isOver
                    ? 'done'
                    : index == at
                    ? 'now'
                    : 'open',
            ]),
          ),
          LayoutBuilder(
            builder: (context, room) => isRoomFor(room.maxWidth / steps.length - Space.one)
                ? Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.one,
                    children: [
                      for (final (index, _) in steps.indexed) Expanded(child: said(index)),
                    ],
                  )
                // The step it stands on, and before it those that have a day.
                : Wrap(
                    spacing: Space.five,
                    runSpacing: Space.two,
                    children: [
                      for (final (index, step) in steps.indexed)
                        if (index == at || step.on != null) said(index),
                    ],
                  ),
          ),
        ],
      ),
    );
  }
}

/// What comes next: the authority whose day comes first, or the step the case can take, on lime for whoever takes it.
/// A case that is over says on teal how it ended.
class CaseNext extends StatelessWidget {
  const CaseNext(
    this.record, {
    super.key,
    required this.to,
    required this.move,
    this.ended,
    this.why,
    this.grip,
  });

  final Json record;

  /// The states it can go to, in words.
  final List<String> to;

  /// Null where this reader does not move it.
  final RecordAct? move;

  /// How it ended and why, once it has.
  final String? ended;
  final String? why;
  final Cuts? grip;

  /// The duty nobody has settled whose day comes first.
  Json? get _duty {
    final open = [
      for (final duty in rowsOf(record['duties']))
        if (duty['due_on'] != null &&
            duty['lifecycle_state'] != 'closed' &&
            !settledDuties.contains(duty['compliance_status']))
          duty,
    ]..sort((a, b) => '${a['due_on']}'.compareTo('${b['due_on']}'));

    return open.firstOrNull;
  }

  /// There is something to say of what comes next.
  static bool isFor(Json record, List<String> to, String? ended) =>
      ended != null || to.isNotEmpty || CaseNext(record, to: to, move: null)._duty != null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final duty = ended == null ? _duty : null;
    final isMine = ended == null && move != null;
    final title = strings(
      ended != null
          ? 'legal.products.follows.ended'
          : duty != null
          ? 'legal.products.follows.tell'
          : 'legal.products.recalls.moveTo',
    );

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      block: ended != null ? (hues) => hues.teal : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(title)),
            if (duty != null)
              EntryRow(
                name: isolated(inLanguage(strings, duty['authority'], duty['authority_ar']) ?? ''),
                about: together(strings, [
                  isolated(inLanguage(strings, duty['title'], duty['title_ar']) ?? ''),
                  formatsOf(context).date('${duty['due_on']}'),
                ]),
                figureText: timeLeft(
                  strings,
                  DateTime.parse('${duty['due_on']}').difference(DateTime.parse(today)).inDays,
                ).text,
              ),
            ProseText(
              ended ??
                  formatsOf(context).choice([
                    for (final (index, name) in to.indexed) index == 0 ? name : amidLine(name),
                  ]),
              style: duty == null ? context.type.titleLarge : context.type.bodyMedium,
            ),
            if (why case final words?) ProseText(words, style: context.type.bodyMedium),
            if (isMine) ActRow([move], fill: true),
          ],
        ),
      ),
    );
  }
}
