/// Writing a rule: what the answers of each form say, as the rule holds it, and the other way about.
///
/// Every choice comes from the server's own grammar (`GET /legal/rule-grammar`), so nothing can be
/// asked for here that a rule cannot hold. Nobody types the rule itself. The web's
/// `lib/legalRuleForm.js`.
library;

import '../l10n/country_names.dart';
import 'json.dart';
import 'law.dart' show evidenceHeld;
import 'papers.dart';

/// Words of the server in both languages.
typedef Said = Map<String, dynamic>;

const _money = 'currency';
const _moneyOf = 'currency:';

/// How the answer to a question in money, or in another unit, is spread over its two boxes.
bool isInMoney(Object? unit) => '${unit ?? ''}'.startsWith(_moneyOf);

Json _unitHeld(String key, Object? unit) => switch (unit) {
  null => const {},
  _ when isInMoney(unit) => {key: _money, '${key}_currency': '$unit'.substring(_moneyOf.length)},
  _ => {key: '$unit'},
};

Object? _unitOf(String key, Json body) => body[key] == _money
    ? '$_moneyOf${'${body['${key}_currency'] ?? ''}'.trim().toUpperCase()}'
    : body[key];

bool _isWhole(Object? value) => RegExp(r'^-?\d+$').hasMatch('$value');

/// The row of a list the server sent, by its code.
Json? coded(Object? rows, Object? code) =>
    rowsOf(rows).where((one) => one['code'] == code).firstOrNull;

/// The row by its code, or the code itself where the list no longer has it.
Said _worded(Object? rows, Object? code) =>
    coded(rows, code) ?? {'code': code, 'en': '${code ?? ''}', 'ar': '${code ?? ''}'};

// ─── What it gives ───

const _whole = {'integer', 'years', 'period_days', 'day', 'month'};

/// What a percentage is a share of is asked for once. The answer says which field of the rule it is
/// kept in, and what it asks for beside it stands in braces: `taxable_profit:{from}-{to}:{currency}`.
final _part = RegExp(r'\{(\w+)\}');

bool shareAsksFor(Json? share, String part) =>
    mapOf(share?['sets']).values.any((said) => '$said'.contains('{$part}'));

/// The answers that go with the tax and the unit already given. Words on record stay on offer, or
/// they would be lost unseen.
List<Json> sharesFor(Object? shares, Json answers) {
  final tax = answers['tax'];
  final unit = answers['unit'];
  final words = '${answers['share_words'] ?? ''}'.trim();

  return [
    for (final one in rowsOf(shares))
      if ((tax == null || one['taxes'] == null || listOf(one['taxes']).contains(tax)) &&
          (unit == null ||
              one['in'] == null ||
              one['in'] == (unit == _money ? 'money' : unit) ||
              (words.isNotEmpty && shareAsksFor(one, 'words'))))
        one,
  ];
}

/// The parts of [said] where it is written the way [pattern] is, by name, or null.
Json? _partsOf(String pattern, String said) {
  final names = [for (final found in _part.allMatches(pattern)) found[1]!];
  final shape = pattern.split(_part).map(RegExp.escape).join('(.*)');
  final found = RegExp('^$shape\$', dotAll: true).firstMatch(said);

  return found == null
      ? null
      : {for (final (at, name) in names.indexed) 'share_$name': found[at + 1]};
}

Json _shareHeld(Json field, Object? shares, Json outcome) {
  final kept = listOf(field['writes']).where((one) => outcome[one] != null).firstOrNull;
  if (kept == null) return const {};

  for (final share in rowsOf(shares)) {
    for (final way in [mapOf(share['sets'])[kept], mapOf(share['was'])[kept]]) {
      final parts = way == null ? null : _partsOf('$way', '${outcome[kept]}');
      if (parts != null) return {'share_of': share['code'], ...parts};
    }
  }

  return const {};
}

