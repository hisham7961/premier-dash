/// The form a statement about the company is written with, new or in the place of one that holds. The
/// questions and what is sent are the web's (`lib/strategy/knowForms.js`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../legal/act_sheet.dart';
import 'know_words.dart';

const _money = ['budget', 'working_capital'];

/// Read out of the books, and never typed.
const _fromTheBooks = ['best_sellers', 'price_band', 'stock', 'costs'];
const _identity = ['legal_name', 'name', 'country', 'form', 'currency', 'model'];
const _model = 'codes.';

class StatementForm {
  const StatementForm(this.words, {this.section, this.key, this.fact, this.papers = const []});

  /// In the place of one that holds.
  StatementForm.correcting(this.words, Json this.fact, {this.papers = const []})
    : section = fact['section'] as String?,
      key = fact['key'] as String?;

  final KnowWords words;

  /// Where it is settled already.
  final String? section;

  /// And which of its statements: `legal_name`, `limit:budget`.
  final String? key;
  final Json? fact;

  /// What it can rest on.
  final List<Json> papers;

  /// Those that can be told apart: one whose words were not kept and whose file is gone has no name left.
  List<(String, String, String?)> get _namedPapers => [
    for (final one in papers)
      if (one['title'] ?? one['file_name'] case final String name when name.isNotEmpty)
        ('${one['id']}', name, null),
  ];

  String _label(String name) => words.strings('strategy.know.form.$name');

  /// The kind that is settled by the key.
  String? get _kind =>
      key == null || !key!.contains(':') || key!.endsWith(':not-known') ? null : kindIn(key);

  String? _sectionOf(Json answers) => section ?? answers['section'] as String?;
  String? _whatOf(Json answers) =>
      section == 'identity' && key != null && key != 'identity:not-known'
      ? key
      : answers['what'] as String?;

  /// The questions, given what was answered so far.
  List<FormAsk> asks(Json answers) {
    final strings = words.strings;
    final of = _sectionOf(answers);
    final what = of == 'identity' ? _whatOf(answers) : null;
    final kind = _kind ?? answers['kind'];
    final isPriceLevel = of == 'positioning' && kind == 'price_level';
    List<(String, String, String?)> named(Map<String, String> names) => [
      for (final MapEntry(:key, :value) in names.entries) (key, value, null),
    ];

    return [
      if (section == null)
        FormAsk.choice('section', _label('section'), [
          for (final one in words.optionsOf('sections'))
            if (writtenSections.contains(one.$1)) one,
        ], required: true),
      if (of == 'identity' && (key == null || key == 'identity:not-known'))
        FormAsk.choice('what', _label('what'), [
          for (final one in _identity) (one, strings('strategy.know.identity.$one'), null),
        ], required: true),
      if (_kind == null)
        if (kindsOf[of] case final list?)
          FormAsk.choice('kind', _label('kind'), [
            for (final one in words.optionsOf(list))
              if (of != 'operations' || !_fromTheBooks.contains(one.$1)) one,
          ], required: true),
      if (of == 'activities')
        FormAsk.choice(
          'code',
          _label('activity'),
          words.optionsOf('activities'),
          hint: _label('activityHint'),
        ),
      if (of == 'markets' || what == 'country')
        FormAsk.choice('country', _label('country'), named(countriesOf(strings)), required: true),
      if (of == 'markets')
        FormAsk.choice(
          'state',
          _label('marketState'),
          words.optionsOf('market_states'),
          required: true,
        ),
      if (const ['segments', 'channels', 'exclusions', 'goals'].contains(of) ||
          of == 'activities' && answers['code'] == null ||
          what == 'legal_name' ||
          what == 'name') ...[
        FormAsk.words('name', _label('nameEn')),
        FormAsk.words('name_ar', _label('nameAr')),
      ],
      if (what == 'form')
        FormAsk.words('form', strings('strategy.know.identity.form'), required: true),
      if (what == 'currency')
        FormAsk.words(
          'books',
          strings('strategy.know.identity.currency'),
          hint: _label('currencyHint'),
          required: true,
        ),
      if (what == 'model')
        for (final (code, name, _) in words.optionsOf('models')) FormAsk.yes('$_model$code', name),
      if (isPriceLevel)
        FormAsk.choice(
          'level',
          _label('priceLevel'),
          words.optionsOf('price_levels'),
          required: true,
        ),
      if (of == 'limits' && kind == 'risk')
        FormAsk.choice('risk', _label('riskLevel'), words.optionsOf('risk_levels')),
      if (of == 'limits' && _money.contains(kind)) ...[
        FormAsk.words('amount', _label('amount'), number: true),
        FormAsk.words(
          'currency',
          strings('strategy.markets.form.currency'),
          hint: _label('currencyHint'),
        ),
      ],
      if (of == 'positioning' && kind != null && !isPriceLevel ||
          const ['limits', 'operations', 'goals'].contains(of) ||
          what == 'model')
        FormAsk.words('text', _label('text'), lines: 3),
      if (of == 'goals') ...[
        FormAsk.day('by', _label('by')),
        FormAsk.words('measure', _label('measure')),
        FormAsk.choice('priority', _label('priority'), [
          for (final one in const ['1', '2', '3'])
            (one, strings('strategy.know.priorities.$one'), null),
        ]),
      ],
      if (of == 'positioning')
        FormAsk.choice('language', _label('language'), named(languagesOf(strings))),
      if (_namedPapers case final papers when papers.isNotEmpty)
        FormAsk.choice('rests_on', _label('paper'), papers, hint: _label('paperHint')),
      if (of != null && !neverOutside.contains(of))
        FormAsk.yes('is_public', _label('public'), hint: _label('publicHint')),
    ];
  }

