/// What the pages of the academy have in common. Every state comes from the server with its word; what is added
/// here is a shape. Who passed, what counts of it and what may be done are never worked out on the phone.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show Choice;
import '../memory/memory_words.dart' show WarnLine;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart' show dayOf;
import '../parts/said_mark.dart' show SaidMark;
import '../studio/step_asks.dart' show ownWords;

export '../memory/memory_words.dart' show WarnLine, anywhere;
export '../studio/step_asks.dart' show ownWords;

/// Follows an address to its page, or null where the reader has none there.
typedef Tap = VoidCallback? Function(String? link);

/// A sentence of `workforce.academy`.
String academySay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.academy.$key', args);

String academyMany(Strings strings, String key, num count) =>
    strings.plural('workforce.academy.$key', count.toInt());

/// `{en, ar}` in the language of the reader.
String? wordOf(Strings strings, Object? said) =>
    inLanguage(strings, mapOf(said)['en'], mapOf(said)['ar']);

/// `{key, name: {en, ar}}`, as a skill, a role and a right are named.
String namedWord(Strings strings, Object? one) => wordOf(strings, mapOf(one)['name']) ?? '';

int countIn(Object? raw) => raw is num ? raw.toInt() : 0;

const _check = Icons.check_rounded;
const _close = Icons.close_rounded;
const _alert = Icons.priority_high_rounded;
const _pending = Icons.schedule_rounded;
const _free = Icons.circle_outlined;
const _read = Icons.fact_check_outlined;
const _unknown = Icons.question_mark_rounded;

const _marks = <String, Map<String, (Signal, IconData)>>{
  'verdict': {
    'passed': (Signal.positive, _check),
    'passed_in_part': (Signal.warning, Icons.tune_rounded),
    'not_passed': (Signal.danger, _close),
    'asked': (Signal.none, _pending),
    'running': (Signal.info, Icons.autorenew_rounded),
    // What was not run did neither pass nor fail.
    'not_run': (Signal.none, _unknown),
    'some_were_right': (Signal.positive, _check),
    'some_were_not_right': (Signal.warning, _alert),
  },
  'answer': {
    'right': (Signal.positive, _check),
    'wrong': (Signal.danger, _close),
    'not_run': (Signal.none, _unknown),
  },
  'state': {
    'draft': (Signal.none, _free),
    'read': (Signal.info, _read),
    'approved': (Signal.positive, _check),
    'coming': (Signal.none, _pending),
    'ran_out': (Signal.warning, _alert),
    'ended': (Signal.none, _close),
  },
  'feedback': {
    'open': (Signal.warning, _pending),
    'accepted': (Signal.positive, _check),
    'rejected': (Signal.none, _close),
  },
  'said': {
    'useful': (Signal.positive, _check),
    'not_useful': (Signal.warning, _free),
    'wrong': (Signal.danger, _close),
    'incomplete': (Signal.warning, _alert),
  },
  'lesson': {
    'draft': (Signal.none, _free),
    'reviewed': (Signal.info, _read),
    'proposed': (Signal.warning, _pending),
    'adopted': (Signal.positive, _check),
    'refused': (Signal.danger, _close),
    'ended': (Signal.none, _close),
  },
};

/// A state `{key, en, ar}` of the server, by its word and a shape.
SaidMark markFor(Strings strings, String of, Object? said) {
  final (signal, icon) = _marks[of]![mapOf(said)['key']] ?? (Signal.none, _unknown);

  return SaidMark(wordOf(strings, said) ?? '', signal, icon);
}

IconData signOfVerdict(String verdict) => _marks['said']![verdict]!.$2;

bool isUnderWay(Object? trial) =>
    const {'asked', 'running'}.contains(mapOf(mapOf(trial)['state'])['key']);

/// For whom a paper, an exercise or a curriculum is, in words.
String forWhom(Strings strings, Json one) {
  final its = mapOf(one['for']);

  return switch (its) {
    {'department': final Map<dynamic, dynamic> department} => isolated(
      ownWords(strings, department) ?? '',
    ),
    {'role': final Map<dynamic, dynamic> role} => namedWord(strings, role),
    {'employee': final Map<dynamic, dynamic> employee} => isolated(
      ownWords(strings, employee) ?? '',
    ),
    _ => academySay(strings, 'everybody'),
  };
}

