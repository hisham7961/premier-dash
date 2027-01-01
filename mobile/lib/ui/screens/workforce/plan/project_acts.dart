/// What a person does with one project: a yes or a no to its plan, another version of it, going on without a part,
/// the decision on its result, what came of it, and calling it off. The server says which of them are theirs now
/// (`may`), and a result that is decided elsewhere has no button here.
library;

import '../../../../core/api_client.dart' show ApiException;
import '../../../../data/workforce/chief_repository.dart';
import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart' show severalAsk;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../legal/form_asks.dart' show rowsAsk;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../work/order_acts.dart' show whomChoices;
import '../work/work_words.dart' show isBlank;
import 'plan_words.dart';

/// A decision is one act of the server and two of a person.
const _inOrder = [
  'accept',
  'ask_for_yes',
  'decide_yes',
  'decide_no',
  'outcome',
  'change',
  'without',
  'refuse',
  'cancel',
];

/// Those a project can be waiting for.
const letsProjectGoOn = {'accept', 'ask_for_yes', 'decide_yes', 'outcome'};

/// Each goes with what was read of the project when the act was opened. Refusing its plan and calling it off
/// hold however it stands by now, and go with what [seen] says was seen of it last.
List<(String, PageAct)> projectActs(
  Strings strings,
  ChiefRepository chief,
  OrdersRepository work,
  Json project, {
  required Object? Function() seen,
}) {
  final may = listOfActs(project);
  final id = idOf(project['id']);
  final (proposed, plan) = (mapOrNull(project['proposed']), mapOrNull(project['plan']));
  String t(String key, [Map<String, Object?>? args]) => chiefSay(strings, 'acts.$key', args);

  Future<void> send(String act, Json body, {bool goesOn = false}) =>
      chief.act(id, act, goesOn ? seen() : project['seen'], {
        for (final MapEntry(:key, :value) in body.entries)
          if (!isBlank(value)) key: value,
      });
  final number = {'number': proposed?['number']};
  final name = isBlank(project['title']) ? null : isolated('${project['title']}');
  List<(String, String, String?)> parts(Iterable<Json> steps) => [
    for (final one in steps) ('${one['key']}', partTitle(strings, one), null),
  ];
  String called(List<(String, String, String?)> among, Object? key) =>
      among.where((one) => one.$1 == '$key').firstOrNull?.$2 ?? '';

  PageAct act(String which) => switch (which) {
    'accept' => askAct(
      plan == null ? t('accept') : t('acceptNew', {'n': number['number']}),
      title: t('acceptTitle', {'n': number['number']}),
      body: t(plan == null ? 'acceptBody' : 'acceptNewBody'),
      asks: () async =>
          (_) => const <FormAsk>[],
      send: (_) => send('accept', number),
      done: t('accepted'),
    ),
    'ask_for_yes' => askAct(
      t(which),
      title: t(which),
      record: name,
      body: t('askBody'),
      asks: () async =>
          (_) => [noteAsk('note', t('note'), required: false)],
      send: (said) => send('ask_for_yes', {...number, ...said}),
      done: t('asked'),
    ),
    'refuse' => askAct(
      t(which),
      title: t(which),
      record: name,
      danger: true,
      goesOn: true,
      asks: () async =>
          (_) => [noteAsk('why', t('why'))],
      send: (said) => send('refuse', {...number, ...said}, goesOn: true),
      done: t('refused'),
    ),
    'cancel' => askAct(
      t(which),
      title: t(which),
      record: name,
      body: t('cancelBody'),
      danger: true,
      goesOn: true,
      asks: () async =>
          (_) => [noteAsk('why', t('why'))],
      send: (said) => send('cancel', said, goesOn: true),
      done: t('cancelled'),
    ),
    'without' => askAct(
      t(which),
      title: t(which),
      record: name,
      body: t('withoutBody'),
      asks: () async =>
          (_) => [
            FormAsk.choice(
              'step',
              t('part'),
              parts(
                rowsOf(plan?['steps']).where((one) {
                  final became = mapOf(one['became']);

                  return became['order_id'] != null &&
                      became['left_out'] == null &&
                      !const {'completed', 'closed'}.contains(became['stage']);
                }),
              ),
              required: true,
            ),
            noteAsk('why', t('why')),
          ],
      send: (said) => send('without', said),
      done: t('withoutDone'),
    ),
    'decide_no' => askAct(
      t(which),
      title: t(which),
      record: name,
      danger: true,
      asks: () async =>
          (_) => [noteAsk('note', t('noWhy'))],
      send: (said) => send('decide', {'yes': false, ...said}),
      done: t('decidedNo'),
    ),
    'decide_yes' => askAct(
      t(which),
      title: t(which),
      record: name,
      body: t('yesBody'),
      asks: () async {
        final people = await whomChoices(strings, work);

        return (_) => [
          noteAsk('note', t('note'), required: false),
          rowsAsk(
            'next',
            t('next'),
            add: t('nextAdd'),
            of: (_) => [
              FormAsk.words('title', t('nextTitle'), required: true),
              FormAsk.choice('to', t('nextTo'), people),
              FormAsk.day('due_on', t('nextDue')),
            ],
            said: (row) => isolated('${row['title'] ?? ''}'),
            detail: (row) => called(people, row['to']),
          ),
        ];
      },
      send: (said) => send('decide', {'yes': true, ...said}),
      done: t('decidedYes'),
    ),
    'outcome' => askAct(
      t(which),
      title: t(which),
      record: name,
      body: project['expected_outcome'] as String?,
      held: {
        'outcome': mapOf(project['outcome'])['key'],
        'note': mapOf(project['outcome'])['note'],
      },
      asks: () async =>
          (_) => [
            FormAsk.choice('outcome', t('outcomeWhat'), [
              for (final one in outcomes) (one, t('outcomes.$one'), null),
            ], required: true),
            noteAsk('note', t('note'), required: false),
          ],
      send: (said) => send('outcome', said),
      done: t('outcomeDone'),
    ),
    _ => askAct(
      t('change'),
      title: t('change'),
      body: t('changeBody'),
      held: {'request': wordsOfProject(project)},
      asks: () async {
        final steps = parts(rowsOf(latestPlan(project)['steps']));
        final (staff, methods) = await (
          whomChoices(strings, work, among: (one) => one['being'] == 'ai'),
          work.methods(),
        ).wait;
        final kinds = [
          for (final one in methods)
            (
              '${one['key']}',
              inLanguage(strings, one['name'], one['name_ar']) ?? '',
              null as String?,
            ),
        ];

        return (_) => [
          noteAsk('request', t('request'), required: false),
          if (steps.isNotEmpty) ...[
            rowsAsk(
              'who',
              t('who'),
              add: t('whoAdd'),
              of: (_) => [
                FormAsk.choice('step', t('part'), steps, required: true),
                FormAsk.choice('to', t('to'), staff, required: true),
              ],
              said: (row) => called(steps, row['step']),
              detail: (row) => called(staff, row['to']),
            ),
            severalAsk('without', t('leaveOut'), [...steps]),
            rowsAsk(
              'add',
              t('add'),
              add: t('addOne'),
              of: (_) => [
                FormAsk.choice('method', t('method'), kinds, required: true),
                FormAsk.words('title', t('partName')),
              ],
              said: (row) => switch ('${row['title'] ?? ''}'.trim()) {
                '' => called(kinds, row['method']),
                final title => isolated(title),
              },
              detail: (row) => called(kinds, row['method']),
            ),
          ],
          FormAsk.words('because', t('because'), lines: 2),
        ];
      },
      send: (said) async {
        final change = changeFrom(project, said);
        if (change == null) {
          throw ApiException(
            status: 422,
            code: 'nothing_changed',
            message: t('nothing'),
            details: [(en: t('nothing'), ar: t('nothing'))],
          );
        }
        await send('plans', change);
      },
      done: t('changed'),
    ),
  };

  return [
    for (final which in _inOrder)
      if (which.startsWith('decide_')
          // Where a result is decided on the board or with an approval, this page follows it.
          ? may.contains('decide') && project['lies_with'] == null
          : may.contains(which))
        (which, act(which)),
  ];
}
