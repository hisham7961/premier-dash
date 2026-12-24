/// One version of a question, as it is weighed: how far it reaches, the options, what is assumed, what
/// counts for how much, and the choice. And what one version says otherwise than another.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show NoteBox;
import '../../legal/compliance_pieces.dart';
import '../parts/compare.dart';
import '../parts/said.dart';
import '../parts/statement.dart';
import 'board_forms.dart';
import 'board_words.dart';

/// Null where nobody wrote anything.
String? _wrote(Object? text) => text is String && text.isNotEmpty ? isolated(text) : null;

String _tolerated(BoardWords words, Object? percent) => words.percent(percent) ?? words.notKnown;

/// What is chosen, by whom it is carried out, until when it holds and by what it is judged.
Widget choiceFacts(BoardWords words, Json version) {
  final measure = mapOrNull(version['measure']);
  final before = mapOrNull(measure?['before']);
  String word(String key, [Json? args]) => words('version.$key', args);

  return BoardFacts([
    fact(word('chosen'), _wrote(optionName(version, version['chosen']))),
    fact(word('because'), _wrote(version['because'])),
    fact(word('responsible'), words.person(version['responsible'])),
    fact(word('holdsUntil'), words.day(version['holds_until'])),
    fact(
      word('measure'),
      measure != null
          ? words.judged(measure)
          : version['measure_withheld'] == true
          ? words('notOpen')
          : null,
      measure == null
          ? null
          : words.line([
              word('tolerance', {'percent': _tolerated(words, measure['tolerance'])}),
              if (before != null)
                before['value'] == null
                    ? words.said(before['why_none']) ?? word('beforeUnknown')
                    : word('before', {
                        'amount': words.amount(before['value'], measure) ?? words.notKnown,
                        'days': words.days(before['from'], before['to']) ?? '',
                      }),
            ]),
    ),
  ]);
}

bool _hasChoice(Json version) => const [
  'chosen',
  'because',
  'responsible',
  'holds_until',
  'measure',
].any((name) => version[name] != null);

/// The options beside one another, leaving things as they are among them. What nobody said is said to be so.
class OptionsBeside extends StatelessWidget {
  const OptionsBeside({super.key, required this.version, this.goals = const {}});

  final Json version;

  /// What a goal is called, where this reader has the list of them.
  final Map<String, String> goals;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final strings = words.strings;
    String word(String key, [Json? args]) => words('options.$key', args);
    Json text(String said) => {
      'said': {'text': said},
    };
    final options = rowsOf(version['options']);
    bool has(String name) => options.any((one) => listOf(one[name]).isNotEmpty);

    Json? judged(Object? its, String family) => switch (mapOrNull(its)) {
      {'state': final String state, 'because': final Object? because} => text(
        words.line([words('$family.$state'), _wrote(because)]),
      ),
      _ => null,
    };
    Json? money(Json one) {
      if (one['money_withheld'] == true) return text(words('notOpen'));
      final said = words.line([
        if (mapOrNull(one['cost']) case final cost?)
          word('costs', {
            'amount': words.amount(cost['amount'], cost) ?? words.notKnown,
            'basis': words.basis(cost['basis']),
          }),
        if (mapOrNull(one['project']) case final project?)
          words.counted('options.worked', project['months'], {
            'lines': words.count(listOf(project['lines']).length),
          }),
      ]);

      return said.isEmpty ? null : text(said);
    }

    ComparedLine line(
      Json one,
      String key,
      Json? Function() of, {
      String? label,
      String? note,
    }) => ComparedLine.fact(
      word(label ?? key),
      // Nothing is asked of leaving things as they are, so it does not say that nobody answered.
      one['is_nothing'] == true ? text(word('same')) : of(),
      note: note,
    );