  /// What the boxes open with where a statement is corrected. That it may be named outside was said of the
  /// old words, and is said again of the new ones.
  Json get held {
    final value = fact?['value'];
    final of = mapOf(value);

    return {
      'language': fact?['language'] ?? (words.strings.isArabic ? 'ar' : 'en'),
      if (value is String) (key == 'currency' ? 'books' : key!): value,
      for (final MapEntry(key: name, value: said) in of.entries)
        if (name != 'codes' && said is! List && said is! Map)
          name: name == 'priority' ? '$said' : said,
      for (final code in listOf(of['codes'])) '$_model$code': true,
      if (section == 'limits') 'risk': of['level'],
    };
  }

  /// A new part asks other things of it than the one before.
  static void settle(String name, Json answers) {
    if (name == 'section') answers.removeWhere((one, _) => one == 'kind' || one == 'what');
  }

  String? wrong(String name, Json answers) =>
      name == 'name' && '${answers['name'] ?? ''}${answers['name_ar'] ?? ''}'.trim().isEmpty
      ? words.strings('legal.frame.needed')
      : null;

  /// The body the server reads: `{section, key, value, …}`. Only what was asked is sent.
  Json body(Json answers) {
    final asked = {
      for (final ask in asks(answers))
        if (answers[ask.name] case final said? when '$said'.trim().isNotEmpty)
          ask.name: said is String ? said.trim() : said,
    };
    final of = _sectionOf(answers);
    final kind = _kind ?? asked['kind'];
    final names = {'name': ?asked['name'], 'name_ar': ?asked['name_ar']};
    final text = {'text': ?asked['text']};
    final what = of == 'identity' ? _whatOf(answers) : null;
    final Object? value = switch (of) {
      'identity' => switch (what) {
        'legal_name' || 'name' => names,
        'currency' => '${asked['books']}'.toUpperCase(),
        'model' => {
          'codes': [
            for (final MapEntry(key: name, :value) in asked.entries)
              if (name.startsWith(_model) && value == true) name.substring(_model.length),
          ],
          ...text,
        },
        _ => asked[what],
      },
      'activities' => asked['code'] == null ? names : {'code': asked['code']},
      'markets' => {'country': asked['country'], 'state': asked['state']},
      'segments' || 'channels' || 'exclusions' => {'kind': kind, ...names},
      'positioning' => {
        'kind': kind,
        ...text,
        'level': ?asked['level'],
        'brand_id': ?mapOf(fact?['value'])['brand_id'],
      },
      'goals' => {
        ...names,
        ...text,
        'by': ?asked['by'],
        'measure': ?asked['measure'],
        if (asked['priority'] != null) 'priority': int.parse('${asked['priority']}'),
      },
      'limits' => {
        'kind': kind,
        ...text,
        'amount': ?asked['amount'],
        if (asked['currency'] != null) 'currency': '${asked['currency']}'.toUpperCase(),
        'level': ?asked['risk'],
      },
      _ => {'kind': kind, ...text},
    };

    return {
      'section': of,
      'value': value,
      'key': ?what ?? (fact == null ? null : key),
      'instead_of': ?fact?['id'],
      'language': ?asked['language'],
      'is_public': ?asked['is_public'],
      if (asked['rests_on'] != null) 'rests_on': int.parse('${asked['rests_on']}'),
    };
  }
}

/// Asks for it, and gives the statement as it then stands. Null where the form was put away.
Future<Json?> askStatement(
  BuildContext context,
  StatementForm form, {
  required Future<Json> Function(Json body) send,
}) {
  final strings = form.words.strings;
  String t(String key) => strings('strategy.know.form.$key');
  final corrects = form.fact != null;

  return showSheet<Json>(
    context,
    FormSheet(
      title: t(corrects ? 'correctTitle' : 'addTitle'),
      body: corrects ? t('correctBody') : null,
      action: t(corrects ? 'correct' : 'add'),
      asks: form.asks,
      // What it says comes first, and whether a search may name it is settled in sight; how it is told
      // apart and what it rests on may be said later.
      mayWait: const {'by', 'measure', 'priority', 'rests_on'},
      held: form.held,
      settle: StatementForm.settle,
      wrong: form.wrong,
      send: (answers) => send(form.body(answers)),
    ),
  );
}
