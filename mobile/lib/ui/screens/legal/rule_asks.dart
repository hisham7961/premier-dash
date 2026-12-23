/// The questions of a rule's form, each part of it on its own: what it gives, what it looks at, one
/// condition, one case. Every choice in them is the server's grammar and nothing is listed here.
library;

import '../../../l10n/country_names.dart';
import '../../../l10n/strings.dart';
import '../../../core/formats.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/papers.dart';
import '../../../models/rule_writing.dart';
import '../../widgets/primitives.dart' show isolated;
import 'act_sheet.dart';
import 'choosing.dart' show inBoth, sendable, yesNoAsk;
import 'company_words.dart' show countryIn;
import 'form_asks.dart' show Choice, orWritten, pickAsk, rowsAsk;
import 'source_pieces.dart' show choicesOf;

/// Every country, by its name in the reader's language.
List<Choice> everyCountry(Strings strings) =>
    [for (final code in countryNames.keys) (code, countryIn(strings, code), null as String?)]
      ..sort((a, b) => a.$2.compareTo(b.$2));

typedef Asks = List<FormAsk> Function(Json answers);

/// Takes back the answers that are no longer among what is offered: one question can depend on
/// another, and what was chosen for the earlier answer would otherwise be sent with the new one.
void keepOffered(Asks asks, Json answers) {
  for (var again = true; again;) {
    again = false;
    for (final ask in asks(answers)) {
      final held = answers[ask.name];
      if (!ask.isChoice || held == null) continue;
      if (ask.choices.any((one) => one.$1 == '$held')) continue;
      answers.remove(ask.name);
      again = true;
    }
  }
}

/// What the form says: the answers to what it asks as they stand now, and to nothing else.
Json saidBy(Asks asks, Json answers, {Json held = const {}}) {
  final kept = {...answers};
  keepOffered(asks, kept);

  return sendable(asks(kept), kept, held: held);
}

/// The questions that need an answer and have none.
List<String> unanswered(Asks asks, Json answers) {
  final said = saidBy(asks, answers);

  return [
    for (final ask in asks({...answers}))
      if (ask.required && said[ask.name] == null) ask.label,
  ];
}

class RuleAsks {
  RuleAsks(this.strings, this.formats, this.offers);

  final Strings strings;
  final Formats formats;
  final Json offers;

  String _w(String key) => strings('legal.law.$key');
  List<Choice> _of(Object? rows) => choicesOf(strings, rows);

  /// A name that is needed in English and is asked for in Arabic beside it.
  List<FormAsk> _englishAtLeast(String name, String label, {String? hint}) => [
    FormAsk.words(
      name,
      strings('legal.frame.fieldInEnglish', {'field': label}),
      hint: hint,
      required: true,
    ),
    FormAsk.words('${name}_ar', strings('legal.frame.fieldInArabic', {'field': label})),
  ];

  /// A unit, and the currency it is in where it is money.
  List<FormAsk> _unit(String key, String label, Json answers, {bool required = false}) => [
    FormAsk.choice(key, label, [
      ('currency', _w('money'), null),
      ..._of(offers['units']),
    ], required: required),
    if (answers[key] == 'currency')
      FormAsk.words(
        '${key}_currency',
        strings('legal.place.currency'),
        hint: strings('legal.place.currencyHint'),
        required: true,
      ),
  ];

  // ─── What it decides, and when ───

  /// [known] is a rule already on record: it keeps what it decides and the name others call it by.
  List<FormAsk> about({required bool known}) => [
    for (final name in ['title', 'title_ar'])
      FormAsk.words(
        name,
        strings(name == 'title' ? 'legal.frame.fieldInEnglish' : 'legal.frame.fieldInArabic', {
          'field': _w('ruleName'),
        }),
        hint: name == 'title' ? _w('ruleNameHint') : null,
        required: true,
      ),
    if (!known) ...[
      FormAsk.choice('kind', _w('decides'), _of(offers['kinds']), required: true),
      FormAsk.words('key', _w('shortName'), hint: _w('shortNameHint'), required: true),
    ],
    FormAsk.words('notes', strings('legal.place.notes'), lines: 3),
  ];

