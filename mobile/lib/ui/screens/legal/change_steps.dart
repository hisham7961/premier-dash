/// What should follow from a changed text: each step with its answer, and the form of each answer.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'law_pieces.dart';
import 'legal_rates.dart';
import 'paper_pieces.dart';
import 'source_pieces.dart';
import 'source_screen.dart';

/// One question, for a word with an answer.
FormSheet noteSheet(
  Strings strings, {
  required String title,
  required Future<void> Function(Json body) send,
  String? body,
  String? action,
  String? label,
  bool needed = false,
}) => FormSheet(
  title: title,
  body: body,
  action: action ?? title,
  asks: (_) => [
    FormAsk.words('note', label ?? strings('legal.change.comment'), required: needed, lines: 3),
  ],
  send: (answers) => send(filledIn(const ['note'], answers)).then((_) => true),
);

class ChangeSteps {
  ChangeSteps(
    this.context,
    this.desk, {
    required this.change,
    required this.meta,
    required this.done,
  }) : strings = Strings.of(context);

  final BuildContext context;
  final Desk desk;
  final Json change;
  final Json meta;
  final Future<void> Function(Object answer) done;
  final Strings strings;

  int get id => idOf(change['id']);
  Json get source => mapOf(change['source']);
  bool get isRead => change['read_at'] != null;
  bool get isRecorded => change['recorded_version_id'] != null;

  /// A change that was refused leaves nothing to do.
  bool get isAlive => mapOf(change['state'])['code'] != 'refused';

  String _w(String key, [Map<String, Object?>? args]) => strings('legal.change.$key', args);
  String _day(Object? value) => isolated(formatsOf(context).date(value as String?));

  List<Json> get _follow => rowsOf(change['recommendations']);

  bool _isOpen(Json step) =>
      isAlive && stepIsOpen(step, recorded: isRecorded) && _actsOn(step).isNotEmpty;

  /// Something that should follow waits for this reader.
  bool get isWaiting => _follow.any(_isOpen);

  /// Each step is taken up or left by a person. The furthest any of them goes is a draft of a rule,
  /// which applies to nobody until it is approved. Those that wait stand before those that are settled.
  Widget tile([Cuts? grip]) => _tile(grip: grip, isTurn: isWaiting);

  /// The same while something else comes first.
  Widget rest() => _tile(isTurn: false);

