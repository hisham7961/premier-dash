/// How a place's answer to a study is put into words and colours on a handset.
///
/// The rules are the web's (`legalExpansion.js` in `resources/js/lib`). A place nobody has reviewed
/// is named once and is never compared: a blank beside an answer reads as a place that asks for
/// nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'legal_rates.dart';
import 'period_words.dart';
import 'risk_words.dart';
import 'scenario_tables.dart' show whyNot;

/// What decides first whether a company can be there at all, then what it costs, then the rest.
const _groups = ['eligibility', 'cost', 'tax', 'trade', 'operations', 'risk'];

/// The conditions that make two answers answers to different questions. They stand with the answer.
const _near = ['zone', 'entity_form'];

/// A name the server sent under [key] and `<key>_ar`.
String? wordsOf(Strings strings, Json row, String key) =>
    inLanguage(strings, row[key], row['${key}_ar']);

/// Names one after another, each kept whole whichever way it runs.
String namesOf(Strings strings, Iterable<String?> names) =>
    Formats(strings.locale.languageCode).list([for (final name in names.nonNulls) named(name)]);

/// Who a study is about: a company on file, or one nobody has formed yet.
String aboutOf(Strings strings, Json study) => study['is_about_a_prospect'] == true
    ? strings('legal.expansion.notFormed')
    : named(wordsOf(strings, study, 'legal_entity'));

/// The day something was read, inside a sentence.
String dayOf(Strings strings, Object? day) =>
    isolated(Formats(strings.locale.languageCode).date('${day ?? ''}'));

/// The places a comparison has something on file about.
List<Json> comparedIn(Json comparison) => [
  for (final place in rowsOf(comparison['jurisdictions']))
    if (place['contributes'] == true) place,
];

Json cellOf(Json subject, Json place) => mapOf(mapOf(subject['cells'])['${place['id']}']);

/// A subject under the name every one of its cells carries.
String subjectName(Strings strings, Json subject) =>
    wordsOf(strings, mapOf(mapOf(subject['cells']).values.firstOrNull), 'label') ?? '';

List<Json> _taxesOf(Json cell) => rowsOf(mapOf(cell['rules'])['groups']);

/// Whether somebody wrote down what they found here.
bool isFound(Json cell) => '${cell['statement'] ?? ''}'.isNotEmpty;

/// Whether anybody, or any rule on file, says something in this cell.
bool isAnswered(Json cell) =>
    isFound(cell) ||
    _taxesOf(cell).any((group) => group['state'] != 'silent') ||
    mapOf(cell['by_form']).values.any((some) => rowsOf(some).isNotEmpty);

/// The subjects at least one of [places] has an answer to, under their headings.
List<(String group, List<Json> subjects)> answeredIn(Json comparison, List<Json> places) {
  final said = [
    for (final subject in rowsOf(comparison['dimensions']))
      if (places.any((place) => isAnswered(cellOf(subject, place)))) subject,
  ];

  return [
    for (final group in _groups)
      if (said.where((subject) => subject['group'] == group).toList() case final rows
          when rows.isNotEmpty)
        (group, rows),
  ];
}

/// Every subject of a comparison in the order it is read in: whether it can be done, what it costs, then the rest.
List<Json> subjectsIn(Json comparison) => [
  for (final group in _groups)
    for (final subject in rowsOf(comparison['dimensions']))
      if (subject['group'] == group) subject,
];

/// What a place comes to on a subject in a word, or why nothing is said there.
String answerIn(Strings strings, Json cell) => isAnswered(cell) && answerFor(cell) != null
    ? strings(
        'legal.expansion.answer.${cell['dimension']}.${mapOf(cell['for_this_study'])['outcome']}',
      )
    : nothingIn(strings, cell);

/// The names of the subjects none of [places] has an answer to, those the rules would state apart
/// from those somebody would have to look up.
({List<String> byRules, List<String> byPeople}) unansweredIn(
  Strings strings,
  Json comparison,
  List<Json> places,
) {
  final missing = [
    for (final subject in rowsOf(comparison['dimensions']))
      if (!places.any((place) => isAnswered(cellOf(subject, place)))) subject,
  ];
  List<String> named(bool Function(Json subject) test) => [
    for (final subject in missing)
      if (test(subject)) subjectName(strings, subject),
  ];

  return (
    byRules: named((subject) => subject['group'] == 'tax'),
    byPeople: named((subject) => subject['group'] != 'tax'),
  );
}

