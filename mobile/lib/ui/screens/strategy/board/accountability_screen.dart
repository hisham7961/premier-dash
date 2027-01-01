/// What was decided and foretold beside what came of it: each outcome on a line against what was expected, whether what was
/// decided was carried out, how the other parts of the center did, how useful the recommendations were, what was learned.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart' show ActBar, PageAct;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../office/brief_points.dart' show LargeSentence, PointLight;
import '../parts/said.dart';
import '../parts/words.dart' show beside;
import '../strategy_page.dart';
import 'board_forms.dart';
import 'board_words.dart';
import 'outcomes.dart';

class AccountabilityScreen extends StatelessWidget {
  const AccountabilityScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.accountability',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final desk = BoardDesk(auth: auth, filters: filters, subject: subject);

      return [
        AsyncSection<Json>(
          shape: const LeadShape(),
          load: desk.repository.accountability,
          builder: (context, all) => _whole(context, desk, BoardWords(context), all),
        ),
      ];
    },
  );

  Widget _whole(BuildContext context, BoardDesk desk, BoardWords words, Json all) {
    String word(String key, [Json? args]) => words('account.$key', args);
    final decisions = mapOf(all['decisions']);
    final outcomes = rowsOf(decisions['outcomes']);
    final waiting = rowsOf(decisions['not_measured_yet']);
    final asks = _Asks.waitingOf(desk, all);
    final lessons = [
      for (final one in rowsOf(all['lessons']))
        if (!(one['state'] == 'proposed' && desk.can('strategy.approve'))) one,
    ];
    final calibrations = [
      for (final one in rowsOf(all['calibrations']))
        if (!(one['state'] == 'suggested' && desk.can('strategy.administer'))) one,
    ];
    final done = _CarriedOut(decisions, words: words);
    Widget lead([Cuts? grip]) => _Outcomes(all, desk: desk, grip: grip);
    Widget beneath([Cuts? grip]) =>
        asks.isEmpty ? done.on(grip) : _Asks(asks, desk: desk, grip: grip);

    return Sides([
      if (Gripping.isFor(context))
        Gripping(above: lead, below: beneath, share: 0.4)
      else ...[
        lead(),
        beneath(),
      ],
      if (asks.isNotEmpty) Aside(done),
      if (outcomes.length > 1)
        RowPanel(
          title: word('outcomes'),
          children: [
            ShortList([for (final one in outcomes.skip(1)) _outcome(context, desk, words, one)]),
          ],
        ),
      if (waiting.isNotEmpty)
        RowPanel(
          title: word('waiting'),
          children: [
            ShortList([
              for (final one in waiting)
                EntryRow(
                  name: isolated(words.title(one)),
                  lead: const PointLight(null),
                  about: words.line([
                    words.said(one['waits_for']) ?? word('waitsForItsDays'),
                    if (words.person(one['holder']) case final who?)
                      words('work.forWhom', {'name': who}),
                  ]),
                  goesOn: true,
                  onTap: desk.tap(context, '/strategy/decisions/${one['id']}'),
                ),
            ]),
          ],
        ),
      Aside(_HeldTrue(rowsOf(all['accounts']), desk: desk)),
      Aside(_marks(context, words, rowsOf(all['marks']), calibrations, desk)),
      // One that waits for a word stands above: then it is not said that none is written down.
      if (lessons.isNotEmpty || !asks.any((ask) => ask.$2))
        Aside(
          RowPanel(
            title: word('lessons'),
            about: lessons.isEmpty ? words('work.noLessons') : word('lessonsNote'),
            children: [if (lessons.isNotEmpty) LessonRows(lessons, desk: desk, leads: true)],
          ),
        ),
    ]);
  }

  /// One of the outcomes after the first: its line in the row, and how it was measured under it.
  Widget _outcome(BuildContext context, BoardDesk desk, BoardWords words, Json one) {
    final open = _toQuestion(context, desk, one);

    return FoldRow(
      name: _nameOf(words, one),
      figureText: apartSaid(words, one),
      about: words.named(one['outcome_name']),
      beneath: OutcomeLane(one, hue: hueOfOutcome(one['outcome'], context.hues)),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          OutcomeFacts(one),
          if (open != null) WordLink.on(words('answer.toDecision'), onPressed: open),
        ],
      ),
    );
  }

  /// What people said of the recommendations, a light each, and what was decided about a kind that was often wrong.
  Widget _marks(
    BuildContext context,
    BoardWords words,
    List<Json> marks,
    List<Json> calibrations,
    BoardDesk desk,
  ) {
    final given = [
      for (final one in marks)
        if ((shareOf(one['count']) ?? 0) > 0) one,
    ];

    return RowPanel(
      title: words('account.marks'),
      about: words(given.isEmpty ? 'marks.none' : 'account.marksNote'),
      children: [
        for (final one in given)
          EntryRow(
            name: words.named(one['name']),
            figureText: words.count(one['count']),
            beneath: _Lights([(one['key'], shareOf(one['count'])?.toInt() ?? 0)]),
          ),
        for (final one in calibrations) _calibration(context, desk, words, one),
      ],
    );
  }

  /// A kind of recommendation that is told as less sure, or was left as it is.
  Widget _calibration(BuildContext context, BoardDesk desk, BoardWords words, Json one) => FoldRow(
    name: words.named(one['kind_name']),
    lead: PointLight(one['state'] == 'in_force' ? context.hues.amber : null),
    about: words.named(one['state_name']),
    within: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Pairs(_countsOf(words, one)),
        SaidLines(one['does'], isQuiet: true),
        if (words.person(one['reviewed_by']) case final who?)
          ProseText(
            words('calibration.by', {'who': who, 'day': words.day(one['reviewed_at']) ?? ''}),
            style: context.type.bodySmall,
          ),
        if (one['review_note'] case final String note when note.isNotEmpty) QuoteText(note),
        if (desk.can('strategy.administer') && one['state'] == 'in_force')
          ActBar(firm: false, first: _decide(desk, words, one, 'end', isTaken: false)),
      ],
    ),
  );
}

