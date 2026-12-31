/// The parts the minutes of a meeting are drawn from: a point with what was answered to it, who said or found what,
/// and who took part with the hours of each stay.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../work/work_words.dart' show Tap;
import 'meeting_acts.dart';
import 'talk_words.dart';

/// What every part of the minutes needs to know of the meeting it stands in.
class InMeeting {
  const InMeeting(
    this.meeting, {
    required this.talk,
    required this.tap,
    required this.now,
    required this.reader,
  });

  final Json meeting;
  final TalkRepository talk;
  final Tap tap;

  /// The meeting as it was read last.
  final Json Function() now;

  /// `u7`: whoever reads it.
  final String reader;

  Json get minutes => mapOf(meeting['minutes']);
  bool get isOpen => meeting['state'] == 'open';

  /// How often a point was changed, as it was read last.
  Object? seenOf(Object? id) => [
    for (final part in const [
      'said',
      'evidence',
      'questions',
      'options',
      'disagreements',
      'decisions',
      'actions',
    ])
      ...rowsOf(mapOf(now()['minutes'])[part]),
  ].where((one) => one['id'] == id).firstOrNull?['seen'];
}

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    talkSay(strings, 'meeting.$key', args);

/// One point of the minutes: the words, who laid it before the meeting and when, the records it points to, how it
/// stands, what was answered, and what its reader may do with it.
class PointOfMinutes extends StatelessWidget {
  const PointOfMinutes(
    this.point, {
    super.key,
    required this.kind,
    required this.its,
    this.isNamed = false,
  });

  /// A disagreement between two results has `found` and nobody who wrote it.
  final Json point;
  final String kind;
  final InMeeting its;

  /// Who said it and when stands over it already.
  final bool isNamed;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _t(strings, key, args);
    final found = mapOrNull(point['found']);
    if (found != null) {
      final open = its.tap(point['to'] as String?);

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          ProseText(saidOf(strings, found) ?? ''),
          QuietLine(t('foundDisagreement')),
          if (open != null) LinkLine(talkSay(strings, 'came.open'), open),
        ],
      );
    }

    final by = mapOrNull(point['by']);
    final isStanding =
        const {'question', 'decision', 'action'}.contains(kind) || point['state'] == 'withdrawn';
    final elsewhere = kind == 'decision' && point['belongs_to'] != 'here'
        ? point['belongs_to']
        : null;
    final way = elsewhere == null ? null : its.tap(point['decided_at_page'] as String?);
    final isMine = by != null && by['id'] == its.reader;
    // Whoever may decide in this meeting and has no button here is told why.
    final isMyOwn =
        kind == 'decision' &&
        elsewhere == null &&
        point['state'] == 'proposed' &&
        isMine &&
        !listOfActs(point).contains('decide') &&
        listOfActs(its.meeting).contains('decide');
    // What is decided in another center has its way there and no buttons of its own.
    final acts = [
      for (final act in pointActs(
        strings,
        its.talk,
        its.meeting['id'] as int,
        elsewhere == null
            ? point
            : {
                ...point,
                'may': [
                  for (final act in listOfActs(point))
                    if (act != 'decide') act,
                ],
              },
        seen: () => its.seenOf(point['id']) ?? point['seen'],
      ))
        act,
    ];
    final answers = answersTo(its.minutes, point['id']);
    final words = point['words'] as String?;
    final order = mapOrNull(point['order']);
    final came = mapOrNull(point['came_out']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        if (words == null)
          QuietLine(t('wordsGone'))
        else
          ProseText(isolated(words), style: kind == 'said' ? null : context.type.titleMedium),
        if (kind == 'action') ...[
          WhoLine(point['to'], size: 32, onTap: its.tap(Somebody.from(point['to'])?.to)),
          QuietLine(
            point['due_on'] == null
                ? t('noDay')
                : t('dueOn', {'day': dayOf(context, point['due_on'])}),
          ),
        ],
        if (isStanding)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StateMark(StateOf.point, point['state']),
          ),
        if (by != null && !isNamed)
          QuietLine(
            t(const {'action', 'decision'}.contains(kind) ? 'proposedBy' : 'saidBy', {
              'name': calledWho(strings, by),
              'time': hourOf(context, point['at']),
            }),
          ),
        if (point['decided_by'] case final String decider)
          QuietLine(
            [
              t(point['state'] == 'approved' ? 'approvedBy' : 'refusedBy', {
                'name': isolated(decider),
                'day': dayOf(context, point['decided_at']),
              }),
              if (point['is_ones_own'] == true) talkPhone(strings, 'ownerDecided'),
            ].join(' '),
          ),
        if (point['note'] case final String note when note.isNotEmpty) ProseText(isolated(note)),
        if (isMyOwn) QuietLine(talkPhone(strings, 'ofMe')),
        if (elsewhere != null) QuietLine(t('belongs.$elsewhere')),
        if (way != null) LinkLine(t('belongsWay.$elsewhere'), way),
        RefLines(point['refs'], tap: its.tap),
        if (kind == 'action' && (order != null || came != null))
          CameOut(came, order: order, tap: its.tap),
        if (acts.isNotEmpty) ActBar(firm: false, first: acts.first, others: acts.sublist(1)),
        for (final one in answers)
          Container(
            padding: const EdgeInsetsDirectional.only(start: 12),
            decoration: BoxDecoration(
              border: BorderDirectional(
                start: BorderSide(color: Theme.of(context).dividerColor, width: 2),
              ),
            ),
            child: PointOfMinutes(one, kind: 'said', its: its),
          ),
      ],
    );
  }
}