Json _shareOf(Object? shares, Json body) => {
  for (final MapEntry(key: field, value: pattern) in mapOf(
    coded(shares, body['share_of'])?['sets'],
  ).entries)
    field: '$pattern'.replaceAllMapped(_part, (found) {
      final given = '${body['share_${found[1]}'] ?? ''}';

      return found[1] == 'currency' ? given.toUpperCase() : given;
    }),
};

/// What a rule on record gives, as the boxes of its kind show it.
Json outcomeHeld(Json kind, Json outcome, Json offers) => {
  ...outcome,
  for (final field in rowsOf(kind['fields']))
    ...switch (field['type']) {
      'unit' => _unitHeld('${field['field']}', outcome[field['field']]),
      'share_of' => _shareHeld(field, mapOf(offers['lists'])[field['list']], outcome),
      final type when _whole.contains(type) && outcome[field['field']] != null => {
        '${field['field']}': '${outcome[field['field']]}',
      },
      _ => const {},
    },
};

/// And what they say, as the rule holds it. [body] is the answers of the boxes that were asked.
Json outcomeOf(Json kind, Json body, Json offers) {
  final outcome = <String, dynamic>{};

  for (final field in rowsOf(kind['fields'])) {
    final name = '${field['field']}';
    final type = field['type'];

    if (type == 'share_of') {
      outcome.addAll(_shareOf(mapOf(offers['lists'])[field['list']], body));
      continue;
    }

    final given = type == 'unit' ? _unitOf(name, body) : body[name];
    if (given != null) {
      outcome[name] = _whole.contains(type) && _isWhole(given) ? int.parse('$given') : given;
    }
    if ('${body['${name}_ar'] ?? ''}'.isNotEmpty) outcome['${name}_ar'] = body['${name}_ar'];
  }

  return outcome;
}

// ─── What it looks at ───

/// Where the name of the thing is kept, by what it is taken from. A question put to somebody has none.
const inputKeys = {
  'fact': 'fact_key',
  'derived': 'derived_key',
  'sale': 'sale_key',
  'record': 'record_key',
  'entity': 'entity_key',
};
const _words = {'string', 'country_code'};
const _several = {'set', 'ordered_set'};

/// What can be kept to a part of itself. The whole is said by naming none.
const allOfIt = 'all';
const _oneCategory = 'category';

/// The thing the answers name, as the grammar lists it.
Json? recordOf(Json offers, Json answers) {
  final source = answers['source'];

  return coded(mapOf(offers['records'])[source], answers[inputKeys[source]]);
}

/// What kind of answer it can give: a record says it itself, and a question put to somebody says what
/// is wanted.
List<Json> typesOf(Json offers, Json answers) => switch (answers['source']) {
  'fact' => rowsOf(recordOf(offers, answers)?['types']),
  'supplied' => rowsOf(offers['types']),
  _ => const [],
};

/// Whether several values of it can be read at once.
bool mayBeMany(Json offers, Json answers) =>
    _words.contains(answers['type']) &&
    (answers['source'] == 'supplied' ||
        (answers['source'] == 'fact' && recordOf(offers, answers)?['many'] == true));

/// What is asked of the company itself says more: which registration, or where.
bool ofTheCompany(String asks, Json offers, Json answers) =>
    answers['source'] == 'entity' && recordOf(offers, answers)?[asks] == true;

/// Whether it is of one country, or of one state, which is nothing until somebody says which.
bool namesOne(String place, Json offers, Json answers) =>
    (answers['source'] == 'derived' && recordOf(offers, answers)?[place] == true) ||
    (ofTheCompany('somewhere', offers, answers) && answers['where'] == place);

List<Object?> _partsFor(Json offers, Json answers) =>
    answers['source'] == 'derived' ? listOf(recordOf(offers, answers)?['parts']) : const [];