String _nameOf(BoardWords words, Json outcome) => switch (mapOrNull(outcome['decision'])) {
  null => words('notOpen'),
  final decision => isolated(words.title(decision)),
};

/// What it was decided about may not be theirs to read, while its outcome is.
VoidCallback? _toQuestion(BuildContext context, BoardDesk desk, Json outcome) =>
    mapOrNull(outcome['decision']) == null
    ? null
    : desk.tap(context, '/strategy/decisions/${outcome['decision_id']}?tab=work');

List<(String, Object)> _countsOf(BoardWords words, Json one) => [
  for (final MapEntry(:key, :value) in mapOf(one['counts']).entries)
    if ((shareOf(value) ?? 0) > 0) (words('marks.of.$key'), words.count(value)),
];

/// Whether a kind of recommendation is told as less sure is decided by a person, with the password.
PageAct _decide(
  BoardDesk desk,
  BoardWords words,
  Json one,
  String label, {
  required bool isTaken,
}) => asksAbout(
  words('calibration.$label'),
  body: words.said(one['does']),
  said: words('calibration.${isTaken ? 'taken' : 'left'}'),
  asks: (_) => [noteAsk(words('form.note'), required: true)],
  send: (sent) async {
    await desk.repository.calibrate(idOf(one['id']), isTaken: isTaken, said: sent);

    return null;
  },
);

/// The latest outcome, large, on the line it lies on against what was expected.
class _Outcomes extends StatelessWidget {
  const _Outcomes(this.all, {required this.desk, this.grip});

  final Json all;
  final BoardDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final decisions = mapOf(all['decisions']);
    final outcomes = rowsOf(decisions['outcomes']);
    final first = outcomes.firstOrNull;
    final open = first == null ? null : _toQuestion(context, desk, first);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: words('account.outcomes'),
      onOpen: open == null ? null : (_) => open(),
      openSays: words('answer.toDecision'),
      padding: Tile.room.copyWith(bottom: grip == null ? null : 62 + Space.three),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (first == null)
              LargeSentence(words('account.noOutcomes'), style: context.type.headlineSmall)
            else ...[
              LargeSentence(_nameOf(words, first), style: context.type.titleLarge),
              OutcomeDrawn(first),
              Text(words.named(first['outcome_name']), style: context.type.titleMedium),
            ],
            if (decisions['some_are_withheld'] == true) const RegionNotes(isWithheld: true),
            SaidLines(all['could_not_say'], isInTheWay: true),
            ProseText(
              words.line([
                words.said(all['is_no_proof']),
                if (first != null) ...[
                  words.counted('account.alone', decisions['nothing_else_moved']),
                  ...besideSaid(words, first),
                ],
              ]),
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
          ],
        ),
      ),
    );
  }
}

