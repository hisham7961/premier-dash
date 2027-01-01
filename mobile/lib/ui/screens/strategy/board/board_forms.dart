/// What somebody asks, answers and writes about a question of the board. Each act goes out once, a refusal
/// stands where it was made, and the page is read again behind one that says something has moved.
///
/// Options, their money, what is assumed and what counts for how much are written on the web. What is
/// chosen out of them, and by what it will be judged, is said here as well.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/strategy/board_repository.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/decide.dart';
import '../strategy_links.dart';
import '../strategy_page.dart';
import 'board_words.dart';

/// The figure somebody has to tell themselves, because no book holds it.
const _own = 'own';

/// Whose board a page reads, and who reads it.
class BoardDesk {
  BoardDesk({required this.auth, required this.filters, required StrategySubject subject})
    : repository = BoardRepository(subject.desk);

  final AuthController auth;
  final FiltersController filters;
  final BoardRepository repository;

  bool can(String permission) => auth.user?.can(permission) ?? false;

  /// Null where the page is not theirs or not in this app. This one asks again once its reader is back.
  VoidCallback? tap(BuildContext context, String? address) =>
      centerTap(context, address, auth: auth, filters: filters);

  void open(BuildContext context, String address) {
    if (context.mounted) tap(context, address)?.call();
  }
}

/// Something that is asked about first. What was answered travels as the server reads it, and [then] is
/// given what the server said once it is done.
PageAct asksAbout(
  String label, {
  required Future<Json?> Function(Json sent) send,
  String? title,
  String? body,
  String? action,
  String? about,
  String? said,
  bool danger = false,
  List<FormAsk> Function(Json answers)? asks,
  Json held = const {},
  void Function(BuildContext page, Json answer)? then,
}) => PageAct.asking(label, (page) async {
  Json? answer;
  var isDone = false;
  await askingAct(
    label,
    title: title,
    about: about,
    body: body,
    action: action,
    said: said,
    danger: danger,
    asks: asks,
    held: held,
    send: (answers) async {
      answer = await send(sendable(asks?.call(answers) ?? const [], answers, held: held));
      isDone = true;

      return null;
    },
  ).form!(page);
  if (isDone && answer != null && page.mounted) then?.call(page, answer!);
});

/// The same where the form has to know something before it can ask. Where that cannot be had, the button
/// says why.
PageAct asksOnce<T>(
  String label, {
  required Future<T> Function() know,
  required PageAct Function(T known) then,
}) => PageAct.asking(label, (page) async {
  final known = await know();
  if (page.mounted) await then(known).form!(page);
});

FormAsk noteAsk(String label, {bool required = false}) =>
    FormAsk.words('note', label, lines: 3, required: required);

/// A day that is still to come, out of a calendar that begins today.
FormAsk dayAsk(String name, String label, {bool required = false, String? hint}) {
  final now = Formats.toBusiness(DateTime.now());

  return FormAsk.day(
    name,
    label,
    required: required,
    hint: hint,
    from: DateTime.utc(now.year, now.month, now.day),
  );
}

Choice? _held(List<Choice> all, Object? key) =>
    all.where((one) => one.$1 == '${key ?? ''}').firstOrNull;

/// What the server lets somebody choose from, `[{key, name}]`.
List<Choice> _choices(BoardWords words, Object? all) => [
  for (final one in rowsOf(all)) ('${one['key']}', words.named(one['name']), null),
];

/// Whoever holds it now stays on the list, also where they could not be named today.
List<Choice> _people(List<Json> all, [Object? held]) => [
  if (mapOrNull(held) case final who? when !all.any((one) => one['id'] == who['id']))
    ('${who['id']}', '${who['name']}', null),
  for (final one in all) ('${one['id']}', '${one['name']}', null),
];

FormAsk _severity(BoardWords words) => FormAsk.choice('severity', words('form.severity'), [
  for (final one in severities) (one, words.strings('strategy.parts.severity.$one'), null),
], required: true);