/// The parts it can be kept to, or none where it is always the whole.
List<Json> partsOf(Json offers, Json answers) {
  final parts = _partsFor(offers, answers);

  return [
    for (final one in rowsOf(offers['parts']))
      if (parts.contains(one['code'])) one,
  ];
}

bool isOfACategory(Json offers, Json answers) =>
    answers['of'] == _oneCategory && _partsFor(offers, answers).contains(_oneCategory);

bool needsUnit(Json offers, Json answers) => answers['source'] == 'derived'
    ? recordOf(offers, answers) != null && recordOf(offers, answers)!['unit'] == null
    : const {'fact', 'supplied'}.contains(answers['source']) && answers['type'] == 'decimal';

bool isOverAWindow(Json offers, Json answers) =>
    answers['source'] == 'derived' && recordOf(offers, answers)?['over'] == true;

/// One of them on record, as the boxes show it.
Json inputHeld(Json input) => {
  ...input,
  ..._unitHeld('unit', input['unit']),
  ..._unitHeld('order_unit', input['order_unit']),
};

/// What the boxes declare. A record on a sale or an item has one kind of answer, and it is not asked
/// for.
Json inputOf(Json offers, Json body) {
  final source = body['source'];
  final key = inputKeys[source];
  final record = recordOf(offers, body);
  final type = record?['type'] ?? body['type'];
  final reads = _several.contains(body['reads']) ? body['reads'] : null;

  return <String, dynamic>{
    'source': source,
    'type': type,
    key ?? 'label': body[key ?? 'label'],
    if (source == 'supplied') 'label_ar': body['label_ar'],
    if (type == 'decimal') 'unit': record?['unit'] ?? _unitOf('unit', body),
    if (ofTheCompany('registration', offers, body)) 'registration': body['registration'],
    if (ofTheCompany('somewhere', offers, body)) 'where': body['where'],
    if (namesOne('country', offers, body)) 'country': body['country'],
    if (namesOne('state', offers, body)) 'state': body['state'],
    if (_partsFor(offers, body).contains(body['of'])) 'of': body['of'],
    if (isOfACategory(offers, body)) 'category': body['category'],
    if (isOverAWindow(offers, body)) 'period': body['period'],
    if (listOf(body['values']).isNotEmpty) 'values': body['values'],
    'reads': reads,
    if (reads == 'ordered_set') 'order_unit': _unitOf('order_unit', body),
  }..removeWhere((_, value) => value == null);
}

/// A name for it that no other has: the rule refers to it by this, and nobody reads it.
String nameFor(Json input, Iterable<String> taken) {
  final own = input[inputKeys[input['source']]];
  final words = own == null
      ? '${input['label'] ?? ''}'
      : [
          own,
          for (final more in ['registration', 'where', 'country', 'state', 'of', 'type'])
            ?input[more],
        ].join('_');
  final plain = words
      .toLowerCase()
      .replaceAll(RegExp('[^a-z0-9]+'), '_')
      .replaceAll(RegExp(r'^[^a-z]+|_+$'), '');
  final short = plain.length > 48 ? plain.substring(0, 48) : plain;
  final base = short.isEmpty ? 'answer' : short;

  var name = base.length < 2 ? '${base}_1' : base;
  for (var n = 2; taken.contains(name); n++) {
    name = '${base}_$n';
  }

  return name;
}

Said _country(Object? code) => switch (countryNames['$code']) {
  (final english, final arabic) => {'en': english, 'ar': arabic},
  null => {'en': '$code', 'ar': '$code'},
};