  List<FormAsk> days() => [
    FormAsk.words('version_label', _w('versionName'), hint: _w('versionNameHint'), required: true),
    FormAsk.day('effective_from', strings('legal.source.from')),
    FormAsk.day('effective_to', strings('legal.source.until'), hint: _w('untilHint')),
    FormAsk.words('review_note', _w('noteForReader'), hint: _w('noteForReaderHint'), lines: 3),
  ];

  // ─── What it gives ───

  /// What one [kind] of rule states where it applies. [siblings] are the rules it can refer to.
  List<FormAsk> gives(Json kind, List<Json> siblings, Json answers) => [
    for (final field in rowsOf(kind['fields']))
      if (_isAsked(field, answers)) ..._given(field, siblings, answers),
  ];

  /// Some are asked only beside certain answers to another question.
  static bool _isAsked(Json field, Json answers) => switch (mapOrNull(field['beside'])) {
    null => true,
    final beside => listOf(beside['is']).contains(answers[beside['field']]),
  };

  List<FormAsk> _given(Json field, List<Json> siblings, Json answers) {
    final name = '${field['field']}';
    final label = saidOf(strings, field['label']) ?? name;
    final hint = saidOf(strings, field['hint']);
    final needed = field['required'] == true || mapOf(field['beside'])['needed'] == true;
    final list = field['list'];
    FormAsk oneOf(List<Choice> choices) =>
        FormAsk.choice(name, label, choices, hint: hint, required: needed);

    return switch ((field['type'], list)) {
      ('unit', _) => _unit(name, label, answers, required: needed),
      ('share_of', _) => _share(oneOf, mapOf(offers['lists'])[list], answers),
      ('boolean', _) => [yesNoAsk(strings, name, label, hint: hint, required: needed)],
      ('month', _) => [
        oneOf([
          for (var month = 1; month <= 12; month++) ('$month', formats.monthName(month), null),
        ]),
      ],
      ('rule_key', _) => [
        oneOf([
          for (final rule in siblings)
            if (mapOf(rule['kind'])['code'] == 'due_date')
              (
                '${rule['key']}',
                inLanguage(strings, rule['title'], rule['title_ar']) ?? '${rule['key']}',
                null,
              ),
        ]),
      ],
      (_, 'answers') => [oneOf(_of(mapOf(offers['answers'])[answers['question']]))],
      (_, 'demands') => [oneOf(_of(mapOf(offers['demands'])[answers['subject']]))],
      (_, final String named) => [oneOf(_of(mapOf(offers['lists'])[named]))],
      ('decimal' || 'integer' || 'years' || 'period_days' || 'day', _) => [
        FormAsk.words(name, label, hint: hint, required: needed, number: true),
      ],
      // A day is asked for beside an exchange rate that is of one day, and beside no other.
      ('date', _) => [
        if (coded(mapOf(offers['lists'])['limit_conversion'], answers['conversion_basis'])
            case final at? when at['names_a_day'] == true)
          FormAsk.day(name, label, hint: hint, required: true),
      ],
      _ when field['in_both_languages'] == true =>
        needed
            ? [
                for (final (key, words) in [
                  (name, 'legal.frame.fieldInEnglish'),
                  ('${name}_ar', 'legal.frame.fieldInArabic'),
                ])
                  FormAsk.words(key, strings(words, {'field': label}), hint: hint, required: true),
              ]
            : inBoth(strings, name, label, hint: hint),
      _ => [FormAsk.words(name, label, hint: hint, required: needed)],
    };
  }