/// Why nothing stands in a cell, in as few words as a line has room for.
String nothingIn(Strings strings, Json cell) => cell['rules'] != null
    ? strings('legal.expansion.none.${cell['dimension']}')
    : strings.or(
        'legal.expansion.none.${mapOf(cell['unavailable'])['reason']}',
        strings('legal.expansion.none.not_yet_measured'),
      );

/// "5% on the declared value", or the rate alone where the rule does not say what it is charged on.
String rateInWords(Strings strings, Json line) {
  final [unit, ...currency] = '${line['unit'] ?? ''}'.split(':');
  final rate = unit == 'percent'
      ? percentOf(line['rate'])
      : figureRun('${line['rate']}', currency: currency.firstOrNull);
  final charged = mapOf(line['charged_on']);
  final base = inLanguage(strings, charged['label'], charged['label_ar']);
  final charge = chargeText(strings, rate, line['applies_per']);

  return base == null ? charge : strings('legal.expansion.rateOn', {'rate': charge, 'base': base});
}

/// What one tax comes to at a place: each rate a rule states, or the names of the rules that state
/// something else.
List<String> linesOf(Strings strings, Json tax) => [
  for (final line in rowsOf(tax['lines']))
    if (line['rate'] == null) ?wordsOf(strings, line, 'title') else rateInWords(strings, line),
];

/// That two approved versions claim the day, so that neither is quoted. Null where none do.
String? unsettledIn(Strings strings, Object? among) => switch (rowsOf(among)) {
  [] => null,
  final rules => strings('legal.expansion.notSettled', {
    'rules': namesOf(strings, [for (final rule in rules) wordsOf(strings, rule, 'title')]),
  }),
};

String? contestedIn(Strings strings, Json tax) => unsettledIn(strings, tax['not_settled']);

/// What a rule asks of who owns a company. The rest of what it asks of a form is on the place's
/// page.
const _aboutOwners = {'most_held_from_abroad', 'needs_a_local_partner'};

/// The forms of company the rules of a place speak of, each with what it comes to for this study.
List<Json> formsIn(Json cell) => rowsOf(mapOf(cell['by_form'])['forms']);

/// "Most that may be held from abroad: 49%", for each limit on who owns a company of this form.
List<String> ownersLimits(Strings strings, Json form) => [
  for (final limit in rowsOf(form['limits']))
    if (_aboutOwners.contains(limit['field']))
      '${saidOf(strings, limit['label']) ?? ''}: '
          '${isolated(saidOf(strings, limit['value']) ?? '')}',
];

/// What the limits of a form come to for the share and the owners this study declares.
String comesTo(Strings strings, Json form) => saidOf(strings, form['answer']) ?? '';

String? contestedForms(Strings strings, Json cell) =>
    unsettledIn(strings, mapOf(cell['by_form'])['unsettled']);

/// The taxes a cell has something on, a contested one included.
List<Json> taxesSaid(Json cell) => [
  for (final tax in _taxesOf(cell))
    if (tax['state'] != 'silent') tax,
];

List<Json> taxesUnsaid(Json cell) => [
  for (final tax in _taxesOf(cell))
    if (tax['state'] == 'silent') tax,
];

/// The way out of a place, step by step and in order.
List<Json> stepsOf(Json cell) => rowsOf(cell['steps']);

/// What could go wrong at a place, worst first. None of it has happened.
List<Json> risksOf(Json cell) => rowsOf(cell['risks']);

/// The parts a cost was quoted in, those no rate converts included. The steps of the way out are
/// read in their order and not also as parts.
List<Json> partsOf(Json cell) {
  if (stepsOf(cell).isNotEmpty) return const [];
  final parts = mapOf(cell['breakdown']);

  return [...rowsOf(parts['items']), ...rowsOf(parts['unpriceable'])];
}

/// "Takes 60 to 90 days", or that nobody has looked it up. Null for a subject that has no length.
String? lengthIn(Strings strings, Json cell) {
  if (cell['takes'] == null) return null;
  final takes = Metric.from(cell['takes']);
  int days(Object? figure) => int.tryParse('${figure ?? ''}') ?? 0;

  if (takes.isRange) {
    return strings.plural('legal.expansion.takesBetween', days(takes.high), {
      'low': isolated(Formats(strings.locale.languageCode).count(days(takes.low))),
    });
  }

  return takes.isAvailable
      ? strings.plural('legal.expansion.takes', days(takes.raw))
      : whyNot(strings, cell['takes']);
}