/// One of them as the server words it on the rule's own page.
Json readOf(String name, Json input, Json offers) {
  final record = recordOf(offers, input);
  final typed = coded(record?['types'], input['type']) ?? record;
  Said? unitName(Object? unit) => switch (unit) {
    null => null,
    _ when isInMoney(unit) => {
      'en': '$unit'.substring(_moneyOf.length),
      'ar': '$unit'.substring(_moneyOf.length),
    },
    _ => _worded(offers['units'], unit),
  };

  // The words of a menu, as they stand inside another sentence.
  Said amid(Said words) {
    final english = '${words['en']}';

    return {
      'en': english.isEmpty ? '' : english[0].toLowerCase() + english.substring(1),
      'ar': words['ar'],
    };
  }

  final called = input['label'] != null
      ? {'en': input['label'], 'ar': input['label_ar'] ?? input['label']}
      : input['registration'] != null
      ? _worded(offers['registrations'], input['registration'])
      : typed ?? {'en': name, 'ar': name};
  final place = input['country'] != null
      ? _country(input['country'])
      : input['state'] != null
      ? _worded(offers['states'], input['state'])
      : input['where'] != null
      ? amid(_worded(offers['wheres'], input['where']))
      : null;
  final part = input['of'] == null
      ? null
      : mapOrNull(coded(offers['parts'], input['of'])?['named']) ??
            {'en': input['of'], 'ar': input['of']};
  final window = input['period'] == null ? null : _worded(offers['windows'], input['period']);

  String label(String language, String comma) => [
    [called[language], if (place != null) '(${place[language]})'].join(' '),
    if (part != null) '${part[language]}'.replaceAll(':category', '${input['category'] ?? ''}'),
    if (window != null)
      language == 'en' ? '${window[language]}'.toLowerCase() : '${window[language]}',
  ].join(comma);

  return {
    'name': name,
    'label': {'en': label('en', ', '), 'ar': label('ar', '، ')},
    'type': _worded(offers['types'], input['type']),
    'source': _worded(offers['sources'], input['source']),
    'reads': _worded(offers['readings'], input['reads'] ?? 'one'),
    'unit': input['unit'],
    'unit_name': unitName(input['unit']),
    'order_unit': input['order_unit'],
    'order_unit_name': unitName(input['order_unit']),
    'values': input['entity_key'] == 'legal_form'
        ? rowsOf(offers['forms'])
        : rowsOf(record?['values']).isNotEmpty
        ? rowsOf(record?['values'])
        : [
            for (final value in listOf(input['values'])) {'code': value, 'en': value, 'ar': value},
          ],
    'may_be_whole': input['source'] == 'supplied',
    'is_protected': record?['protected'] == true,
  };
}

// ─── Whom it reaches ───

/// A condition, or a group of them. What is said in one condition stands in [said], as the answers of
/// its form are sent.
class RulePart {
  RulePart.condition(this.said, {this.not = false}) : op = null, parts = [];
  RulePart.group(this.op, {this.not = false, List<RulePart>? parts})
    : said = const {},
      parts = parts ?? [];

  /// `all` or `any` for a group, and null for one condition.
  String? op;
  bool not;
  Json said;
  final List<RulePart> parts;

  bool get isGroup => op != null;

  Iterable<RulePart> get conditions => isGroup ? parts.expand((part) => part.conditions) : [this];
}

const _groups = {'all', 'any'};
const rankedOperators = {'any_ranked_in', 'all_ranked_in'};
const listOperators = {'in', 'any_in', 'all_in', ...rankedOperators};

/// Which box holds the value a thing is compared with, by its kind.
const _boxOf = {'decimal': 'number', 'integer': 'number', 'date': 'date', 'boolean': 'yes'};

Json _saidIn(String op, Json held, Map<String, Json> inputs) {
  final type = inputs['${held['input']}']?['type'];
  final boxes = <String, dynamic>{'input': held['input'], 'op': op};

  return switch (op) {
    'compare' => {
      ...boxes,
      'comparison': held['op'],
      if (_boxOf[type] case final box?)
        'value_$box': held['value'] is num ? '${held['value']}' : held['value']
      else ...{
        'value_choice': held['value'],
        'value_text': held['value'],
      },
    },
    'known' => boxes,
    _ => {
      ...boxes,
      'from': ?held['from'],
      if (held['take'] != null) 'take': '${held['take']}',
      (type == 'country_code' ? 'values' : 'words'): [
        for (final one in listOf(held['values'])) '$one',
      ],
    },
  };
}