/// Asks a question for the company, and opens it.
PageAct beginQuestion(BoardDesk desk, BoardWords words) => asksOnce(
  words('form.begin'),
  know: () => (desk.repository.material(), desk.repository.people()).wait,
  then: (known) => asksAbout(
    words('form.begin'),
    body: words('form.beginNote'),
    action: words('form.beginDo'),
    said: words('form.begun'),
    held: const {'severity': 'medium'},
    asks: (_) => [
      FormAsk.words(
        'question',
        words('form.question'),
        hint: words('form.questionHint'),
        lines: 3,
        required: true,
      ),
      FormAsk.choice(
        'kind',
        words('form.kind'),
        _choices(words, known.$1['kinds']),
        required: true,
      ),
      FormAsk.words('why', words('form.why'), lines: 3),
      _severity(words),
      dayAsk('decide_by', words('form.decideBy')),
      pickAsk(
        'holder_id',
        words('form.holder'),
        choices: _people(known.$2),
        hint: words('form.holderHint'),
      ),
    ],
    send: (sent) => desk.repository.ask({...sent, 'language': words.strings.locale.languageCode}),
    then: (page, answer) => desk.open(page, '/strategy/decisions/${mapOf(answer['data'])['id']}'),
  ),
);

/// Who has it, by when, how grave and why.
PageAct changeHolder(BoardDesk desk, BoardWords words, Json one) => asksOnce(
  words('decision.change'),
  know: desk.repository.people,
  then: (all) {
    final people = _people(all, one['holder']);

    return asksAbout(
      words('decision.change'),
      title: words('form.change'),
      action: words.strings('app.save'),
      held: {
        'holder_id': _held(people, mapOf(one['holder'])['id']),
        'severity': one['severity'],
        'decide_by': one['decide_by'],
        'why': one['why'],
      },
      asks: (_) => [
        // Handed on to somebody else, and never to nobody.
        pickAsk(
          'holder_id',
          words('form.holder'),
          choices: people,
          required: one['holder'] != null,
        ),
        _severity(words),
        dayAsk('decide_by', words('form.decideBy')),
        FormAsk.words('why', words('form.why'), lines: 3),
      ],
      send: (sent) async {
        await desk.repository.change(idOf(one['id']), sent);

        return null;
      },
    );
  },
);

/// Work that is given out: evidence to be found, somebody to be asked. [title] is what it opens with.
PageAct giveWork(
  BoardDesk desk,
  BoardWords words,
  Future<void> Function(Json sent) send, {
  String? label,
  String? title,
}) => asksOnce(
  label ?? words('form.task'),
  know: desk.repository.people,
  then: (people) => asksAbout(
    words('form.task'),
    body: words('form.taskNote'),
    action: words('form.taskDo'),
    said: words('form.taskGiven'),
    held: {if (title != null) 'title': asTyped(title).characters.take(200).toString()},
    asks: (_) => [
      FormAsk.words('title', words('form.taskTitle'), lines: 2, required: true),
      FormAsk.words('detail', words('form.taskDetail'), lines: 3),
      pickAsk(
        'for_id',
        words('form.taskFor'),
        choices: _people(people),
        hint: words('form.taskForHint'),
      ),
      dayAsk('target_on', words('form.taskOn')),
    ],
    send: (sent) async {
      await send(sent);

      return null;
    },
  ),
);

/// What came of it: read in the books, or told by somebody where no book holds the figure.
PageAct tellOutcome(BoardDesk desk, BoardWords words, Json one) {
  final measure = mapOf(mapOf(one['version'])['measure']);
  final isOwn = measure['metric'] == _own;

  return asksAbout(
    words('form.outcome'),
    body: isOwn
        ? words('form.outcomeOwn', {'what': isolated(words.named(measure['name']))})
        : words('form.outcomeBooks'),
    action: isOwn ? words.strings('app.save') : words('form.outcomeDo'),
    said: words('form.measured'),
    asks: (_) => [
      if (isOwn) ...[
        FormAsk.words('value', words('form.value'), number: true, required: true),
        FormAsk.words('note', words('form.valueNote'), lines: 3, required: true),
      ],
    ],
    send: (sent) async {
      await desk.repository.tellOutcome(idOf(one['id']), sent);

      return null;
    },
  );
}

