/// What may be done with what an office remembers. Which acts there are comes with each item, and saying a thing
/// again reads its record anew. Taking words away tells how far that reaches before it is done.
library;

import '../../../../data/workforce/memory_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../legal/form_asks.dart' show Choice, orWritten, pickAsk, picked;
import '../parts/asking.dart';
import '../studio/step_asks.dart' show ownWords;
import 'memory_words.dart';

String _say(Strings strings, String key, [Map<String, Object?>? args]) =>
    memorySay(strings, 'act.$key', args);

/// Words of the memory to choose from.
List<Choice> among(Strings strings, String group, Iterable<String> keys) => [
  for (final key in keys) (key, memorySay(strings, '$group.$key'), null),
];

List<Choice> _named(Strings strings, Object? rows) => [
  for (final one in rowsOf(rows)) ('${one['id']}', ownWords(strings, one) ?? '', null),
];

List<FormAsk> _says(Strings strings) => [
  FormAsk.choice(
    'kind',
    memorySay(strings, 'item.kind'),
    among(strings, 'kind', itemKinds),
    required: true,
  ),
  FormAsk.words('about', _say(strings, 'about'), hint: _say(strings, 'aboutHint'), required: true),
  FormAsk.words('text', _say(strings, 'text'), required: true, lines: 4),
  FormAsk.choice(
    'confidence',
    _say(strings, 'confidence'),
    among(strings, 'confidence', itemConfidences),
  ),
];

/// What may stay as it is: the kind, what it is about, the words and whose they are decide.
const _wait = {'confidence', 'visibility', 'known_as', 'applies_to', 'observed_on', 'valid_until'};

List<FormAsk> _more(Strings strings, Json answers) => [
  pickAsk(
    'known_as',
    _say(strings, 'knownAs'),
    [for (final one in picked(answers['known_as'])) (one, one, null)],
    hint: _say(strings, 'knownAsHint'),
    other: orWritten(strings),
  ),
  FormAsk.words('applies_to', _say(strings, 'appliesTo'), hint: _say(strings, 'appliesToHint')),
  FormAsk.day('observed_on', _say(strings, 'observedOn')),
  FormAsk.day('valid_until', _say(strings, 'validUntil'), hint: _say(strings, 'validUntilHint')),
];

Json _saidIn(Json answers) => {
  for (final key in const [
    'kind',
    'confidence',
    'about',
    'text',
    'applies_to',
    'observed_on',
    'valid_until',
  ])
    key: answers[key],
  'known_as': picked(answers['known_as']),
};

/// Writes something down. Whoever may only propose is told that it waits. [meta] came with the list.
PageAct addAct(Strings strings, MemoryRepository memory, Json meta) {
  final keeps = listOf(meta['may']).contains('keep');
  final departments = _named(strings, meta['departments']);
  final employees = _named(strings, meta['employees']);
  final places = [
    for (final layer in keptLayers)
      if (layer == 'company' || (layer == 'work' ? departments : employees).isNotEmpty) layer,
  ];

  return askAct(
    memorySay(strings, keeps ? 'list.add' : 'list.propose'),
    title: _say(strings, keeps ? 'addTitle' : 'proposeTitle'),
    body: _say(strings, keeps ? 'addBody' : 'proposeBody'),
    action: _say(strings, keeps ? 'save' : 'send'),
    held: const {'layer': 'company'},
    mayWait: _wait,
    asks: () async =>
        (answers) => [
          ..._says(strings),
          FormAsk.choice(
            'layer',
            _say(strings, 'where'),
            among(strings, 'layer', places),
            required: true,
          ),
          if (answers['layer'] == 'work')
            FormAsk.choice(
              'department_id',
              _say(strings, 'department'),
              departments,
              required: true,
            ),
          if (answers['layer'] == 'employee')
            FormAsk.choice('deployment_id', _say(strings, 'employee'), employees, required: true),
          FormAsk.choice(
            'visibility',
            _say(strings, 'visibility'),
            among(strings, 'visibility', [
              // A department reads what is its own: nothing else has one.
              for (final one in itemVisibilities)
                if (one != 'department' || answers['layer'] == 'work') one,
            ]),
            hint: _say(strings, 'visibilityHint'),
          ),
          ..._more(strings, answers),
        ],
    send: (answers) => memory.add({
      ..._saidIn(answers),
      'layer': answers['layer'],
      if (answers['layer'] == 'work') 'department_id': idOf(answers['department_id']),
      if (answers['layer'] == 'employee') 'deployment_id': idOf(answers['deployment_id']),
      'visibility': ?answers['visibility'],
    }),
    done: _say(strings, keeps ? 'saved' : 'sent'),
  );
}