/// How many of the decisions that were approved were carried out, a light each. Those there are none of stand together in
/// one line.
class _CarriedOut extends StatelessWidget {
  const _CarriedOut(this.decisions, {required this.words, this.grip});

  final Json decisions;
  final BoardWords words;
  final Cuts? grip;

  Widget on(Cuts? grip) => _CarriedOut(decisions, words: words, grip: grip);

  @override
  Widget build(BuildContext context) {
    final counts = rowsOf(decisions['carried_out']);
    int of(Json one) => shareOf(one['count'])?.toInt() ?? 0;
    final all = [for (final one in counts) of(one)].fold(0, (sum, one) => sum + one);
    final done = [
      for (final one in counts)
        if (one['key'] == 'done') of(one),
    ].fold(0, (sum, one) => sum + one);
    final ways = rowsOf(decisions['counts']);

    return Tile(
      block: (hues) => hues.teal,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(
                words.strings('strategy.phone.account.done'),
                style: context.type.titleMedium,
              ),
            ),
            Text(
              words.strings('strategy.phone.account.ofAll', {
                'n': words.count(done),
                'of': words.count(all),
              }),
              style: FigureSize.head.style(context),
            ),
            if (all > 0 && all <= CountDots.most)
              ExcludeSemantics(
                child: Wrap(
                  spacing: Space.one,
                  runSpacing: Space.one,
                  children: [
                    for (var at = 0; at < all; at++)
                      Container(
                        width: Space.four,
                        height: Space.four,
                        decoration: bead(
                          context,
                          at < done ? context.shades.text : null,
                          edge: context.shades.text,
                          width: 2,
                        ),
                      ),
                  ],
                ),
              ),
            if (words.line([
                  for (final group in [counts, ways])
                    for (final one in group)
                      if (of(one) > 0 && one['key'] != 'done')
                        words('account.count', {
                          'what': words.named(one['name']),
                          'n': words.count(of(one)),
                        }),
                  if ([
                        for (final group in [counts, ways])
                          for (final one in group)
                            if (of(one) == 0) words.named(one['name']),
                      ]
                          // Where all of it is nought, the count over it has said so.
                          case final none
                      when none.isNotEmpty && none.length < counts.length + ways.length)
                    words.strings('strategy.phone.account.none', {
                      'what': words.list([none.first, ...none.skip(1).map(amidLine)]),
                    }),
                ])
                case final said when said.isNotEmpty)
              ProseText(said),
            ProseText(words('account.doneNote'), style: context.type.bodySmall),
          ],
        ),
      ),
    );
  }
}

/// Kinds of recommendation and lessons that wait for a word of this reader, one at a time, and all of them in a sheet.
class _Asks extends StatelessWidget {
  const _Asks(this.waiting, {required this.desk, this.grip});

  /// Each with whether it is a lesson.
  final List<(Json, bool isLesson)> waiting;
  final BoardDesk desk;
  final Cuts? grip;

  static List<(Json, bool isLesson)> waitingOf(BoardDesk desk, Json all) => [
    if (desk.can('strategy.administer'))
      for (final one in rowsOf(all['calibrations']))
        if (one['state'] == 'suggested') (one, false),
    if (desk.can('strategy.approve'))
      for (final one in rowsOf(all['lessons']))
        if (one['state'] == 'proposed') (one, true),
  ];

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final title = words.strings('strategy.phone.account.asks');
    // The word is given on a sheet, and the page is read again after it.
    Answer answer(PageAct act, IconData sign) => Answer(act.label, sign, () async {
      await act.form!(context);

      return false;
    });

