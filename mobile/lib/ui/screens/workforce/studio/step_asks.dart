/// An employee as it is written down, step by step: what each step asks, what it opens with, and what is sent.
///
/// The steps, their words and what is missing in them are the server's. Here it is only said how each is asked
/// on a phone, as `lib/workforce/studio.js` says it for the web. A template has the same steps without a place,
/// people and money.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance_forms.dart' show figureTyped;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/form_asks.dart';
import '../../strategy/parts/words.dart' show beside, countOf;
import 'level_field.dart';
import 'look_field.dart';
import 'skills_field.dart';

/// A sentence of `workforce.studio`.
String studioSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.studio.$key', args);

/// A row of the server in the reader's language, or null.
String? ownWords(Strings strings, Object? row, [String what = 'name']) =>
    switch (inLanguage(strings, mapOf(row)[what], mapOf(row)['${what}_ar'])) {
      null || '' => null,
      final words => words,
    };

/// What is missing, what stands in the way or why not, in the reader's language.
String? saysOf(Strings strings, Object? one) =>
    ownWords(strings, one, 'said') ??
    ownWords(strings, one, 'text') ??
    inLanguage(strings, mapOf(one)['en'], mapOf(one)['ar']);

/// Several rows of the server on one line, by their names.
String listed(BuildContext context, Object? rows) => formatsOf(context).list(
  [for (final one in rowsOf(rows)) ?ownWords(Strings.of(context), one)].map(isolated).toList(),
);

/// From the second level on an employee works on a schedule, and from the third it begins work of its own.
const onAScheduleFrom = 2;
const beginsFrom = 3;

/// Which terms are said in which step, for a template, whose answer holds them in one map.
const termsOfStep = <String, List<String>>{
  'where': ['activities', 'brands'],
  'duties': ['duties', 'goals'],
  'skills': ['skills', 'sources', 'permissions'],
  'level': ['level', 'may_begin', 'limits'],
  'costs': ['budget', 'model'],
  'rhythm': ['schedules', 'triggers'],
  'results': ['results'],
  'voice': ['language', 'tone', 'instructions'],
  'training': ['training', 'review', 'escalate_to'],
};

const _limits = ['depth', 'children', 'attempts', 'seconds', 'pages', 'tokens'];
const _amounts = ['month', 'day', 'run'];

/// What comes on a day of the month; of a quarter it is a day of its first month.
const _onADay = ['month', 'quarter'];
const _risks = ['routine', 'moderate', 'sensitive'];

/// What an office gives to choose from, and what is not asked for here.
class StepOffice {
  const StepOffice(
    this.words, {
    this.termsOnly = false,
    this.withoutMoney = false,
    this.keepsInstructions = false,
    this.named = const {},
  });

  final StudioWords words;

  /// No place: a template has none, and that of somebody at work is changed on their own page.
  final bool termsOnly;
  final bool withoutMoney;

  /// The instructions are not told to this reader, so they are not asked for either.
  final bool keepsInstructions;

  /// The lists of the terms in words, by name, as the server sends them with the record.
  final Json named;

  Json get choices => words.choices;

  /// The skills of the office, and those a version names that are not in the library any more.
  List<Json> get skills => [
    ...words.skills,
    for (final one in rowsOf(named['skills']))
      if (!words.skills.any((other) => other['key'] == one['key']))
        {...one, 'ready': false, 'why': 'its_piece_is_not_there', 'said': null},
  ];
}

/// What is sent for a step: each part only where the step has something of it.
typedef StepSaid = ({Json? words, Json? place, Json? terms});

List<Choice> _among(Strings strings, Object? rows) => [
  for (final one in rowsOf(rows))
    ('${one['key'] ?? one['id']}', ownWords(strings, one) ?? '${one['key']}', null),
];

/// A person of the office as `u7`, an employee as `d12`: both can review and manage.
String? _calledIn(Json place, String what) => switch (place) {
  _ when place['${what}_user_id'] != null => 'u${place['${what}_user_id']}',
  _ when place['${what}_deployment_id'] != null => 'd${place['${what}_deployment_id']}',
  _ => null,
};

