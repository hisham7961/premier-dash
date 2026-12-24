/// What was decided and foretold beside what came of it: whether it was done, the outcome against what was
/// agreed, how the other parts of the center did, how useful the recommendations were, what was learned.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/said.dart';
import '../strategy_page.dart';
import 'board_forms.dart';
import 'board_words.dart';

/// What was expected beside what came of it. That a figure moved after a decision is said to prove
/// nothing, every time.
class OutcomeFacts extends StatelessWidget {
  const OutcomeFacts(this.one, {super.key});

  final Json one;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    String word(String key, [Json? args]) => words('outcome.$key', args);
    final measure = mapOf(one['measure']);
    final before = mapOrNull(one['before']);
    final after = mapOf(one['after']);

    return BoardParts([
      Wrap(children: [stateChip('outcome', one['outcome'], words.named(one['outcome_name']))]),
      BoardFacts([
        fact(word('measure'), isolated(words.named(measure['name']))),
        fact(word('days'), words.days(one['from'], one['to'])),
        if (before != null)
          fact(
            word('before'),
            words.read(before, measure),
            words.days(before['from'], before['to']),
          ),
        fact(word('expected'), words.amount(one['expected'], measure) ?? words.notKnown),
        fact(word('after'), words.read(after, measure), switch (one['note']) {
          final String note when note.isNotEmpty => word('told', {
            'who': words.person(one['told_by']) ?? words('lessons.somebody'),
            'what': isolated(note),
          }),
          _ => null,
        }),
        fact(word('apart'), _apart(words, one, withAmount: true)),
      ]),
      ..._beside(words, one).map(BoardNote.new),
      SaidLines([...listOf(one['could_not_say']), one['is_no_proof']], isQuiet: true),
    ], spacing: 8);
  }
}

/// How far it lay from what was expected, as an amount and as a share of it.
String? _apart(BoardWords words, Json one, {bool withAmount = false}) {
  final amount = words.amount(one['variance'], mapOf(one['measure']));
  final share = words.percent(one['off_percent'], signed: true, most: 1);

  return switch ((amount, share)) {
    (final amount?, final share?) when withAmount => '$amount ($share)',
    _ => withAmount ? amount ?? share : share ?? amount,
  };
}

/// What else of the company fell into the same days: it may have moved the figure as well.
List<String> _beside(BoardWords words, Json one) => [
  if (listOf(one['beside']).length case final count when count > 0)
    words.counted('outcome.beside', count),
  if (one['beside_withheld'] == true) words('outcome.besideWithheld'),
];

/// What was learned. A lesson is told to the next question of its kind only once somebody approved it,
/// and in this company alone.
class LessonsCard extends StatelessWidget {
  const LessonsCard({
    super.key,
    required this.desk,
    required this.title,
    required this.lessons,
    required this.none,
    this.note,
    this.foot,
    this.leads = false,
  });

  final BoardDesk desk;
  final String title;
  final String? note;
  final List<Json> lessons;
  final String none;
  final Widget? foot;

  /// With the way to the question each came of.
  final bool leads;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    String word(String key, [Json? args]) => words('lessons.$key', args);

    return RowsCard(
      title: title,
      note: note,
      empty: none,
      most: 8,
      rows: [
        for (final one in lessons)
          RowTile(
            title: leads ? words('kinds.${one['kind']}') : words.named(one['state_name']),
            chips: [if (leads) stateChip('lesson', one['state'], words.named(one['state_name']))],
            lines: [
              word('writtenBy', {
                'who': words.person(one['written_by']) ?? word('somebody'),
                'day': words.day(one['written_at']) ?? '',
              }),
              if (words.person(one['reviewed_by']) case final who?)
                word('reviewedBy', {'who': who, 'day': words.day(one['reviewed_at']) ?? ''}),
              if (one['review_note'] case final String note when note.isNotEmpty) isolated(note),
            ],
            children: [
              QuoteText('${one['text']}'),
              if (leads)
                if (desk.tap(context, '/strategy/decisions/${one['decision_id']}') case final open?)
                  LinkLine(words('answer.toDecision'), open),
              if (desk.can('strategy.approve') && one['state'] != 'retired')
                ActBar(
                  firm: false,
                  first: one['state'] == 'proposed'
                      ? _review(words, one, 'approved')
                      : _review(words, one, 'retired'),
                  others: [if (one['state'] == 'proposed') _review(words, one, 'retired')],
                ),
            ],
          ),
      ],
      foot: [?foot],
    );
  }

  PageAct _review(BoardWords words, Json one, String state) => asksAbout(
    words('lessons.$state'),
    body: words('lessons.${state}Note'),
    said: words('lessons.is_$state'),
    asks: (_) => [noteAsk(words('form.note'))],
    send: (sent) async {
      await desk.repository.reviewLesson(idOf(one['id']), state, sent);

      return null;
    },
  );
}

class AccountabilityScreen extends StatelessWidget {
  const AccountabilityScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.accountability',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final desk = BoardDesk(auth: auth, filters: filters, subject: subject);