    return Matters(
      [
        for (final (one, isLesson) in waiting)
          if (isLesson)
            Matter(
              key: 'lesson/${one['id']}',
              what: isolated('${one['text']}'),
              kind: words('kinds.${one['kind']}'),
              due: words('lessons.writtenBy', {
                'who': words.person(one['written_by']) ?? words('lessons.somebody'),
                'day': words.day(one['written_at']) ?? '',
              }),
              why: words('lessons.approvedNote'),
              yes: answer(reviewLesson(desk, words, one, 'approved'), Signs.check),
              no: answer(reviewLesson(desk, words, one, 'retired'), Signs.close),
            )
          else
            Matter(
              key: 'kind/${one['id']}',
              what: words.named(one['kind_name']),
              kind: words.named(one['state_name']),
              due: beside(words.strings, [
                for (final (name, count) in _countsOf(words, one)) '$name $count',
              ]),
              why: words.said(one['does']),
              yes: answer(_decide(desk, words, one, 'take', isTaken: true), Signs.check),
              no: answer(_decide(desk, words, one, 'leave', isTaken: false), Signs.close),
            ),
      ],
      title: title,
      emptySays: title,
      grip: grip,
      allSays: words.strings('statistics.showAll', {'n': '${waiting.length}'}),
      onAll: waiting.length < 2
          ? null
          : () => openSheet<void>(
              context,
              title: title,
              builder: (_) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final (one, isLesson) in waiting)
                    if (!isLesson)
                      EntryRow(
                        name: words.named(one['kind_name']),
                        about: words.said(one['does']),
                        lead: PointLight(context.hues.amber),
                      ),
                  LessonRows(
                    [
                      for (final (one, isLesson) in waiting)
                        if (isLesson) one,
                    ],
                    desk: desk,
                    leads: true,
                  ),
                ],
              ),
            ),
    );
  }
}

/// How each part of the center that foretold something did: a light for each time, teal where it held and coral where it
/// did not. What all of them lack is said once.
class _HeldTrue extends StatelessWidget {
  const _HeldTrue(this.accounts, {required this.desk});

  final List<Json> accounts;
  final BoardDesk desk;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);

    return RowPanel(
      title: words('account.others'),
      about: words(accounts.isEmpty ? 'account.noOthers' : 'account.othersNote'),
      children: [
        for (final one in accounts)
          () {
            final open = desk.tap(context, one['link'] as String?);
            final counts = [
              for (final count in rowsOf(one['counts']))
                if ((shareOf(count['count']) ?? 0) > 0) count,
            ];

            return EntryRow(
              name: words.named(one['title']),
              figureText: switch (pointsText(words.strings, one['value'])) {
                final value? => isolated(value),
                null => null,
              },
              about: byItsNumber(
                words.line([
                  beside(words.strings, [
                    for (final count in counts)
                      words('account.count', {
                        'what': words.named(count['name']),
                        'n': words.count(count['count']),
                      }),
                  ]),
                  words.said(one['why_none']),
                ]),
              ),
              beneath: counts.isEmpty
                  ? null
                  : _Lights([
                      for (final count in counts)
                        (count['key'], shareOf(count['count'])?.toInt() ?? 0),
                    ]),
              goesOn: open != null,
              onTap: open,
            );
          }(),
      ],
    );
  }
}

/// A light for each that is counted, in the hue of what it says. More than two lines of them are a figure and no field.
class _Lights extends StatelessWidget {
  const _Lights(this.counts);

  final List<(Object?, int)> counts;

  static HueStep? _hueOf(Object? key, Spectrum hues) => switch (key) {
    'within' || 'useful' || 'right' || 'real' || 'helped' => hues.teal,
    'outside' || 'wrong' || 'false_alarm' || 'missed' => hues.coral,
    'incomplete' => hues.amber,
    _ => null,
  };

  @override
  Widget build(BuildContext context) =>
      [for (final (_, count) in counts) count].fold(0, (sum, one) => sum + one) > 40
      ? const SizedBox.shrink()
      : ExcludeSemantics(
          child: Wrap(
            spacing: Space.one,
            runSpacing: Space.one,
            children: [
              for (final (key, count) in counts)
                for (var at = 0; at < count; at++) PointLight(_hueOf(key, context.hues)),
            ],
          ),
        );
}
