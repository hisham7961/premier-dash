/// A decision somebody is thinking about, in words: what kind it is, whom it is about, what was
/// supposed, and what the rules still ask.
///
/// The rules are the web's (`legalScenario.js` in `resources/js/lib`). A scenario holds what was
/// supposed and never a figure, so everything here is its author's own.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'expansion_words.dart' show dayOf, namesOf, wordsOf;
import 'form_asks.dart' show placeName;
import 'legal_rates.dart' show percentOf;
import 'risk_words.dart' show amountIn;

/// The kinds of decision as an owner thinks of them.
const _groups = {
  'selling': ['sales_growth', 'new_market', 'cross_border_saas', 'import', 'threshold_crossing'],
  'company': ['new_entity', 'new_branch', 'new_activity', 'structure_change', 'relocation'],
  'people': ['hiring', 'dividends'],
};

/// The kinds that can be asked about, under their headings. One added later joins the last of them.
List<(String group, List<String> kinds)> kindsByGroup(Json kinds) {
  final known = {for (final members in _groups.values) ...members};

  return [
    for (final MapEntry(key: group, value: members) in _groups.entries)
      if ([
            ...members,
            if (group == _groups.keys.last)
              for (final kind in kinds.keys)
                if (!known.contains(kind)) kind,
          ].where((kind) => mapOf(kinds[kind])['modelled'] == true).toList()
          case final offered when offered.isNotEmpty)
        (group, offered),
  ];
}

/// The thread a kind belongs to: what is sold, the company itself, or its people. One added later joins the last.
String groupOf(Object? kind) => _groups.keys.firstWhere(
  (group) => _groups[group]!.contains(kind),
  orElse: () => _groups.keys.last,
);

/// The kinds worked out from a company's own books, which cover a stretch of time.
bool isFromTheBooks(String kind) => kind == 'sales_growth' || kind == 'relocation';

// ─── Where one stands ───

/// How a word wants to be read. The word says it, and the colour only repeats it.
enum Tone {
  good,
  note,
  watch,
  grave,
  plain;

  Color? of(BuildContext context) {
    final colors = PremierColors.of(context);

    return switch (this) {
      good => colors.positive,
      note => colors.info,
      watch => colors.warning,
      grave => colors.negative,
      plain => null,
    };
  }
}

/// A plan whose rules have changed cannot be answered, whatever was agreed about it.
String standingOf(Json scenario) =>
    scenario['runnable'] == true ? '${mapOf(scenario['adoption'])['state']}' : 'blocked';

/// The threads of the simulator, each with the hue of its matter: what is sold, the company, its people.
final threadsOfScenarios = <String, HueStep Function(Spectrum hues)>{
  'selling': (hues) => hues.violet,
  'company': (hues) => hues.sky,
  'people': (hues) => hues.orchid,
};

/// How a standing lies on its thread.
RoadStage roadOf(String standing) => switch (standing) {
  'blocked' || 'rejected' => RoadStage.off,
  'adopted' => RoadStage.end,
  _ => RoadStage.on,
};

NewsMark standingMark(Strings strings, String standing) => NewsMark(
  strings('legal.scenario.standing.$standing'),
  news: switch (standing) {
    'blocked' || 'rejected' => News.watch,
    'adopted' => News.good,
    _ => News.calm,
  },
);

/// Whose decision it is: a company on file, one nobody has formed, or whichever are in view.
String aboutWhom(Strings strings, Json scenario) {
  if (scenario['is_about_a_prospect'] == true) return strings('legal.expansion.notFormed');

  return switch (wordsOf(strings, scenario, 'legal_entity')) {
    final name? => named(name),
    null => scenario['scenario_type'] == 'sales_growth' ? strings('legal.scenario.inView') : '',
  };
}

String placesOf(Strings strings, Json scenario) =>
    namesOf(strings, [for (final place in rowsOf(scenario['places'])) placeName(strings, place)]);

