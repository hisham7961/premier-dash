/// The one form a message is written in, from whatever page it is about: to whom, what it is, about what, and the
/// words. A refusal stays on it with everything that was typed.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart' show PageAct, settledOn;
import '../parts/asking.dart';
import 'talk_words.dart';

/// Whom a message goes to and what it is about, as far as the page it is written from knows.
class Writing {
  const Writing({required this.may, this.about, this.to, this.answers});

  /// `write`, and `request` for whoever may give work.
  final List<Object?> may;

  /// `{kind, id, name}`. Asked for where it is null.
  final Json? about;

  /// `d12` or `u7`. It can be changed.
  final String? to;

  /// The message it answers.
  final int? answers;

  bool get isAnswer => answers != null;
  bool get mayAsk => may.contains('request');
}

PageAct writeAct(Strings strings, TalkRepository talk, Writing writing) => PageAct.asking(
  talkSay(strings, writing.isAnswer ? 'message.answer' : 'write.open'),
  (page) => writeMessage(page, talk, writing),
);

Future<void> writeMessage(BuildContext page, TalkRepository talk, Writing writing) async {
  final strings = Strings.of(page);
  final (people, departments) = await (
    talk.work.whom(),
    writing.about == null ? talk.work.departments() : Future.value(const <Json>[]),
  ).wait;
  if (!page.mounted) return;

  final sent = await showSheet<bool>(page, _sheet(strings, talk, writing, people, departments));
  if (sent == true && page.mounted) await settledOn(page, talkSay(strings, 'write.sent'));
}

Widget _sheet(
  Strings strings,
  TalkRepository talk,
  Writing writing,
  List<Json> people,
  List<Json> departments,
) {
  String t(String key, [Map<String, Object?>? args]) => talkSay(strings, 'write.$key', args);
  final about = writing.about;
  final to = whoChoices(strings, people.where((one) => one['id'] == writing.to)).firstOrNull;
  // Somebody who cannot have work now can be written to all the same.
  List<Json> able(Json said) => [
    for (final one in people)
      if (said['kind'] != 'request' || one['held'] == null) one,
  ];
  final kinds = [
    for (final kind in writing.isAnswer ? answerKinds : messageKinds)
      if (kind != 'request' || writing.mayAsk) kind,
  ];
  final key = keyOfAPress();

  return FormSheet(
    title: t(writing.isAnswer ? 'answerTitle' : 'title'),
    body: switch (about?['name']) {
      final String name => t('about', {'name': isolated(name)}),
      _ => null,
    },
    action: t(writing.isAnswer ? 'answer' : 'send'),
    head: [
      if (writing.to != null && to == null)
        NoteBox(tone: Urgency.warning, lines: [talkPhone(strings, 'notReachable')]),
    ],
    held: {
      // Whoever is an AI employee is asked for work, and a person is told something.
      'kind': writing.isAnswer
          ? 'answer'
          : isAnEmployee(writing.to) && writing.mayAsk
          ? 'request'
          : 'note',
      'to': ?to,
    },
    asks: (said) => [
      pickAsk(
        'to',
        t('to'),
        choices: whoChoices(strings, able(said)),
        otherwise: about == null ? null : ('', t('team'), null),
        hint: isAnEmployee((said['to'] as Choice?)?.$1) && said['kind'] != 'request'
            ? talkPhone(strings, 'noAnswer')
            : writing.isAnswer
            ? null
            : t('toHint'),
      ),
      FormAsk.choice('kind', t('kind'), [
        for (final kind in kinds) (kind, talkSay(strings, 'kinds.$kind'), null),
      ], required: true),
      if (about == null && said['department'] == null)
        pickAsk(
          'about',
          t('subject'),
          hint: t('subjectHint'),
          search: recordsBy(strings, talk, results: false),
        ),
      if (about == null && said['about'] == null && departments.isNotEmpty)
        pickAsk(
          'department',
          t('department'),
          choices: [
            for (final one in departments)
              (
                'department:${one['value']}',
                isolated(inLanguage(strings, one['name'], one['name_ar']) ?? ''),
                null,
              ),
          ],
        ),
      FormAsk.words('words', t('words'), required: true, lines: 4),
      if (said['kind'] == 'request') ...[
        FormAsk.day('due_on', t('due')),
        FormAsk.words('expects', t('expects')),
      ],
      FormAsk.yes('more', talkPhone(strings, 'more')),
      if (said['more'] == true) ...[
        severalAsk(
          'refs',
          t('refs'),
          const [],
          hint: t('refsHint'),
          search: recordsBy(strings, talk),
        ),
        severalAsk(
          'mentions',
          t('mentions'),
          whoChoices(strings, people.where((one) => one['being'] == 'human')),
          hint: t('mentionsHint'),
        ),
      ],
    ],
    wrong: (name, said) =>
        name == 'about' && about == null && said['about'] == null && said['department'] == null
        ? strings('legal.frame.needed')
        : null,
    send: (said) async {
      final isAsked = said['kind'] == 'request';
      final receiver = (said['to'] as Choice?)?.$1 ?? '';
      final isMore = said['more'] == true;
      final refs = isMore ? pointedAt(said['refs']) : const <Json>[];
      final mentions = isMore
          ? [
              for (final one in said['mentions'] as List<Choice>? ?? const <Choice>[])
                numberOf(one.$1),
            ]
          : const <int>[];
      final expects = '${said['expects'] ?? ''}'.trim();
      await talk.write({
        'kind': said['kind'],
        'words': '${said['words']}'.trim(),
        'about': about == null
            ? pointed(said['about'] ?? said['department'])
            : {'kind': about['kind'], 'id': about['id']},
        if (receiver.isNotEmpty) 'to': receiver,
        'answers': ?writing.answers,
        if (isAsked) 'due_on': ?said['due_on'],
        if (isAsked && expects.isNotEmpty) 'expects': expects,
        if (refs.isNotEmpty) 'refs': refs,
        if (mentions.isNotEmpty) 'mentions': mentions,
        'key': key,
      });

      return true;
    },
  );
}
