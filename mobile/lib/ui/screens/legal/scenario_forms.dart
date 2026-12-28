/// What a person writes about a decision: which one it is, what it has to be told, and answers to
/// what the rules ask.
///
/// Only the question is kept, so what goes out from here is somebody's supposition. It is what the
/// web sends (`bodyOf` in `resources/js/lib/legalScenario.js`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/money.dart';
import '../../../data/planning_repository.dart';
import '../../../data/repositories.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'choosing.dart' as choosing show Finder, pickAsk, yesNoAsk;
import 'expansion_words.dart' show wordsOf;
import 'form_asks.dart';
import 'legal_rates.dart' show percentOf;
import 'period_words.dart' show windowText;
import 'scenario_words.dart';
import 'searched_list.dart' show bothOf;

// ─── Which decision ───

/// The kinds of decision that can be tried, and what each is about. It answers with the kind.
class KindSheet extends StatelessWidget {
  const KindSheet(this.kinds, {super.key, required this.seesTheBooks});

  /// `data` of the catalogue.
  final Json kinds;

  /// Whether this reader may see figures worked out from the books, which some of them start from.
  final bool seesTheBooks;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.88),
      child: ListView(
        shrinkWrap: true,
        padding: const EdgeInsets.fromLTRB(12, 0, 12, 20),
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 10),
            child: Text(strings('legal.scenario.form.which'), style: theme.textTheme.titleLarge),
          ),
          for (final (group, members) in kindsByGroup(kinds)) ...[
            Padding(
              padding: const EdgeInsets.fromLTRB(10, 16, 10, 2),
              child: Semantics(
                header: true,
                child: Text(
                  strings('legal.scenario.group.$group'),
                  style: theme.textTheme.titleSmall?.copyWith(
                    color: PremierColors.of(context).muted,
                  ),
                ),
              ),
            ),
            for (final kind in members)
              ListTile(
                contentPadding: const EdgeInsets.symmetric(horizontal: 10, vertical: 2),
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(Corner.inner)),
                enabled: seesTheBooks || !isFromTheBooks(kind),
                title: Text(
                  _called(strings, mapOf(kinds[kind])),
                  style: theme.textTheme.titleMedium,
                ),
                subtitle: ProseText(
                  seesTheBooks || !isFromTheBooks(kind)
                      ? wordsOf(strings, mapOf(kinds[kind]), 'about') ?? ''
                      : strings('legal.scenario.form.needsBooks'),
                  style: theme.textTheme.bodySmall,
                ),
                onTap: () => Navigator.of(context).pop(kind),
              ),
          ],
        ],
      ),
    );
  }
}

String _called(Strings strings, Json row) => inLanguage(strings, row['en'], row['ar']) ?? '';

// ─── What it has to be told ───

typedef ScenarioChoices = ({Json offered, List<Json> companies, List<Json> levers});

/// What there is to choose from for one kind.
Future<ScenarioChoices> scenarioChoices(ApiClient api, String kind) async {
  final ((offered, entities), levers) = await bothOf(
    bothOf(ExpansionRepository(api).choices(), LegalRepository(api).entities()),
    kind == 'sales_growth' ? ScenarioRepository(api).levers() : Future.value(const <Json>[]),
  );

  return (offered: offered, companies: rowsOf(entities['data']), levers: levers);
}

/// A decision of one [kind], put as a question.
///
/// Without a [scenario] a new one is written. One of the reader's own is changed under its own name;
/// under another name, or as a [copy], it is kept beside the first.
FormSheet scenarioSheet(
  Strings strings,
  ApiClient api,
  Json catalogue,
  ScenarioChoices choices, {
  required String kind,
  required String? currency,
  int? company,
  Json? scenario,
  bool copy = false,
}) {
  final question = _Question(strings, api, mapOf(catalogue['meta']), choices, kind);
  final about = mapOf(mapOf(catalogue['data'])[kind]);
  final changed = copy ? null : scenario;

  return FormSheet(
    title: _called(strings, about),
    body: switch (changed) {
      null => wordsOf(strings, about, 'about'),
      final before => strings(
        mapOf(before['adoption'])['state'] == 'not_asked'
            ? 'legal.scenario.form.changeNote'
            : 'legal.scenario.form.changeAsked',
      ),
    },
    action: strings(changed == null ? 'legal.scenario.form.save' : 'legal.scenario.form.again'),
    head: [
      if (kind == 'relocation' && choices.companies.length < 2)
        NoteBox(tone: Urgency.warning, lines: [strings('legal.scenario.form.twoCompanies')]),
    ],
    held: {
      ...question.begun(currency, company),
      if (scenario != null) ...question.held(scenario, currency),
      if (copy) ...{
        'opens': 'me',
        if (scenario?['is_mine'] == true)
          'name': strings('legal.scenario.form.copyOf', {'name': scenario?['name']}),
      },
    },
    asks: question.asks,
    wrong: question.wrong,
    send: (answers) => ScenarioRepository(api).save({
      ...question.body(answers, scenario),
      'is_new': changed == null || '${answers['name']}'.trim() != changed['name'],
    }),
  );
}

