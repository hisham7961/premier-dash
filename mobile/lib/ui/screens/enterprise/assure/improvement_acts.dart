/// What a person does about one improvement. Each act is a form over what they read, and the server judges it.
library;

import '../../../../data/enterprise/improvements_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/choosing.dart' show Choice;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../keep/keep_parts.dart' show peopleIn;
import '../links/match_parts.dart' show saidBy;
import 'assure_parts.dart';

/// The kinds of record a person names by hand. A task and a decision come of what is done here.
const _records = ['case', 'leak', 'incident', 'opportunity', 'project', 'hypothesis', 'scenario'];

/// In the order of the road. The first of them that a reader may do now is the one to offer first.
const _road = ['read_lesson', 'write_lesson', 'verify', 'carry_out', 'ask', 'recommend', 'find'];

const _mostOptions = 6;

class ImprovementActs {
  const ImprovementActs(this.strings, this.repository, this.one);

  final Strings strings;
  final ImprovementsRepository repository;
  final Json one;

  List<String> get _may => [for (final act in listOf(one['may'])) '$act'];

  String _t(String key, [Map<String, Object?>? args]) => assureSay(strings, key, args);

  Json? _value(String kind) =>
      rowsOf(one['values'])
          .where((its) => its['kind'] == kind && its['version'] != null)
          .firstOrNull;

  /// The act that brings it on, or null where this reader has none.
  String? get next {
    if (one['stage'] == 'carried_out' && _value('measured') == null && _may.contains('measure')) {
      return 'measure';
    }

    return _road
        .where((act) => _may.contains(act) && !(act == 'recommend' && one['found'] == null))
        .firstOrNull;
  }

  /// What its stage waits for, whoever takes it.
  String get awaits {
    if (mapOrNull(one['lesson'])?['state'] == 'proposed') return 'read_lesson';

    return switch (one['stage']) {
      'investigated' || 'measured' || 'simulated' => 'recommend',
      'recommended' => 'ask',
      'approved' || 'assigned' => 'carry_out',
      'carried_out' => _value('measured') == null ? 'measure' : 'verify',
      'verified' => 'write_lesson',
      _ => 'find',
    };
  }

  /// The other way to the same end, beside the step that is next: somebody else and not oneself, the board and not the
  /// approvals.
  List<PageAct> get beside => some(_beside);

  List<String> get _beside => switch (next ?? awaits) {
    'find' || 'recommend' => const ['look_into'],
    'ask' => const ['to_board'],
    'carry_out' => const ['assign'],
    'verify' => const ['measure'],
    _ => const [],
  };

  /// The others, of [names] and in their order, without what stands at the next step.
  List<PageAct> rest(List<String> names) => some([
    for (final name in names)
      if (!_beside.contains(name)) name,
  ]);

  PageAct? get first => next == null ? null : _of(next!);

  /// The others, of [names] and in their order.
  List<PageAct> some(List<String> names) => [
    for (final name in names)
      if (_may.contains(name) && name != next) ?_of(name),
  ];