// ─── What was supposed ───

/// An amount as it was written down, with the decimals it was written with.
Metric supposedAmount(Object? value, Object? currency) => Metric(
  state: MetricState.ok,
  raw: value,
  currency: currency as String?,
  decimals: Decimal.tryParse(value)?.scale ?? 0,
);

/// The same inside a sentence of ours.
String supposedAmountIn(Strings strings, Object? value, Object? currency) =>
    amountIn(strings, supposedAmount(value, currency));

String _yesOrNo(Strings strings, Object? value) => strings(value == true ? 'app.yes' : 'app.no');

/// One thing supposed, as a line prints it. [currency] is the one its amounts were given in.
String supposedInWords(
  Strings strings,
  Json one, {
  required Object? currency,
  required String Function(Object? place) placeOf,
  required String Function(Object? company) companyOf,
}) {
  final formats = Formats(strings.locale.languageCode);
  final value = one['value'];

  return switch (one['kind']) {
    'decimal' => supposedAmountIn(strings, value, currency),
    'percent' => percentOf(value),
    'rate' => supposedAmountIn(strings, value, null),
    'integer' => isolated(formats.count(num.tryParse('$value'))),
    'boolean' => _yesOrNo(strings, value),
    'date' => dayOf(strings, value),
    'period' => formats.range('${mapOf(value)['from']}', '${mapOf(value)['to']}') ?? '',
    'entity' => companyOf(value),
    'codes' =>
      wordsOf(strings, one, 'says') ??
          namesOf(strings, [for (final code in listOf(value)) '$code']),
    'amounts_by_jurisdiction' => formats.list([
      for (final MapEntry(key: place, value: sales) in mapOf(value).entries)
        strings('legal.scenario.amountIn', {
          'amount': supposedAmountIn(strings, sales, currency),
          'place': placeOf(place),
        }),
    ]),
    'bands' => formats.list([
      for (final band in rowsOf(value))
        strings.plural('legal.scenario.band', (band['headcount'] as num).toInt(), {
          'amount': supposedAmountIn(strings, band['annual_salary'], currency),
        }),
    ]),
    _ => switch (wordsOf(strings, one, 'says')) {
      final words? => words,
      null => named(value),
    },
  };
}

/// `AED` out of `currency:AED`, the unit a rule asks an amount in.
String? currencyIn(Object? unit) =>
    RegExp(r'^currency:([A-Z]{3})$').firstMatch('${unit ?? ''}')?.group(1);

/// What the author said to a question a rule asked.
String answerInWords(Strings strings, Json one) {
  final value = one['value'];
  if (wordsOf(strings, one, 'says') case final said?) return said;

  return switch (one['type']) {
    _ when value is bool => _yesOrNo(strings, value),
    _ when value is List => namesOf(strings, [for (final each in value) '$each']),
    'decimal' || 'integer' => supposedAmountIn(strings, value, currencyIn(one['unit'])),
    'date' => dayOf(strings, value),
    _ => named(value),
  };
}

/// "Sales volume up 10%".
String changeInWords(Strings strings, Json one) {
  final change = '${one['value']}';

  return strings(change.startsWith('-') ? 'legal.scenario.lower' : 'legal.scenario.higher', {
    'what': wordsOf(strings, one, 'label') ?? '',
    'by': percentOf(change.replaceFirst('-', '')),
  });
}

// ─── What the rules ask ───

/// One entry for each thing asked, whichever places and rules ask it.
List<Json> questionsAsked(Iterable<Json> questions) {
  final asked = <Object?, Json>{};

  for (final one in questions) {
    final before = asked[one['input']];
    final rules = {
      for (final rule in [...rowsOf(before?['asked_by']), ...rowsOf(one['asked_by'])])
        rule['rule_version_id']: rule,
    };
    asked[one['input']] = {...before ?? one, 'asked_by': rules.values.toList()};
  }

  return asked.values.toList();
}