const _ranges = [
  'last_month',
  'last_quarter',
  'year_to_date',
  'last_year',
  'last_365_days',
  'custom',
];

/// The shapes that are an amount of money, or hold one.
const _amounts = {'decimal', 'amounts_by_jurisdiction', 'bands'};

/// The shapes that are typed as a figure, and sent as one.
const _figures = {'decimal', 'integer', 'percent', 'rate'};

/// Questions whose codes are those of another: a legal form is one today and another tomorrow.
const _codesOf = {'from_form': 'entity_form', 'to_form': 'entity_form'};

/// The one of them that is no company on file.
const _noneOfThem = 'none';

typedef _Shape = (String shape, bool required);

/// What one kind of decision has to be told, as the server lists it.
class _Question {
  _Question(this.strings, this.api, this.meta, this.choices, this.kind);

  final Strings strings;
  final ApiClient api;

  /// `meta` of the catalogue: which inputs a kind takes, and the words for each.
  final Json meta;
  final ScenarioChoices choices;
  final String kind;

  late final Map<String, _Shape> _asked = _shapes(mapOf(meta['fields'])[kind]);
  late final Map<String, _Shape> _common = _shapes(meta['common_fields']);

  static Map<String, _Shape> _shapes(Object? listed) => {
    for (final MapEntry(key: name, value: shape) in mapOf(listed).entries)
      if (shape case [final String of, final bool required]) name: (of, required),
  };

  bool _asksFor(Set<String> shapes) => _asked.values.any((one) => shapes.contains(one.$1));

  /// What is asked of each destination. One line of the form asks for all of it, whichever input of
  /// the question keeps it.
  late final List<String> _ofEachPlace = [
    for (final MapEntry(key: name, value: (of, _)) in _asked.entries)
      if (of == 'amounts_by_jurisdiction') name,
  ];

  bool get _namesDestinations => _ofEachPlace.isNotEmpty;

  late final List<Choice> _places = placesOffered(strings, choices.offered);
  late final List<Choice> _countries = countriesOffered(strings, choices.offered);
  late final List<Choice> _companies = [
    for (final one in choices.companies)
      ('${one['id']}', isolated(legalEntityName(strings, one)), null),
  ];
  late final List<Choice> _levers = [
    for (final one in choices.levers)
      if (one['modelled'] == true) ('${one['lever']}', _called(strings, one), null),
  ];

  static Choice _of(List<Choice> among, Object? value) =>
      among.where((one) => one.$1 == '$value').firstOrNull ?? ('$value', '$value', null);

  // ── The questions ──

