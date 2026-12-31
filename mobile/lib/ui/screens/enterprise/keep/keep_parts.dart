/// What the pages of plans and of procedures have in common: how something lasts, its steps, its papers, its
/// other versions, and what is asked when somebody else is to say yes.
library;

import '../../../../data/enterprise/keep_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';

String keepSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.keep.$key', args);

String listed(Strings strings, Iterable<String> several) =>
    several.join(strings.isArabic ? '، ' : ', ');

/// In the largest unit it is a whole number of.
String span(Strings strings, Object? minutes) {
  if (minutes == null) return keepSay(strings, 'notAgreed');
  final all = idOf(minutes);
  if (all == 0) return keepSay(strings, 'nothingAtAll');
  final (unit, size) = const [
    ('days', 1440),
    ('hours', 60),
    ('minutes', 1),
  ].firstWhere((one) => all % one.$2 == 0);

  return strings.plural('enterprise.keep.lasts.$unit', all ~/ size);
}

Json? versionThat(Json one, String standing) =>
    rowsOf(one['versions']).where((its) => its['standing'] == standing).firstOrNull;

/// The answers of a form as the server reads them: what was left blank is not sent, and what was taken away from
/// what is [held] is sent as nothing.
Json saidIn(Json answers, {Json held = const {}}) =>
    sendable([for (final name in answers.keys) FormAsk.words(name, name)], answers, held: held);

List<Choice> peopleIn(Json offered) => [
  for (final one in rowsOf(offered['people'])) ('${one['id']}', '${one['name']}', null),
];

List<Choice> papersIn(Json offered) => [
  for (final one in rowsOf(offered['papers'])) ('${one['id']}', '${one['title']}', null),
];

FormAsk ownerAsk(Strings strings, Json offered, String hint) => FormAsk.choice(
  'owner_id',
  keepSay(strings, 'owner'),
  peopleIn(offered),
  hint: keepSay(strings, hint),
  required: true,
);

/// Asks for the yes of somebody else, with the first day of the version and the day to look at it again.
PageAct askForYes(
  Strings strings, {
  required Object? today,
  required Future<void> Function(Json said) send,
  String? record,
}) {
  String t(String key) => keepSay(strings, key);

  return askAct(
    t('askDo'),
    title: t('askTitle'),
    record: record,
    body: t('askMeans'),
    held: {'from': today},
    asks: () async =>
        (_) => [
          FormAsk.day('from', t('from'), required: true),
          FormAsk.day('review_on', t('reviewOn'), hint: t('reviewHint'), required: true),
        ],
    send: (answers) => send(saidIn(answers)),
    done: t('asked'),
  );
}

/// A paper by its title, or that there is one this reader may not open.
String paperNamed(Strings strings, Json paper) =>
    paper['title'] == null ? keepSay(strings, 'paperClosed') : isolated('${paper['title']}');

/// The form of a plan: what it says, in its steps and its times.
class PlanForm {
  const PlanForm(this.strings, this.keep);

  final Strings strings;
  final KeepRepository keep;

  String _t(String key) => keepSay(strings, key);

  /// What a plan may be kept without: it stands folded, with what it is set to.
  static const _mayWait = {'says', 'loses_at_most_minutes', 'papers'};

  List<FormAsk> _says(Json offered) => [
    linesAsk(
      'steps',
      _t('steps'),
      add: _t('addStep'),
      required: true,
      asks: (_) => [
        FormAsk.words('text', _t('stepText'), required: true, lines: 2),
        FormAsk.words('who', _t('stepWho')),
        FormAsk.words('within_minutes', _t('stepWithin'), number: true),
      ],
      said: (line) => ('${line['text'] ?? ''}', line['who'] as String?),
    ),
    FormAsk.words('back_within_minutes', _t('backWithin'), hint: _t('aimHint'), number: true),
    noteAsk('because', _t('whyWritten')),
    FormAsk.words('loses_at_most_minutes', _t('losesAtMost'), hint: _t('losesHint'), number: true),
    FormAsk.words('says', _t('says'), hint: _t('saysHint'), lines: 4),
    if (papersIn(offered) case final papers when papers.isNotEmpty)
      severalAsk('papers', _t('papers'), papers),
  ];

  /// A plan for one of [things], or for [thing] where the reader came from it.
  PageAct begin(List<Choice> things, {int? thing}) => askAct(
    _t('writePlan'),
    title: _t('planTitle'),
    body: _t('planMeans'),
    action: _t('keepDraft'),
    mayWait: _mayWait,
    held: {'essential_id': ?thing?.toString()},
    asks: () async {
      final offered = await keep.choices();

      return (_) => [
        FormAsk.words('name', _t('planName'), required: true),
        FormAsk.choice('essential_id', _t('planFor'), things, required: true),
        ownerAsk(strings, offered, 'ownerHint'),
        ..._says(offered),
      ];
    },
    send: (answers) => keep.begin(saidIn(answers)),
    done: _t('draftKept'),
  );

  PageAct write(Json plan, Json? from, {required bool isDraft}) {
    final held = <String, dynamic>{
      for (final key in ['says', 'back_within_minutes', 'loses_at_most_minutes'])
        if (from?[key] != null) key: '${from![key]}',
      'steps': rowsOf(from?['steps']),
      'papers': <Choice>[
        for (final one in rowsOf(from?['papers']))
          if (one['title'] != null) ('${one['id']}', '${one['title']}', null),
      ],
      if (isDraft) 'because': from?['because'],
    };

    return askAct(
      _t(isDraft ? 'changeDraft' : 'newVersion'),
      record: isolated('${plan['name']}'),
      body: _t('planMeans'),
      action: _t('keepDraft'),
      mayWait: _mayWait,
      held: held,
      asks: () async {
        final offered = await keep.choices();

        return (_) => _says(offered);
      },
      send: (answers) =>
          keep.write(plan, saidIn(answers, held: held), draft: isDraft ? from : null),
      done: _t('draftKept'),
    );
  }
}