/// What the rule named beside a risk charges, or why no amount is given.
String penaltyIn(Strings strings, Json penalty) {
  final why = penalty['unavailable'];
  final says = mapOf(why)['reason'] == 'not_permitted'
      ? strings('legal.risk.withheld')
      : termsInWords(strings, mapOrNull(penalty['terms'])) ??
            whyNot(strings, why) ??
            strings('metric.unavailable');
  final title = wordsOf(strings, penalty, 'title');

  return title == null ? says : '${named(title)}: $says';
}

/// The figure a cell is compared by. Parts quoted in several currencies have no one amount on file,
/// only what they come to.
Metric? figureOf(Json cell) => switch (cell['figure']) {
  final Map<dynamic, dynamic> figure => Metric.from(figure),
  _ when (partsOf(cell).isNotEmpty || stepsOf(cell).isNotEmpty) && cell['breakdown'] != null =>
    Metric.from(mapOf(cell['breakdown'])['total']),
  _ => null,
};

/// What a place's answer means for this study, where the subject has one.
Json? answerFor(Json cell) => cell['outcome'] == null ? null : mapOrNull(cell['for_this_study']);

/// The conditions an answer cannot be read without.
List<String> nearOf(Strings strings, Json cell) => [
  for (final one in rowsOf(cell['holds_under']))
    if (_near.contains(one['key'])) ?wordsOf(strings, one, 'says'),
];

/// The other conditions it holds under, each with its name.
List<(String label, String says)> farOf(Strings strings, Json cell) => [
  for (final one in rowsOf(cell['holds_under']))
    if (!_near.contains(one['key']))
      (wordsOf(strings, one, 'label') ?? '', wordsOf(strings, one, 'says') ?? ''),
];

/// What is required of a company that trades with the study's markets.
List<Json> requirementsOf(Json cell) => rowsOf(mapOf(cell['for_these_markets'])['requirements']);

/// Why the places' answers on a subject are not set against each other. Said of the taxes once: the
/// reliefs under them are read the same way.
String? apartFrom(Strings strings, Json subject) {
  final set = mapOf(subject['comparability']);

  if (subject['dimension'] == 'risks') return null;

  return set['state'] == 'conditions_differ' || subject['dimension'] == 'taxes'
      ? wordsOf(strings, set, 'note')
      : null;
}

/// That none of the risks has come about, said once above all of them.
String? onlyPotential(Strings strings, Json subject) => subject['dimension'] == 'risks'
    ? wordsOf(strings, mapOf(mapOf(subject['cells']).values.firstOrNull), 'note')
    : null;

/// What a place answers, in a word and a colour. An audit is owed or not: nothing is refused by one.
class OutcomeChip extends StatelessWidget {
  const OutcomeChip(this.cell, {super.key});

  final Json cell;

  @override
  Widget build(BuildContext context) {
    final subject = cell['dimension'];
    final outcome = mapOf(cell['for_this_study'])['outcome'];

    return StatusChip(
      Strings.of(context)('legal.expansion.answer.$subject.$outcome'),
      tone: switch (outcome) {
        'not_permitted' => toneColor(
          context,
          subject == 'audit_requirements' ? Urgency.warning : Urgency.danger,
        ),
        'capped' => toneColor(context, Urgency.warning),
        'permitted' when subject != 'audit_requirements' => PremierColors.of(context).positive,
        _ => null,
      },
    );
  }
}

/// What something costs at a place: in the study's money where a rate converts it, as it was quoted
/// where none does, and withheld by name from a reader who may not see it.
class CostText extends StatelessWidget {
  const CostText(this.cell, {super.key, this.style});

  final Json cell;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final figure = figureOf(cell) ?? Metric.missing;
    final quoted = Metric.from(cell['native_figure']);

    if (figure.isAvailable || figure.isRange) return MetricText(figure, style: style);
    if (quoted.isAvailable || quoted.isRange) return MetricText(quoted, style: style);

    return Text(
      strings(figure.reason == 'not_permitted' ? 'legal.risk.withheld' : 'metric.unavailable'),
      style: Theme.of(context).textTheme.bodyMedium,
    );
  }
}