/// For whom something is, its version, and what is to be known about its approval: the lines under its name.
List<String> aboutOwn(Strings strings, Json one, [List<String?> says = const []]) => [
  together(strings, [
    ...says,
    forWhom(strings, one),
    academySay(strings, 'version', {'n': one['version']}),
  ]),
  if (one['by_one_person'] == true) academySay(strings, 'onePerson'),
  if (one['waits_for_another'] == true) academySay(strings, 'anotherApproves'),
  if (one['ended_why'] case final String why)
    why == 'replaced' ? academySay(strings, 'replaced') : isolated(why),
];

/// An amount of a lesson without the noughts nobody wrote: `950.500000` in KWD is `950.500 KWD`. The figure keeps
/// its direction, whichever way its unit is read.
String? amountTold(Object? raw, {bool isDifference = false}) {
  final one = mapOrNull(raw);
  if (one == null) return null;
  final unit = '${one['unit'] ?? ''}';
  final [whole, ...rest] = '${one['value']}'.split('.');
  final least = const {'KWD', 'BHD', 'OMR'}.contains(unit)
      ? 3
      : RegExp(r'^[A-Z]{3}$').hasMatch(unit)
      ? 2
      : 0;
  final digits = (rest.firstOrNull ?? '').replaceFirst(RegExp(r'0+$'), '').padRight(least, '0');
  final plain = whole.replaceFirst('-', '');
  final isNought = !'$plain$digits'.contains(RegExp('[1-9]'));
  final sign = whole.startsWith('-') && !isNought
      ? '−'
      : isDifference && !isNought
      ? '+'
      : '';
  final grouped = plain.replaceAllMapped(RegExp(r'\B(?=(\d{3})+(?!\d))'), (_) => ',');
  final figure = '$sign$grouped${digits.isEmpty ? '' : '.$digits'}';

  return unit.isEmpty
      ? '$_leftToRight$figure${Formats.popDirectionalIsolate}'
      : '$_leftToRight$figure ${isolated(unit)}${Formats.popDirectionalIsolate}';
}

const _leftToRight = '\u2066';

/// What stands in one place of an answer: in words where the server has them, as it was written otherwise.
String? standsThere(Strings strings, Object? stands, Object? said) =>
    wordOf(strings, said) ?? (stands == null || '$stands'.isEmpty ? null : written('$stands'));

/// Words of the server to choose from.
List<Choice> choicesOf(Strings strings, Object? rows) => [
  for (final one in rowsOf(rows)) ('${one['key']}', wordOf(strings, one) ?? '', null),
];

/// The two languages something of the academy is written in.
List<Choice> languages(Strings strings) => [
  for (final one in const ['ar', 'en'])
    (one, academySay(strings, 'papers.languages.$one'), null),
];

/// What somebody may do because they passed, and what is missing: the one thing whoever opens the academy asks.
class HoldsNow extends StatelessWidget {
  const HoldsNow({
    super.key,
    required this.may,
    required this.not,
    this.verdict,
    this.says = const [],
  });

  /// Skills `{key, name}` that passed, and those that did not.
  final List<Json> may;
  final List<Json> not;

  /// The verdict of the test this comes from, or null.
  final Object? verdict;

  /// Sentences about it, each on a line of its own.
  final List<String> says;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => academySay(strings, 'employee.$key');
    final theme = Theme.of(context).textTheme;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        if (verdict != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: markFor(strings, 'verdict', verdict),
          ),
        for (final (key, skills) in [('may', may), ('not', not)])
          if (key == 'may' || skills.isNotEmpty)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 2,
              children: [
                Text(word(key), style: theme.bodySmall),
                if (skills.isEmpty)
                  ProseText(word('nothingYet'))
                else
                  for (final one in skills)
                    ProseText(
                      namedWord(strings, one),
                      style: theme.bodyLarge?.copyWith(fontWeight: FontWeight.w600),
                    ),
              ],
            ),
        for (final line in says) QuietLine(line),
      ],
    );
  }
}

