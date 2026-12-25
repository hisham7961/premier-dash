/// What a person says of work that is in their hands or waits for their word, from the list of all their offices.
/// Each act goes to the office the work belongs to, whichever is in view.
library;

import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart' show pickAsk;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../legal/form_asks.dart' show Choice;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import 'order_acts.dart' show whomChoices;
import 'work_words.dart';

/// In the order somebody most often wants them. The rest is done on the page of the work.
const _acts = [
  'accept',
  'answer',
  'finish',
  'ask_back',
  'done_outside',
  'attach',
  'decline',
  'reassign',
  'close',
];

const _paths = {'ask_back': 'ask-back', 'done_outside': 'done-outside', 'attach': 'evidence'};

/// What is asked for beside one piece of work, the first of them first.
/// [seen] says what was seen of it last.
List<PageAct> mineActs(
  Strings strings,
  MyWorkRepository work,
  AuthController auth,
  Json order, {
  required Object? Function() seen,
}) {
  final may = listOfActs(order);
  final office = idOf(mapOf(order['office'])['id']);
  final id = idOf(order['id']);
  final title = {'title': isolated(inLanguage(strings, order['title'], order['title_ar']) ?? '')};
  String t(String key, [Map<String, Object?>? args]) => strings('workforce.people.act.$key', args);

  Future<void> send(String act, [Json body = const {}]) =>
      work.act(office, id, _paths[act] ?? act, seen(), body);

  PageAct ask(
    String act, {
    required String of,
    required List<FormAsk> asks,
    required String done,
    String? body,
  }) => askAct(
    t(act),
    title: t('${of}Title', title),
    body: body,
    asks: () async =>
        (_) => asks,
    send: (answers) => send(act, {
      for (final MapEntry(:key, :value) in answers.entries)
        if (value case final Choice paper)
          key: int.parse(paper.$1)
        else if (!isBlank(value))
          key: value,
    }),
    done: t(done),
  );

  // Where what is said can be seen: a paper of the company, for whoever may see those, or a place in words.
  final shown = [
    if (auth.opensPage('legal.documents'))
      pickAsk(
        'document_id',
        t('document'),
        hint: t('documentHint'),
        search: (words) async => [
          for (final one in await work.papers(words))
            ('${one['id']}', isolated('${one['title'] ?? ''}'), null),
        ],
      ),
    FormAsk.words('reference', t('reference'), hint: t('referenceHint')),
  ];

  PageAct act(String which) => switch (which) {
    'accept' => pressAct(t(which), send: () => send(which), done: t('accepted')),
    'answer' => ask(
      which,
      of: 'answer',
      body: order['note'] as String?,
      asks: [noteAsk('answer', t('answerField'))],
      done: 'answered',
    ),
    'finish' => ask(
      which,
      of: 'finish',
      body: t('finishBody'),
      asks: [noteAsk('done', t('note'))],
      done: 'finished',
    ),
    'ask_back' => ask(
      which,
      of: 'ask',
      body: t('askBody'),
      asks: [noteAsk('question', t('question'))],
      done: 'asked',
    ),
    'done_outside' => ask(
      which,
      of: 'outside',
      body: t('outsideBody'),
      asks: [
        noteAsk('said', t('what')),
        FormAsk.day('happened_on', t('on'), required: true),
        ...shown,
      ],
      done: 'outsideDone',
    ),
    'attach' => ask(
      which,
      of: 'attach',
      body: t('attachBody'),
      asks: [noteAsk('said', t('says')), ...shown],
      done: 'attached',
    ),
    'decline' => ask(
      which,
      of: 'decline',
      body: t('declineBody'),
      asks: [noteAsk('why', t('why'))],
      done: 'declined',
    ),
    'close' => ask(
      which,
      of: 'close',
      body: workPhone(strings, 'closeBody'),
      asks: const [],
      done: 'closed',
    ),
    _ => askAct(
      t(which),
      title: t('reassignTitle', title),
      body: workSay(strings, 'acts.reassignBody'),
      asks: () async {
        final has = mapOf(order['who'])['id'];
        final people = await whomChoices(
          strings,
          work.of(office),
          among: (one) => one['id'] != has,
        );

        return (_) => [
          pickAsk('to', t('to'), choices: people, required: true),
          noteAsk('done', t('done')),
        ];
      },
      send: (answers) => send(which, {...answers, 'to': (answers['to'] as Choice).$1}),
      done: t('reassigned'),
    ),
  };

  return [
    for (final which in _acts)
      if (may.contains(which)) act(which),
  ];
}