Json _placed(String what, Object? said) {
  final (of, id) = switch ('${said ?? ''}') {
    '' => (null, null),
    final called => (called[0], int.tryParse(called.substring(1))),
  };

  return {'${what}_user_id': of == 'u' ? id : null, '${what}_deployment_id': of == 'd' ? id : null};
}

String? _wordsOr(Object? said) => switch ('${said ?? ''}'.trim()) {
  '' => null,
  final words => words,
};

int? _whole(Object? said) => switch (_wordsOr(said)) {
  null => null,
  final typed => int.tryParse(figureTyped(typed)),
};

/// An amount as it travels, a text. What cannot be read as one goes as it was typed, and is refused.
String? _amount(Object? said) => switch (_wordsOr(said)) {
  null => null,
  final typed => figureTyped(typed),
};

/// Whom a result goes to or who hears of difficulties: one of a few words, or a person by number.
Object? _orAPerson(Object? said) => int.tryParse('$said') ?? _wordsOr(said);

/// What the questions of a step open with.
Json heldIn(Json step) {
  final (terms, words) = (mapOf(step['terms']), mapOf(step['words']));

  return switch (step['key']) {
    'who' => {
      for (final part in const ['name', 'title', 'about']) ...{
        part: words['${part}_en'],
        '${part}_ar': words['${part}_ar'],
      },
      'look': words['look'] is Map ? {...mapOf(words['look'])} : null,
    },
    'where' => {
      'department_id': words['department_id']?.toString(),
      'responsible_user_id': words['responsible_user_id']?.toString(),
      'reviewer': _calledIn(words, 'reviewer'),
      'manager': _calledIn(words, 'manager'),
      'from_on': words['from_on'],
      'until_on': words['until_on'],
      'activities': picked(terms['activities']),
      'brands': picked(terms['brands']),
    },
    'skills' => {
      'skills': [for (final one in rowsOf(terms['skills'])) '${one['key']}'],
      'permissions': picked(terms['permissions']),
      'sources': picked(terms['sources']),
    },
    'level' => {
      'level': terms['level'] ?? 1,
      'may_begin': picked(terms['may_begin']),
      for (final MapEntry(:key, :value) in mapOf(terms['limits']).entries) key: value?.toString(),
      'more': _limits.any((key) => mapOf(terms['limits'])[key] != null),
    },
    'costs' => {
      for (final key in _amounts) key: mapOf(terms['budget'])[key]?.toString(),
      'currency': mapOf(terms['budget'])['currency'] ?? 'USD',
      'pays': _amounts.any((key) => mapOf(terms['budget'])[key] != null) ? 'yes' : 'no',
      'policy': mapOf(terms['model'])['policy'],
      'allowed': picked(mapOf(terms['model'])['allowed']),
    },
    'rhythm' => {
      'schedules': [
        for (final one in rowsOf(terms['schedules']))
          {
            'key': one['key'],
            'every': one['every'],
            'at': one['at'],
            'skill': one['skill'],
            'weekday': one['every'] == 'week' ? '${one['on']}' : null,
            'day': _onADay.contains(one['every']) ? '${one['on']}' : null,
          },
      ],
      'triggers': picked(terms['triggers']),
    },
    'results' => {
      'results': [
        for (final one in rowsOf(terms['results'])) {'kind': one['kind'], 'to': '${one['to']}'},
      ],
    },
    'training' => {...mapOf(terms['review']), 'escalate_to': terms['escalate_to']?.toString()},
    _ => {...terms},
  };
}

