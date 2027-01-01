/// The adviser's own lists, each drawn as what it is: questions by whose turn it is, requests with their answers, notes as
/// a talk between two, papers by who brought them, and what was recorded day by day.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide daysOf;
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'paper_pieces.dart' show ActRow, RecordAct;
import 'adviser_pieces.dart';
import 'area_pieces.dart' show SmallWords;
import 'asked_pieces.dart';
import 'holds_along.dart' show Hold;
import 'portal_pieces.dart';

/// Whose day comes first stands first; what has no day comes last.
List<Json> _byDay(List<Json> rows, String day) =>
    rows..sort((a, b) => '${a[day] ?? '9'}'.compareTo('${b[day] ?? '9'}'));

/// All they were asked: the first that waits on the signal, the second on black, and under them what is settled.
List<Widget> questionsAsked(
  BuildContext context,
  Json read, {
  required void Function(Json row) onOpen,
}) {
  final strings = Strings.of(context);
  final note = saidIn(strings, mapOf(read['meta'])['verdicts']);
  final rows = rowsOf(read['data']);
  final waiting = _byDay([
    for (final row in rows)
      if (row['state'] == 'open' && row['may_answer'] == true) row,
  ], 'wanted_by');
  final rest = [
    for (final row in rows)
      if (!waiting.contains(row)) row,
  ];

  // Among them may be one that is open still and that they cannot answer any more.
  final settled = rest.any((row) => row['state'] == 'open') ? 'tabs.reviews' : 'reviews.settled';

  Widget list(String title, List<Json> of, {String? about, int first = 6}) => RowPanel(
    title: strings('legal.portal.$title'),
    about: about,
    children: [
      ShortList([for (final row in of) AskedRow(row, onTap: () => onOpen(row))], first: first),
    ],
  );
  if (waiting.isEmpty) {
    return [
      Tile(
        rank: Rank.lead,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Text(
                // One that was taken back, or cannot be answered any more, was not answered.
                strings(
                  rest.every((row) => row['state'] == 'answered')
                      ? 'legal.portal.reviews.noneOpen'
                      : 'legal.portal.lead.nothing',
                ),
                style: FigureSize.high.words(context),
              ),
              SmallWords([note]),
            ],
          ),
        ),
      ),
      list(settled, rest),
    ];
  }

  return askedAndSaid(
    context,
    first: (grip) => WantsAnswer(
      waiting.first,
      draws: true,
      note: note,
      grip: grip,
      onOpen: () => onOpen(waiting.first),
    ),
    second: waiting.length < 2
        ? null
        : (grip) => WantsAnswer(
            waiting[1],
            title: 'legal.portal.wants.then',
            isSecond: true,
            draws: true,
            grip: grip,
            onOpen: () => onOpen(waiting[1]),
          ),
    isUnderFirst: (at) => true,
    under: [
      if (waiting.length > 2) list('lead.label', waiting.skip(2).toList()),
      if (rest.isNotEmpty) list(settled, rest),
    ],
  );
}