  Widget _tile({Cuts? grip, required bool isTurn}) => Tile(
    rank: isTurn ? Rank.signal : Rank.usual,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.five,
        children: [
          BesideGrip(grip, child: Semantics(header: true, child: Headline(_w('steps')))),
          for (final step in [
            ..._follow.where(_isOpen),
            ..._follow.where((step) => !_isOpen(step)),
          ])
            _step(
              context,
              step,
              isFirst: isTurn && idOf(step['id']) == idOf(_follow.firstWhere(_isOpen)['id']),
            ),
          if (desk.keepsSources && isAlive)
            ActRow([RecordAct.asking(_w('propose'), _proposeSheet, quiet: true)], done: done),
        ],
      ),
    ),
  );

  Widget _step(BuildContext context, Json step, {required bool isFirst}) {
    final rule = mapOrNull(step['rule']);
    final wanted = mapOf(mapOf(step['proposed'])['outcome'])['rate'];
    final drafted = mapOrNull(step['drafted']);
    final decided = mapOf(step['state'])['code'];
    final text = isTextStep(step);
    final type = context.type;
    Widget quiet(String words) => ProseText(words, style: type.bodySmall);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        Text(isolated(stepName(strings, step)), style: type.titleMedium),
        if (decided != 'proposed')
          NewsMark(
            saidOf(strings, step['state']) ?? '',
            news: decided == 'accepted' ? News.good : News.calm,
          ),
        // What it says to do, where its name is the rule it is about.
        if (rule != null)
          quiet(
            [
              '${saidOf(strings, step['kind'])}.',
              if (step['article'] != null) _w('quotes', {'article': named(step['article'])}),
              if (rule['rate'] != null) _w('itsRate', {'rate': percentOf(rule['rate'])}),
            ].join(' '),
          ),
        if (step['what'] case final String what) Text(isolated(what), style: type.bodyMedium),
        if (wanted != null)
          ProseText(_w('wantsRate', {'rate': percentOf(wanted)}), style: type.titleSmall),
        if (step['proposed_by'] != null)
          quiet(_w('proposedBy', {'name': named(step['proposed_by'])})),
        if (step['decided_by'] != null)
          quiet(
            _w('decidedOn', {'name': named(step['decided_by']), 'date': _day(step['decided_at'])}),
          ),
        if (step['decision_note'] case final String note)
          Text(isolated(note), style: type.bodySmall),
        if (drafted != null)
          LinkText(
            _w('drafted', {'name': named(drafted['version_label'])}),
            onTap: intoRule(context, desk, drafted['id']),
          ),
        if (text && isAlive && !isRecorded && !isRead) quiet(_w('afterReading')),
        if (text && isRecorded) ...[
          quiet(_w('onRecord')),
          LinkText(
            _w('openSource'),
            onTap: desk.intoRecord(
              'legal.source',
              source['id'],
              () => openPage<void>(context, SourceScreen(desk: desk, id: idOf(source['id']))),
            ),
          ),
        ],
        if (_isOpen(step))
          ActRow(switch (_actsOn(step)) {
            [final first, ...final rest] when isFirst => [first.leading, ...rest],
            final acts => acts,
          }, done: done),
      ],
    );
  }

  List<RecordAct> _actsOn(Json step) {
    if (isTextStep(step)) {
      return [if (desk.keepsSources && isRead) RecordAct.asking(_w('recordNew'), _recordSheet)];
    }
    if (!desk.decidesOnTexts) return const [];

    final what = named(stepName(strings, step));
    Future<void> Function(Json body) decide(String act) =>
        (body) => desk.law.decideStep(id, idOf(step['id']), act, body);

    return [
      RecordAct.asking(
        _w('follow'),
        () => noteSheet(
          strings,
          title: _w('followOf', {'what': what}),
          action: _w('follow'),
          send: decide('accept'),
        ),
      ),
      RecordAct.asking(
        _w('leave'),
        () => noteSheet(
          strings,
          title: _w('leaveOf', {'what': what}),
          action: _w('leave'),
          label: _w('why'),
          needed: true,
          send: decide('reject'),
        ),
        quiet: true,
      ),
    ];
  }

  /// The words are taken from the copy that was compared. Without one they are asked for.
  FormSheet _recordSheet() {
    final kept = mapOf(mapOf(change['after'])['state'])['code'];
    List<FormAsk> asks(Json answers) => textAsks(
      strings,
      answers,
      mayCopy: kept != 'not_kept',
      authoritative: source['is_authoritative'] == true,
      states: meta['verification_states'],
      wordsKept: kept == 'read',
    );

    return FormSheet(
      title: _w('recordNew'),
      action: _w('recordNew'),
      held: {
        'effective_from': change['takes_effect_on'],
        'verification_state': firstCode(meta['verification_states']),
      },
      asks: asks,
      send: (answers) => desk.law
          .recordChanged(id, textBody(asks(answers), answers))
          .then((_) => strings('legal.source.recorded')),
    );
  }

  FormSheet _proposeSheet() {
    final rules = rulesTouched(rowsOf(change['recommendations']));
    final kinds = [
      for (final row in rowsOf(meta['recommendations']))
        if (canPropose(row['code'], rules)) row,
    ];

    FormAsk ask(String name) => switch (name) {
      'kind' => FormAsk.choice(name, _w('whatToDo'), choicesOf(strings, kinds), required: true),
      'legal_rule_version_id' => FormAsk.choice(name, _w('rule'), [
        for (final MapEntry(:key, :value) in rules.entries)
          (key, isolated(titleIn(strings, value) ?? key), null),
      ], required: true),
      'what' => FormAsk.words(name, _w('whatShould'), required: true, lines: 3),
      'rate' => FormAsk.words(name, _w('newRate'), number: true),
      'effective_from' => FormAsk.day(name, strings('legal.source.from')),
      _ => FormAsk.day(name, strings('legal.source.until'), required: true),
    };

    return FormSheet(
      title: _w('propose'),
      body: _w('proposeBody'),
      action: _w('proposeIt'),
      asks: (answers) => [for (final name in stepAsks(answers, rules)) ask(name)],
      send: (answers) => desk.law
          .propose(id, stepBody(filledIn(stepAsks(answers, rules), answers)))
          .then((_) => true),
    );
  }
}