Widget _row(Widget child) => Padding(
  padding: const EdgeInsets.symmetric(vertical: Space.three),
  child: child,
);

/// One part of the minutes under its name. On the piece that grips into the table it says what is open now.
class PointsCard extends StatelessWidget {
  const PointsCard(
    this.points, {
    super.key,
    required this.kind,
    required this.its,
    this.note,
    this.grip,
    this.isLeading = false,
    this.rank = Rank.usual,
  });

  final List<Json> points;
  final String kind;
  final InMeeting its;
  final String? note;
  final Cuts? grip;

  /// It stands directly under the table, on a colour.
  final bool isLeading;
  final Rank rank;

  @override
  Widget build(BuildContext context) {
    final title = _t(Strings.of(context), 'parts.$kind');
    final rows = [for (final one in points) _row(PointOfMinutes(one, kind: kind, its: its))];

    return isLeading
        ? OnTheTableEdge(title: title, rank: rank, grip: grip, note: note, children: rows)
        : RowPanel(title: title, about: note, children: rows);
  }
}

/// The piece that grips into the table: lime where its reader is asked, and in the hue of what runs otherwise.
class OnTheTableEdge extends StatelessWidget {
  const OnTheTableEdge({
    super.key,
    required this.title,
    required this.children,
    this.rank = Rank.usual,
    this.grip,
    this.note,
  });

  final String title;
  final List<Widget> children;
  final Rank rank;
  final Cuts? grip;
  final String? note;

  @override
  Widget build(BuildContext context) => Tile(
    rank: rank,
    block: rank == Rank.signal ? null : (hues) => hues.teal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final head = Headline(title);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: head) else head,
            if (note case final said?) Text(said, style: context.type.bodySmall),
            ...children,
          ],
        );
      },
    ),
  );
}

/// Who said what, with which source, in the order it came: the words of people, and what the AI employees found for
/// this meeting.
class RecordCard extends StatelessWidget {
  const RecordCard(this.its, {super.key});

  final InMeeting its;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      title: _t(strings, 'parts.record'),
      children: [
        for (final (:kind, :at, :one) in recordOf(its.minutes))
          _row(
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 6,
              children: [
                WhoLine(
                  one[kind == 'found' ? 'who' : 'by'],
                  size: 32,
                  beneath: QuietLine(
                    // A result whose hour nobody recorded has none.
                    at == 'null'
                        ? strings('workforce.parts.when.unknown')
                        : _t(strings, 'record.$kind', {'time': hourOf(context, at)}),
                  ),
                ),
                if (kind == 'found') ...[
                  if (one['asked_for'] case final String asked)
                    QuietLine('${_t(strings, 'askedFor')} ${isolated(asked)}'),
                  CameOut(mapOrNull(one['gave']), tap: its.tap),
                ] else
                  PointOfMinutes(one, kind: 'said', its: its, isNamed: true),
              ],
            ),
          ),
      ],
    );
  }
}

/// Who was asked in and what they did. Somebody who did not join is "invited", and an employee is there by what it
/// gives and never by sitting in a room. Each stay has its own hours: whoever went and came again was not there in
/// between.
class WhoTookPart extends StatelessWidget {
  const WhoTookPart(this.its, {super.key});

  final InMeeting its;

  static List<String> _hours(BuildContext context, Json one) {
    final strings = Strings.of(context);
    String? hour(Object? at) => at == null ? null : formatsOf(context).time(at as String);

    return [
      for (final stay in rowsOf(one['stays']))
        if (hour(stay['from']) case final from?)
          switch (hour(stay['to'])) {
            null => _t(strings, 'joinedAt', {'from': isolated(from)}),
            final to when to == from => _t(strings, 'momentAt', {'from': isolated(from)}),
            final to => _t(strings, 'fromTo', {'from': isolated(from), 'to': isolated(to)}),
          },
    ];
  }

  /// What can be told of one of them that the table does not show already.
  static bool _saysMore(Json one) =>
      rowsOf(one['stays']).isNotEmpty ||
      one['keeps_words'] is bool ||
      one['asked_for'] != null ||
      one['order'] != null ||
      one['why_not'] != null;

  static bool isFor(InMeeting its) =>
      [...rowsOf(its.minutes['people']), ...rowsOf(its.minutes['employees'])].any(_saysMore);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => _t(strings, key);
    Widget who(Json one, List<Widget> beneath) => _row(
      WhoLine(
        one['who'],
        size: 36,
        onTap: its.tap(Somebody.from(one['who'])?.to),
        beneath: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 4,
          children: [
            if (one['why_not'] != null)
              StateMark(StateOf.attendance, one['did'], why: sentence(one['why_not'])),
            ...beneath,
          ],
        ),
      ),
    );

    return RowPanel(
      title: t('parts.who'),
      about: t('whoNote'),
      children: [
        for (final one in rowsOf(its.minutes['people']).where(_saysMore))
          who(one, [
            for (final stay in _hours(context, one)) QuietLine(stay),
            if (one['keeps_words'] is bool)
              QuietLine(t(one['keeps_words'] == true ? 'agreed' : 'agreedNot')),
          ]),
        for (final one in rowsOf(its.minutes['employees']).where(_saysMore))
          who(one, [
            if (one['asked_for'] case final String asked) QuietLine(isolated(asked)),
            if (its.tap(mapOf(one['order'])['to'] as String?) case final open?)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: LinkLine(talkSay(strings, 'came.openWork'), open),
              ),
          ]),
      ],
    );
  }
}