/// The questions of a step, given what was answered so far.
List<FormAsk> asksOf(
  BuildContext context,
  String step,
  StepOffice office, {
  required Json answers,
  required Json terms,
  required void Function(String name, Object? answer) change,
  Future<int?> Function(String key)? openDepartment,
}) {
  final strings = Strings.of(context);
  String say(String key, [Map<String, Object?>? args]) => studioSay(strings, 'fields.$key', args);
  final choices = office.choices;
  final people = [
    for (final one in office.words.people)
      ('${one['id']}', isolated(ownWords(strings, one) ?? ''), null as String?),
  ];
  final anybody = [
    for (final (id, name, _) in people) ('u$id', name, null as String?),
    for (final one in office.words.employees)
      ('d${one['id']}', isolated(ownWords(strings, one) ?? ''), say('anEmployee')),
  ];
  Json? limit(String key) =>
      rowsOf(choices['limits']).where((one) => one['key'] == key).firstOrNull;
  FormAsk most(String key) => FormAsk.words(
    key,
    ownWords(strings, limit(key)) ?? key,
    hint: say('most', {'n': countOf(context, limit(key)?['most'])}),
    number: true,
  );

  return switch (step) {
    'who' => [
      ...bothAsks(strings, 'name', say('name')),
      ...bothAsks(strings, 'title', say('title')),
      ...bothAsks(strings, 'about', say('about'), lines: 2),
      FormAsk.own(
        'look',
        say('look'),
        (value, onChanged, _) =>
            LookField(label: say('look'), look: mapOrNull(value), onChanged: onChanged),
      ),
    ],
    'where' => [
      if (!office.termsOnly) ...[
        FormAsk.choice('department_id', say('department'), [
          for (final one in office.words.departments)
            ('${one['id']}', ownWords(strings, one) ?? '', null),
        ]),
        if (openDepartment != null)
          FormAsk.own(
            'opened',
            studioSay(strings, 'department.open'),
            (_, _, _) => OpenDepartment(
              departments: rowsOf(choices['departments']),
              open: openDepartment,
              onOpened: (id) => change('department_id', '$id'),
            ),
          ),
        FormAsk.choice(
          'responsible_user_id',
          say('responsible'),
          people,
          hint: say('responsibleHint'),
        ),
        FormAsk.choice('reviewer', say('reviewer'), anybody, hint: say('reviewerHint')),
        FormAsk.choice('manager', say('manager'), anybody),
      ],
      pickAsk(
        'activities',
        say('activities'),
        _among(strings, choices['activities']),
        hint: say('activitiesHint'),
      ),
      if (listOf(choices['brands']).isNotEmpty)
        pickAsk(
          'brands',
          say('brands'),
          _among(strings, choices['brands']),
          hint: say('brandsHint'),
        ),
      if (!office.termsOnly) ...[
        FormAsk.day('from_on', say('from')),
        FormAsk.day('until_on', say('until'), hint: say('untilHint')),
      ],
    ],
    'duties' => [
      _lines(context, 'duties', of: 'duty', add: 'addDuty'),
      _lines(
        context,
        'goals',
        of: 'goal',
        add: 'addGoal',
        hint: say('goalsHint'),
        measures: _among(strings, choices['measures']),
      ),
    ],
    'skills' => [
      FormAsk.own(
        'skills',
        studioSay(strings, 'proposals.skills'),
        (value, onChanged, _) => SkillsField(
          library: office.skills,
          chosen: picked(value),
          permissions: picked(answers['permissions']),
          asks: mapOf(choices['asks']),
          moreWith: mapOf(choices['more_with']),
          rights: rowsOf(choices['permissions']),
          onChanged: onChanged,
          onPermissions: (rights) => change('permissions', rights),
        ),
      ),
      pickAsk(
        'permissions',
        studioSay(strings, 'skills.ceiling'),
        _among(strings, choices['permissions']),
        hint: studioSay(strings, 'skills.ceilingNote'),
      ),
      pickAsk(
        'sources',
        say('sources'),
        _among(strings, choices['sources']),
        hint: say('sourcesHint'),
      ),
    ],
    'level' => [
      FormAsk.own(
        'level',
        studioSay(strings, 'asks.level.ask'),
        (value, onChanged, _) => LevelField(
          levels: rowsOf(choices['levels']),
          level: value as int? ?? 1,
          losesSchedule: listOf(terms['schedules']).isNotEmpty,
          onChanged: onChanged,
        ),
      ),
      if ((answers['level'] as int? ?? 1) >= beginsFrom)
        pickAsk(
          'may_begin',
          studioSay(strings, 'level.mayBegin'),
          _among(strings, choices['may_begin']),
        ),
      most('at_once'),
      FormAsk.yes('more', say('narrower')),
      if (answers['more'] == true)
        for (final key in _limits)
          if (limit(key) != null) most(key),
    ],
    'costs' => [
      if (!office.withoutMoney) ...[
        _inSight(
          'pays',
          say('pays'),
          [('no', say('paysNo'), null), ('yes', say('paysYes'), null)],
          hint: say('paysHint'),
          areLong: true,
        ),
        if (answers['pays'] == 'yes') ...[
          for (final key in _amounts) FormAsk.words(key, say('budget.$key'), number: true),
          FormAsk.words('currency', say('currency')),
        ],
      ],
      FormAsk.choice(
        'policy',
        say('policy'),
        _among(strings, choices['models']),
        hint: say('policyHint'),
        required: true,
      ),
      if (listOf(mapOf(terms['model'])['allowed']).isNotEmpty)
        pickAsk(
          'allowed',
          say('allowed'),
          worded(mapOf(terms['model'])['allowed'] as List, (key) => key),
          other: orWritten(strings),
        ),
    ],
    'rhythm' => [
      _schedules(context, office, terms),
      if ((terms['level'] as int? ?? 1) >= onAScheduleFrom)
        pickAsk(
          'triggers',
          say('triggers'),
          _among(strings, choices['triggers']),
          hint: say('triggersHint'),
        ),
    ],
    'results' => [
      rowsAsk(
        'results',
        say('results'),
        add: say('addResult'),
        of: (_) => [
          FormAsk.choice('kind', say('kind'), _among(strings, choices['results']), required: true),
          FormAsk.choice('to', say('to'), [
            ..._among(strings, choices['recipients']),
            ...people,
          ], required: true),
        ],
        said: (row) => _called(_among(strings, choices['results']), row['kind']),
        detail: (row) =>
            '${say('to')}: ${_called([..._among(strings, choices['recipients']), ...people], row['to'])}',
      ),
    ],
    'voice' => [
      _inSight('language', say('language'), _among(strings, choices['languages'])),
      _inSight('tone', say('tone'), _among(strings, choices['tones'])),
      if (!office.keepsInstructions)
        FormAsk.words(
          'instructions',
          say('instructions'),
          hint: say('instructionsHint', {'n': countOf(context, choices['longest_instructions'])}),
          lines: 5,
        ),
    ],
    'training' => [
      for (final risk in _risks)
        FormAsk.choice(risk, _called(_among(strings, choices['risks']), risk), [
          for (final one in _among(strings, choices['reviews']))
            // What weighs most is looked at by a person, whatever else is offered.
            if (risk != 'sensitive' || const {'person', 'qualified'}.contains(one.$1)) one,
        ], required: true),
      FormAsk.choice('escalate_to', say('escalateTo'), [
        for (final one in _among(strings, choices['recipients']))
          if (const {'manager', 'responsible'}.contains(one.$1)) one,
        ...people,
      ], required: true),
    ],
    _ => const [],
  };
}