    return CompareCards(
      items: [
        for (final one in options)
          Compared(
            title: isolated('${one['name']}'),
            subtitle: one['key'] == version['chosen'] ? word('chosen') : null,
            lines: [
              line(one, 'what', () => _wrote(one['what']) == null ? null : {'text': one['what']}),
              line(one, 'money', () => money(one)),
              line(
                one,
                'where',
                () => switch (listOf(one['countries'])) {
                  [] => null,
                  final all => text(
                    words.list([for (final code in all) countryName(strings, code) ?? '$code']),
                  ),
                },
              ),
              line(
                one,
                'serves',
                () => switch (listOf(one['serves'])) {
                  [] => text(word('servesNone')),
                  final all => text(
                    words.list([for (final key in all) isolated(goals[key] ?? word('aGoal'))]),
                  ),
                },
              ),
              line(one, 'ability', () => judged(one['ability'], 'ability')),
              line(one, 'reaction', () => judged(one['reaction'], 'reaction')),
              if (one['is_nothing'] != true && listOf(one['risks']).isNotEmpty)
                ComparedLine(
                  word('risks'),
                  note: word('risksNote'),
                  value: SaidLines([
                    for (final risk in rowsOf(one['risks']))
                      {
                        'text': word(_wrote(risk['answer']) == null ? 'risk' : 'riskAnswered', {
                          'text': _wrote(risk['text']) ?? '',
                          'likelihood': words('steps.${risk['likelihood']}'),
                          'effect': words('steps.${risk['effect']}'),
                          'answer': _wrote(risk['answer']) ?? '',
                        }),
                      },
                  ]),
                )
              else
                line(one, 'risks', () => text(word('noRisks')), note: word('risksNote')),
              if (has('levers'))
                line(
                  one,
                  'levers',
                  () => switch (rowsOf(one['levers'])) {
                    [] => text(word('noLevers')),
                    final all => text(
                      words.list([
                        for (final lever in all)
                          '${words('levers.${lever['lever']}')} '
                              '${words.percent(lever['percent'], signed: true) ?? words.notKnown}',
                      ]),
                    ),
                  },
                ),
              if (has('evidence_ids'))
                line(one, 'evidence', () => {'count': listOf(one['evidence_ids']).length}),
            ],
          ),
      ],
    );
  }
}

/// One version in full. What is written on the web is read here as well.
class DecisionContent extends StatefulWidget {
  const DecisionContent({super.key, required this.desk, required this.version, this.one});

  final BoardDesk desk;
  final Json? version;

  /// The whole question, where this is the version that stands now. Null for the one a meeting was about,
  /// which is only read.
  final Json? one;

  @override
  State<DecisionContent> createState() => _DecisionContentState();
}

class _DecisionContentState extends State<DecisionContent> {
  Map<String, String> _goals = const {};

  /// The goals whose names were asked for.
  final _asked = <String>{};

  @override
  void initState() {
    super.initState();
    _nameWhatIsNew();
  }

  @override
  void didUpdateWidget(DecisionContent old) {
    super.didUpdateWidget(old);
    _nameWhatIsNew();
  }

  /// The page is read again, and an option can serve a goal then that none served before.
  void _nameWhatIsNew() {
    final served = {
      for (final option in rowsOf(widget.version?['options']))
        for (final goal in listOf(option['serves'])) '$goal',
    };
    if (_asked.containsAll(served)) return;
    _asked.addAll(served);
    _name();
  }

  /// The names of the goals. Without them each is called a goal of the company, and the page stands.
  Future<void> _name() async {
    try {
      final material = await widget.desk.repository.material();
      if (!mounted) return;
      final words = BoardWords(context);
      setState(
        () => _goals = {
          for (final goal in rowsOf(material['goals'])) '${goal['key']}': words.named(goal['name']),
        },
      );
    } on Object {
      return;
    }
  }

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    String word(String key, [Json? args]) => words('version.$key', args);
    final desk = widget.desk;
    final (version, one) = (widget.version, widget.one);
    final mayWrite = one != null && desk.can(mayPrepare) && mayBeWritten(one);
    if (version == null) {
      return BoardCard(
        title: word('options'),
        children: [
          ProseText(word('nothingWritten')),
          if (mayWrite) BoardNote(words('phone.writtenOnTheWeb')),
        ],
      );
    }

    final options = rowsOf(version['options']);
    final isHidden = options.any((one) => one['money_withheld'] == true);
    final (hasScope, hasBaseline) = (
      _wrote(version['scope']) != null,
      _wrote(version['baseline']) != null,
    );
    final voided = mapOf(version['void_because']);
    final weights = sharesOf(version['weights']);
    final hasChoice = _hasChoice(version) || version['measure_withheld'] == true;