  List<FormAsk> _share(FormAsk Function(List<Choice> choices) oneOf, Object? shares, Json answers) {
    final offered = sharesFor(shares, answers);
    final chosen = coded(offered, answers['share_of']);

    return [
      oneOf(_of(offered)),
      if (shareAsksFor(chosen, 'from'))
        FormAsk.words('share_from', _w('shareFrom'), number: true, required: true),
      if (shareAsksFor(chosen, 'to'))
        FormAsk.words('share_to', _w('shareTo'), hint: _w('shareToHint'), number: true),
      if (shareAsksFor(chosen, 'currency'))
        FormAsk.words(
          'share_currency',
          strings('legal.place.currency'),
          hint: strings('legal.place.currencyHint'),
          required: true,
        ),
      if (shareAsksFor(chosen, 'words'))
        FormAsk.words('share_words', _w('shareWords'), required: true),
    ];
  }

  // ─── What it looks at ───

  static const _things = {'fact', 'derived', 'sale', 'record', 'entity'};

  List<FormAsk> looksAt(Json answers) {
    final source = answers['source'];
    final parts = partsOf(offers, answers);
    final many = mayBeMany(offers, answers);

    return [
      FormAsk.choice('source', _w('takenFrom'), _of(offers['sources']), required: true),
      if (_things.contains(source))
        FormAsk.choice(
          inputKeys[source]!,
          _w('what'),
          _of(mapOf(offers['records'])[source]),
          required: true,
        ),
      if (source == 'supplied')
        ..._englishAtLeast('label', _w('question'), hint: _w('questionHint')),
      if (source == 'fact' || source == 'supplied')
        FormAsk.choice('type', _w('kindOfAnswer'), _of(typesOf(offers, answers)), required: true),
      if (ofTheCompany('registration', offers, answers))
        FormAsk.choice(
          'registration',
          _w('whichRegistration'),
          _of(offers['registrations']),
          required: true,
        ),
      if (ofTheCompany('somewhere', offers, answers))
        FormAsk.choice('where', _w('where'), _of(offers['wheres']), required: true),
      if (namesOne('country', offers, answers))
        FormAsk.choice('country', _w('whichCountry'), everyCountry(strings), required: true),
      if (namesOne('state', offers, answers))
        FormAsk.choice(
          'state',
          _w('whichState'),
          [
            for (final state in rowsOf(offers['states']))
              (
                '${state['code']}',
                saidOf(strings, state) ?? '${state['code']}',
                countryIn(strings, state['country']),
              ),
          ],
          hint: _w('whichStateHint'),
          required: true,
        ),
      if (parts.isNotEmpty)
        FormAsk.choice('of', _w('whichPart'), [
          (allOfIt, _w('allOfIt'), null),
          ..._of(parts),
        ], required: true),
      if (isOfACategory(offers, answers))
        FormAsk.words(
          'category',
          _w('whichCategory'),
          hint: _w('whichCategoryHint'),
          required: true,
        ),
      if (isOverAWindow(offers, answers))
        FormAsk.choice('period', _w('over'), _of(offers['windows']), required: true),
      if (needsUnit(offers, answers)) ..._unit('unit', _w('countedIn'), answers, required: true),
      if (many) FormAsk.choice('reads', _w('howMany'), _of(offers['readings'])),
      if (many && answers['reads'] == 'ordered_set')
        ..._unit('order_unit', _w('orderIn'), answers, required: true),
      if (source == 'supplied' && answers['type'] == 'string')
        pickAsk(
          'values',
          _w('closedList'),
          const [],
          hint: _w('closedListHint'),
          other: orWritten(strings),
        ),
    ];
  }

  /// What is usually meant is chosen already: the whole of it, and one value.
  void settleLook(Json answers) {
    keepOffered(looksAt, answers);
    if (partsOf(offers, answers).isNotEmpty) answers['of'] ??= allOfIt;
    if (mayBeMany(offers, answers)) answers['reads'] ??= 'one';
  }

  // ─── Whom it reaches ───

  static const _onOne = ['compare', 'in', 'known'];
  static const _onSeveral = {
    'set': ['any_in', 'all_in', 'known'],
    'ordered_set': ['any_ranked_in', 'all_ranked_in', 'any_in', 'all_in', 'known'],
  };
  static const _inOrder = {'decimal', 'integer', 'date'};
  static const _inWords = {'string', 'country_code'};