  PageAct? _of(String name) => switch (name) {
    'find' => _act(
      name,
      'found',
      [noteAsk('found', _t('found'))],
      held: {if (one['found'] != null) 'found': one['found']},
    ),
    'look_into' => _asking(name, 'look', () async {
      final offered = await repository.choices();

      return [
        FormAsk.choice('person', _t('person'), peopleIn(offered), required: true),
        FormAsk.day('until', _t('until')),
        noteAsk('what', _t('what')),
      ];
    }),
    'judge_by' => _asking(
      name,
      'judged-by',
      () async => [
        FormAsk.choice('metric', _t('figure'), [
          for (final its in rowsOf((await repository.choices())['figures']))
            ('${its['key']}', saidBy(strings, its['name']) ?? '', null),
        ], required: true),
        FormAsk.choice('better', _t('better'), [
          ('more', _t('more'), null),
          ('less', _t('less'), null),
        ], required: true),
        FormAsk.day('from', _t('fromDay'), required: true),
        FormAsk.day('to', _t('untilDay'), required: true),
      ],
      held: {'from': one['from_day'], 'to': one['until_day'], 'better': 'less'},
      shape: (said) => {...said, 'higher_is_better': said['better'] == 'more'}..remove('better'),
    ),
    'recommend' => _recommend(),
    'link' => _act(name, 'links', [
      FormAsk.choice('kind', _t('record'), choicesOf(strings, 'links', _records), required: true),
      FormAsk.words('id', _t('recordNumber'), hint: _t('recordHint'), required: true, number: true),
    ], says: false),
    'hand' => _asking(
      name,
      'hand',
      () async => [
        FormAsk.choice('person', _t('leads'), peopleIn(await repository.choices()), required: true),
      ],
      held: {if (one['owner'] != null) 'person': '${mapOf(one['owner'])['id']}'},
      says: false,
      shape: (said) => {...said, 'as': 'leads'},
    ),
    'ask' => _act(name, 'ask', const [], shape: (_) => {'where': 'approvals'}),
    'to_board' => _act(name, 'ask', const [], shape: (_) => {'where': 'board'}),
    'ask_no_more' => _act(name, 'ask-no-more', const []),
    'assign' => _asking(
      name,
      'hand',
      () async => [
        FormAsk.choice(
          'person',
          _t('person'),
          peopleIn(await repository.choices()),
          required: true,
        ),
        FormAsk.day('until', _t('until')),
      ],
      held: {if (one['assignee'] != null) 'person': '${mapOf(one['assignee'])['id']}'},
      shape: (said) => {...said, 'as': 'does'},
    ),
    'carry_out' => _act(name, 'carried-out', [
      FormAsk.day('on', _t('on'), required: true),
      FormAsk.day('look_on', _t('lookOnField'), required: true),
      noteAsk('says', _t('says')),
      ...worthAsks(strings),
    ], held: worthHeld(_value('approved'), one['currency'])),
    'measure' => _measure(),
    'verify' => _act(name, 'verify', [
      ...worthAsks(strings),
      noteAsk('worth.note', _t('note')),
      noteAsk('worth.beside', _t('beside'), required: _value('measured')?['beside'] == null),
    ], held: worthHeld(_value('measured'), one['currency'])),
    'say_overlap' => _overlap(),
    'join' => _asking(
      name,
      'overlap',
      () async => [FormAsk.choice('with', _t('other'), await _others(), required: true)],
      danger: true,
      shape: (said) => {...said, 'is': 'one'},
    ),
    'write_lesson' => _act(
      name,
      'lesson',
      [noteAsk('text', _t('lessonField'))],
      held: {if (one['lesson'] != null) 'text': mapOf(one['lesson'])['text']},
      shape: (said) => {...said, 'language': strings.isArabic ? 'ar' : 'en'},
    ),
    'read_lesson' => _act(name, 'lesson/read', [
      FormAsk.choice('verdict', _t('verdict'), [
        ('yes', _t('yes'), null),
        ('no', _t('no'), null),
      ], required: true),
    ], shape: (said) => {'is_yes': said['verdict'] == 'yes'}),
    'drop' => _act(name, 'drop', [noteAsk('why', _t('why'))], danger: true),
    _ => null,
  };

  Future<List<Choice>> _others() async => [
    for (final its in rowsOf((await repository.choices())['others']))
      if (its['id'] != one['id']) ('${its['id']}', saidBy(strings, its['title']) ?? '', null),
  ];

  PageAct _act(
    String name,
    String step,
    List<FormAsk> asks, {
    Json held = const {},
    bool danger = false,
    bool says = true,
    Json Function(Json said)? shape,
  }) => _asking(name, step, () async => asks, held: held, danger: danger, says: says, shape: shape);

  PageAct _asking(
    String name,
    String step,
    Future<List<FormAsk>> Function() asks, {
    Json held = const {},
    bool danger = false,
    bool says = true,
    Json Function(Json said)? shape,
  }) => _form(
    name,
    step,
    () async {
      final these = await asks();

      return (_) => these;
    },
    held: held,
    danger: danger,
    means: says ? name : null,
    shape: shape,
  );