    return BoardParts([
      if (listOf(voided['said']).isNotEmpty || voided['withheld'] == true)
        NoteBox(
          tone: Urgency.danger,
          title: word('void'),
          lines: [
            ...sentencesOf(words.strings, voided['said']),
            if (voided['withheld'] == true) words('decision.lookAgainWithheld'),
          ],
        ),
      BoardCard(
        title: word('reach'),
        children: [
          BoardFacts([
            fact(word('question'), _wrote(version['question'])),
            fact(word('scope'), _wrote(version['scope'])),
            fact(word('baseline'), _wrote(version['baseline'])),
          ]),
          if (!hasScope || !hasBaseline)
            BoardNote(
              word(
                hasScope
                    ? 'noBaseline'
                    : hasBaseline
                    ? 'noScope'
                    : 'noReach',
              ),
            ),
          if (one != null)
            LinkLine(
              word('evidence'),
              () => showEvidence(
                context,
                what: words.title(one),
                load: () => desk.repository.evidence(idOf(one['id'])),
              ),
            ),
        ],
      ),
      SectionCard(
        title: word('options'),
        child: BoardParts([
          BoardNote(word('optionsNote')),
          if (mayWrite) BoardNote(isHidden ? word('hidden') : words('phone.writtenOnTheWeb')),
        ], spacing: 6),
      ),
      OptionsBeside(version: version, goals: _goals),
      BoardCard(
        title: word('choice'),
        children: [
          if (hasChoice) choiceFacts(words, version) else ProseText(word('notChosen')),
          if (mayWrite && !isHidden) ActBar(firm: false, first: chooseOption(desk, words, one)),
        ],
      ),
      RowsCard(
        title: word('assumptions'),
        note: word('assumptionsNote'),
        empty: word('noAssumptions'),
        rows: [
          for (final one in rowsOf(version['assumptions']))
            RowTile(
              title: isolated('${one['text']}'),
              chips: [
                StateChip(
                  words.basis(one['basis']),
                  one['basis'] == 'assumed' ? Signal.warning : Signal.none,
                ),
              ],
              lines: [
                if (_wrote(one['source']) case final source?)
                  word('source', {'what': source})
                else if (one['basis'] == 'assumed')
                  word('noSource'),
              ],
            ),
        ],
      ),
      BoardCard(
        title: word('weights'),
        children: [
          if (weights.isEmpty)
            ProseText(word('usualWeights'))
          else ...[
            BoardFacts([
              for (final MapEntry(:key, :value) in weights.entries)
                fact(words('criteria.$key'), shareText(value) ?? words.notKnown),
            ]),
            if (_wrote(version['weights_because']) case final because?)
              ProseText('${word('weightsBecause')} $because'),
          ],
        ],
      ),
    ]);
  }
}

/// What one version says otherwise than another, in the words each was written in.
class VersionDifferences extends StatelessWidget {
  const VersionDifferences({
    super.key,
    required this.desk,
    required this.one,
    required this.from,
    required this.to,
  });

  final BoardDesk desk;
  final Json one;
  final String from;
  final String to;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    // Another pair is another question.
    key: ValueKey('$from-$to'),
    load: () => desk.repository.differences(idOf(one['id']), from: from, to: to),
    builder: (context, answer) {
      final words = BoardWords(context);
      final all = rowsOf(answer['differences']);
      final isWithheld = answer['some_are_withheld'] == true;
      String word(String key) => words('versions.$key');

      return BoardParts([
        if (all.isEmpty && !isWithheld) ProseText(word('noDifference')),
        for (final its in all)
          BoardFacts([
            fact(
              words.named(its['name']),
              '${word('was')}: ${_written(words, all, its['field'], its['before'], its['after'])}',
              '${word('is')}: ${_written(words, all, its['field'], its['after'], its['before'])}',
            ),
          ]),
        if (isWithheld) const RegionNotes(isWithheld: true),
      ], spacing: 12);
    },
  );

  String _written(BoardWords words, List<Json> all, Object? field, Object? value, Object? other) {
    if (value == null ||
        value == '' ||
        value is List && value.isEmpty ||
        value is Map && value.isEmpty) {
      return words('versions.nothing');
    }

    return switch (field) {
      'options' => words.list([
        for (final option in rowsOf(value))
          switch (rowsOf(other).where((its) => its['key'] == option['key']).firstOrNull) {
            final its? when '$its' != '$option' => words('versions.optionChanged', {
              'name': isolated('${option['name']}'),
            }),
            _ => isolated('${option['name']}'),
          },
      ]),
      // What was chosen is a key: its name stands in the options, those of either version first.
      'chosen' => isolated(
        '${[
              for (final its in all)
                if (its['field'] == 'options') ...[...rowsOf(its['before']), ...rowsOf(its['after'])],
              ...rowsOf(mapOf(one['version'])['options']),
            ].where((option) => option['key'] == value).firstOrNull?['name'] ?? value}',
      ),
      'assumptions' => words.list([
        for (final its in rowsOf(value))
          '${isolated('${its['text']}')} (${words.basis(its['basis'])})',
      ]),
      'weights' => words.list([
        for (final MapEntry(:key, value: share) in sharesOf(value).entries)
          '${words('criteria.$key')} ${shareText(share) ?? words.notKnown}',
      ]),
      'responsible' => words.person(value) ?? words('versions.nothing'),
      'holds_until' => words.day(value) ?? words('versions.nothing'),
      'measure' => words.judged(mapOf(value)),
      _ => isolated('$value'),
    };
  }
}