/// One of a few answers, all of them in sight: side by side, or under each other where [areLong]. One always holds.
FormAsk _inSight(
  String name,
  String label,
  List<Choice> choices, {
  String? hint,
  bool areLong = false,
}) => FormAsk.own(
  name,
  label,
  (value, onChanged, _) => Builder(
    builder: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(label, style: context.type.labelLarge),
        if (areLong)
          Choices<String>(choices: choices, chosen: '${value ?? ''}', onChoose: onChanged)
        else
          Segments<String>(
            choices: [for (final (key, words, _) in choices) (key, words)],
            chosen: '${value ?? ''}',
            onChoose: onChanged,
          ),
        if (hint != null)
          ProseText(hint, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
      ],
    ),
  ),
);

/// What a step asks once in a while and folds away: under which name, which questions, and what holds until somebody
/// opens it. Null where all of a step stands in sight.
({String name, String? about, Set<String> asks})? foldedOf(
  BuildContext context,
  String step,
  StepOffice office,
  Json answers,
) {
  final strings = Strings.of(context);
  final choices = office.choices;
  String say(String key) => studioSay(strings, 'fields.$key');
  String all(String list, Object? chosen) => formatsOf(context).list([
    for (final key in picked(chosen)) isolated(_called(_among(strings, choices[list]), key)),
  ]);

  return switch (step) {
    'who' => () {
      final other = strings.isArabic ? '' : '_ar';

      return (
        name: studioSay(strings, 'lines.in_${strings.isArabic ? 'en' : 'ar'}'),
        about: switch (_wordsOr(answers['name$other'])) {
          null => studioSay(strings, 'build.nothingSaid'),
          final said => isolated(said),
        },
        asks: {
          for (final part in const ['name', 'title', 'about']) '$part$other',
        },
      );
    }(),
    'where' when !office.termsOnly => (
      name: strings('workforce.phone.studio.scope'),
      about: [
        if (picked(answers['activities']).isEmpty)
          say('activitiesHint')
        else
          all('activities', answers['activities']),
        if (picked(answers['brands']).isNotEmpty) all('brands', answers['brands']),
      ].join(strings.isArabic ? '، ' : ', '),
      asks: const {'activities', 'brands', 'from_on', 'until_on'},
    ),
    'level' => (
      name: strings('workforce.phone.studio.limits'),
      about: answers['more'] == true ? say('narrower') : null,
      asks: const {'at_once', 'more', ..._limits},
    ),
    _ => null,
  };
}