  List<Json> _operators(Json read) => [
    for (final one in rowsOf(offers['operators']))
      if ((_onSeveral[howManyRead(read)] ?? _onOne).contains(one['code']) &&
          // A figure or a day is compared, and a list of them asks for nothing a comparison does not.
          (one['code'] != 'in' || _inWords.contains(typeRead(read))))
        one,
  ];

  List<Json> _comparisons(Json read) => [
    for (final one in rowsOf(
      offers[typeRead(read) == 'date' ? 'comparisons_of_days' : 'comparisons'],
    ))
      if (_inOrder.contains(typeRead(read)) || const {'=', '!='}.contains(one['code'])) one,
  ];

  /// What a value of it can be, or nothing where any words will do.
  List<Choice> _values(Json read) =>
      typeRead(read) == 'country_code' ? everyCountry(strings) : _of(read['values']);

  static Json? _readIn(List<Json> reads, Json answers) =>
      reads.where((one) => one['name'] == answers['input']).firstOrNull;

  /// One condition: what it looks at, how that is compared and with what.
  List<FormAsk> condition(List<Json> reads, Json answers) {
    final read = _readIn(reads, answers);
    final op = answers['op'];
    final value = _w('value');

    return [
      FormAsk.choice('input', _w('what'), [
        for (final one in reads)
          ('${one['name']}', saidOf(strings, one['label']) ?? '${one['name']}', null),
      ], required: true),
      if (read != null) ...[
        FormAsk.choice('op', _w('how'), _of(_operators(read)), required: true),
        if (op == 'compare') ...[
          FormAsk.choice('comparison', _w('comparison'), _of(_comparisons(read)), required: true),
          switch (typeRead(read)) {
            'decimal' || 'integer' => FormAsk.words(
              'value_number',
              value,
              hint: saidOf(strings, read['unit_name']),
              number: true,
              required: true,
            ),
            'date' => FormAsk.day('value_date', value, required: true),
            'boolean' => yesNoAsk(strings, 'value_yes', value, required: true),
            _ when _values(read).isNotEmpty => FormAsk.choice(
              'value_choice',
              value,
              _values(read),
              required: true,
            ),
            _ => FormAsk.words('value_text', value, required: true),
          },
        ],
        if (rankedOperators.contains(op)) ...[
          FormAsk.choice('from', _w('whichEnd'), _of(offers['order_ends']), required: true),
          FormAsk.words('take', _w('howManyOfThem'), number: true, required: true),
        ],
        if (listOperators.contains(op))
          pickAsk(
            typeRead(read) == 'country_code' ? 'values' : 'words',
            _w('list'),
            _values(read),
            required: true,
            other: _values(read).isEmpty ? orWritten(strings) : null,
          ),
      ],
    ];
  }

  void settleCondition(List<Json> reads, Json answers) {
    keepOffered((answers) => condition(reads, answers), answers);
    final read = _readIn(reads, answers);
    if (read == null) return;

    answers['op'] ??= _operators(read).firstOrNull?['code'];
    if (answers['op'] == 'compare') {
      answers['comparison'] ??= _comparisons(read).firstOrNull?['code'];
    }
  }

  /// A condition as one line: what it looks at, how it is compared and with what.
  String inWords(Json said, List<Json> reads) {
    final read = _readIn(reads, said);
    final op = said['op'];
    final values = read == null ? const <Choice>[] : _values(read);
    String called(Object? value) => switch (value) {
      true => strings('app.yes'),
      false => strings('app.no'),
      _ => isolated(values.where((one) => one.$1 == '$value').firstOrNull?.$2 ?? '${value ?? ''}'),
    };
    String word(Object? rows, Object? code) =>
        saidOf(strings, coded(rows, code)) ?? '${code ?? ''}';

    final how = switch (op) {
      'compare' => [
        word(
          offers[read != null && typeRead(read) == 'date' ? 'comparisons_of_days' : 'comparisons'],
          said['comparison'],
        ),
        called(
          said['value_number'] ??
              said['value_date'] ??
              said['value_yes'] ??
              said['value_choice'] ??
              said['value_text'],
        ),
        ?saidOf(strings, read?['unit_name']),
      ].join(' '),
      _ => [
        word(offers['operators'], op),
        if (rankedOperators.contains(op))
          isolated('${said['take'] ?? ''} ${word(offers['order_ends'], said['from'])}'),
        if (said['values'] ?? said['words'] case final List<Object?> list)
          formats.list([for (final one in list) called(one)]),
      ].join(strings.isArabic ? '، ' : ', '),
    };

    return strings('legal.law.pair', {
      'label': read == null ? '${said['input'] ?? ''}' : saidOf(strings, read['label']),
      'value': how,
    });
  }