/// All they asked for: what came back first, the request on black and its answer on the signal, for they close it. Then
/// what the business still owes them, and what is closed.
List<Widget> wishesAsked(
  BuildContext context,
  List<Json> rows, {
  required void Function(Json row) onOpen,
}) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  List<Json> of(Set<String> states) => [
    for (final row in rows)
      if (states.contains(row['state'])) row,
  ];
  final answered = of(const {'answered'});
  final open = _byDay(of(const {'open'}), 'needed_on');
  final over = [
    for (final row in rows)
      if (!answered.contains(row) && !open.contains(row)) row,
  ];
  final first = answered.firstOrNull ?? open.firstOrNull;
  final isAnswered = answered.isNotEmpty;
  final list = [
    for (final (title, some) in [
      ('answered', answered.skip(1)),
      ('waiting', isAnswered ? open : open.skip(1)),
      ('over', over),
    ])
      if (some.isNotEmpty)
        RowPanel(
          title: strings('legal.portal.requests.$title'),
          children: [
            ShortList([
              for (final row in some)
                WishRow(
                  row,
                  says: title == 'over' && row['state'] != 'closed',
                  onTap: () => onOpen(row),
                ),
            ], first: 5),
          ],
        ),
  ];
  if (first == null) return list;
  String day(Object? on) => isolated(formats.date('${on ?? ''}'));
  Widget open_(BuildContext context) => Align(
    alignment: AlignmentDirectional.centerStart,
    child: WordLink.on(strings('legal.portal.requests.close'), onPressed: () => onOpen(first)),
  );

  Widget asked(Cuts? grip, {required bool isFirst}) => InkWell(
    onTap: () => onOpen(first),
    child: AskedPiece(
      name: strings(isAnswered ? 'legal.portal.tabs.requests' : 'legal.portal.requests.waiting'),
      about: nameOf(strings, first['kind_label']),
      words: '${first['title'] ?? ''}',
      asked: strings(
        first['asked_of'] == null
            ? 'legal.portal.requests.askedOn'
            : 'legal.portal.requests.askedOf',
        {'date': day(first['asked_at']), 'of': named(first['asked_of'])},
      ),
      askedOn: first['asked_at'],
      isOpen: !isAnswered,
      wantedOn: first['needed_on'],
      wanted: first['needed_on'] == null
          ? null
          : strings('legal.adviser.neededOn', {'date': day(first['needed_on'])}),
      answeredOn: first['answered_at'],
      under: (context) => [
        if (first['detail'] case final String detail)
          NameText(detail, style: context.type.bodyMedium),
      ],
      grip: grip,
      isFirst: isFirst,
    ),
  );
  Widget said(Cuts? grip) => InkWell(
    onTap: () => onOpen(first),
    child: SaidPiece(
      name: strings('legal.portal.requests.answered'),
      words: first['answer'] is String ? '${first['answer']}' : null,
      waits: true,
      by: answeredBy(context, first['answered_by'], first['answered_at']),
      under: (context) => [open_(context)],
      grip: grip,
    ),
  );

  return askedAndSaid(
    context,
    first: isAnswered ? said : (grip) => asked(grip, isFirst: true),
    second: isAnswered ? (grip) => asked(grip, isFirst: false) : null,
    isUnderFirst: (at) => at.isEven,
    under: list,
  );
}

/// The notes as a talk between two: what the adviser wrote stands at their own side on orchid, what the business wrote at
/// the other on sky. The newest is first.
class NoteTalk extends StatelessWidget {
  const NoteTalk(this.notes, {super.key, required this.actsOf, required this.done});

  final List<Json> notes;
  final List<RecordAct> Function(Json note) actsOf;
  final Future<void> Function(Object answer) done;