String _called(List<Choice> choices, Object? key) =>
    choices.where((one) => one.$1 == '$key').firstOrNull?.$2 ?? '…';

/// Lines of one's own in both languages. Neither is filled in from the other, and both stand beside one
/// another where one is written, so that a change of one is seen in the other.
FormAsk _lines(
  BuildContext context,
  String name, {
  required String of,
  required String add,
  String? hint,
  List<Choice>? measures,
}) {
  final strings = Strings.of(context);
  String say(String key) => studioSay(strings, 'fields.$key');
  String line(String key) => studioSay(strings, 'lines.$key');

  return rowsAsk(
    name,
    say(name),
    add: say(add),
    hint: hint,
    of: (answers) {
      final isEmpty = _wordsOr(answers['en']) == null && _wordsOr(answers['ar']) == null;
      FormAsk own(String language, {required bool needed}) =>
          FormAsk.words(language, line('in_$language'), lines: 2, required: needed && isEmpty);

      return [
        own(strings.isArabic ? 'ar' : 'en', needed: true),
        own(strings.isArabic ? 'en' : 'ar', needed: false),
        if (measures != null) ...[
          FormAsk.choice('measure', line('measure'), measures, hint: hint),
          if (answers['measure'] != null) FormAsk.words('target', line('target'), number: true),
        ],
      ];
    },
    said: (row) => isolated(inLanguage(strings, row['en'], row['ar']) ?? '…'),
    detail: measures == null
        ? null
        : (row) => row['measure'] == null
              ? null
              : beside(strings, [
                  '${line('measure')}: ${_called(measures, row['measure'])}',
                  if (_wordsOr(row['target']) case final target?)
                    '${line('target')}: ${isolated(target)}',
                ]),
  );
}

FormAsk _schedules(BuildContext context, StepOffice office, Json terms) {
  final strings = Strings.of(context);
  String say(String key) => studioSay(strings, 'fields.$key');
  final rhythms = _among(strings, office.choices['rhythms']);
  final skills = [
    for (final one in rowsOf(terms['skills']))
      (
        '${one['key']}',
        ownWords(strings, office.skills.where((known) => known['key'] == one['key']).firstOrNull) ??
            '${one['key']}',
        null as String?,
      ),
  ];

  return rowsAsk(
    'schedules',
    say('schedules'),
    add: say('addSchedule'),
    of: (answers) => [
      FormAsk.choice('every', say('every'), rhythms, required: true),
      if (answers['every'] == 'week')
        FormAsk.choice('weekday', say('weekday'), [
          for (final day in const [7, 1, 2, 3, 4, 5, 6]) ('$day', say('days.$day'), null),
        ], required: true),
      if (_onADay.contains(answers['every']))
        FormAsk.words('day', say('day'), hint: say('dayHint'), number: true, required: true),
      FormAsk.words(
        'at',
        say('at'),
        required: true,
        offers: [
          for (final at in const ['07:00', '08:00', '12:00', '16:00']) (at, at),
        ],
      ),
      FormAsk.choice('skill', say('withSkill'), skills),
    ],
    said: (row) => beside(strings, [
      _called(rhythms, row['every']),
      if (row['every'] == 'week' && row['weekday'] != null) say('days.${row['weekday']}'),
      if (_onADay.contains(row['every']) && _wordsOr(row['day']) != null)
        '${say('day')} ${isolated('${row['day']}')}',
      if (_wordsOr(row['at']) case final at?) isolated(at),
    ]),
    detail: (row) => row['skill'] == null ? null : _called(skills, row['skill']),
  );
}

