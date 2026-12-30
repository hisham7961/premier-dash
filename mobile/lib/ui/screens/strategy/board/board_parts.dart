/// What the page of a meeting and the page of a question both show: the options beside one another, what
/// each may bring or cost, the work that was given out, and what a model made of it in words.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../look/look_words.dart' show doesAtOnce;
import '../parts/compare.dart';
import '../parts/project.dart';
import '../parts/said.dart';
import 'board_forms.dart';
import 'board_words.dart';

Json? _factOf(Object? facts, String key) =>
    mapOrNull(rowsOf(facts).where((one) => one['key'] == key).firstOrNull?['more']);

/// What the engine of projects and the simulation said of each option, where they said anything.
List<({Json option, Json? more, Json? change})> workedOptions(Json session) => [
  for (final option in rowsOf(mapOf(session['version'])['options']))
    (
      option: option,
      more: _factOf(session['facts'], 'money.${option['key']}'),
      change: _factOf(session['facts'], 'whatif.${option['key']}'),
    ),
].where((one) => one.more != null || one.change != null).toList();

/// What each option may bring or cost: in the likely case, in a bad and a good one. Worked out by the
/// engine of projects, never drawn into one figure. Null where nothing was worked out.
Widget? moneyOfOptions(BoardWords words, Json session, {bool isWhole = false}) {
  String word(String key, [Json? args]) => words('money.$key', args);
  final worked = workedOptions(session);
  final lines = [
    for (final line in const ['base', 'worst', 'best', 'lowest_cash'])
      if (worked.any((one) => one.more?[line] != null)) line,
  ];
  final hasChange = worked.any((one) => one.change != null);
  if (worked.isEmpty || (lines.isEmpty && !hasChange)) return null;

  ComparedLine said(String label, String? amount, String otherwise) => ComparedLine.fact(label, {
    if (amount == null) 'why_none': {'text': otherwise} else 'said': {'text': amount},
  });

  return BoardParts([
    CompareCards(
      items: [
        for (final one in worked)
          Compared(
            title: isolated('${one.option['name']}'),
            lines: [
              for (final line in lines)
                said(
                  word(line),
                  one.more == null
                      ? null
                      : amountSaid(words.strings, one.more![line], one.more!['currency']),
                  word(const {'worst', 'best'}.contains(line) ? 'noCase' : 'nobody'),
                ),
              if (hasChange)
                ComparedLine.fact(word('change'), switch (one.change) {
                  null => {
                    'why_none': {'text': word('nobody')},
                  },
                  final change => {
                    'figure': {'metric': change['then'], 'kind': 'money'},
                    if (change['waits'] case final waits? when waits != false)
                      'why_none': {'text': word('waits')},
                  },
                }, note: word('changeNote')),
            ],
          ),
      ],
    ),
    if (isWhole)
      for (final one in worked)
        if (mapOrNull(one.more?['figures']) case final figures? when figures['cases'] != null)
          Folded(
            title: word('work', {'what': isolated('${one.option['name']}')}),
            children: [ProjectFigures(figures)],
          ),
  ]);
}

/// Work that was given out, a line each: for whom, until when, and whether it is done.
List<Widget> workRows(BoardWords words, Object? tasks) => [
  for (final one in rowsOf(tasks))
    RowTile(
      title: '${one['title']}',
      quiet: const {'done', 'cancelled'}.contains(one['state']),
      chips: [
        if (const {'done', 'cancelled'}.contains(one['state']))
          StatusChip(words.strings('strategy.state.${one['state']}')),
      ],
      lines: [
        words.line([
          switch (one['assigned_to']) {
            final String who when who.isNotEmpty => words('work.forWhom', {'name': isolated(who)}),
            _ => words('work.forNobody'),
          },
          if (words.day(one['target_on']) case final day?) words('work.due', {'day': day}),
        ]),
      ],
    ),
];

/// The options against what they are judged by. An option carries its points only with how much of it is
/// known, and what it would come to if all that is not known went against it or for it.
class OptionsJudged extends StatelessWidget {
  const OptionsJudged(this.result, {super.key});