  // ─── The cases ───

  /// One case: facts somebody made up, and the answer the text gives for them. [reads] is what the
  /// rule reads and [given] what it gives as its boxes stand now.
  List<FormAsk> oneCase(Json kind, Json given, List<Json> reads, Json answers) => [
    ..._englishAtLeast('case__name', _w('caseName'), hint: _w('caseNameHint')),
    ...evidenceAsks(strings, reads),
    FormAsk.choice('case__expects', _w('shouldSay'), [
      for (final answer in ['yes', 'no', 'unknown'])
        (answer, strings('legal.law.expects.$answer'), null),
    ], required: true),
    if (answers['case__expects'] == 'yes')
      ...switch (kind['code']) {
        'due_date' => [
          FormAsk.day('gives_from', _w('countedFrom'), hint: _w('resultHint')),
          FormAsk.day('gives_date', _w('lastDay')),
        ],
        'rate' when given['unit'] == 'percent' => [
          FormAsk.words('gives_of', _w('taxOn'), hint: _w('resultHint'), number: true),
          FormAsk.words('gives_comes_to', _w('taxComesTo'), number: true),
        ],
        _ => const <FormAsk>[],
      },
  ];
}

/// A question for each thing a rule reads. None has to be answered.
List<FormAsk> evidenceAsks(Strings strings, List<Json> reads) => [
  for (final input in reads) ..._asked(strings, input),
];

List<FormAsk> _asked(Strings strings, Json input) {
  final name = '${input['name']}';
  final label = saidOf(strings, input['label']) ?? name;
  final unit = saidOf(strings, input['unit_name']);
  final choices = typeRead(input) == 'country_code'
      ? everyCountry(strings)
      : choicesOf(strings, input['values']);
  // Asked only where the rule takes somebody's word for it.
  final whole = isWholeAsked(input)
      ? FormAsk.yes(
          wholeName(input),
          strings('legal.law.wholeList'),
          hint: strings('legal.law.wholeListHint'),
        )
      : null;

  return switch ((howManyRead(input), typeRead(input))) {
    ('ordered_set', _) => [
      rowsAsk(
        name,
        label,
        add: strings('legal.law.addOne'),
        of: (_) => [
          choices.isEmpty
              ? FormAsk.words('member', strings('legal.law.which'), required: true)
              : FormAsk.choice('member', strings('legal.law.which'), choices, required: true),
          FormAsk.words(
            'position',
            strings('legal.law.howLarge'),
            hint: saidOf(strings, input['order_unit_name']),
            number: true,
            required: true,
          ),
        ],
        said: (row) => together(strings, [
          choices.where((one) => one.$1 == '${row['member']}').firstOrNull?.$2 ??
              isolated('${row['member']}'),
          isolated('${row['position']}'),
        ]),
      ),
      ?whole,
    ],
    ('set', _) => [
      pickAsk(name, label, choices, other: choices.isEmpty ? orWritten(strings) : null),
      ?whole,
    ],
    (_, 'boolean') => [
      FormAsk.choice(name, label, [
        ('yes', strings('app.yes'), null),
        ('no', strings('app.no'), null),
      ]),
    ],
    (_, 'date') => [FormAsk.day(name, label)],
    (_, 'decimal' || 'integer') => [FormAsk.words(name, label, hint: unit, number: true)],
    _ when choices.isNotEmpty => [FormAsk.choice(name, label, choices)],
    _ => [FormAsk.words(name, label)],
  };
}