PageAct writeLesson(BoardDesk desk, BoardWords words, Json one) => asksAbout(
  words('form.lesson'),
  body: words('form.lessonNote'),
  action: words.strings('app.save'),
  said: words('form.lessonWritten'),
  asks: (_) => [FormAsk.words('text', words('form.lessonText'), lines: 4, required: true)],
  send: (sent) async {
    await desk.repository.writeLesson(idOf(one['id']), {
      ...sent,
      'language': words.strings.locale.languageCode,
    });

    return null;
  },
);

/// Which option is chosen, why, who answers for it, until when, and by what it will be judged. That is
/// agreed on now and not afterwards.
PageAct chooseOption(BoardDesk desk, BoardWords words, Json one) {
  final version = mapOf(one['version']);
  final label = words(version['chosen'] == null ? 'version.choose' : 'version.change');

  return asksOnce(
    label,
    know: () => (desk.repository.material(), desk.repository.people()).wait,
    then: (known) {
      final measures = _choices(words, known.$1['measures']);
      final people = _people(known.$2, version['responsible']);
      final measure = mapOf(version['measure']);
      final strings = words.strings;
      String form(String key) => words('form.$key');

      return asksAbout(
        label,
        title: form('choice'),
        body: form('choiceNote'),
        action: strings('app.save'),
        said: form('written'),
        held: {
          'chosen': version['chosen'],
          'because': version['because'],
          'responsible_id': _held(people, mapOf(version['responsible'])['id']),
          'holds_until': version['holds_until'],
          'metric': _held(measures, measure['metric']),
          if (measure['metric'] == _own) 'name': mapOf(measure['name'])['en'],
          'unit': measure['unit'],
          'expected': measure['expected'] == null ? null : _typed('${measure['expected']}'),
          'higher_is_better': measure['higher_is_better'] ?? true,
          'tolerance': _typed('${measure['tolerance'] ?? 5}'),
          'from': measure['from'],
          'to': measure['to'],
        },
        asks: (answers) {
          final metric = (answers['metric'] as Choice?)?.$1;

          return [
            FormAsk.choice('chosen', form('chosen'), [
              for (final option in rowsOf(version['options']))
                ('${option['key']}', isolated('${option['name']}'), null),
            ], required: true),
            FormAsk.words('because', form('because'), lines: 3, required: true),
            pickAsk('responsible_id', form('responsible'), choices: people, required: true),
            dayAsk('holds_until', form('holdsUntil'), hint: form('holdsUntilHint'), required: true),
            pickAsk(
              'metric',
              form('metric'),
              choices: measures,
              hint: form('metricHint'),
              required: true,
            ),
            if (metric == _own) ...[
              FormAsk.words('name', form('measureName'), required: true),
              FormAsk.words('unit', form('unit')),
            ],
            if (metric != null) ...[
              FormAsk.words('expected', form('expected'), number: true, required: true),
              yesNoAsk(strings, 'higher_is_better', form('higherIsBetter'), required: true),
              FormAsk.words(
                'tolerance',
                form('tolerance'),
                hint: form('toleranceHint'),
                number: true,
              ),
              FormAsk.day('from', form('from'), required: true),
              FormAsk.day('to', form('to'), required: true),
            ],
          ];
        },
        send: (sent) async {
          const choice = {'chosen', 'because', 'responsible_id', 'holds_until'};
          await desk.repository.write(idOf(one['id']), idOf(version['revision']), {
            for (final MapEntry(key: name, :value) in sent.entries)
              if (choice.contains(name)) name: value,
            'measure': {
              for (final MapEntry(key: name, :value) in sent.entries)
                if (!choice.contains(name)) name: ?value,
            },
          });

          return null;
        },
      );
    },
  );
}

/// A number as somebody would have typed it, without the noughts the server filled it up with.
String _typed(String number) =>
    number.contains('.') ? number.replaceFirst(RegExp(r'\.?0+$'), '') : number;

/// Calls the board, and opens the meeting.
PageAct convokes(BoardDesk desk, BoardWords words, int decision, String label) => asksAbout(
  words('decision.$label'),
  body: words('decision.convokeNote'),
  said: words('decision.convoked'),
  send: (_) => desk.repository.convoke(decision),
  then: (page, answer) => desk.open(page, '/strategy/war-room/${mapOf(answer['data'])['id']}'),
);