  List<FormAsk> asks(Json answers) => [
    FormAsk.words('name', strings('legal.scenario.form.name'), required: true),
    if (kind == 'sales_growth') _changes(),
    // Before the codes, which are those of the places chosen.
    if (!_namesDestinations && kind != 'relocation')
      pickAsk(
        'jurisdiction_ids',
        strings('legal.scenario.where'),
        _places,
        hint: strings('legal.scenario.form.whereHint'),
        required: true,
      ),
    for (final MapEntry(key: name, value: shape) in _asked.entries)
      if ((name != 'currency' || _asksFor(_amounts)) && !_ofEachPlace.skip(1).contains(name))
        _ask(name, shape, answers),
    if (kind != 'relocation')
      FormAsk.choice('legal_entity_id', strings('legal.scenario.form.company'), [
        (
          _noneOfThem,
          strings(kind == 'sales_growth' ? 'legal.scenario.inView' : 'legal.expansion.notFormed'),
          null,
        ),
        ..._companies,
      ], required: true),
    if (isFromTheBooks(kind)) ...[
      FormAsk.choice(
        'range',
        strings('legal.scenario.form.range'),
        worded(_ranges, (range) => strings('range.$range')),
        hint: strings('legal.scenario.form.rangeHint'),
        required: true,
      ),
      if (answers['range'] == 'custom') ...[
        FormAsk.day('start', strings('legal.scenario.form.start'), required: true),
        FormAsk.day('end', strings('legal.scenario.form.end'), required: true),
      ],
    ],
    FormAsk.day(
      'as_of',
      strings('legal.scenario.rulesOn'),
      hint: strings('legal.scenario.form.rulesOnHint'),
      required: true,
    ),
    for (final MapEntry(key: name, value: shape) in _common.entries) _ask(name, shape, answers),
    FormAsk.choice(
      'opens',
      strings('legal.scenario.form.opens'),
      [
        ('me', strings('legal.scenario.form.openTo.me'), null),
        ('colleagues', strings('legal.scenario.form.openTo.colleagues'), null),
      ],
      hint: strings('legal.scenario.form.opensHint'),
      required: true,
    ),
    FormAsk.words('description', strings('legal.scenario.form.note'), lines: 3),
  ];

  FormAsk _ask(String name, _Shape shape, Json answers) {
    final (of, required) = shape;
    final said = mapOf(mapOf(meta['field_labels'])[name]);
    final label = _called(strings, said);
    final hint = inLanguage(strings, said['help'], said['help_ar']);

    return switch (of) {
      'code' => choosing.pickAsk(
        name,
        label,
        search: _listedOrTyped(strings, () => _codes(name, answers)),
        hint: hint,
        required: required,
      ),
      'codes' => pickAsk(
        name,
        label,
        const [],
        ask: () => _codes(name, answers),
        other: orWritten(strings),
        hint: hint,
        required: required,
      ),
      'country' => choosing.pickAsk(
        name,
        label,
        choices: _countries,
        hint: hint,
        required: required,
      ),
      'boolean' => choosing.yesNoAsk(strings, name, label, hint: hint, required: required),
      'date' => FormAsk.day(name, label, hint: hint, required: required),
      'currency' => FormAsk.choice(
        name,
        label,
        currenciesOffered(choices.offered),
        hint: hint,
        required: required,
      ),
      'product_kind' => FormAsk.choice(
        name,
        label,
        [
          ('goods', strings('legal.scenario.form.sells.goods'), null),
          ('service', strings('legal.scenario.form.sells.service'), null),
        ],
        hint: hint,
        required: required,
      ),
      'entity' => FormAsk.choice(name, label, _companies, hint: hint, required: required),
      'amounts_by_jurisdiction' => _destinations(answers),
      'bands' => _bands(name, label, hint, required, answers),
      _ => FormAsk.words(
        name,
        of == 'percent' ? '$label (%)' : label,
        number: true,
        hint: hint,
        required: required,
      ),
    };
  }

  FormAsk _changes() => rowsAsk(
    'changes',
    strings('legal.scenario.form.changes'),
    hint: strings('legal.scenario.form.changesHint'),
    add: strings('legal.scenario.form.addChange'),
    start: const {'way': 'up'},
    required: true,
    of: (_) => [
      FormAsk.choice('lever', strings('legal.scenario.form.lever'), _levers, required: true),
      FormAsk.choice('way', strings('legal.scenario.form.way'), [
        ('up', strings('legal.scenario.form.up'), null),
        ('down', strings('legal.scenario.form.down'), null),
      ], required: true),
      FormAsk.words('by', '${strings('legal.scenario.form.by')} (%)', number: true, required: true),
    ],
    said: (row) => strings(
      row['way'] == 'down' ? 'legal.scenario.lower' : 'legal.scenario.higher',
      {'what': _of(_levers, row['lever']).$2, 'by': percentOf(figureTyped(row['by']))},
    ),
  );

  /// What one amount of a destination is called, and what it is for.
  (String, String?) _ofPlace(String name) {
    final said = mapOf(mapOf(meta['field_labels'])[name]);

    return (
      name == 'sales_by_jurisdiction'
          ? strings('legal.scenario.form.salesThere')
          : _called(strings, said),
      inLanguage(strings, said['help'], said['help_ar']),
    );
  }