      return [
        ProseText(BoardWords(context)('account.subtitle')),
        AsyncSection<Json>(
          rows: 6,
          panel: true,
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
    Widget counted(Object? counts) => BoardFacts([
      for (final one in rowsOf(counts)) fact(words.named(one['name']), words.count(one['count'])),
    ]);

    return BoardParts([
      BoardCard(
        title: word('done'),
        note: word('doneNote'),
        children: [
          if (decisions['some_are_withheld'] == true) const RegionNotes(isWithheld: true),
          counted(decisions['carried_out']),
          counted(decisions['counts']),
          if (outcomes.isNotEmpty)
            BoardNote(words.counted('account.alone', decisions['nothing_else_moved'])),
          SaidLines(all['could_not_say'], isInTheWay: true),
        ],
      ),
      RowsCard(
        title: word('outcomes'),
        note: words.said(all['is_no_proof']),
        empty: word('noOutcomes'),
        most: 8,
        rows: [for (final one in outcomes) _outcome(context, desk, words, one)],
      ),
      if (waiting.isNotEmpty)
        RowsCard(
          title: word('waiting'),
          most: 8,
          rows: [
            for (final one in waiting)
              RowTile(
                title: isolated(words.title(one)),
                onTap: desk.tap(context, '/strategy/decisions/${one['id']}'),
                lines: [
                  words.said(one['waits_for']) ?? word('waitsForItsDays'),
                  if (words.person(one['holder']) case final who?)
                    words('work.forWhom', {'name': who}),
                ],
              ),
          ],
        ),
      RowsCard(
        title: word('others'),
        note: word('othersNote'),
        empty: word('noOthers'),
        rows: [
          for (final one in rowsOf(all['accounts']))
            RowTile(
              title: words.named(one['title']),
              onTap: desk.tap(context, one['link'] as String?),
              figure: switch (pointsText(words.strings, one['value'])) {
                null => null,
                final value => Text(isolated(value)),
              },
              lines: [
                words.said(one['why_none']),
                for (final count in rowsOf(one['counts']))
                  word('count', {
                    'what': words.named(count['name']),
                    'n': words.count(count['count']),
                  }),
              ],
            ),
        ],
      ),
      BoardCard(title: word('marks'), note: word('marksNote'), children: [counted(all['marks'])]),
      for (final one in rowsOf(all['calibrations'])) _calibration(desk, words, one),
      LessonsCard(
        desk: desk,
        leads: true,
        title: word('lessons'),
        note: word('lessonsNote'),
        lessons: rowsOf(all['lessons']),
        none: words('work.noLessons'),
      ),
    ]);
  }

  Widget _outcome(BuildContext context, BoardDesk desk, BoardWords words, Json one) {
    String word(String key, [Json? args]) => words('account.$key', args);
    final measure = mapOf(one['measure']);
    final decision = mapOrNull(one['decision']);

    return RowTile(
      title: decision == null ? words('notOpen') : isolated(words.title(decision)),
      chips: [stateChip('outcome', one['outcome'], words.named(one['outcome_name']))],
      // What it was decided about may not be theirs to read, while its outcome is.
      onTap: decision == null
          ? null
          : desk.tap(context, '/strategy/decisions/${one['decision_id']}?tab=work'),
      lines: [
        word('measured', {
          'what': isolated(words.named(measure['name'])),
          'days': words.days(one['from'], one['to']) ?? '',
        }),
        ..._beside(words, one),
      ],
      children: [
        BoardFacts([
          fact(word('expected'), words.amount(one['expected'], measure) ?? words.notKnown),
          fact(word('real'), words.read(mapOf(one['after']), measure)),
          fact(word('apart'), _apart(words, one)),
        ]),
      ],
    );
  }

  /// A kind of recommendation that was often marked as wrong. A person decides whether it is told as less
  /// sure, with the password.
  Widget _calibration(BoardDesk desk, BoardWords words, Json one) {
    String word(String key, [Json? args]) => words('calibration.$key', args);
    final state = one['state'];

    PageAct decide(String label, {required bool isTaken}) => asksAbout(
      word(label),
      body: words.said(one['does']),
      said: word(isTaken ? 'taken' : 'left'),
      asks: (_) => [noteAsk(words('form.note'), required: true)],
      send: (sent) async {
        await desk.repository.calibrate(idOf(one['id']), isTaken: isTaken, said: sent);

        return null;
      },
    );

    return BoardCard(
      title: words.named(one['kind_name']),
      note: words('account.marks'),
      children: [
        Wrap(children: [stateChip('calibration', state, words.named(one['state_name']))]),
        BoardFacts([
          for (final MapEntry(:key, :value) in mapOf(one['counts']).entries)
            if ((shareOf(value) ?? 0) > 0) fact(words('marks.of.$key'), words.count(value)),
        ]),
        SaidLines(one['does'], isQuiet: true),
        if (words.person(one['reviewed_by']) case final who?)
          BoardNote(word('by', {'who': who, 'day': words.day(one['reviewed_at']) ?? ''})),
        if (one['review_note'] case final String note when note.isNotEmpty) QuoteText(note),
        if (desk.can('strategy.administer') && const {'suggested', 'in_force'}.contains(state))
          ActBar(
            firm: false,
            first: state == 'suggested'
                ? decide('take', isTaken: true)
                : decide('end', isTaken: false),
            others: [if (state == 'suggested') decide('leave', isTaken: false)],
          ),
      ],
    );
  }
}