/// A stored condition as something that can be changed.
RulePart partOf(Json? expression, Map<String, Json> inputs) {
  final op = expression == null || expression.isEmpty ? 'always' : expression.keys.first;
  if (op == 'always') return RulePart.group('all');

  if (op == 'not') {
    final part = partOf(mapOf(expression!['not']), inputs);

    return part..not = !part.not;
  }
  if (_groups.contains(op)) {
    return RulePart.group(
      op,
      parts: [for (final part in rowsOf(expression![op])) partOf(part, inputs)],
    );
  }

  return RulePart.condition(_saidIn(op, mapOf(expression![op]), inputs));
}

/// The outermost one is always a group, so that something can be added beside whatever it holds.
RulePart rootOf(Json? expression, Map<String, Json> inputs) {
  final part = partOf(expression, inputs);

  return !part.isGroup || part.not ? RulePart.group('all', parts: [part]) : part;
}

Json _conditionSaid(Json said, List<Json> reads) {
  final input = said['input'];
  final op = '${said['op']}';
  final type = mapOf(reads.where((one) => one['name'] == input).firstOrNull?['type'])['code'];

  if (op == 'known') {
    return {
      'known': {'input': input},
    };
  }
  if (op == 'compare') {
    final given = switch (_boxOf[type]) {
      final box? => said['value_$box'],
      null => said['value_choice'] ?? said['value_text'],
    };

    return {
      'compare': {
        'input': input,
        'op': said['comparison'],
        'value': type == 'integer' && _isWhole(given) ? int.parse('$given') : given,
      },
    };
  }

  return {
    op: {
      'input': input,
      if (rankedOperators.contains(op)) ...{
        'from': said['from'],
        'take': int.tryParse('${said['take'] ?? ''}') ?? said['take'],
      },
      'values': said['values'] ?? said['words'],
    },
  };
}

/// The condition that was put together. A group of one is that one, and nothing at all is everybody.
Json conditionOf(RulePart part, List<Json> reads) {
  final Json inner;

  if (part.isGroup) {
    final parts = [for (final one in part.parts) conditionOf(one, reads)];
    inner = switch (parts) {
      [] => {'always': true},
      [final only] => only,
      _ => {part.op!: parts},
    };
  } else {
    inner = _conditionSaid(part.said, reads);
  }

  return part.not ? {'not': inner} : inner;
}

// ─── The cases ───

/// The boxes for what a case comes to, beside whether the rule applies, and what the rule calls each.
const caseResults = {
  'gives_from': 'from',
  'gives_date': 'date',
  'gives_of': 'of',
  'gives_comes_to': 'comes_to',
};

/// A case on record, as its form shows it.
Json caseHeld(Json one, List<Json> reads) => {
  'case__name': one['name'],
  'case__name_ar': one['name_ar'],
  'case__expects': one['expects'],
  ...evidenceHeld(reads, mapOf(one['evidence'])),
  for (final MapEntry(key: box, value: name) in caseResults.entries)
    if (mapOf(one['gives'])[name] case final given?) box: '$given',
};

/// And what the form says. [evidence] is what it supposes, as the rule reads it.
Json caseOf(Json body, Json evidence) {
  final gives = {
    for (final MapEntry(key: box, value: name) in caseResults.entries) name: ?body[box],
  };

  return {
    'name': body['case__name'],
    'name_ar': ?body['case__name_ar'],
    'evidence': evidence,
    'expects': body['case__expects'],
    if (gives.isNotEmpty) 'gives': gives,
  };
}

// ─── The whole of it ───