  final Json result;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final strings = words.strings;
    String word(String key, [Json? args]) => words('matrix.$key', args);
    String points(Object? value) => isolated(pointsText(strings, value) ?? words.notKnown);
    Json text(String said) => {
      'said': {'text': said},
    };
    final options = rowsOf(result['options']);
    final shares = sharesOf(result['weights']);
    final hasBlockers = options.any((one) => listOf(one['blockers']).isNotEmpty);

    List<ComparedLine> lines(Json one) {
      final blockers = listOf(one['blockers']);

      return [
        ComparedLine.fact(
          word('score'),
          one['score'] == null
              ? {
                  'why_none': {'text': word(blockers.isNotEmpty ? 'blocked' : 'tooLittle')},
                }
              : text(points(one['score'])),
          note: word('scoreNote'),
        ),
        ComparedLine.fact(word('known'), switch (shareText(one['coverage'])) {
          null => null,
          final share => text(share),
        }),
        ComparedLine.fact(
          word('span'),
          one['lowest'] == null
              ? null
              : text(
                  one['lowest'] == one['highest']
                      ? word('fixed')
                      : word('between', {
                          'low': points(one['lowest']),
                          'high': points(one['highest']),
                        }),
                ),
          note: word('spanNote'),
        ),
        if (hasBlockers)
          if (blockers.isEmpty)
            ComparedLine.fact(word('blockers'), text(word('noBlockers')))
          else
            ComparedLine(word('blockers'), value: SaidLines(blockers, isInTheWay: true)),
        for (final first in rowsOf(options.first['marks']))
          ComparedLine.fact(
            words.named(first['name']),
            switch (rowsOf(one['marks'])
                .where((mark) => mark['criterion'] == first['criterion'])
                .firstOrNull) {
              final mark? when mark['value'] != null => text(
                word(mark['stands_in_the_way'] == true ? 'inTheWay' : 'mark', {
                  'points': points(mark['value']),
                  'why': words.said(mark['why']) ?? '',
                }).trim(),
              ),
              final mark => {'why_none': ?mark?['why']},
            },
            note: switch (shareText(shares['${first['criterion']}'])) {
              null => null,
              final share => word('weighs', {'share': share}),
            },
          ),
      ];
    }

    return options.isEmpty
        ? const SizedBox.shrink()
        : CompareCards(
            items: [
              for (final one in options)
                Compared(
                  title: isolated('${one['name']}'),
                  subtitle: one['key'] == result['recommended'] ? word('recommended') : null,
                  lines: lines(one),
                ),
            ],
          );
  }
}

/// What the engine worked out, in the words of a model: asked for by a person, with its numbers checked,
/// and never more than wording. [voice] is one of the voices, or null for the whole.
class InWords extends StatelessWidget {
  const InWords({super.key, required this.desk, required this.session, this.voice});

  final BoardDesk desk;
  final Json session;
  final String? voice;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final language = words.strings.locale.languageCode;
    final kept = rowsOf(session['words']).where((one) => one['voice'] == voice);
    final written =
        kept.where((one) => one['language'] == language).firstOrNull ?? kept.firstOrNull;
    final mayAsk = desk.can('strategy.use_ai') && written?['language'] != language;

    return BoardParts([
      if (written != null) ...[
        QuoteText('${written['text']}'),
        BoardNote(
          words('words.by', {
            'model': isolated('${written['model']}'),
            'when': words.moment(written['written_at']) ?? '',
          }),
        ),
      ] else if (!mayAsk)
        BoardNote(words('words.none')),
      if (mayAsk)
        ActBar(
          firm: false,
          first: doesAtOnce(
            words(written == null ? 'words.ask' : 'words.askHere'),
            words('words.done'),
            () =>
                desk.repository.putIntoWords(idOf(session['id']), voice: voice, language: language),
          ),
        ),
    ], spacing: 8);
  }
}