  FormAsk _destinations(Json answers) => rowsAsk(
    'destinations',
    strings('legal.scenario.table.destinations'),
    add: strings('legal.scenario.form.addDestination'),
    required: true,
    of: (_) => [
      choosing.pickAsk(
        'place',
        strings('legal.scenario.form.destination'),
        choices: _places,
        required: true,
      ),
      for (final name in _ofEachPlace)
        if (_ofPlace(name) case (final label, final hint))
          FormAsk.words(name, label, number: true, hint: hint, required: _asked[name]!.$2),
    ],
    said: (row) => (row['place'] as Choice).$2,
    detail: (row) => switch ([
      for (final name in _ofEachPlace)
        if (_amount(row[name], answers) case final amount?)
          _ofEachPlace.length > 1 ? '${_ofPlace(name).$1}: $amount' : amount,
    ]) {
      [] => null,
      final amounts => together(strings, amounts),
    },
  );

  FormAsk _bands(String name, String label, String? hint, bool required, Json answers) => rowsAsk(
    name,
    label,
    hint: hint,
    add: strings('legal.scenario.form.addBand'),
    required: required,
    of: (_) => [
      FormAsk.words(
        'headcount',
        strings('legal.scenario.form.people'),
        number: true,
        required: true,
      ),
      FormAsk.words(
        'annual_salary',
        strings('legal.scenario.form.salary'),
        number: true,
        required: true,
      ),
    ],
    said: (row) => switch (int.tryParse(figureTyped(row['headcount']))) {
      final people? => strings.plural('legal.scenario.band', people, {
        'amount': _amount(row['annual_salary'], answers) ?? '',
      }),
      null => '${row['headcount']}',
    },
  );

  /// An amount as it will be read, or as it was typed where it is no figure.
  String? _amount(Object? typed, Json answers) => switch (figureTyped(typed)) {
    '' => null,
    final figure when Decimal.tryParse(figure) == null => figure,
    final figure => supposedAmountIn(strings, figure, answers['currency']),
  };

  final _vocabulary = <String, Json>{};

  /// The codes the rules use in the places and on the day chosen so far.
  Future<List<Choice>> _codes(String name, Json answers) async {
    final places = _where(answers).take(10).toList();
    final day = answers['as_of'] as String?;
    if (day == null || places.isEmpty) return const [];

    final known = _vocabulary['$day $places'] ??= await ScenarioRepository(api).codes(day, places);

    return [
      for (final one in rowsOf(known[_codesOf[name] ?? name]))
        ('${one['code']}', wordsOf(strings, one, 'label') ?? '${one['code']}', null),
    ];
  }

  // ── What it opens with ──

  Json begun(String? currency, int? company) => {
    'currency': currency,
    'legal_entity_id': kind == 'sales_growth' ? company ?? _noneOfThem : _noneOfThem,
    'range': 'last_quarter',
    'as_of': today(),
    'opens': 'me',
  };

  Json held(Json scenario, String? currency) {
    final stored = _storedIn(scenario);
    final figures = mapOf(scenario['financial_definition']);
    final range = mapOf(figures['range']);

    return {
      for (final MapEntry(key: name, value: (of, _)) in {..._asked, ..._common}.entries)
        if (stored[name] case final value?)
          name: switch (of) {
            'code' => ('$value', '$value', null),
            'country' => _of(_countries, value),
            _ => value,
          },
      'name': scenario['name'],
      'description': scenario['description'],
      'legal_entity_id': scenario['legal_entity_id'] ?? _noneOfThem,
      'opens': scenario['shared'] == true ? 'colleagues' : 'me',
      'as_of': stored['as_of'],
      'jurisdiction_ids': picked(stored['jurisdiction_ids']),
      'destinations': [
        for (final place in listOf(stored['jurisdiction_ids']))
          {
            'place': _of(_places, place),
            for (final name in _ofEachPlace) name: mapOf(stored[name])['$place'],
          },
      ],
      if (range['start'] != null) ...{
        'range': 'custom',
        'start': range['start'],
        'end': range['end'],
      } else
        'range': ?range['preset'],
      'changes': [
        for (final one in rowsOf(figures['assumptions']))
          {
            'lever': one['lever'],
            'way': '${one['change_percent']}'.startsWith('-') ? 'down' : 'up',
            'by': '${one['change_percent']}'.replaceFirst('-', ''),
          },
      ],
    };
  }

  // ── What is sent ──