/// What a step cannot be saved without: a name and a title in one of the two languages. Everything else may be
/// said later, and the server tells beside its step what is still missing.
Map<String, String> stillNeeded(Strings strings, String step, Json answers) => {
  if (step == 'who')
    for (final part in const ['name', 'title'])
      if (_wordsOr(answers[part]) == null && _wordsOr(answers['${part}_ar']) == null)
        strings.isArabic ? '${part}_ar' : part: studioSay(strings, 'fields.$part'),
};

/// What is sent for a step. An amount or a limit that was emptied is sent as none.
StepSaid saidIn(String step, Json answers, {required StepOffice office, required Json held}) {
  StepSaid terms(Json terms) => (words: null, place: null, terms: terms);

  return switch (step) {
    'who' => (
      words: {
        for (final part in const ['name', 'title', 'about']) ...{
          '${part}_en': _wordsOr(answers[part]),
          '${part}_ar': _wordsOr(answers['${part}_ar']),
        },
        if (mapOf(answers['look'])['cast'] != null) 'look': answers['look'],
      },
      place: null,
      terms: null,
    ),
    'where' => (
      words: null,
      place: office.termsOnly
          ? null
          : {
              'department_id': _whole(answers['department_id']),
              'responsible_user_id': _whole(answers['responsible_user_id']),
              ..._placed('manager', answers['manager']),
              ..._placed('reviewer', answers['reviewer']),
              'from_on': answers['from_on'],
              'until_on': answers['until_on'],
            },
      terms: {
        'activities': picked(answers['activities']),
        'brands': [for (final one in picked(answers['brands'])) int.parse(one)],
      },
    ),
    'duties' => terms({
      'duties': [
        for (final one in rowsOf(answers['duties']))
          {'en': _wordsOr(one['en']), 'ar': _wordsOr(one['ar'])},
      ],
      'goals': [
        for (final one in rowsOf(answers['goals']))
          {
            'en': _wordsOr(one['en']),
            'ar': _wordsOr(one['ar']),
            'measure': one['measure'],
            'target': one['measure'] == null ? null : _amount(one['target']),
          },
      ],
    }),
    'skills' => terms({
      'skills': [
        for (final key in picked(answers['skills'])) {'key': key},
      ],
      'permissions': picked(answers['permissions']),
      'sources': picked(answers['sources']),
    }),
    'level' => () {
      final level = answers['level'] as int? ?? 1;

      return terms({
        'level': level,
        'may_begin': level >= beginsFrom ? picked(answers['may_begin']) : const <String>[],
        'limits': {
          'at_once': _whole(answers['at_once']) ?? 1,
          for (final key in _limits) key: answers['more'] == true ? _whole(answers[key]) : null,
        },
        // Below the second level nothing begins by itself, and a schedule would be refused.
        if (level < onAScheduleFrom) ...{
          'schedules': const <Object>[],
          'triggers': const <Object>[],
        },
      });
    }(),
    'costs' => terms({
      if (!office.withoutMoney)
        'budget': {
          for (final key in _amounts) key: answers['pays'] == 'yes' ? _amount(answers[key]) : null,
          'currency': answers['pays'] == 'yes'
              ? _wordsOr(answers['currency'])?.toUpperCase()
              : null,
        },
      'model': {
        'policy': answers['policy'] ?? held['policy'],
        'allowed': picked(answers['allowed']),
      },
    }),
    'rhythm' => terms({
      'schedules': _keyed(rowsOf(answers['schedules'])),
      'triggers': picked(answers['triggers']),
    }),
    'results' => terms({
      'results': [
        for (final one in rowsOf(answers['results']))
          {'kind': one['kind'], 'to': _orAPerson(one['to'])},
      ],
    }),
    'voice' => terms({
      'language': ?answers['language'],
      'tone': ?answers['tone'],
      if (!office.keepsInstructions) 'instructions': _wordsOr(answers['instructions']),
    }),
    'training' => terms({
      'review': {for (final risk in _risks) risk: ?answers[risk]},
      'escalate_to': ?_orAPerson(answers['escalate_to']),
    }),
    _ => (words: null, place: null, terms: null),
  };
}