/// A rule while somebody is writing it. It is kept between the steps, and nothing of it is sent before
/// the last one.
class RuleDraft {
  RuleDraft({
    required this.offers,
    required this.into,
    required this.about,
    required this.outcome,
    required this.days,
    required this.inputs,
    required this.root,
    required this.cases,
    this.rule,
    this.version,
    this.held = const {},
  });

  /// A new rule for the version of a place's law in [into], or the draft in [sheet] to put right.
  factory RuleDraft.opened(Json grammar, Json into, [Json? sheet]) {
    final offers = _offersFor(mapOf(grammar['offers']), into);
    final rule = mapOf(sheet?['rule']);
    final version = mapOf(sheet?['version']);
    final inputs = {
      for (final MapEntry(key: name, :value) in mapOf(version['inputs']).entries)
        name: mapOf(value),
    };
    final kind = coded(offers['kinds'], mapOf(rule['kind'])['code']);

    return RuleDraft(
      offers: offers,
      into: into,
      rule: sheet == null ? null : idOf(rule['id']),
      version: sheet == null ? null : idOf(version['id']),
      held: {'about': rule, 'days': version},
      about: {
        for (final name in ['title', 'title_ar', 'notes']) name: rule[name],
        'kind': kind?['code'],
      },
      outcome: kind == null ? {} : outcomeHeld(kind, mapOf(version['outcome']), offers),
      days: sheet == null
          ? {'effective_from': mapOf(into['version'])['effective_from']}
          : {for (final name in dayNames) name: version[name]},
      inputs: inputs,
      root: rootOf(mapOrNull(version['expression']), inputs),
      cases: rowsOf(version['cases']),
    );
  }

  static const dayNames = ['version_label', 'effective_from', 'effective_to', 'review_note'];

  /// What the grammar offers, with the forms of company of this law's own country and of no other. One
  /// that only an invented rule describes is offered to another invented one.
  static Json _offersFor(Json offers, Json into) => {
    ...offers,
    'forms': [
      for (final form in rowsOf(offers['forms']))
        if (form['country'] == into['country_code'] &&
            (into['is_invented'] == true || form['is_invented'] != true))
          form,
    ],
  };

  final Json offers;

  /// The version of a place's law it goes into, as its page reads it.
  final Json into;

  /// The rule itself, once it is on record: it is not written twice where its version was refused.
  int? rule;

  /// The draft that is being put right. Null for a new one.
  final int? version;

  /// What was on record when it was opened.
  final Json held;

  Json about;
  Json outcome;
  Json days;
  Map<String, Json> inputs;
  final RulePart root;
  List<Json> cases;

  Json? get kind => coded(offers['kinds'], about['kind']);

  /// The other rules of the version, which one can refer to.
  List<Json> get siblings => [
    for (final one in rowsOf(into['rules']))
      if (rule == null || idOf(one['rule_id']) != rule) one,
  ];

  List<Json> get reads => [
    for (final MapEntry(key: name, value: input) in inputs.entries) readOf(name, input, offers),
  ];

  Set<String> get used => {for (final one in root.conditions) '${one.said['input']}'};

  /// What some condition looks at. A question no condition asks is one nobody would see asked, so it is
  /// no part of the rule.
  List<Json> get usedReads => [
    for (final read in reads)
      if (used.contains(read['name'])) read,
  ];

  /// What is sent of the version. [said] is what the boxes for its days say, and [given] what it gives.
  Json body(Json said, Json given) {
    final used = this.used;

    return {
      ...said,
      'expression': conditionOf(root, reads),
      'inputs': {
        for (final MapEntry(key: name, value: input) in inputs.entries)
          if (used.contains(name)) name: input,
      },
      'outcome': given,
      'cases': [
        for (final one in cases)
          {
            ...one,
            // Facts about something the rule no longer looks at would have the case refused.
            'evidence': {
              for (final MapEntry(key: name, :value) in mapOf(one['evidence']).entries)
                if (used.contains(name)) name: value,
            },
          },
      ],
    };
  }
}