  String? wrong(String name, Json answers) {
    final where = _where(answers);

    return switch (name) {
      'destinations' when where.toSet().length < where.length => strings(
        'legal.scenario.form.twice',
      ),
      'to_legal_entity_id' when where.isEmpty => strings('legal.scenario.form.nowhere'),
      _ => null,
    };
  }

  /// The places a question is put to the rules of: those it names, or those of its two companies.
  List<int> _where(Json answers) {
    if (_namesDestinations) {
      return [
        for (final row in rowsOf(answers['destinations'])) int.parse((row['place'] as Choice).$1),
      ];
    }
    if (kind != 'relocation') {
      return [for (final id in picked(answers['jurisdiction_ids'])) int.parse(id)];
    }

    return {
      for (final end in ['from_legal_entity_id', 'to_legal_entity_id'])
        for (final company in choices.companies)
          if ('${company['id']}' == '${answers[end]}')
            ?mapOf(company['jurisdiction'])['id'] as int?,
    }.toList();
  }

  Json body(Json answers, Json? scenario) {
    final inputs = <String, Object?>{
      for (final MapEntry(key: name, value: (of, _)) in {..._asked, ..._common}.entries)
        name: ?_given(name, of, answers),
    };
    // A currency beside no amount says nothing.
    if (!inputs.keys.any((name) => _amounts.contains(_asked[name]?.$1))) inputs.remove('currency');

    return {
      'name': '${answers['name']}'.trim(),
      'description': _sent(answers['description']),
      'shared': answers['opens'] == 'colleagues',
      'scenario_type': kind,
      'legal_entity_id': int.tryParse('${answers['legal_entity_id']}'),
      'legal_definition': {
        'as_of': answers['as_of'],
        'jurisdiction_ids': _where(answers),
        ...inputs,
        'answers': mapOf(_storedIn(scenario ?? const {})['answers']),
      },
      if (isFromTheBooks(kind)) ...{
        'range': answers['range'],
        if (answers['range'] == 'custom') ...{'start': answers['start'], 'end': answers['end']},
      },
      if (kind == 'sales_growth')
        'assumptions': [
          for (final row in rowsOf(answers['changes']))
            {
              'lever': row['lever'],
              'change_percent': '${row['way'] == 'down' ? '-' : ''}${figureTyped(row['by'])}',
            },
        ],
    };
  }

  Object? _given(String name, String of, Json answers) => switch (of) {
    'amounts_by_jurisdiction' => _unlessEmpty({
      for (final row in rowsOf(answers['destinations']))
        (row['place'] as Choice).$1: ?_sent(row[name], figure: true),
    }),
    'bands' => _unlessEmpty({
      for (final (at, row) in rowsOf(answers[name]).indexed)
        at: {
          'headcount': int.tryParse(figureTyped(row['headcount'])) ?? figureTyped(row['headcount']),
          'annual_salary': figureTyped(row['annual_salary']),
        },
    })?.values.toList(),
    'entity' => int.tryParse('${answers[name]}'),
    _ => _sent(answers[name], figure: _figures.contains(of)),
  };
}

Map<K, V>? _unlessEmpty<K, V>(Map<K, V> rows) => rows.isEmpty ? null : rows;

Json _storedIn(Json scenario) => mapOf(mapOf(scenario['definition'])['stored_definition']);

/// One answer as the server reads it, and nothing for what was left blank.
Object? _sent(Object? value, {bool figure = false}) => switch (value) {
  (final String code, final String _, final String? _) => code,
  final bool said => said,
  final List<Object?> several => several.isEmpty ? null : picked(several),
  _ => switch (figure ? figureTyped(value) : '${value ?? ''}'.trim()) {
    '' => null,
    final words => words,
  },
};

/// What a list holds of what was typed, and what was typed where it does not hold that.
choosing.Finder _listedOrTyped(Strings strings, Future<List<Choice>> Function() list) =>
    (typed) async {
      final listed = await list();
      final written = typed.trim();
      final wanted = written.toLowerCase();

      return [
        for (final one in listed)
          if (one.$1.toLowerCase().contains(wanted)) one,
        if (wanted.isNotEmpty && !listed.any((one) => one.$1.toLowerCase() == wanted))
          (written, written, strings('legal.scenario.form.notListed')),
      ];
    };

// ─── What the rules ask ───