/// Names for the moments of a schedule that have none, beside those there are.
List<Json> _keyed(List<Json> rows) {
  final taken = {for (final row in rows) ?row['key']};
  String free() {
    var n = 1;
    while (!taken.add('at_$n')) {
      n++;
    }

    return 'at_$n';
  }

  return [
    for (final row in rows)
      {
        'key': row['key'] ?? free(),
        'every': row['every'],
        'at': _wordsOr(row['at']),
        'on': switch (row['every']) {
          'week' => _whole(row['weekday']),
          'month' || 'quarter' => _whole(row['day']),
          _ => null,
        },
        'skill': row['skill'],
      },
  ];
}

/// What a step says, in a few lines, for the list of all steps and for what somebody else saved meanwhile.
List<String> toldIn(BuildContext context, Json step, StepOffice office) {
  final strings = Strings.of(context);
  final (terms, words) = (mapOf(step['terms']), mapOf(step['words']));
  final choices = office.choices;
  String word(String key, [Map<String, Object?>? args]) => studioSay(strings, 'told.$key', args);
  String all(String list) => listed(context, office.named[list]);
  String? one(String list, Object? key, [String what = 'name']) => ownWords(
    strings,
    rowsOf(choices[list]).where((row) => '${row['key']}' == '$key').firstOrNull,
    what,
  );
  String? person(Object? id) =>
      ownWords(strings, office.words.people.where((row) => row['id'] == id).firstOrNull);
  String? whom(String what) => words['${what}_user_id'] != null
      ? person(words['${what}_user_id'])
      : ownWords(
          strings,
          office.words.employees
              .where((row) => row['id'] == words['${what}_deployment_id'])
              .firstOrNull,
        );
  String? says(String label, String? value) =>
      value == null || value.isEmpty ? null : word(label, {'value': isolated(value)});
  String? both(String part) =>
      switch (inLanguage(strings, words['${part}_en'], words['${part}_ar'])) {
        null || '' => null,
        final said => isolated(said),
      };
  final budget = mapOf(terms['budget']);

  return [
    ...switch (step['key']) {
      'who' => [both('name'), both('title'), both('about')],
      'where' => [
        says(
          'department',
          ownWords(
            strings,
            office.words.departments
                .where((row) => row['id'] == words['department_id'])
                .firstOrNull,
          ),
        ),
        says('responsible', person(words['responsible_user_id'])),
        says('reviewer', whom('reviewer')),
        says('manager', whom('manager')),
        says('activities', all('activities')),
        says('brands', all('brands')),
      ],
      'duties' => [
        for (final duty in rowsOf(terms['duties']))
          if (inLanguage(strings, duty['en'], duty['ar']) case final said?) isolated(said),
        for (final goal in rowsOf(terms['goals']))
          says('goal', inLanguage(strings, goal['en'], goal['ar'])),
      ],
      'skills' => [
        all('skills'),
        says('permissions', all('permissions')),
        says('sources', all('sources')),
      ],
      'level' => [
        one('levels', terms['level']),
        one('levels', terms['level'], 'says'),
        says('mayBegin', all('may_begin')),
      ],
      'costs' => [
        for (final span in _amounts)
          if (budget[span] case final Object amount)
            word('budget.$span', {'value': isolated('$amount ${budget['currency']}')}),
        if (_amounts.every((span) => budget[span] == null)) word('budget.none'),
        says('model', one('models', mapOf(terms['model'])['policy'])),
      ],
      'rhythm' => [
        for (final at in rowsOf(office.named['schedules'])) ownWords(strings, at),
        if (listOf(office.named['schedules']).isEmpty) word('noSchedule'),
      ],
      'results' => [for (final row in rowsOf(office.named['results'])) ownWords(strings, row)],
      'voice' => [
        says('language', one('languages', terms['language'])),
        says('tone', one('tones', terms['tone'])),
        if (_wordsOr(terms['instructions']) case final own?) isolated(own),
      ],
      'training' => [
        for (final risk in _risks)
          if (one('reviews', mapOf(terms['review'])[risk]) case final how?)
            word('review', {'what': one('risks', risk) ?? risk, 'how': how}),
        says('escalateTo', one('recipients', terms['escalate_to']) ?? person(terms['escalate_to'])),
      ],
      _ => const <String?>[],
    },
  ].nonNulls.where((line) => line.trim().isNotEmpty).toList();
}
