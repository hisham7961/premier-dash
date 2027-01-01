/// What a person does with one piece of work. The server says which of them are theirs now (`may`); each goes with
/// what was seen of the work, and where it changed meanwhile the page is read again and what was typed stays.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart' show pickAsk;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../legal/form_asks.dart' show Choice;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import 'work_words.dart';

/// What lets it go on first, then what changes it, then what halts it.
const _inOrder = [
  'go_on',
  'start',
  'finish',
  'close',
  'redirect',
  'reassign',
  'needs',
  'add_part',
  'reopen',
  'pause',
  'cancel',
];

/// Those a piece of work can be waiting for. Where none of these is offered, no button speaks for its page.
const letsItGoOn = {'go_on', 'start', 'finish', 'close'};

/// Whoever work can be given to now, as a choice.
Future<List<Choice>> whomChoices(
  Strings strings,
  OrdersRepository work, {
  bool Function(Json one)? among,
}) async => whoChoices(strings, [
  for (final one in await work.whom())
    if (one['held'] == null && (among?.call(one) ?? true)) one,
]);

/// What handing work on asks: whoever takes it, what was done and what is open, and who looks at it then. The server
/// wants a person for that where the work is sensitive, or where a person takes on what an AI employee looked at.
List<FormAsk> Function(Map<String, Object?>) handsOnAsks(
  Strings strings,
  List<Json> rows,
  Json order,
) {
  String t(String key) => workSay(strings, 'acts.$key');
  final has = (order['who'] as Map?)?['id'];
  List<Choice> named(bool Function(Json one) some) => whoChoices(strings, [
    for (final one in rows)
      if (one['held'] == null && some(one)) one,
  ]);

  return (_) => [
    pickAsk('to', t('to'), choices: named((one) => one['id'] != has), required: true),
    noteAsk('done', t('done')),
    noteAsk('open', t('openStill'), required: false),
    pickAsk(
      'reviewer',
      t('looksAt'),
      choices: named((one) => one['may_review'] == true),
      hint: t('looksAtHint'),
    ),
  ];
}

/// What was answered to [handsOnAsks], as the server takes it.
Map<String, Object?> handedOn(Map<String, Object?> answers) => {
  ...answers,
  for (final one in ['to', 'reviewer'])
    if (answers[one] is Choice) one: (answers[one]! as Choice).$1,
};

/// The acts of one piece of work, the one it waits for first. [addPart] opens giving a part of it. Each goes with
/// what was read of it when the act was opened. Words that hold however it stands by now, such as why it is
/// halted, go with what [seen] says was seen of it last.
List<(String, PageAct)> orderActs(
  Strings strings,
  OrdersRepository work,
  Json order, {
  required Object? Function() seen,
  required void Function(BuildContext page) addPart,
}) {
  final may = listOfActs(order);
  String t(String key) => workSay(strings, 'acts.$key');
  final id = order['id'] as int;
  final name = order['title'] as String? ?? workSay(strings, 'pages.order');
  Future<void> send(String act, [Json body = const {}]) => work.act(id, act, order['seen'], body);
  Future<void> goOn(String act, Json body) => work.act(id, act, seen(), body);

  PageAct words(
    String act, {
    required String title,
    required String body,
    required FormAsk ask,
    required String done,
    bool goesOn = false,
  }) => askAct(
    t(act),
    title: title,
    body: body,
    goesOn: goesOn,
    asks: () async =>
        (_) => [ask],
    send: (answers) => goesOn ? goOn(act, answers) : send(act, answers),
    done: done,
  );

  // The reviewer finds it right, or sends back what was handed in.
  final isReviewed = order['stage'] == 'in_review';

  PageAct act(String which) => switch (which) {
    'go_on' when isReviewed => askAct(
      workPhone(strings, 'sendBack'),
      title: workPhone(strings, 'sendBackTitle'),
      record: isolated(name),
      body: workPhone(strings, 'sendBackBody'),
      asks: () async =>
          (_) => const <FormAsk>[],
      send: (_) => send('go-on'),
      done: t('sentBack'),
    ),
    'go_on' => pressAct(t(which), send: () => send('go-on'), done: t('goesOn')),
    'start' => pressAct(t(which), send: () => send('start'), done: t('began')),
    'close' => askAct(
      t(which),
      title: workPhone(strings, 'closeTitle'),
      record: isolated(name),
      body: workPhone(strings, 'closeBody'),
      asks: () async =>
          (_) => const <FormAsk>[],
      send: (_) => send('close'),
      done: t('closed'),
    ),
    'finish' => words(
      'finish',
      title: t('finishTitle'),
      body: workPhone(strings, isReviewed ? 'reviewBody' : 'finishBody'),
      ask: noteAsk('done', t(isReviewed ? 'finishReview' : 'finishWhat')),
      done: t(isReviewed ? 'reviewDone' : 'finished'),
    ),
    'redirect' => askAct(
      t(which),
      title: t('redirectTitle'),
      body: t('redirectBody'),
      held: {'purpose': order['purpose'], 'due_on': order['due']},
      asks: () async =>
          (_) => [
            noteAsk('purpose', t('redirectPurpose')),
            FormAsk.words('why', t('redirectWhy'), required: true, lines: 2),
            FormAsk.day('due_on', t('redirectDue')),
          ],
      send: (answers) => send('redirect', answers),
      done: t('redirected'),
    ),
    'reassign' => askAct(
      t(which),
      title: t('reassignTitle'),
      body: t('reassignBody'),
      asks: () async => handsOnAsks(strings, await work.whom(), order),
      send: (answers) => send('reassign', handedOn(answers)),
      done: t('reassigned'),
    ),
    'needs' => askAct(
      t(which),
      title: t('needsTitle'),
      body: t('needsBody'),
      goesOn: true,
      asks: () async =>
          (_) => [
            pickAsk(
              'order',
              t('needsWhat'),
              required: true,
              search: (words) async => [
                for (final one in rowsOf(
                  (await work.orders({'words': words, 'stage': 'open', 'per_page': 10}))['data'],
                ))
                  if (one['id'] != id && one['title'] != null)
                    ('${one['id']}', isolated('${one['title']}'), null),
              ],
            ),
          ],
      send: (answers) => goOn('needs', {'order': int.parse((answers['order'] as Choice).$1)}),
      done: t('needsDone'),
    ),
    'add_part' => PageAct.asking(t(which), (page) async => addPart(page)),
    'reopen' => words(
      'reopen',
      title: t('reopenTitle'),
      body: workPhone(strings, 'reopenBody'),
      ask: noteAsk('why', t('reopenWhy')),
      goesOn: true,
      done: t('reopened'),
    ),
    _ => holdAct(
      strings,
      HoldOf.work,
      name: name,
      isPause: which == 'pause',
      send: (why) => goOn(which, {'why': why}),
      done: t(which == 'pause' ? 'paused' : 'stopped'),
    ),
  };

  return [
    for (final which
        in isReviewed ? ['finish', ..._inOrder.where((one) => one != 'finish')] : _inOrder)
      if (may.contains(which)) (which, act(which)),
  ];
}