  PageAct _form(
    String name,
    String step,
    Future<List<FormAsk> Function(Json answers)> Function() asks, {
    Json held = const {},
    bool danger = false,
    String? means,
    Json Function(Json said)? shape,
  }) => askAct(
    _t('acts.$name'),
    record: saidBy(strings, one['title']),
    body: means == null ? null : _t('means.$means'),
    danger: danger,
    held: held,
    about: one['id'],
    asks: asks,
    send: (answers) {
      final said = worthSent(answers);

      return repository.act(one, step, shape == null ? said : shape(said));
    },
    done: _t('saved'),
  );

  /// Each option after the first is asked for once the one before it has a name.
  PageAct _recommend() {
    final its = rowsOf(one['options']);

    return _form(
      'recommend',
      'recommend',
      () async => (answers) {
        String name(int n) => '${answers['name$n'] ?? ''}'.trim();
        final given = [
          for (var n = 0; n < _mostOptions; n++)
            if (n == 0 || name(n - 1).isNotEmpty) n,
        ];

        return [
          for (final n in given) ...[
            FormAsk.words('name$n', _t('option', {'n': '${n + 1}'}), required: n == 0),
            if (n == 0 || name(n).isNotEmpty)
              FormAsk.words('says$n', _t('optionSays'), required: true),
          ],
          FormAsk.choice('recommended', _t('whichOne'), [
            for (final n in given)
              if (name(n).isNotEmpty) ('$n', name(n), null),
          ], required: true),
          ...worthAsks(strings),
        ];
      },
      held: {
        for (final (n, option) in its.indexed) ...{
          'name$n': option['name'],
          'says$n': option['says'],
        },
        if (one['recommended'] != null) 'recommended': '${one['recommended']}',
        ...worthHeld(_value('estimated'), one['currency']),
      },
      means: 'recommend',
      shape: (said) {
        final given = [
          for (var n = 0; n < _mostOptions; n++)
            if (said['name$n'] != null) n,
        ];

        return {
          'worth': said['worth'],
          'options': [
            for (final n in given) {'name': said['name$n'], 'says': said['says$n']},
          ],
          'recommended': given.indexOf(int.parse('${said['recommended']}')),
        };
      },
    );
  }

  PageAct _measure() => _form(
    'measure',
    'measure',
    () async =>
        (answers) => [
          FormAsk.choice('by', _t('by'), [
            ('platform', _t('byPlatform'), null),
            ('person', _t('byPerson'), null),
          ], required: true),
          if (answers['by'] == 'person') ...[
            FormAsk.day('from_day', _t('fromDay'), required: true),
            FormAsk.day('until_day', _t('untilDay'), required: true),
            ...worthAsks(strings),
            noteAsk('worth.note', _t('note')),
            noteAsk('worth.beside', _t('beside')),
          ],
        ],
    held: {
      'by': one['measure'] != null || one['kind'] == 'leak' ? 'platform' : 'person',
      if (one['done_on'] != null) 'from_day': one['done_on'],
      ...worthHeld(null, one['currency']),
    },
    means: 'measure',
    shape: (said) => said['by'] == 'platform' ? {'by': 'platform'} : said,
  );

  PageAct _overlap() => _form(
    'say_overlap',
    'overlap',
    () async {
      final others = await _others();

      return (answers) => [
        FormAsk.choice('with', _t('other'), others, required: true),
        FormAsk.choice('is', _t('compares'), [
          ('shared', _t('isShared'), null),
          ('apart', _t('isApart'), null),
        ], required: true),
        if (answers['is'] == 'shared')
          FormAsk.words(
            'share',
            '${_t('share')} (%)',
            hint: _t('shareHint'),
            required: true,
            number: true,
          ),
        noteAsk('why', _t('why')),
      ];
    },
    means: 'overlap',
    shape: (said) => said['is'] == 'shared' ? said : ({...said}..remove('share')),
  );
}