/// In the order they are most often wanted, the ones that take something away last.
const _order = ['approve', 'correct', 'refuse', 'end', 'hold', 'release', 'forget'];

/// What may be done with [item], as its own address gives it.
List<PageAct> itemActs(Strings strings, MemoryRepository memory, Json item) => [
  for (final (_, act) in namedItemActs(strings, memory, item)) act,
];

/// The same, each with what the server calls it.
List<(String, PageAct)> namedItemActs(Strings strings, MemoryRepository memory, Json item) {
  final may = listOf(item['may']);

  return [
    for (final name in _order)
      if (may.contains(name)) (name, _act(strings, memory, item, name)),
  ];
}

PageAct _act(Strings strings, MemoryRepository memory, Json item, String name) {
  final id = idOf(item['id']);
  final about = {'about': calledItem(strings, item)};
  final keeps = listOf(item['may']).contains('end');
  final reach = listOf(item['made_from_it']).length;
  final (List<FormAsk> Function(Json) asks, Future<void> Function(Json) send) = switch (name) {
    'approve' => (
      (_) => [
        FormAsk.choice(
          'kind',
          _say(strings, 'approveKind'),
          among(strings, 'kind', itemKinds),
          hint: _say(strings, 'approveKindHint'),
          required: true,
        ),
        FormAsk.day(
          'valid_until',
          _say(strings, 'validUntil'),
          hint: _say(strings, 'validUntilHint'),
        ),
        noteAsk('note', _say(strings, 'approveNote'), required: false),
        // It reads like an order to an employee: it is agreed to only by whoever has read it.
        if (listOf(item['flags']).isNotEmpty)
          FormAsk.yes(
            'read',
            _say(strings, 'readItBox'),
            hint: _say(strings, 'readIt'),
            required: true,
          ),
      ],
      (answers) => memory.decide(id, {
        'agrees': true,
        for (final key in const ['kind', 'valid_until', 'note']) key: answers[key],
        if (answers['read'] == true) 'has_read_it': true,
      }),
    ),
    'refuse' => (
      (_) => [noteAsk('note', _say(strings, 'approveNote'), required: false)],
      (answers) => memory.decide(id, {'agrees': false, 'note': answers['note']}),
    ),
    'correct' => (
      (answers) => [..._says(strings), ..._more(strings, answers)],
      (answers) => memory.correct(id, {
        ..._saidIn(answers),
        // It rests on the same record as before, read anew by the server.
        if (mapOrNull(item['source']) case final source?)
          'source': {
            for (final key in const ['kind', 'id', 'title']) key: source[key],
          },
      }),
    ),
    'end' => (
      (_) => [noteAsk('why', _say(strings, 'endWhy'))],
      (answers) => memory.end(id, '${answers['why']}'),
    ),
    'forget' => (
      (_) => [
        FormAsk.choice(
          'why',
          _say(strings, 'forgetWhy'),
          among(strings, 'act.forgetOptions', const [
            'private',
            'wrong',
            'not_needed',
            'asked_for',
          ]),
          required: true,
        ),
      ],
      (answers) => memory.forget(id, '${answers['why']}'),
    ),
    'hold' => (
      (_) => [noteAsk('why', _say(strings, 'holdWhy'))],
      (answers) => memory.hold(id, on: true, why: '${answers['why']}'),
    ),
    _ => ((_) => const [], (_) => memory.hold(id, on: false)),
  };

  return askAct(
    _say(strings, name),
    title: _say(strings, '${name}Title', about),
    body: switch (name) {
      'correct' => _say(strings, keeps ? 'correctBody' : 'correctWaits'),
      'forget' => [
        _say(strings, 'forgetBody'),
        if (reach > 0) strings.plural('workforce.memory.act.forgetReach', reach),
      ].join(' '),
      _ => _say(strings, '${name}Body'),
    },
    action: name == 'correct' ? _say(strings, keeps ? 'save' : 'send') : null,
    danger: const {'refuse', 'end', 'forget', 'release'}.contains(name),
    mayWait: name == 'correct' ? _wait : const {},
    held: switch (name) {
      'approve' => {'kind': item['kind'], 'valid_until': item['valid_until']},
      'correct' => {
        for (final key in const [
          'kind',
          'confidence',
          'about',
          'text',
          'applies_to',
          'valid_until',
        ])
          key: item[key],
        'known_as': picked(item['known_as']),
      },
      _ => const {},
    },
    asks: () async => asks,
    send: send,
    done: _say(strings, switch (name) {
      'approve' => 'approved',
      'refuse' => 'refused',
      'correct' => keeps ? 'correctSaved' : 'correctSent',
      'end' => 'ended',
      'forget' => 'forgotten',
      'hold' => 'holdPlaced',
      _ => 'released',
    }),
  );
}