/// What holds of an employee, as the answer about it says: `GET academy/employees/{id}`.
class HoldsOf extends StatelessWidget {
  const HoldsOf(this.one, {super.key, this.says = const []});

  final Json one;
  final List<String> says;

  @override
  Widget build(BuildContext context) {
    final covers = rowsOf(mapOf(one['holds'])['covers']);
    final passed = {for (final skill in covers) skill['key']};

    return HoldsNow(
      may: covers,
      not: [
        for (final part in rowsOf(one['skills']))
          if (!passed.contains(mapOf(part['skill'])['key'])) mapOf(part['skill']),
      ],
      verdict: mapOf(one['trial'])['verdict'],
      says: says,
    );
  }
}

/// What the office wants an employee to know besides what its role brings: the points, the papers, what comes
/// first, and how far it is with its exercises.
class AddedByOffice extends StatelessWidget {
  const AddedByOffice(this.added, {super.key, required this.tap});

  final List<Json> added;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        academySay(strings, 'employee.$key', args);
    String called(Json one) => isolated(wordOf(strings, one['title']) ?? '');
    final names = {for (final one in added) one['id']: called(one)};

    return RowsCard(
      title: word('added'),
      empty: word('addedNone'),
      rows: [
        for (final one in added)
          RowTile(
            title: called(one),
            chips: [
              if (one['is_through'] case final bool isThrough)
                SaidMark(
                  word('progress', {'right': one['right'], 'of': one['of']}),
                  isThrough ? Signal.positive : Signal.none,
                  isThrough ? _check : _pending,
                ),
            ],
            lines: [
              if (one['is_through'] == null) word('noExercises'),
              if ([for (final id in listOf(one['waits_for'])) ?names[id]] case final first
                  when first.isNotEmpty)
                word('first', {'names': together(strings, first)}),
              for (final point in rowsOf(one['knows']))
                '• ${isolated(wordOf(strings, point) ?? '')}',
            ],
            children: [
              for (final paper in rowsOf(one['papers']))
                if (tap('/workforce/academy/materials/${paper['id']}') case final open?)
                  LinkLine(isolated('${paper['title']}'), open)
                else
                  QuietLine(isolated('${paper['title']}')),
            ],
          ),
      ],
    );
  }
}

/// What has to come of an exercise and how that was worked out, behind one line.
class RightAnswer extends StatelessWidget {
  const RightAnswer({
    super.key,
    required this.title,
    required this.points,
    required this.reckoning,
    this.asked = const [],
  });

  final String title;

  /// `[{what, is, said}]`
  final List<Json> points;

  /// What the skill is asked with: `[{name, is, said}]`.
  final List<Json> asked;
  final String reckoning;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;

    return Folded(
      title: title,
      bare: true,
      children: [
        for (final one in asked)
          FactRow(
            '${academySay(strings, 'exercises.asked')}: ${wordOf(strings, one['name']) ?? ''}',
            value: standsThere(strings, one['is'], one['said']),
          ),
        for (final one in points)
          FactRow(
            wordOf(strings, one['what']) ?? '',
            value: standsThere(strings, one['is'], one['said']),
          ),
        const SizedBox(height: 6),
        Text(academySay(strings, 'employee.reckoning'), style: theme.titleSmall),
        ProseText(written(reckoning), style: theme.bodyMedium),
        const SizedBox(height: 10),
      ],
    );
  }
}

/// `In use from 1 December 2026`, for a line of a list.
String? dayLine(BuildContext context, String key, Object? on) => on == null
    ? null
    : '${academySay(Strings.of(context), 'papers.$key')} ${dayOf(context, on)}';

/// How many of its sentences read like orders to an AI. They are told to nobody.
Widget? ordersLine(Strings strings, Object? count) =>
    countIn(count) == 0 ? null : WarnLine(academyMany(strings, 'papers.orders', countIn(count)));