/// What can be answered of it: what was said already, what was taken for an answer, and what nothing
/// supposed answers.
List<Json> answerable(Json answer) => [
  for (final one in questionsAsked([
    for (final part in const ['answered', 'assumed_answers', 'open_questions'])
      ...rowsOf(answer[part]),
  ]))
    if (one['answerable'] != false) one,
];

/// What there is to choose from where one of [questions] asks for a country.
Future<Json> answerChoices(ApiClient api, List<Json> questions) =>
    questions.any((one) => one['type'] == 'country_code')
    ? ExpansionRepository(api).choices()
    : Future.value(const {});

/// One thing a rule asks that no record answers, as a field of a form. [hint] takes the place of
/// what the field says about itself.
FormAsk ruleAsk(Strings strings, List<Choice> countries, Json one, {String? hint}) {
  final name = '${one['input']}';
  final label = questionInWords(strings, one);
  final said =
      hint ??
      [
        if (one['period'] != null)
          strings('legal.scenario.askedOver', {'window': windowText(strings, one['period'])}),
        // Nothing says who asks where one rule is being looked at and its name is already there.
        if (rowsOf(one['asked_by']).isNotEmpty) askedBy(strings, one),
      ].join(' ');
  final about = said.isEmpty ? null : said;
  final suggested = [
    for (final value in listOf(one['suggested'])) ('$value', '$value', null as String?),
  ];
  final listed = one['type'] == 'country_code' ? countries : _valuesOf(strings, one);

  if (one['reads'] != 'one') {
    return pickAsk(
      name,
      label,
      listed.isEmpty ? suggested : listed,
      other: listed.isEmpty ? orWritten(strings) : null,
      hint: about,
    );
  }

  return switch (one['type']) {
    _ when listed.isNotEmpty => choosing.pickAsk(name, label, choices: listed, hint: about),
    'boolean' => choosing.yesNoAsk(strings, name, label, hint: about),
    'decimal' || 'integer' => FormAsk.words(name, label, number: true, hint: about),
    'date' => FormAsk.day(name, label, hint: about),
    _ when suggested.isNotEmpty => choosing.pickAsk(
      name,
      label,
      search: _listedOrTyped(strings, () async => suggested),
      hint: about,
    ),
    _ => FormAsk.words(name, label, hint: about),
  };
}

List<Choice> _valuesOf(Strings strings, Json one) => [
  for (final value in rowsOf(one['values'])) ('${value['value']}', _called(strings, value), null),
];

/// What [one] was answered with, as its field holds it.
Object? answerHeld(Strings strings, List<Choice> countries, Json one) => switch (one['value']) {
  null => null,
  // Chosen from a list, so it is shown by its name there.
  final String value when one['reads'] == 'one' && one['type'] != 'date' => switch (one['type']) {
    'decimal' || 'integer' => value,
    'country_code' => _Question._of(countries, value),
    _ when rowsOf(one['values']).isNotEmpty || listOf(one['suggested']).isNotEmpty =>
      _valuesOf(strings, one).where((listed) => listed.$1 == value).firstOrNull ??
          (value, wordsOf(strings, one, 'says') ?? value, null),
    _ => value,
  },
  final value => value,
};

/// The answer to [one] as the server reads it, and nothing for what was left blank.
Object? answerSent(Json one, Object? value) =>
    _sent(value, figure: one['type'] == 'decimal' || one['type'] == 'integer');

/// The questions the rules ask, one field each. What is said here is kept with the scenario, as
/// something its author supposed.
FormSheet answerSheet(
  Strings strings,
  ApiClient api,
  Json offered, {
  required Json scenario,
  required List<Json> questions,
}) {
  final countries = countriesOffered(strings, offered);

  return FormSheet(
    title: strings('legal.scenario.answer.form'),
    body: strings(
      mapOf(scenario['adoption'])['state'] == 'not_asked'
          ? 'legal.scenario.answer.intro'
          : 'legal.scenario.answer.introAsked',
    ),
    action: strings('legal.scenario.form.again'),
    held: {for (final one in questions) '${one['input']}': answerHeld(strings, countries, one)},
    asks: (_) => [for (final one in questions) ruleAsk(strings, countries, one)],
    send: (answers) async {
      await ScenarioRepository(api).save(
        restated(
          scenario,
          answers: {
            for (final one in questions)
              '${one['input']}': answerSent(one, answers['${one['input']}']),
          },
        ),
      );

      return true;
    },
  );
}