/// The same for whoever reads them: two things asked in the same words, for the same reason not to be
/// answered here, are one entry with every rule that waits for it. Each keeps its own field where it is answered.
List<Json> questionsRead(Strings strings, Iterable<Json> questions) {
  final read = <(String, String?), Json>{};

  for (final one in questions) {
    final key = (
      questionInWords(strings, one),
      one['answerable'] == false ? wordsOf(strings, one, 'why_not') : null,
    );
    final before = read[key];
    read[key] = before == null
        ? one
        : {
            ...before,
            'asked_by': [...rowsOf(before['asked_by']), ...rowsOf(one['asked_by'])],
          };
  }

  return read.values.toList();
}

/// "Taxable turnover, in AED": what is asked for, with the unit it is asked in.
String questionInWords(Strings strings, Json one) {
  final label = wordsOf(strings, one, 'label') ?? '';

  return switch (currencyIn(one['unit'])) {
    final currency? => strings('legal.scenario.inCurrency', {
      'what': label,
      'currency': isolated(currency),
    }),
    null => label,
  };
}

/// "Asked by: …", with every rule that waits for the answer.
String askedBy(Strings strings, Json one) => strings('legal.scenario.askedBy', {
  'rules': namesOf(strings, [
    for (final rule in rowsOf(one['asked_by']))
      wordsOf(strings, rule, 'title') ?? '${rule['rule_key']}',
  ]),
});

/// `(what, why)` as sentences: each reason once, after everything it is the reason for.
List<String> sayOnce(Strings strings, Iterable<(String what, String? why)> pairs) {
  final reasons = <String, Set<String>>{};
  for (final (what, why) in pairs) {
    if (why != null && why.isNotEmpty) reasons.putIfAbsent(why, () => {}).add(what);
  }

  return [
    for (final MapEntry(key: why, value: all) in reasons.entries)
      '${Formats(strings.locale.languageCode).list(all.toList())}: $why',
  ];
}

/// The same question said again: with answers to what a rule asked, or put to the rules of another
/// day.
Json restated(Json scenario, {Json answers = const {}, String? asOf}) {
  final stored = mapOf(mapOf(scenario['definition'])['stored_definition']);
  final figures = mapOf(scenario['financial_definition']);
  final range = mapOf(figures['range']);

  return {
    for (final key in const ['name', 'description', 'shared', 'scenario_type', 'legal_entity_id'])
      key: scenario[key],
    'legal_definition': {
      ...stored,
      'as_of': asOf ?? stored['as_of'],
      'answers': {...mapOf(stored['answers']), ...answers},
    },
    if (range['start'] != null) ...{
      'range': 'custom',
      'start': range['start'],
      'end': range['end'],
    } else
      'range': range['preset'],
    'currency': ?figures['currency'],
    if (scenario['scenario_type'] == 'sales_growth') 'assumptions': figures['assumptions'],
  };
}

/// What lies in a folded part, by the first names in it and how many more there are.
String? liesIn(Strings strings, Iterable<String?> names) {
  const few = 3;
  final all = {
    for (final one in names)
      if (one != null && one.isNotEmpty) one,
  };

  return all.isEmpty
      ? null
      : together(strings, [
          for (final one in all.take(few)) named(one),
          if (all.length > few)
            strings('legal.approval.andMore', {'n': isolated('${all.length - few}')}),
        ]);
}

/// How many of them stand where: `would apply 2, not settled 1`.
String countsOf(Strings strings, Iterable<String> words) {
  final times = <String, int>{};
  for (final one in words) {
    times.update(one, (count) => count + 1, ifAbsent: () => 1);
  }

  return together(strings, [
    for (final (at, one) in times.entries.indexed)
      '${at == 0 ? one.key : amidLine(one.key)} ${isolated('${one.value}')}',
  ]);
}
