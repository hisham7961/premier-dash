/// What the decision center opens on: how grave what waits is and what to look at first, by when the questions have to be
/// settled, and the requests that wait for this reader's yes.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../office/brief_points.dart' show PointLight, asSaid, gravitySaid, hueOfGravity;
import '../parts/words.dart' show beside;
import 'board_words.dart';
import 'session_lead.dart' show hueOfStage;

/// All that waits, a dot for each in the hue of how grave it is. A press on one of the four narrows the list to it.
class WhatWaits extends StatelessWidget {
  const WhatWaits(
    this.counts, {
    super.key,
    required this.chosen,
    required this.onChoose,
    this.note,
    this.grip,
  });

  /// From the gravest to the least.
  final List<(String, int)> counts;
  final String? chosen;
  final ValueChanged<String?> onChoose;

  /// How many are past their day, where no other piece says it.
  final String? note;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    // Two beside each other, one where the letters are too large for a name in half the width.
    final beside = MediaQuery.textScalerOf(context).scale(1) > 1.3 ? 1 : 2;
    final all = [for (final (_, count) in counts) count].fold(0, (sum, one) => sum + one);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: words('inbox.title'),
      about: note,
      padding: Tile.room.copyWith(bottom: grip == null ? null : 62 + Space.three),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Text(
              words.count(all),
              textDirection: TextDirection.ltr,
              textAlign: Directionality.of(context) == TextDirection.rtl
                  ? TextAlign.right
                  : TextAlign.left,
              style: FigureSize.lead.style(context),
            ),
            if (all <= CountDots.most)
              CountDots([
                for (final (severity, count) in counts)
                  (
                    gravitySaid(words.strings, severity),
                    count,
                    (hues) => hueOfGravity(severity, hues) ?? hues.mute,
                  ),
              ], says: words('inbox.title')),
            for (var at = 0; at < counts.length; at += beside)
              Row(
                spacing: Space.two,
                children: [
                  for (final one in counts.skip(at).take(beside))
                    Expanded(child: _pick(context, one)),
                ],
              ),
          ],
        ),
      ),
    );
  }

  Widget _pick(BuildContext context, (String, int) one) {
    final (severity, count) = one;
    final words = BoardWords(context);
    final isChosen = severity == chosen;

    return Semantics(
      button: true,
      selected: isChosen,
      child: Material(
        color: isChosen ? context.shades.text : context.shades.line,
        borderRadius: BorderRadius.circular(Corner.pill),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: () => onChoose(isChosen ? null : severity),
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 44),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.two),
              child: Row(
                spacing: Space.two,
                children: [
                  PointLight(hueOfGravity(severity, context.hues)),
                  Expanded(
                    child: Text(
                      gravitySaid(words.strings, severity),
                      style: context.type.bodyMedium?.copyWith(
                        color: isChosen ? context.shades.page : null,
                      ),
                    ),
                  ),
                  Text(
                    words.count(count),
                    style: context.type.labelLarge?.copyWith(
                      color: isChosen ? context.shades.page : null,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

/// What is past its day, one at a time, or the gravest of all where nothing is.
class LookFirst extends StatelessWidget {
  const LookFirst(this.entries, {super.key, required this.title, required this.open, this.grip});

  final List<Json> entries;
  final String title;
  final VoidCallback? Function(Json entry) open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    String? due(Json one) => switch ((words.day(one['due_on']), words.day(one['since']))) {
      (final day?, _) => words(one['is_overdue'] == true ? 'inbox.wasDue' : 'inbox.due', {
        'day': day,
      }),
      (_, final since?) => words('inbox.since', {'day': since}),
      _ => null,
    };

    return Matters(
      [
        for (final one in entries)
          Matter(
            key: '${one['kind']}/${one['record_id']}',
            what: asSaid(words.strings, words.said(one['title']) ?? ''),
            due: due(one),
            onOpen: open(one),
          ),
      ],
      title: title,
      emptySays: words('inbox.none'),
      grip: grip,
      allSays: words.strings('statistics.showAll', {'n': '${entries.length}'}),
      onAll: entries.length < 2
          ? null
          : () => openSheet<void>(
              context,
              title: title,
              builder: (sheet) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final one in entries)
                    EntryRow(
                      name: asSaid(words.strings, words.said(one['title']) ?? ''),
                      about: due(one),
                      lead: PointLight(hueOfGravity(one['severity'], sheet.hues)),
                      goesOn: true,
                      onTap: open(one),
                    ),
                ],
              ),
            ),
    );
  }
}

/// The questions that have a day, each on the way from today to it, the nearest first.
class DaysToSettle extends StatelessWidget {
  const DaysToSettle(this.questions, {super.key, required this.today, this.foot});

  final List<Json> questions;
  final DateTime today;
  final Widget? foot;

  static List<Json> datedOf(List<Json> questions) => [
    for (final one in questions)
      if (DateTime.tryParse('${one['decide_by']}') != null) one,
  ]..sort((a, b) => '${a['decide_by']}'.compareTo('${b['decide_by']}'));

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final from = DateTime.utc(today.year, today.month, today.day);

    return Tile(
      rank: Rank.lead,
      title: words('list.by'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            DaysAround(
              [
                for (final one in datedOf(questions).take(5))
                  DayOf(
                    isolated(words.title(one)),
                    DateTime.parse('${'${one['decide_by']}'.substring(0, 10)}T00:00:00Z')
                        .difference(from)
                        .inDays,
                    says: words.day(one['decide_by']) ?? words.notKnown,
                    about: words.named(one['state_name']),
                  ),
              ],
              says: words('list.by'),
              today: words.strings('strategy.phone.today'),
            ),
            ?foot,
          ],
        ),
      ),
    );
  }
}

/// The requests that wait for this reader's yes, one at a time. The yes itself is given where all of it is read.
class RequestsToAnswer extends StatelessWidget {
  const RequestsToAnswer(this.requests, {super.key, required this.open});

  final List<Json> requests;
  final VoidCallback? Function(Json one) open;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    String name(Json one) =>
        isolated(words.either(one['title'], one['title_ar']) ?? words.named(one['operation_name']));
    String by(Json one) => beside(words.strings, [
      words.person(one['requested_by']) ?? words('requests.itself'),
      words.day(one['requested_at']),
    ]);

    return Matters(
      [
        for (final one in requests)
          Matter(
            key: '${one['id']}',
            what: name(one),
            kind: words.named(one['operation_name']),
            due: by(one),
            onOpen: open(one),
          ),
      ],
      title: words('request.yours').replaceFirst(RegExp(r'\.$'), ''),
      emptySays: words('requests.none'),
      allSays: words.strings('statistics.showAll', {'n': '${requests.length}'}),
      onAll: requests.length < 2
          ? null
          : () => openSheet<void>(
              context,
              title: words('requests.title'),
              about: words('request.yours'),
              builder: (sheet) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final one in requests)
                    EntryRow(
                      name: name(one),
                      about: beside(words.strings, [words.named(one['operation_name']), by(one)]),
                      lead: PointLight(hueOfRequest('${one['status']}', sheet.hues)),
                      goesOn: true,
                      onTap: open(one),
                    ),
                ],
              ),
            ),
    );
  }
}

/// A request that waits is amber, a yes teal, a no coral. What was taken back or stands no longer is an outline.
HueStep? hueOfRequest(String status, Spectrum hues) => switch (status) {
  'pending' => hueOfStage('awaiting_approval', hues),
  'approved' => hueOfStage('approved', hues),
  'rejected' => hueOfStage('rejected', hues),
  _ => null,
};