  /// What a note leaves free on the side of the other: on a tablet a third, so that a line stays as long as one reads.
  static double _inset(BuildContext context) {
    final wide = MediaQuery.sizeOf(context).width;

    return wide >= Sides.window ? wide / 3 : Space.six;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      title: strings('legal.portal.notes.latest'),
      about: strings('legal.portal.notesBody'),
      rank: Rank.lead,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            for (final note in notes)
              Padding(
                padding: note['by_the_adviser'] == true
                    ? EdgeInsetsDirectional.only(start: _inset(context))
                    : EdgeInsetsDirectional.only(end: _inset(context)),
                child: Tile(
                  block: (hues) => note['by_the_adviser'] == true ? hues.orchid : hues.sky,
                  child: Builder(
                    builder: (context) => Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.two,
                      children: [
                        NameText('${note['body'] ?? ''}', style: context.type.titleMedium),
                        ProseText(
                          strings(
                            'legal.adviser.note.${note['by_the_adviser'] == true ? 'byAdviser' : 'by'}',
                            {
                              'who': named(note['written_by']),
                              'at': isolated(
                                formatsOf(context).momentInList('${note['written_at'] ?? ''}'),
                              ),
                            },
                          ),
                          style: context.type.bodySmall,
                        ),
                        if (note['privileged'] == true)
                          NewsMark(strings('legal.document.privileged.chip')),
                        if (actsOf(note) case final acts when acts.isNotEmpty)
                          ActRow(acts, done: done),
                      ],
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

/// What was recorded, a dot a line over its day: what the adviser did stands on the line, what the business did hangs
/// under it. A day with more than there is room for is as high as the highest. Days run from left to right.
class LoggedDays extends StatelessWidget {
  const LoggedDays(this.rows, {super.key, required this.me});

  final List<Json> rows;

  /// The adviser, as the log names them.
  final String? me;

  static const _most = 9;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final mine = <DateTime, int>{};
    final theirs = <DateTime, int>{};
    for (final row in rows) {
      if (Hold.day(row['at']) case final day?) {
        (row['by'] == me ? mine : theirs).update(day, (n) => n + 1, ifAbsent: () => 1);
      }
    }
    final busy = {...mine.keys, ...theirs.keys}.toList()..sort();
    if (busy.isEmpty) return const SizedBox.shrink();
    // A day with nothing on it keeps its place, unless there are more of them than a phone has room for.
    final along = busy.last.difference(busy.first).inDays;
    final days = along > 40
        ? busy
        : [
            for (var i = 0; i <= along; i++)
              DateTime(busy.first.year, busy.first.month, busy.first.day + i),
          ];
    final small = context.type.bodySmall;
    // A day with more than there is room for says how many there were.
    Widget dots(
      Map<DateTime, int> of,
      DateTime day,
      HueStep hue,
      double size, {
      required bool isUp,
    }) => Column(
      spacing: size / 4,
      verticalDirection: isUp ? VerticalDirection.down : VerticalDirection.up,
      children: [
        if ((of[day] ?? 0) > _most)
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(formats.count(of[day]!), style: small),
          ),
        for (var i = 0; i < math.min(of[day] ?? 0, _most); i++)
          DecoratedBox(
            decoration: BoxDecoration(color: hue.hue, shape: BoxShape.circle),
            child: SizedBox.square(dimension: size),
          ),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Row(
          spacing: Space.two,
          children: [
            HueMark((hues) => hues.orchid),
            Text(strings('legal.portal.sides.mine'), style: context.type.labelLarge),
            const Spacer(),
            HueMark((hues) => hues.sky),
            Text(strings('legal.portal.sides.theirs'), style: context.type.labelLarge),
          ],
        ),
        ExcludeSemantics(
          child: LayoutBuilder(
            builder: (context, room) {
              final size = math.min(14.0, room.maxWidth / days.length * .7);
              Widget side(Map<DateTime, int> of, HueStep hue, {required bool isUp}) => Row(
                textDirection: TextDirection.ltr,
                crossAxisAlignment: isUp ? CrossAxisAlignment.end : CrossAxisAlignment.start,
                children: [
                  for (final day in days) Expanded(child: dots(of, day, hue, size, isUp: isUp)),
                ],
              );

              return Column(
                spacing: Space.one,
                children: [
                  side(mine, context.hues.orchid, isUp: true),
                  Divider(height: 1, color: context.shades.text3),
                  side(theirs, context.hues.sky, isUp: false),
                ],
              );
            },
          ),
        ),
        Row(
          textDirection: TextDirection.ltr,
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            for (final day in {days.first, days.last})
              Text(
                formats.dayInList(day.toIso8601String().substring(0, 10)),
                textDirection: Directionality.of(context),
                style: small,
              ),
          ],
        ),
      ],
    );
  }
}

/// The lines of the log under the day they were written on, each with the hue of whoever did it.
class LogByDay extends StatelessWidget {
  const LogByDay(this.rows, {super.key, required this.adviser, this.isTheirs = true});

  final List<Json> rows;

  /// By the name of the account: what they did has the hue of the adviser.
  final String? adviser;

  /// Whether the adviser is who reads it: then what they did themselves needs no name.
  final bool isTheirs;

  /// What was done several times in a row on one day, with nothing between: one step and each of its hours.
  List<List<Json>> _runs() {
    Object said(Json row) =>
        (Hold.day(row['at']), row['action'], row['area'], row['why'], row['by']);
    final runs = <List<Json>>[];
    for (final row in rows) {
      if (runs.isNotEmpty && said(runs.last.first) == said(row)) {
        runs.last.add(row);
      } else {
        runs.add([row]);
      }
    }

    return runs;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final runs = _runs();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (at, run) in runs.indexed) ...[
          if (at == 0 || Hold.day(runs[at - 1].first['at']) != Hold.day(run.first['at']))
            Padding(
              padding: const EdgeInsets.only(top: Space.three),
              child: Text(
                formats.dayInList('${run.first['at'] ?? ''}'),
                style: context.type.titleSmall,
              ),
            ),
          EntryRow(
            lead: HueMark((hues) => run.first['by'] == adviser ? hues.orchid : hues.sky, size: 9),
            name: strings.or(
              'admin.audit.actions.${run.first['action']}',
              strings('legal.adviser.log.other'),
            ),
            about: together(strings, [
              nameOf(strings, run.first['area_label']),
              if (run.first['why'] case final why?) strings.or('legal.adviser.log.why.$why', ''),
              if (!isTheirs || run.first['by'] != adviser)
                named(run.first['by'] ?? strings('legal.frame.byItself')),
              if (run.length > 1) strings.plural('legal.scenario.runs.times', run.length),
              for (final hour in {for (final row in run) formats.time('${row['at'] ?? ''}')})
                isolated(hour),
            ]),
          ),
        ],
      ],
    );
  }
}
